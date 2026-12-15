<?php
declare(strict_types=1);

namespace Crier\Media;

use Cake\Core\Configure;
use Cake\I18n\Number;
use finfo;
use Psr\Http\Message\UploadedFileInterface;
use Throwable;
use function Cake\I18n\__d;

/**
 * Files of the media library below one folder (`Crier.media.path`), named
 * `YYYY/MM/<random>.<ext>`. The name of the upload is never used for the
 * file, and the type is read from the content, not from the name.
 */
class MediaStorage
{
    use QuietTrait;

    /**
     * Pattern of the stored paths, originals and copies.
     *
     * @var string
     */
    public const PATH_PATTERN = '#^[0-9]{4}/[0-9]{2}/[a-f0-9]{16}(-[0-9]{1,5})?\.[a-z0-9]{2,5}$#';

    protected string $path;

    protected string $url;

    /**
     * @param array<string, mixed> $config Like `Crier.media`
     * @param \Crier\Media\ImageResizer|null $resizer Makes the smaller copies
     */
    public function __construct(protected array $config = [], protected ?ImageResizer $resizer = null)
    {
        $this->config += [
            'path' => null,
            'url' => null,
            'maxSize' => 10_000_000,
            'maxPixels' => 25_000_000,
            'types' => ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'],
            'sizes' => [],
            'quality' => 82,
        ];
        $path = $this->config['path'];
        $this->path = rtrim(is_string($path) && $path !== '' ? $path : WWW_ROOT . 'files' . DS . 'crier', '/\\');
        $url = $this->config['url'];
        $this->url = rtrim(is_string($url) && $url !== '' ? $url : '/files/crier', '/');
        $this->resizer ??= new ImageResizer((int)$this->config['quality']);
    }

    /**
     * Storage with the settings of `Crier.media`.
     *
     * @return self
     */
    public static function fromConfig(): self
    {
        return new self((array)Configure::read('Crier.media', []));
    }

    /**
     * Checks and stores an upload with its smaller copies.
     *
     * @param \Psr\Http\Message\UploadedFileInterface $file Upload
     * @return array{name: string, path: string, mime: string, filesize: int, width: int, height: int, variants: array<string, array{path: string, width: int, height: int}>}
     * @throws \Crier\Media\UploadException With a message for the person uploading
     */
    public function store(UploadedFileInterface $file): array
    {
        $this->checkUpload($file);

        // Checked outside the web folder: a refused file never gets there.
        $upload = $this->receive($file);
        try {
            [$mime, $width, $height] = $this->inspect($upload);
        } catch (UploadException $e) {
            unlink($upload);
            throw $e;
        }

        /** @var array<string, string> $types */
        $types = $this->config['types'];
        $extension = $types[$mime];
        $folder = gmdate('Y') . '/' . gmdate('m');
        $dir = $this->path . DS . str_replace('/', DS, $folder);
        if (!is_dir($dir) && !static::quietly(fn() => mkdir($dir, 0775, true)) && !is_dir($dir)) {
            unlink($upload);
            throw new UploadException($this->notWritable());
        }
        $this->protect();
        do {
            $token = bin2hex(random_bytes(8));
        } while (is_file($dir . DS . $token . '.' . $extension));
        $path = $folder . '/' . $token . '.' . $extension;
        $target = $dir . DS . $token . '.' . $extension;

        $filesize = (int)filesize($upload);
        if (!static::quietly(fn() => rename($upload, $target))) {
            unlink($upload);
            throw new UploadException($this->notWritable());
        }
        static::quietly(fn() => chmod($target, 0644));
        [$width, $height] = ImageResizer::shownSize($target, $mime, $width, $height);

        $variants = [];
        $sizes = array_filter((array)$this->config['sizes'], fn($width): bool => is_int($width) && $width > 0);
        /** @var array<string, int> $sizes */
        if ($mime !== 'image/gif' && $this->resizer !== null) {
            $made = $this->resizer->resize(
                $target,
                $mime,
                $sizes,
                fn(string $name, int $width): string => $dir . DS . $token . '-' . $width . '.' . $extension,
            );
            foreach ($made as $name => $copy) {
                $variants[$name] = [
                    'path' => $folder . '/' . basename($copy['file']),
                    'width' => $copy['width'],
                    'height' => $copy['height'],
                ];
            }
        }

        return [
            'name' => $this->displayName($file->getClientFilename(), $token . '.' . $extension),
            'path' => $path,
            'mime' => $mime,
            'filesize' => $filesize,
            'width' => $width,
            'height' => $height,
            'variants' => $variants,
        ];
    }

    /**
     * Removes stored files; paths outside the media folder are ignored.
     *
     * @param array<string> $paths Stored paths
     * @return void
     */
    public function delete(array $paths): void
    {
        $base = realpath($this->path);
        if ($base === false) {
            return;
        }
        foreach ($paths as $path) {
            if (!preg_match(static::PATH_PATTERN, $path)) {
                continue;
            }
            $file = realpath($this->path . DS . str_replace('/', DS, $path));
            if ($file !== false && str_starts_with($file, $base . DIRECTORY_SEPARATOR) && is_file($file)) {
                static::quietly(fn() => unlink($file));
            }
        }
    }

    /**
     * Web address of a stored path, as configured (without the app's base).
     *
     * @param string $path Stored path
     * @return string
     */
    public function url(string $path): string
    {
        return $this->url . '/' . ltrim($path, '/');
    }

    /**
     * File of a stored path.
     *
     * @param string $path Stored path
     * @return string
     */
    public function file(string $path): string
    {
        return $this->path . DS . str_replace('/', DS, ltrim($path, '/'));
    }

    /**
     * The media folder.
     *
     * @return string
     */
    public function path(): string
    {
        return $this->path;
    }

    /**
     * Accepted MIME types for the `accept` attribute.
     *
     * @return array<string>
     */
    public function types(): array
    {
        return array_keys((array)$this->config['types']);
    }

    /**
     * @param \Psr\Http\Message\UploadedFileInterface $file Upload
     * @return void
     */
    protected function checkUpload(UploadedFileInterface $file): void
    {
        $max = (int)$this->config['maxSize'];
        switch ($file->getError()) {
            case UPLOAD_ERR_OK:
                break;
            case UPLOAD_ERR_NO_FILE:
                throw new UploadException(__d('crier', 'Choose a file.'));
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                throw new UploadException($this->tooLarge($max));
            default:
                throw new UploadException(__d('crier', 'The upload failed. Please try again.'));
        }
        if ($max > 0 && (int)$file->getSize() > $max) {
            throw new UploadException($this->tooLarge($max));
        }
    }

    /**
     * Keeps Apache from running scripts in the media folder, should a file
     * there ever be taken for one. Other servers need a rule of their own.
     *
     * @return void
     */
    protected function protect(): void
    {
        $file = $this->path . DS . '.htaccess';
        if (is_file($file)) {
            return;
        }
        $rules = "# Written by Crier: files here are served, never run.\n"
            . "Options -ExecCGI -Indexes\n"
            . "RemoveHandler .php .phtml .phar .cgi .pl .py\n"
            . "RemoveType .php .phtml .phar\n"
            . "<IfModule mod_php.c>\n    php_flag engine off\n</IfModule>\n"
            . "<FilesMatch \"\\.(?i:php[0-9]?|phtml|phar)$\">\n    Require all denied\n</FilesMatch>\n";
        static::quietly(fn() => file_put_contents($file, $rules));
    }

    /**
     * Moves the upload to the temporary folder.
     *
     * @param \Psr\Http\Message\UploadedFileInterface $file Upload
     * @return string The file there
     */
    protected function receive(UploadedFileInterface $file): string
    {
        $dir = rtrim(defined('TMP') ? TMP : sys_get_temp_dir(), '/\\');
        $target = $dir . DIRECTORY_SEPARATOR . 'crier-upload-' . bin2hex(random_bytes(8));
        try {
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            $file->moveTo($target);
        } catch (Throwable) {
            throw new UploadException(__d('crier', 'The upload failed. Please try again.'));
        }

        return $target;
    }

    /**
     * Type and size from the content.
     *
     * @param string $file Uploaded file
     * @return array{0: string, 1: int, 2: int}
     */
    protected function inspect(string $file): array
    {
        $types = (array)$this->config['types'];
        $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($file);
        $info = static::quietly(fn() => getimagesize($file));
        if (!isset($types[$mime]) || $info === false || $info['mime'] !== $mime) {
            throw new UploadException(__d(
                'crier',
                'This file type is not accepted. Allowed: {0}.',
                implode(', ', array_map('strtoupper', array_unique(array_map('strval', $types)))),
            ));
        }
        [$width, $height] = [(int)$info[0], (int)$info[1]];
        $maxPixels = (int)$this->config['maxPixels'];
        if ($width < 1 || $height < 1) {
            throw new UploadException(__d('crier', 'The image cannot be read.'));
        }
        if ($maxPixels > 0 && $width * $height > $maxPixels) {
            throw new UploadException(__d(
                'crier',
                'The image is too large: at most {0} megapixels.',
                round($maxPixels / 1_000_000, 1),
            ));
        }

        return [$mime, $width, $height];
    }

    /**
     * @return string
     */
    protected function notWritable(): string
    {
        return __d('crier', 'The media folder cannot be written. Please tell the administrator.');
    }

    /**
     * @param int $max Largest size in bytes
     * @return string
     */
    protected function tooLarge(int $max): string
    {
        return __d('crier', 'The file is too large: at most {0}.', Number::toReadableSize($max));
    }

    /**
     * The upload's name without folders and control characters.
     *
     * @param string|null $name Client file name
     * @param string $fallback Name if there is none
     * @return string
     */
    protected function displayName(?string $name, string $fallback): string
    {
        $name = (string)preg_replace('/[\x00-\x1F\x7F]+/u', '', (string)$name);
        $name = trim(basename(str_replace('\\', '/', $name)));

        return $name !== '' ? mb_substr($name, 0, 255) : $fallback;
    }
}
