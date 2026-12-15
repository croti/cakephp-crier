<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Media;

use Cake\Core\Configure;
use Cake\I18n\Number;
use Cake\TestSuite\TestCase;
use Crier\CrierPlugin;
use Crier\Media\ImageResizer;
use Crier\Media\MediaStorage;
use Crier\Media\UploadException;
use Crier\Test\TestCase\MediaTestTrait;
use Laminas\Diactoros\UploadedFile;

/**
 * Checking and storing uploads.
 */
class MediaStorageTest extends TestCase
{
    use MediaTestTrait;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMedia();
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        $this->tearDownMedia();
        Configure::delete('Crier');
        CrierPlugin::loadConfig();
        parent::tearDown();
    }

    /**
     * A JPEG is stored under a random name with the copies that are
     * narrower than it.
     *
     * @return void
     */
    public function testStoreWithCopies(): void
    {
        Configure::write('Crier.media.sizes', ['small' => 40, 'medium' => 80, 'large' => 500]);
        $stored = MediaStorage::fromConfig()->store($this->imageUpload(120, 60, 'jpg', '../Ferien Foto.JPG'));

        $this->assertSame('Ferien Foto.JPG', $stored['name']);
        $this->assertSame('image/jpeg', $stored['mime']);
        $this->assertSame([120, 60], [$stored['width'], $stored['height']]);
        $this->assertMatchesRegularExpression(MediaStorage::PATH_PATTERN, $stored['path']);
        $this->assertStringStartsWith(gmdate('Y') . '/' . gmdate('m') . '/', $stored['path']);
        $this->assertStringEndsWith('.jpg', $stored['path']);
        $this->assertGreaterThan(0, $stored['filesize']);

        $this->assertSame(['small', 'medium'], array_keys($stored['variants']));
        $this->assertSame(40, $stored['variants']['small']['width']);
        $this->assertSame(20, $stored['variants']['small']['height']);
        $this->assertSame(str_replace('.jpg', '-80.jpg', $stored['path']), $stored['variants']['medium']['path']);

        $expected = [$stored['path'], $stored['variants']['small']['path'], $stored['variants']['medium']['path']];
        sort($expected);
        $this->assertSame($expected, $this->storedFiles());
        $this->assertSame([80, 40], array_slice((array)getimagesize($this->mediaDir . '/' . $stored['variants']['medium']['path']), 0, 2));
    }

    /**
     * PNG keeps its type; GIFs get no copies (they may be animated).
     *
     * @return void
     */
    public function testTypes(): void
    {
        $storage = MediaStorage::fromConfig();
        $png = $storage->store($this->imageUpload(100, 100, 'png', 'grafik.png'));
        $this->assertSame('image/png', $png['mime']);
        $this->assertStringEndsWith('.png', $png['path']);
        $this->assertSame(['small', 'medium'], array_keys($png['variants']));

        $gif = $storage->store($this->imageUpload(100, 100, 'gif', 'bewegt.gif'));
        $this->assertSame('image/gif', $gif['mime']);
        $this->assertSame([], $gif['variants']);
    }

    /**
     * The type is read from the content: a script named .jpg and an SVG are
     * refused, whatever the browser says.
     *
     * @return void
     */
    public function testRefusesOtherContent(): void
    {
        $storage = MediaStorage::fromConfig();
        $uploads = [
            $this->fileUpload('<?php echo "hi";', 'bild.jpg', 'image/jpeg'),
            $this->fileUpload('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'logo.svg', 'image/svg+xml'),
        ];
        foreach ($uploads as $upload) {
            try {
                $storage->store($upload);
                $this->fail('Accepted ' . $upload->getClientFilename());
            } catch (UploadException $e) {
                $this->assertStringContainsString('JPG, PNG, GIF, WEBP', $e->getMessage());
            }
        }
        $this->assertSame([], $this->storedFiles());
    }

    /**
     * Limits of size and pixels; upload errors.
     *
     * @return void
     */
    public function testLimits(): void
    {
        Configure::write('Crier.media.maxSize', 100);
        try {
            MediaStorage::fromConfig()->store($this->imageUpload(200, 200));
            $this->fail('Too large accepted');
        } catch (UploadException $e) {
            $this->assertSame('The file is too large: at most 100 Bytes.', $e->getMessage());
        }

        Configure::write('Crier.media.maxSize', 10_000_000);
        Configure::write('Crier.media.maxPixels', 1000);
        try {
            MediaStorage::fromConfig()->store($this->imageUpload(100, 100));
            $this->fail('Too many pixels accepted');
        } catch (UploadException $e) {
            $this->assertSame('The image is too large: at most 0 megapixels.', $e->getMessage());
        }

        $messages = [
            UPLOAD_ERR_NO_FILE => 'Choose a file.',
            UPLOAD_ERR_INI_SIZE => 'The file is too large: at most ' . Number::toReadableSize(10_000_000) . '.',
            UPLOAD_ERR_PARTIAL => 'The upload failed. Please try again.',
        ];
        foreach ($messages as $error => $message) {
            try {
                MediaStorage::fromConfig()->store(new UploadedFile('', 0, $error, 'x.jpg', 'image/jpeg'));
                $this->fail('Upload error accepted');
            } catch (UploadException $e) {
                $this->assertSame($message, $e->getMessage());
            }
        }
        $this->assertSame([], $this->storedFiles());
    }

    /**
     * Without GD (or a type it cannot write) only the original is kept.
     *
     * @return void
     */
    public function testWithoutResizing(): void
    {
        $resizer = new class extends ImageResizer {
            public function supports(string $mime): bool
            {
                return false;
            }
        };
        $storage = new MediaStorage((array)Configure::read('Crier.media'), $resizer);
        $stored = $storage->store($this->imageUpload());

        $this->assertSame([], $stored['variants']);
        $this->assertSame([$stored['path']], $this->storedFiles());
    }

    /**
     * Deleting removes stored files, nothing outside the folder.
     *
     * @return void
     */
    public function testDelete(): void
    {
        $storage = MediaStorage::fromConfig();
        $stored = $storage->store($this->imageUpload());
        $outside = TMP . 'crier-outside.txt';
        file_put_contents($outside, 'stays');

        $storage->delete(['../crier-outside.txt', '../../crier-outside.txt', $stored['path'], 'nonsense']);
        $this->assertFileExists($outside);
        unlink($outside);

        $remaining = array_column($stored['variants'], 'path');
        sort($remaining);
        $this->assertSame($remaining, $this->storedFiles());
        $storage->delete($remaining);
        $this->assertSame([], $this->storedFiles());
    }

    /**
     * Addresses below the configured one.
     *
     * @return void
     */
    public function testUrl(): void
    {
        $this->assertSame('/files/crier/2026/12/a.jpg', MediaStorage::fromConfig()->url('2026/12/a.jpg'));
        Configure::write('Crier.media.url', 'https://cdn.example.com/media/');
        $this->assertSame('https://cdn.example.com/media/2026/12/a.jpg', MediaStorage::fromConfig()->url('2026/12/a.jpg'));
    }

    /**
     * The media folder gets rules against running scripts, once.
     *
     * @return void
     */
    public function testProtectsFolder(): void
    {
        $storage = MediaStorage::fromConfig();
        $storage->store($this->imageUpload(20, 20, 'png'));
        $file = $this->mediaDir . '/.htaccess';
        $this->assertFileExists($file);
        $this->assertStringContainsString('php_flag engine off', (string)file_get_contents($file));

        file_put_contents($file, '# own rules');
        $storage->store($this->imageUpload(20, 20, 'png'));
        $this->assertSame('# own rules', file_get_contents($file));
    }

    /**
     * No copies of an image GD could not hold in memory; the original is kept.
     *
     * @return void
     */
    public function testTooLargeForMemory(): void
    {
        $this->assertSame(256 * 1024 * 1024, ImageResizer::bytes('256M'));
        $this->assertSame(2 * 1024 ** 3, ImageResizer::bytes('2g'));
        $this->assertSame(512 * 1024, ImageResizer::bytes('512K'));
        $this->assertSame(1000, ImageResizer::bytes('1000'));
        $this->assertSame(-1, ImageResizer::bytes('-1'));

        // A PNG header that claims 60000 × 60000 pixels.
        $header = pack('N', 60000) . pack('N', 60000) . chr(8) . chr(2) . chr(0) . chr(0) . chr(0);
        $png = "\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . $header . pack('N', crc32('IHDR' . $header));
        $file = $this->mediaDir . '-huge.png';
        file_put_contents($file, $png);
        $resizer = new ImageResizer();
        $limit = (string)ini_get('memory_limit');
        try {
            ini_set('memory_limit', '512M');
            $this->assertFalse($resizer->fitsInMemory($file));
            $this->assertSame([], $resizer->resize($file, 'image/png', ['small' => 40], fn() => $file . '-40.png'));
            $this->assertFalse($resizer->fitsInMemory($file . '-missing'));
        } finally {
            ini_set('memory_limit', $limit);
            unlink($file);
        }

        $this->requireGd();
        $upload = $this->imageUpload(120, 60, 'png');
        $this->assertTrue($resizer->fitsInMemory($upload->getStream()->getMetadata('uri')));
    }
}
