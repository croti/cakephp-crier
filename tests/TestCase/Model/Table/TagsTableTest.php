<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Model\Table;

use Cake\TestSuite\TestCase;
use Crier\Model\Table\TagsTable;

/**
 * Tags: one tag per slug.
 */
class TagsTableTest extends TestCase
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

    protected TagsTable $Tags;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        /** @var \Crier\Model\Table\TagsTable $tags */
        $tags = $this->getTableLocator()->get('Crier.Tags');
        $this->Tags = $tags;
    }

    public function testSameNameIsAnError(): void
    {
        $this->Tags->saveOrFail($this->Tags->newEntity(['name' => 'CakePHP']));
        $tag = $this->Tags->newEntity(['name' => 'cakephp']);

        $this->assertFalse($this->Tags->save($tag));
        $this->assertSame(['uniqueSlug' => 'This tag exists already.'], $tag->getError('slug'));
    }

    public function testFromNames(): void
    {
        $php = $this->Tags->saveOrFail($this->Tags->newEntity(['name' => 'PHP']));

        $this->assertSame(
            [['id' => $php->id], ['name' => 'Blog']],
            $this->Tags->fromNames(' php , Blog,BLOG, ,'),
        );
        $this->assertSame([], $this->Tags->fromNames(' , '));
    }

    /**
     * Three published posts and a draft in a small category tree.
     *
     * @return array<string, int> Category ids by name
     */
    protected function posts(): array
    {
        $categories = $this->getTableLocator()->get('Crier.Categories');
        $news = $categories->saveOrFail($categories->newEntity(['name' => 'News']));
        $releases = $categories->saveOrFail($categories->newEntity(['name' => 'Releases', 'parent_id' => $news->id]));
        $other = $categories->saveOrFail($categories->newEntity(['name' => 'Other']));
        $posts = $this->getTableLocator()->get('Crier.Posts');
        foreach (
            [
                ['A', 'published', $releases->id, 'PHP, CakePHP'],
                ['B', 'published', $news->id, 'PHP'],
                ['C', 'published', $other->id, 'PHP, Events'],
                ['D', 'draft', $other->id, 'Draft only, Events'],
            ] as [$title, $status, $category, $tags]
        ) {
            $posts->saveOrFail($posts->newEntity([
                'title' => $title,
                'status' => $status,
                'published' => '2026-01-01 10:00:00',
                'category_id' => $category,
                'tag_string' => $tags,
            ]));
        }

        return ['News' => (int)$news->id, 'Releases' => (int)$releases->id, 'Other' => (int)$other->id];
    }

    public function testPopularWithMinimumAndCategories(): void
    {
        $ids = $this->posts();
        $counts = fn(array $popular): array => array_combine(
            array_map(fn(array $entry): string => $entry['tag']->name, $popular),
            array_column($popular, 'count'),
        );

        $this->assertSame(['PHP' => 3, 'CakePHP' => 1, 'Events' => 1], $counts($this->Tags->popular()));
        $this->assertSame(['PHP' => 3], $counts($this->Tags->popular(30, null, 2)));
        $this->assertSame(['PHP' => 2], $counts($this->Tags->popular(1, null, 1, [$ids['News'], $ids['Releases']])));
        $this->assertSame(
            ['PHP' => 2, 'CakePHP' => 1],
            $counts($this->Tags->popular(30, null, 1, [$ids['News'], $ids['Releases']])),
        );
        $this->assertSame([], $this->Tags->popular(30, null, 1, []));
    }

    /**
     * Suggestions: every tag, drafts included, the most used first.
     */
    public function testNames(): void
    {
        $this->posts();
        $this->Tags->saveOrFail($this->Tags->newEntity(['name' => 'Unused']));

        $this->assertSame(['PHP', 'Events', 'CakePHP', 'Draft only', 'Unused'], $this->Tags->names());
        $this->assertSame(['PHP', 'Events'], $this->Tags->names(2));
        $this->assertSame([], $this->Tags->names(0));
    }
}
