<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Controller\Manage;

use Cake\Core\Configure;
use Crier\Controller\Manage\PostsController;
use Crier\CrierPlugin;
use Crier\Integration\CrowdRoles;

/**
 * `Crier.manage.prefix`: the admin pages under another routing prefix.
 * The controllers and templates stay in Manage.
 */
class PrefixTest extends ManageTestCase
{
    /**
     * @return void
     */
    public function testDefaults(): void
    {
        $this->assertSame('Manage', CrierPlugin::prefix());
        $this->assertSame('/admin/blog', CrierPlugin::path());
        $this->assertSame(
            ['prefix' => 'Manage', 'plugin' => 'Crier', 'controller' => 'Posts'],
            CrierPlugin::url(['controller' => 'Posts']),
        );

        Configure::write('Crier.manage.prefix', '');
        $this->assertSame('Manage', CrierPlugin::prefix());
    }

    /**
     * Segments are camelized; without a path it follows the prefix; false:
     * no routes.
     *
     * @return void
     */
    public function testPrefixAndPath(): void
    {
        Configure::write('Crier.manage.prefix', 'admin');
        $this->assertSame('Admin', CrierPlugin::prefix());
        $this->assertSame('/admin/blog', CrierPlugin::path());

        Configure::write('Crier.manage.prefix', '/admin/site_tools/');
        Configure::write('Crier.manage.path', null);
        $this->assertSame('Admin/SiteTools', CrierPlugin::prefix());
        $this->assertSame('/admin/site-tools/blog', CrierPlugin::path());

        Configure::write('Crier.manage.path', 'backend/news/');
        $this->assertSame('/backend/news', CrierPlugin::path());

        Configure::write('Crier.manage.path', false);
        $this->assertNull(CrierPlugin::path());
    }

    /**
     * Under the prefix Admin: the request carries it, the controller is the
     * one in Manage, the templates are found and the links keep the prefix.
     *
     * @return void
     */
    public function testAdminPrefix(): void
    {
        Configure::write('Crier.manage.prefix', 'Admin');
        $this->makePost(['title' => 'Unter Admin']);

        $this->get('/admin/blog/posts');

        $this->assertResponseOk();
        $this->assertSame('Admin', $this->_controller?->getRequest()->getParam('prefix'));
        $this->assertInstanceOf(PostsController::class, $this->_controller);
        $this->assertResponseContains('Unter Admin');
        $this->assertResponseContains('href="/admin/blog/categories"');
        $this->assertResponseContains('href="/admin/blog/posts/add"');
    }

    /**
     * The editor's preview and media addresses use the prefix too.
     *
     * @return void
     */
    public function testEditorUrls(): void
    {
        Configure::write('Crier.manage.prefix', 'Admin/Blog');
        Configure::write('Crier.manage.path', '/backend/news');

        $this->get('/backend/news/posts/add');

        $this->assertResponseOk();
        $this->assertSame('Admin/Blog', $this->_controller?->getRequest()->getParam('prefix'));
        $this->assertResponseContains('/backend/news/preview');
        $this->assertResponseContains('/backend/news/media/browse');

        $this->post('/backend/news/preview', ['blocks' => [['type' => 'divider']]]);
        $this->assertResponseOk();
    }

    /**
     * The Crowd permissions of the roles carry the prefix.
     *
     * @return void
     */
    public function testRolePermissions(): void
    {
        $this->assertArrayHasKey('Crier.Manage/Posts', CrowdRoles::permissions()['author']);

        Configure::write('Crier.manage.prefix', 'Admin');
        $permissions = CrowdRoles::permissions();
        $this->assertArrayHasKey('Crier.Admin/Posts', $permissions['author']);
        $this->assertArrayNotHasKey('Crier.Manage/Posts', $permissions['author']);
    }
}
