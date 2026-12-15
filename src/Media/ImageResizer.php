<?php
declare(strict_types=1);

namespace Crier\Media;

use GdImage;
use Throwable;

/**
 * Smaller copies of images with PHP's GD extension. Without GD, or for a
 * type GD cannot write, no copies are made and uploads keep the original
 * only.
 */
class ImageResizer
{
    use QuietTrait;

    /**
     * @param int $quality JPEG and WebP quality, 1–100
     */
    public function __construct(protected int $quality = 82)
    {
        $this->quality = max(1, min(100, $quality));
    }

    /**
     * Whether copies of this type can be made.
     *
     * @param string $mime MIME type
     * @return bool
     */
    public function supports(string $mime): bool
    {
        if (!extension_loaded('gd')) {
            return false;
        }

        return match ($mime) {
            'image/jpeg' => function_exists('imagecreatefromjpeg') && function_exists('imagejpeg'),
            'image/png' => function_exists('imagecreatefrompng') && function_exists('imagepng'),
            'image/webp' => function_exists('imagecreatefromwebp') && function_exists('imagewebp'),
            default => false,
        };
    }

    /**
     * Whether GD can open an image within the memory limit. GD keeps about
     * five bytes a pixel, and turning an image upright holds it twice.
     *
     * @param string $source Image file
     * @return bool
     */
    public function fitsInMemory(string $source): bool
    {
        $limit = static::bytes((string)ini_get('memory_limit'));
        if ($limit <= 0) {
            return true;
        }
        $size = static::quietly(fn() => getimagesize($source));
        if (!is_array($size)) {
            return false;
        }
        $needed = (int)$size[0] * (int)$size[1] * 5 * 2;

        return $needed < $limit - memory_get_usage();
    }

    /**
     * A php.ini size such as `256M` in bytes; -1 without a limit.
     *
     * @param string $value Setting
     * @return int
     */
    public static function bytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return -1;
        }
        $number = (int)$value;
        $factor = match (strtolower(substr($value, -1))) {
            'g' => 1024 ** 3,
            'm' => 1024 ** 2,
            'k' => 1024,
            default => 1,
        };

        return $number * $factor;
    }

    /**
     * Copies of an image, each no wider than its width. Widths not smaller
     * than the image are left out (the original serves them).
     *
     * @param string $source Image file
     * @param string $mime Its MIME type
     * @param array<string, int> $widths name => target file and width: `['small' => 480]`
     * @param callable(string, int): string $target Target file of a name and width
     * @return array<string, array{file: string, width: int, height: int}> Copies made
     */
    public function resize(string $source, string $mime, array $widths, callable $target): array
    {
        if (!$this->supports($mime) || $widths === [] || !$this->fitsInMemory($source)) {
            return [];
        }
        try {
            $image = $this->load($source, $mime);
        } catch (Throwable) {
            return [];
        }
        if ($image === null) {
            return [];
        }

        $made = [];
        $width = imagesx($image);
        $height = imagesy($image);
        asort($widths);
        foreach ($widths as $name => $maxWidth) {
            if ($maxWidth < 1 || $maxWidth >= $width) {
                continue;
            }
            $newHeight = max(1, (int)round($height * $maxWidth / $width));
            $copy = imagecreatetruecolor($maxWidth, $newHeight);
            if ($mime !== 'image/jpeg') {
                imagealphablending($copy, false);
                imagesavealpha($copy, true);
            }
            imagecopyresampled($copy, $image, 0, 0, 0, 0, $maxWidth, $newHeight, $width, $height);
            $file = $target($name, $maxWidth);
            if ($this->save($copy, $file, $mime)) {
                $made[$name] = ['file' => $file, 'width' => $maxWidth, 'height' => $newHeight];
            }
            imagedestroy($copy);
        }
        imagedestroy($image);

        return $made;
    }

    /**
     * Width and height as shown: phone photos are often stored on their
     * side with an EXIF note to turn them.
     *
     * @param string $file Image file
     * @param string $mime MIME type
     * @param int $width Stored width
     * @param int $height Stored height
     * @return array{0: int, 1: int}
     */
    public static function shownSize(string $file, string $mime, int $width, int $height): array
    {
        return static::orientation($file, $mime) >= 5 ? [$height, $width] : [$width, $height];
    }

    /**
     * The EXIF orientation of a JPEG, 1 (as stored) to 8.
     *
     * @param string $file Image file
     * @param string $mime MIME type
     * @return int
     */
    protected static function orientation(string $file, string $mime): int
    {
        if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) {
            return 1;
        }
        $exif = static::quietly(fn() => exif_read_data($file));
        $orientation = is_array($exif) ? (int)($exif['Orientation'] ?? 1) : 1;

        return $orientation >= 1 && $orientation <= 8 ? $orientation : 1;
    }

    /**
     * The image turned upright.
     *
     * @param string $file Image file
     * @param string $mime MIME type
     * @return \GdImage|null
     */
    protected function load(string $file, string $mime): ?GdImage
    {
        $image = static::quietly(fn() => match ($mime) {
            'image/jpeg' => imagecreatefromjpeg($file),
            'image/png' => imagecreatefrompng($file),
            'image/webp' => imagecreatefromwebp($file),
            default => false,
        });
        if (!$image instanceof GdImage) {
            return null;
        }

        $orientation = static::orientation($file, $mime);
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }
        $angle = match ($orientation) {
            3, 4 => 180,
            5, 6 => 270,
            7, 8 => 90,
            default => 0,
        };
        if ($angle !== 0) {
            $turned = imagerotate($image, $angle, 0);
            if ($turned instanceof GdImage) {
                imagedestroy($image);
                $image = $turned;
            }
        }

        return $image;
    }

    /**
     * @param \GdImage $image Image
     * @param string $file Target file
     * @param string $mime MIME type
     * @return bool
     */
    protected function save(GdImage $image, string $file, string $mime): bool
    {
        return match ($mime) {
            'image/jpeg' => imageinterlace($image, true) !== false && imagejpeg($image, $file, $this->quality),
            'image/png' => imagepng($image, $file, 9),
            'image/webp' => imagewebp($image, $file, $this->quality),
            default => false,
        };
    }
}
