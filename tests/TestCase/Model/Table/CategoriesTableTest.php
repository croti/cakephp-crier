<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Model\Table;

use Cake\TestSuite\TestCase;
use Crier\Model\Entity\Category;
use Crier\Model\Table\CategoriesTable;

/**
 * Categories: a tree with rules for parents and deleting.
 */
class CategoriesTableTest extends TestCase
{
    /**
     * @var array<string>
     */
    protected array $fixtures = [
        'plugin.Crier.Categories',
        'plugin.Crier.Posts',
        'plugin.Crier.Revisions',
        'plugin.Crier.Authors',
        'plugin.Crier.Tags',
        'plugin.Crier.PostsTags',
    ];

    protected CategoriesTable $Categories;

    /**
     * @var array<string, \Crier\Model\Entity\Category>
     */
    protected array $tree = [];

    /**
     * News > (Releases > Patches), Events.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        /** @var \Crier\Model\Table\CategoriesTable $categories */
        $categories = $this->getTableLocator()->get('Crier.Categories');
        $this->Categories = $categories;
        foreach (['News' => null, 'Releases' => 'News', 'Patches' => 'Releases', 'Events' => null] as $name => $parent) {
            $this->tree[$name] = $this->Categories->saveOrFail($this->Categories->newEntity([
                'name' => $name,
                'parent_id' => $parent === null ? null : $this->tree[$parent]->id,
            ]));
        }
    }

    protected function reload(string $name): Category
    {
        return $this->Categories->get($this->tree[$name]->id);
    }

    public function testOptionsAreIndented(): void
    {
        $this->assertSame(['News', '— Releases', '— — Patches', 'Events'], array_values($this->Categories->options()));
    }

    public function testOptionsLeaveOutOwnBranch(): void
    {
        $this->assertSame(['News', 'Events'], array_values($this->Categories->options($this->tree['Releases']->id)));
    }

    public function testParentCannotBeOwnBranch(): void
    {
        foreach (['Releases', 'Patches'] as $inside) {
            $news = $this->Categories->patchEntity($this->reload('News'), ['parent_id' => $this->tree[$inside]->id]);

            $this->assertFalse($this->Categories->save($news), $inside);
            $this->assertSame(['parentOutsideBranch' => 'A category cannot lie inside itself.'], $news->getError('parent_id'));
        }
    }

    public function testMoveToOtherParent(): void
    {
        $releases = $this->Categories->patchEntity($this->reload('Releases'), ['parent_id' => $this->tree['Events']->id]);
        $this->Categories->saveOrFail($releases);

        $this->assertSame(['News', 'Events', '— Releases', '— — Patches'], array_values($this->Categories->options()));
    }

    public function testDeleteWithSubcategoriesIsRefused(): void
    {
        $this->assertFalse($this->Categories->delete($this->reload('Releases')));
        $this->assertTrue($this->Categories->delete($this->reload('Patches')));
        $this->assertTrue($this->Categories->delete($this->reload('Releases')));
    }

    public function testSlugsAreUnique(): void
    {
        $second = $this->Categories->saveOrFail($this->Categories->newEntity(['name' => 'News']));

        $this->assertSame('news-2', $second->slug);
    }
}
