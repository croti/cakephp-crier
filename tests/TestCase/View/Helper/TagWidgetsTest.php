<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\View\Helper;

use Cake\Core\Configure;
use Cake\Http\ServerRequest;
use Cake\Routing\Router;
use Cake\TestSuite\TestCase;
use Cake\View\View;
use Crier\CrierPlugin;
use Crier\Model\Entity\Tag;
use Crier\View\Helper\CrierHelper;

/**
 * The tag cloud and the tag input of the Crier helper.
 */
class TagWidgetsTest extends TestCase
{
    /**
     * @var array<string>
     */
    protected array $fixtures = [
        'plugin.Crier.Tags',
        'plugin.Crier.PostsTags',
        'plugin.Crier.Posts',
        'plugin.Crier.Revisions',
        'plugin.Crier.Categories',
        'plugin.Crier.Authors',
    ];

    protected View $View;

    protected CrierHelper $Crier;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        Router::reload();
        (new CrierPlugin())->routes(Router::createRouteBuilder('/'));
        $this->View = new View(new ServerRequest(['url' => '/']));
        $this->View->loadHelper('Crier', ['className' => CrierHelper::class]);
        /** @var \Crier\View\Helper\CrierHelper $crier */
        $crier = $this->View->helpers()->get('Crier');
        $this->Crier = $crier;
    }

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
     * @param array<string, int> $counts Tag name => posts
     * @return list<array{tag: \Crier\Model\Entity\Tag, count: int}>
     */
    protected function tags(array $counts): array
    {
        $tags = [];
        foreach ($counts as $name => $count) {
            $tags[] = ['tag' => new Tag(['name' => $name, 'slug' => strtolower($name)]), 'count' => $count];
        }

        return $tags;
    }

    /**
     * Sizes from the fewest to the most posts (log scale), by name, with
     * the number for screen readers and in the title.
     */
    public function testCloud(): void
    {
        $html = $this->Crier->tagCloud(['tags' => $this->tags(['PHP' => 40, 'Events' => 1, 'CakePHP' => 6])]);

        $this->assertStringContainsString('<nav class="crier-tag-cloud crier-tag-cloud-cloud" aria-label="Tags">', $html);
        $this->assertStringContainsString('<h2 class="crier-tag-cloud-title">Tags</h2>', $html);
        $this->assertMatchesRegularExpression(
            '#crier-tag-step-3">\s*<a href="/blog/tag/cakephp" rel="tag" title="6 posts">\#CakePHP</a>.*'
            . 'crier-tag-step-1">\s*<a href="/blog/tag/events" rel="tag" title="1 post">\#Events</a>.*'
            . 'crier-tag-step-5">\s*<a href="/blog/tag/php" rel="tag" title="40 posts">\#PHP</a>#s',
            $html,
        );
        $this->assertStringContainsString('<span class="crier-visually-hidden">(40 posts)</span>', $html);
        $this->assertSame(['Crier.crier'], $this->cssBlock());
    }

    public function testListOrderAndOptions(): void
    {
        $html = $this->Crier->tagCloud([
            'tags' => $this->tags(['PHP' => 4, 'Events' => 1]),
            'style' => 'list',
            'order' => 'count',
            'title' => false,
            'class' => 'mb-4',
        ]);

        $this->assertStringContainsString('class="crier-tag-cloud crier-tag-cloud-list mb-4"', $html);
        $this->assertStringNotContainsString('<h2', $html);
        $this->assertMatchesRegularExpression('#\#PHP</a>\s*<span class="crier-count">4</span>.*\#Events#s', $html);

        // The same count everywhere: the middle size.
        $html = $this->Crier->tagCloud(['tags' => $this->tags(['A' => 2, 'B' => 2])]);
        $this->assertSame(2, substr_count($html, 'crier-tag-step-3'));

        $this->assertSame('', $this->Crier->tagCloud(['tags' => []]));
    }

    /**
     * Without `tags` the cloud asks the table: visible posts only, a
     * category with the ones below it.
     */
    public function testCloudFromTheDatabase(): void
    {
        $categories = $this->getTableLocator()->get('Crier.Categories');
        $news = $categories->saveOrFail($categories->newEntity(['name' => 'News']));
        $releases = $categories->saveOrFail($categories->newEntity(['name' => 'Releases', 'parent_id' => $news->id]));
        $posts = $this->getTableLocator()->get('Crier.Posts');
        foreach ([['A', 'published', $releases->id, 'PHP'], ['B', 'published', null, 'Events'], ['C', 'draft', null, 'Secret']] as $row) {
            $posts->saveOrFail($posts->newEntity([
                'title' => $row[0], 'status' => $row[1], 'published' => '2026-01-01 10:00:00',
                'category_id' => $row[2], 'tag_string' => $row[3],
            ]));
        }

        $html = $this->Crier->tagCloud();
        $this->assertStringContainsString('#PHP', $html);
        $this->assertStringContainsString('#Events', $html);
        $this->assertStringNotContainsString('#Secret', $html);

        $html = $this->Crier->tagCloud(['category' => $news->id]);
        $this->assertStringContainsString('#PHP', $html, 'posts of subcategories count');
        $this->assertStringNotContainsString('#Events', $html);

        $this->assertSame('', $this->Crier->tagCloud(['category' => 999]));
        $this->assertSame('', $this->Crier->tagCloud(['min' => 2]));
    }

    /**
     * The tag input: suggestions and texts for the script, its assets once.
     */
    public function testTagInputOptions(): void
    {
        $tags = $this->getTableLocator()->get('Crier.Tags');
        $tags->saveOrFail($tags->newEntity(['name' => 'Wien']));
        $tags->saveOrFail($tags->newEntity(['name' => 'Köln']));

        $options = $this->Crier->tagInputOptions(['label' => 'Schlagwörter']);
        $this->Crier->tagInputOptions();

        $this->assertSame('Schlagwörter', $options['label']);
        $this->assertSame('text', $options['type']);
        $this->assertSame('off', $options['autocomplete']);
        $data = json_decode($options['data-crier-tags'], true);
        $this->assertSame(['Köln', 'Wien'], $data['tags']);
        $this->assertSame('Remove the tag {0}', $data['texts']['remove']);
        $this->assertSame(['Crier.crier-tags'], $this->cssBlock());
        $this->assertSame(1, substr_count($this->View->fetch('script'), 'crier-tags.js'));

        Configure::write('Crier.tags.suggest', 0);
        $data = json_decode($this->Crier->tagInputOptions()['data-crier-tags'], true);
        $this->assertSame([], $data['tags']);
    }

    public function testTagInput(): void
    {
        $this->View->loadHelper('Form');
        $html = $this->Crier->tagInput('tag_string', ['value' => 'PHP, Events']);

        $this->assertStringContainsString('name="tag_string"', $html);
        $this->assertStringContainsString('value="PHP, Events"', $html);
        $this->assertStringContainsString('data-crier-tags="{', $html);
        $this->assertStringContainsString('Separated by commas. New tags are created.', $html);
    }

    /**
     * Stylesheets in the `css` block, by plugin asset name.
     *
     * @return list<string>
     */
    protected function cssBlock(): array
    {
        preg_match_all('#href="/crier/css/([\w-]+)\.css#', $this->View->fetch('css'), $matches);

        return array_map(fn(string $name): string => 'Crier.' . $name, $matches[1]);
    }
}
