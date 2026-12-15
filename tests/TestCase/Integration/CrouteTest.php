<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Integration;

use Cake\Core\Configure;
use Cake\Core\PluginApplicationInterface;
use Cake\Routing\Router;
use Cake\TestSuite\TestCase;
use Crier\CrierPlugin;
use Crier\Integration\CrouteSetup;
use Crier\Test\TestCase\IntegrationsTrait;
use Croute\Discovery\AutoMenu;
use Croute\Source\SourceRegistry;

/**
 * Crier with Croute: data sources and the automatic admin menu.
 */
class CrouteTest extends TestCase
{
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
        $this->loadFamily('Croute');
        (new CrierPlugin())->bootstrap($this->createStub(PluginApplicationInterface::class));
        Router::reload();
        $builder = Router::createRouteBuilder('/');
        (new CrierPlugin())->routes($builder);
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
     * The sources are added unless the app has its own; false removes one.
     *
     * @return void
     */
    public function testSourcesConfigured(): void
    {
        $this->assertSame(['crier_categories', 'crier_posts', 'crier_tags'], array_keys((array)Configure::read('Croute.sources')));
        $this->assertSame('Blog', Configure::read('Croute.groups.Blog.label'));

        Configure::write('Croute.sources', ['crier_posts' => ['label' => 'Mine'], 'crier_tags' => false]);
        CrouteSetup::apply();
        $this->assertSame(['label' => 'Mine'], Configure::read('Croute.sources.crier_posts'));
        $this->assertArrayNotHasKey('crier_tags', (array)Configure::read('Croute.sources'));
        $this->assertArrayHasKey('crier_categories', (array)Configure::read('Croute.sources'));

        Configure::write('Crier.croute', false);
        Configure::delete('Croute.sources');
        (new CrierPlugin())->bootstrap($this->createStub(PluginApplicationInterface::class));
        $this->assertNull(Configure::read('Croute.sources.crier_posts'));
    }

    /**
     * Published posts, newest first, linked by their named route;
     * categories as a tree.
     *
     * @return void
     */
    public function testNodes(): void
    {
        $posts = $this->getTableLocator()->get('Crier.Posts');
        $categories = $this->getTableLocator()->get('Crier.Categories');
        $news = $categories->saveOrFail($categories->newEntity(['name' => 'News']));
        $categories->saveOrFail($categories->newEntity(['name' => 'Local', 'parent_id' => $news->id]));
        $categories->saveOrFail($categories->newEntity(['name' => 'Hidden', 'active' => false]));
        $posts->saveOrFail($posts->newEntity(['title' => 'Old', 'status' => 'published', 'published' => '2026-01-01 10:00:00']));
        $posts->saveOrFail($posts->newEntity(['title' => 'New', 'status' => 'published', 'published' => '2026-06-01 10:00:00']));
        $posts->saveOrFail($posts->newEntity(['title' => 'Draft', 'status' => 'draft']));

        $registry = new SourceRegistry();
        $nodes = $registry->get('crier_posts')->nodes();
        $this->assertSame(['New', 'Old'], array_column($nodes, 'title'));
        $this->assertSame(['_name' => 'crier.post', 'slug' => 'new'], $nodes[0]['url']);
        $this->assertSame('/blog/new', Router::url($nodes[0]['url']));

        $tree = $registry->get('crier_categories')->nodes();
        $this->assertSame(['News'], array_column($tree, 'title'));
        $this->assertSame(['Local'], array_column($tree[0]['children'], 'title'));
        $this->assertSame('/blog/category/local', Router::url($tree[0]['children'][0]['url']));

        $this->assertSame('Blog posts', $registry->labels()['crier_posts']);
    }

    /**
     * The admin pages form the `Blog` group of the automatic admin menu.
     *
     * @return void
     */
    public function testAdminMenu(): void
    {
        $menu = (new AutoMenu())->build('admin');
        $blog = null;
        foreach ($menu as $node) {
            if (($node['title'] ?? null) === 'Blog') {
                $blog = $node;
            }
        }
        $this->assertNotNull($blog);
        $this->assertSame('journal-text', $blog['icon']);
        $this->assertSame(
            ['Posts', 'New post', 'Comments', 'Categories', 'Tags', 'Authors', 'Media'],
            array_column($blog['children'], 'title'),
        );
    }
}
