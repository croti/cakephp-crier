<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Model\Table;

use Cake\Core\Configure;
use Cake\TestSuite\TestCase;
use Crier\Block\ImageBlock;
use Crier\CrierPlugin;
use Crier\Model\Entity\Medium;
use Crier\Model\Table\MediaTable;
use Crier\Test\TestCase\MediaTestTrait;

/**
 * The media library's records, and image blocks that use them.
 */
class MediaTableTest extends TestCase
{
    use MediaTestTrait;

    /**
     * @var array<string>
     */
    protected array $fixtures = ['plugin.Crier.Media'];

    protected MediaTable $Media;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMedia();
        /** @var \Crier\Model\Table\MediaTable $media */
        $media = $this->getTableLocator()->get('Crier.Media');
        $this->Media = $media;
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
     * @return void
     */
    public function testUpload(): void
    {
        $medium = $this->Media->upload($this->imageUpload(120, 60, 'jpg', 'see.jpg'), ['alt' => 'Ein See', 'path' => 'x']);

        $this->assertFalse($medium->isNew());
        $this->assertSame([], $medium->getErrors());
        $medium = $this->Media->get($medium->id);
        $this->assertSame('see.jpg', $medium->name);
        $this->assertSame('Ein See', $medium->alt);
        $this->assertSame([120, 60], [$medium->width, $medium->height]);
        $this->assertSame(['small', 'medium'], array_keys($medium->copies()));
        $this->assertSame('/files/crier/' . $medium->path, $medium->url());
        $this->assertSame('http://localhost/files/crier/' . $medium->path, $medium->url(null, true));
        $this->assertSame($medium->url('medium'), $medium->displayUrl());
        $this->assertSame($medium->url('small'), $medium->thumbUrl());
        $this->assertSame($medium->url(), $medium->url('missing'));
        $this->assertSame(
            $medium->url('small') . ' 40w, ' . $medium->url('medium') . ' 80w, ' . $medium->url() . ' 120w',
            $medium->srcset(),
        );
        $this->assertCount(3, $this->storedFiles());
    }

    /**
     * Only a text is taken as alternative text.
     *
     * @return void
     */
    public function testUploadIgnoresOtherAlt(): void
    {
        $medium = $this->Media->upload($this->imageUpload(20, 20, 'png'), ['alt' => ['x']]);

        $this->assertFalse($medium->isNew());
        $this->assertNull($this->Media->get($medium->id)->alt);
    }

    /**
     * A refused upload gives the reason on `file` and stores nothing.
     *
     * @return void
     */
    public function testUploadRefused(): void
    {
        $medium = $this->Media->upload($this->fileUpload('kein Bild', 'text.jpg', 'image/jpeg'));

        $this->assertTrue($medium->isNew());
        $this->assertStringStartsWith('This file type is not accepted.', $medium->getError('file')['upload']);
        $this->assertSame(0, $this->Media->find()->count());
        $this->assertSame([], $this->storedFiles());
    }

    /**
     * Name and alternative text only are editable.
     *
     * @return void
     */
    public function testEditableFields(): void
    {
        $medium = $this->Media->upload($this->imageUpload());
        $path = $medium->path;
        $medium = $this->Media->patchEntity($medium, ['name' => '', 'alt' => str_repeat('a', 251), 'path' => '../x.php']);

        $this->assertSame($path, $medium->path);
        $this->assertArrayHasKey('notBlank', $medium->getError('name'));
        $this->assertArrayHasKey('maxLength', $medium->getError('alt'));
    }

    /**
     * Deleting the record removes the files.
     *
     * @return void
     */
    public function testDeleteRemovesFiles(): void
    {
        $medium = $this->Media->upload($this->imageUpload());
        $this->assertCount(3, $this->storedFiles());

        $this->Media->deleteOrFail($medium);
        $this->assertSame([], $this->storedFiles());
    }

    /**
     * @return void
     */
    public function testFindSearch(): void
    {
        $this->Media->upload($this->imageUpload(name: 'strand.jpg'), ['alt' => 'Meer']);
        $this->Media->upload($this->imageUpload(name: 'berg.jpg'), ['alt' => 'Gipfel']);

        $names = fn(string $text): array => $this->Media->find('search', text: $text)
            ->orderBy(['name' => 'ASC'])->all()->extract('name')->toList();
        $this->assertSame(['berg.jpg', 'strand.jpg'], $names(''));
        $this->assertSame(['strand.jpg'], $names('meer'));
        $this->assertSame(['berg.jpg'], $names('berg'));
    }

    /**
     * An image block with a library image takes its address, size,
     * copies and alternative text; without one it keeps its address.
     *
     * @return void
     */
    public function testImageBlockWithLibraryImage(): void
    {
        $medium = $this->Media->upload($this->imageUpload(120, 60), ['alt' => 'Aus der Mediathek']);
        $block = new ImageBlock();

        $data = $block->normalize(['media' => (string)$medium->id, 'url' => 'https://evil.example/x.jpg', 'srcset' => 'javascript:x 1w']);
        $this->assertSame($medium->id, $data['media']);
        $this->assertSame($medium->displayUrl(), $data['url']);
        $this->assertSame('Aus der Mediathek', $data['alt']);
        $this->assertSame(['120', '60'], [$data['width'], $data['height']]);
        $this->assertSame($medium->srcset(), $data['srcset']);
        $this->assertSame([], $block->validate($data));
        $this->assertSame(
            '<figure class="crier-image crier-image-normal"><img src="' . $medium->displayUrl() . '" alt="Aus der Mediathek"'
            . ' srcset="' . $medium->srcset() . '" sizes="' . ImageBlock::SIZES['normal'] . '" width="120" height="60"'
            . ' loading="lazy"></figure>',
            $block->html($data),
        );

        // Own alternative text wins.
        $this->assertSame('Eigener Text', $block->normalize(['media' => $medium->id, 'alt' => 'Eigener Text'])['alt']);

        // A library image that is gone: the address stays, nothing else.
        $data = $block->normalize(['media' => 999, 'url' => '/img/alt.jpg', 'srcset' => 'x 1w', 'width' => '5']);
        $this->assertNull($data['media']);
        $this->assertSame(['/img/alt.jpg', '', '', ''], [$data['url'], $data['srcset'], $data['width'], $data['height']]);
        $this->assertSame([], $block->validate($data));

        // Neither image nor address.
        $errors = $block->validate($block->normalize(['media' => 'abc']));
        $this->assertSame('Choose an image or enter its address.', $errors['url']['required']);
    }

    /**
     * @return void
     */
    public function testEntityWithoutCopies(): void
    {
        $medium = new Medium(['path' => '2026/12/0123456789abcdef.gif', 'width' => 10, 'height' => 10, 'variants' => null]);

        $this->assertSame('/files/crier/2026/12/0123456789abcdef.gif', $medium->displayUrl());
        $this->assertSame($medium->displayUrl(), $medium->thumbUrl());
        $this->assertSame('', $medium->srcset());
        $this->assertSame(['2026/12/0123456789abcdef.gif'], $medium->paths());
    }
}
