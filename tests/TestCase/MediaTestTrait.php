<?php
declare(strict_types=1);

namespace Crier\Test\TestCase;

use Cake\Core\Configure;
use Laminas\Diactoros\UploadedFile;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * A media folder of its own and test images, made with GD.
 */
trait MediaTestTrait
{
    protected string $mediaDir = '';

    /**
     * Points `Crier.media` to an empty folder.
     *
     * @return void
     */
    protected function setUpMedia(): void
    {
        $this->mediaDir = TMP . 'crier-media-' . bin2hex(random_bytes(4));
        Configure::write('Crier.media.path', $this->mediaDir);
        Configure::write('Crier.media.url', '/files/crier');
        Configure::write('Crier.media.sizes', ['small' => 40, 'medium' => 80]);
    }

    /**
     * @return void
     */
    protected function tearDownMedia(): void
    {
        foreach ([$this->mediaDir, TMP . 'crier-uploads'] as $dir) {
            if ($dir === '' || !is_dir($dir)) {
                continue;
            }
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($files as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir($dir);
        }
    }

    /**
     * @return void
     */
    protected function requireGd(): void
    {
        if (!extension_loaded('gd')) {
            $this->markTestSkipped('The GD extension is needed to make test images.');
        }
    }

    /**
     * An upload of a test image.
     *
     * @param int $width Width
     * @param int $height Height
     * @param string $type jpg, png, gif or webp
     * @param string $name Client file name
     * @return \Laminas\Diactoros\UploadedFile
     */
    protected function imageUpload(int $width = 120, int $height = 60, string $type = 'jpg', string $name = 'photo.jpg'): UploadedFile
    {
        $this->requireGd();
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int)imagecolorallocate($image, 200, 80, 40));
        $file = $this->uploadFile();
        match ($type) {
            'png' => imagepng($image, $file),
            'gif' => imagegif($image, $file),
            'webp' => imagewebp($image, $file),
            default => imagejpeg($image, $file),
        };
        imagedestroy($image);

        return new UploadedFile($file, (int)filesize($file), UPLOAD_ERR_OK, $name, 'image/' . $type);
    }

    /**
     * An upload with any content.
     *
     * @param string $content Content
     * @param string $name Client file name
     * @param string $type Client MIME type
     * @return \Laminas\Diactoros\UploadedFile
     */
    protected function fileUpload(string $content, string $name, string $type): UploadedFile
    {
        $file = $this->uploadFile();
        file_put_contents($file, $content);

        return new UploadedFile($file, strlen($content), UPLOAD_ERR_OK, $name, $type);
    }

    /**
     * @return string A free file in the upload folder
     */
    protected function uploadFile(): string
    {
        $dir = TMP . 'crier-uploads';
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        return $dir . DS . bin2hex(random_bytes(6)) . '.tmp';
    }

    /**
     * Files in the media folder, as stored paths.
     *
     * @return array<string>
     */
    protected function storedFiles(): array
    {
        if (!is_dir($this->mediaDir)) {
            return [];
        }
        $paths = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->mediaDir, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getFilename() === '.htaccess') {
                continue;
            }
            $paths[] = str_replace(DS, '/', substr($file->getPathname(), strlen($this->mediaDir) + 1));
        }
        sort($paths);

        return $paths;
    }
}
