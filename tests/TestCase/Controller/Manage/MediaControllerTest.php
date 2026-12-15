<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Controller\Manage;

use Cake\Core\Configure;
use Crier\Model\Table\MediaTable;
use Crier\Test\TestCase\MediaTestTrait;

/**
 * The media library in the admin (Crier\Controller\Manage\MediaController).
 */
class MediaControllerTest extends ManageTestCase
{
    use MediaTestTrait;

    protected MediaTable $Media;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        $this->fixtures[] = 'plugin.Crier.Media';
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
        parent::tearDown();
    }

    /**
     * Files of the next requests (configRequest() would merge them).
     *
     * @param array<string, mixed> $files Uploaded files by field
     * @return void
     */
    protected function uploads(array $files): void
    {
        $this->_request['files'] = $files;
    }

    public function testIndex(): void
    {
        $this->get('/admin/blog/media');
        $this->assertResponseOk();
        $this->assertResponseContains('No images yet. Upload the first one.');
        $this->assertResponseContains('enctype="multipart/form-data"');
        $this->assertResponseContains('accept="image/jpeg,image/png,image/gif,image/webp"');
        $this->assertResponseContains('nav-link active" aria-current="page">Media</a>');

        $medium = $this->Media->upload($this->imageUpload(name: 'strand.jpg'), ['alt' => 'Meer']);
        $this->Media->upload($this->imageUpload(name: 'berg.jpg'));
        $this->get('/admin/blog/media?q=meer');
        $this->assertResponseContains('src="' . $medium->thumbUrl() . '" alt="Meer"');
        $this->assertResponseContains('>strand.jpg</a>');
        $this->assertResponseNotContains('berg.jpg');
    }

    /**
     * Several files at once; refused ones are named.
     *
     * @return void
     */
    public function testAdd(): void
    {
        $this->uploads(['files' => [
            $this->imageUpload(name: 'eins.jpg'),
            $this->imageUpload(80, 80, 'png', 'zwei.png'),
            $this->fileUpload('kein Bild', 'drei.jpg', 'image/jpeg'),
        ]]);
        $this->post('/admin/blog/media/add');

        $this->assertRedirect('/admin/blog/media');
        $this->assertFlashMessageAt(0, '2 images are uploaded.');
        $this->assertFlashMessageAt(1, 'drei.jpg: This file type is not accepted. Allowed: JPG, PNG, GIF, WEBP.');
        $this->assertSame(['eins.jpg', 'zwei.png'], $this->Media->find()->orderBy(['name' => 'ASC'])->all()->extract('name')->toList());

        $this->uploads([]);
        $this->post('/admin/blog/media/add');
        $this->assertFlashMessage('Choose a file.');

        $this->get('/admin/blog/media/add');
        $this->assertResponseCode(405);
    }

    /**
     * The editor's upload answers in JSON.
     *
     * @return void
     */
    public function testUpload(): void
    {
        $this->uploads(['file' => $this->imageUpload(120, 60, 'jpg', 'see.jpg')]);
        $this->post('/admin/blog/media/upload', ['alt' => 'Ein See']);

        $this->assertResponseCode(201, (string)$this->_response->getBody());
        $this->assertContentType('application/json');
        $medium = $this->Media->find()->firstOrFail();
        $this->assertSame(['item' => [
            'id' => $medium->id,
            'name' => 'see.jpg',
            'alt' => 'Ein See',
            'url' => $medium->displayUrl(),
            'thumb' => $medium->thumbUrl(),
            'width' => 120,
            'height' => 60,
        ]], json_decode((string)$this->_response->getBody(), true));

        $this->uploads(['file' => $this->fileUpload('<svg/>', 'x.svg', 'image/svg+xml')]);
        $this->post('/admin/blog/media/upload');
        $this->assertResponseCode(422, (string)$this->_response->getBody());
        $this->assertSame(
            ['message' => 'x.svg: This file type is not accepted. Allowed: JPG, PNG, GIF, WEBP.'],
            json_decode((string)$this->_response->getBody(), true),
        );

        $this->uploads([]);
        $this->post('/admin/blog/media/upload');
        $this->assertResponseCode(422);
        $this->assertResponseContains('Choose a file.');
    }

    /**
     * Pages of images for the dialog, newest first.
     *
     * @return void
     */
    public function testBrowse(): void
    {
        Configure::write('Crier.media.limit', 2);
        foreach (['a.jpg', 'b.jpg', 'c.jpg'] as $name) {
            $this->Media->upload($this->imageUpload(name: $name));
        }

        $this->get('/admin/blog/media/browse');
        $data = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame(['c.jpg', 'b.jpg'], array_column($data['items'], 'name'));
        $this->assertTrue($data['more']);

        $this->get('/admin/blog/media/browse?page=2');
        $data = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame(['a.jpg'], array_column($data['items'], 'name'));
        $this->assertFalse($data['more']);

        $this->get('/admin/blog/media/browse?q=b');
        $this->assertSame(['b.jpg'], array_column(json_decode((string)$this->_response->getBody(), true)['items'], 'name'));
    }

    public function testEditAndDelete(): void
    {
        $medium = $this->Media->upload($this->imageUpload(name: 'alt.jpg'));
        $path = $medium->path;

        $this->get('/admin/blog/media/edit/' . $medium->id);
        $this->assertResponseOk();
        $this->assertResponseContains('http://localhost/files/crier/' . $path);
        $this->assertResponseContains('40 × 20, 80 × 40');

        $this->put('/admin/blog/media/edit/' . $medium->id, ['name' => 'neu.jpg', 'alt' => 'Text', 'path' => 'x/../../y.php']);
        $this->assertRedirect('/admin/blog/media');
        $medium = $this->Media->get($medium->id);
        $this->assertSame(['neu.jpg', 'Text', $path], [$medium->name, $medium->alt, $medium->path]);

        $this->put('/admin/blog/media/edit/' . $medium->id, ['name' => '']);
        $this->assertResponseOk();
        $this->assertResponseContains('This field is required.');

        $this->get('/admin/blog/media/delete/' . $medium->id);
        $this->assertResponseCode(405);
        $this->post('/admin/blog/media/delete/' . $medium->id);
        $this->assertFlashMessage('The image "neu.jpg" is deleted.');
        $this->assertSame([], $this->storedFiles());
    }

    /**
     * A post with a library image: the block is filled from the library
     * and the blog page shows the copies; the cover field has a picker.
     *
     * @return void
     */
    public function testPostWithLibraryImage(): void
    {
        $medium = $this->Media->upload($this->imageUpload(120, 60), ['alt' => 'Bild']);
        $this->post('/admin/blog/posts/add', [
            'title' => 'Mit Bild',
            'status' => 'published',
            'blocks' => [['type' => 'image', 'data' => ['media' => (string)$medium->id, 'size' => 'wide']]],
        ]);
        $this->assertSame(302, $this->_response->getStatusCode(), (string)$this->_response->getBody());
        $post = $this->Posts->find()->firstOrFail();
        $this->assertRedirect('/admin/blog/posts/edit/' . $post->id);
        $this->assertSame($medium->displayUrl(), $post->blocks[0]['data']['url']);
        $this->assertStringContainsString('srcset="' . $medium->srcset() . '"', (string)$post->body_html);

        $this->get('/blog/mit-bild');
        $this->assertResponseContains('srcset="' . $medium->srcset() . '" sizes="(min-width: 62rem) 52rem, 100vw" width="120" height="60"');

        $this->get('/admin/blog/posts/edit/' . $post->id);
        $this->assertResponseContains('data-crier-media data-crier-media-target="crier-cover-image"');
        $this->assertResponseContains('id="crier-cover-image"');
        $this->assertSame(1, substr_count((string)$this->_response->getBody(), 'data-crier-media-dialog '));
    }
}
