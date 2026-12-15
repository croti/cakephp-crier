<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Controller\Manage;

/**
 * Categories in the admin (Crier\Controller\Manage\CategoriesController).
 */
class CategoriesControllerTest extends ManageTestCase
{
    /**
     * @var array<string, int>
     */
    protected array $ids = [];

    /**
     * News > Releases, Events.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['News' => null, 'Releases' => 'News', 'Events' => null] as $name => $parent) {
            $this->ids[$name] = (int)$this->Posts->Categories->saveOrFail($this->Posts->Categories->newEntity([
                'name' => $name,
                'parent_id' => $parent === null ? null : $this->ids[$parent],
            ]))->id;
        }
    }

    /**
     * @return list<string>
     */
    protected function order(): array
    {
        return array_values($this->Posts->Categories->options());
    }

    public function testTree(): void
    {
        $this->makePost(['title' => 'A', 'category_id' => $this->ids['News']]);

        $this->get('/admin/blog/categories');

        $this->assertResponseOk();
        $this->assertResponseContains('<title>Categories</title>');
        $this->assertResponseContains('style="padding-left: 1.5rem"');
        $this->assertResponseContains('href="/admin/blog?category=' . $this->ids['News'] . '">1</a>');
        $this->assertResponseContains('href="/admin/blog/categories/add?parent=' . $this->ids['News'] . '"');
        // News can only go down, Events only up, Releases (alone) neither.
        $this->assertResponseContains('/admin/blog/categories/move-down/' . $this->ids['News']);
        $this->assertResponseNotContains('/admin/blog/categories/move-up/' . $this->ids['News']);
        $this->assertResponseContains('/admin/blog/categories/move-up/' . $this->ids['Events']);
        $this->assertResponseNotContains('/move-up/' . $this->ids['Releases'] . '"');
        $this->assertResponseNotContains('/move-down/' . $this->ids['Releases'] . '"');
    }

    public function testEmpty(): void
    {
        $this->Posts->Categories->deleteAll(['id >' => 0]);

        $this->get('/admin/blog/categories');

        $this->assertResponseContains('There are no categories yet.');
    }

    public function testMove(): void
    {
        $this->post('/admin/blog/categories/move-up/' . $this->ids['Events']);

        $this->assertRedirect('/admin/blog/categories');
        $this->assertSame(['Events', 'News', '— Releases'], $this->order());

        $this->post('/admin/blog/categories/move-down/' . $this->ids['Events']);
        $this->assertSame(['News', '— Releases', 'Events'], $this->order());
    }

    public function testAddSubcategory(): void
    {
        $this->get('/admin/blog/categories/add?parent=' . $this->ids['Events']);
        $this->assertResponseContains('<option value="' . $this->ids['Events'] . '" selected="selected">Events</option>');

        $this->post('/admin/blog/categories/add', [
            'name' => 'Messen',
            'slug' => '',
            'parent_id' => (string)$this->ids['Events'],
            'description' => '',
            'active' => '1',
        ]);

        $this->assertRedirect('/admin/blog/categories');
        $this->assertFlashMessage('The category "Messen" is saved.');
        $this->assertSame(['News', '— Releases', 'Events', '— Messen'], $this->order());
    }

    public function testEditLeavesOutOwnBranch(): void
    {
        $this->get('/admin/blog/categories/edit/' . $this->ids['News']);

        $this->assertResponseOk();
        $this->assertResponseContains('>Events</option>');
        $this->assertResponseNotContains('>— Releases</option>');
        $this->assertResponseNotContains('>News</option>');
    }

    public function testEditErrors(): void
    {
        $this->put('/admin/blog/categories/edit/' . $this->ids['News'], [
            'name' => 'News',
            'parent_id' => (string)$this->ids['Releases'],
        ]);

        $this->assertResponseOk();
        $this->assertResponseContains('A category cannot lie inside itself.');
    }

    public function testDelete(): void
    {
        $this->post('/admin/blog/categories/delete/' . $this->ids['News']);
        $this->assertRedirect('/admin/blog/categories');
        $this->assertFlashMessage('Move or delete its subcategories first.');

        $this->post('/admin/blog/categories/delete/' . $this->ids['Releases']);
        $this->assertFlashMessage('The category "Releases" is deleted.');
        $this->assertSame(['News', 'Events'], $this->order());
    }
}
