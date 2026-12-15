<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Integration;

use Cake\Core\Configure;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Crier\Test\TestCase\IntegrationsTrait;

/**
 * Crier with Cronyx: the admin pages take its admin layout.
 */
class CronyxTest extends TestCase
{
    use IntegrationTestTrait;
    use IntegrationsTrait;

    /**
     * @var list<string>
     */
    protected array $fixtures = [
        'plugin.Crier.Authors',
        'plugin.Crier.Categories',
        'plugin.Crier.Tags',
        'plugin.Crier.Posts',
        'plugin.Crier.Revisions',
        'plugin.Crier.PostsTags',
    ];

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->loadFamily('Cronyx');
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        $this->unloadFamily();
        parent::tearDown();
    }

    /**
     * Admin layout with the title and actions in its toolbar.
     *
     * @return void
     */
    public function testAdminLayout(): void
    {
        $this->get('/admin/blog/posts');
        $this->assertResponseOk();
        $this->assertLayout('admin');
        $this->assertStringContainsStringIgnoringCase('cronyx', (string)$this->_layoutName);
        $this->assertSame('admin', $this->viewVariable('cronyxArea'));
        $this->assertTrue($this->viewVariable('crierUseBlocks'));
        $this->assertResponseNotContains('crier-page-header');
        $this->assertResponseContains('crier-tabs');

        // The preview keeps the blog's look.
        $this->post('/admin/blog/preview', ['blocks' => [['type' => 'divider']]]);
        $this->assertResponseOk();
        $this->assertNull($this->viewVariable('cronyxArea'));
        $this->assertStringNotContainsString('admin', basename((string)$this->_layoutName));
    }

    /**
     * A configured layout wins; switched off, Crier ignores Cronyx.
     *
     * @return void
     */
    public function testOwnLayoutOrSwitchedOff(): void
    {
        Configure::write('Crier.cronyx', false);
        $this->get('/admin/blog/posts');
        $this->assertResponseOk();
        $this->assertNull($this->viewVariable('cronyxArea'));
        $this->assertFalse($this->viewVariable('crierUseBlocks'));
        $this->assertResponseContains('crier-page-header');
    }
}
