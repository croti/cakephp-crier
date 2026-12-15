<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Controller\Manage;

use Cake\Core\Configure;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Crier\CrierPlugin;

/**
 * Preview of unsaved blocks (Crier\Controller\Manage\PreviewController).
 */
class PreviewControllerTest extends TestCase
{
    use IntegrationTestTrait;

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        Configure::delete('Crier');
        CrierPlugin::loadConfig();
        parent::tearDown();
    }

    /**
     * @return void
     */
    public function testRendersPostedBlocks(): void
    {
        $this->post('/admin/blog/preview', [
            'title' => 'Mein <Beitrag>',
            '_crier_preview' => 'blocks',
            'blocks' => [
                ['type' => 'heading', 'data' => ['text' => 'Einleitung']],
                ['type' => 'text', 'data' => ['html' => '<p>Hallo<script>alert(1)</script></p>']],
            ],
        ]);

        $this->assertResponseOk();
        $this->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertResponseContains('<title>Preview: Mein &lt;Beitrag&gt;</title>');
        $this->assertResponseContains('<h1 class="crier-post-title">Mein &lt;Beitrag&gt;</h1>');
        $this->assertResponseContains('<h2 id="einleitung">Einleitung</h2>');
        $this->assertResponseContains('<p>Hallo</p>');
        $this->assertResponseNotContains('<script>alert');
        $this->assertResponseContains('Preview – not saved.');
        $this->assertResponseNotContains('crier-preview-errors');
    }

    /**
     * Blocks with errors still show, with a note.
     *
     * @return void
     */
    public function testErrorsNote(): void
    {
        $this->post('/admin/blog/preview', ['blocks' => [
            ['type' => 'text', 'data' => ['html' => '']],
            ['type' => 'image', 'data' => ['url' => '']],
            ['type' => 'divider'],
        ]]);

        $this->assertResponseOk();
        $this->assertResponseContains('2 blocks have errors; they may look incomplete.');
        $this->assertResponseContains('<hr class="crier-divider">');
        $this->assertResponseContains('<title>Preview</title>');
    }

    /**
     * The button names the field; nested fields work, odd names do not.
     *
     * @return void
     */
    public function testField(): void
    {
        $this->post('/admin/blog/preview', [
            '_crier_preview' => 'page.content',
            'page' => ['content' => [['type' => 'divider']]],
        ]);
        $this->assertResponseContains('<hr class="crier-divider">');

        $this->post('/admin/blog/preview', [
            '_crier_preview' => '../etc',
            'blocks' => [['type' => 'heading', 'data' => ['text' => 'Fallback']]],
        ]);
        $this->assertResponseContains('Fallback</h2>');
    }

    /**
     * @return void
     */
    public function testPostOnly(): void
    {
        $this->get('/admin/blog/preview');
        $this->assertResponseCode(405);
    }

    /**
     * The path follows `Crier.manage.path`.
     *
     * @return void
     */
    public function testOwnPath(): void
    {
        Configure::write('Crier.manage.path', '/backend/news');
        $this->post('/backend/news/preview', ['blocks' => [['type' => 'divider']]]);
        $this->assertResponseOk();

        $this->post('/admin/blog/preview', ['blocks' => [['type' => 'divider']]]);
        $this->assertResponseCode(404);
    }

    /**
     * @return void
     */
    public function testPreviewLayout(): void
    {
        Configure::write('Crier.preview.layout', 'preview');
        $this->post('/admin/blog/preview', ['blocks' => [['type' => 'divider']]]);

        $this->assertResponseOk();
        $this->assertResponseContains('<body class="preview-layout">');
    }
}
