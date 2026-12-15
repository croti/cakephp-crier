<?php
declare(strict_types=1);

namespace Crier\Controller\Manage;

use Cake\Http\Response;
use Crier\Model\Entity\Category;
use Crier\Model\Table\CategoriesTable;
use Croute\Attribute\Nav;
use function Cake\I18n\__d;

/**
 * Categories: tree, create, edit, move, delete.
 */
#[Nav(label: 'Categories', icon: 'folder', group: 'Blog', menu: 'admin', order: 20, domain: 'crier')]
class CategoriesController extends AppController
{
    protected CategoriesTable $Categories;

    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        /** @var \Crier\Model\Table\CategoriesTable $categories */
        $categories = $this->fetchTable('Crier.Categories');
        $this->Categories = $categories;
    }

    /**
     * All categories in tree order, with their depth and number of posts.
     *
     * @return void
     */
    public function index(): void
    {
        $categories = $this->Categories->find()->orderBy(['Categories.lft' => 'ASC'])->all()->toList();
        $depths = [];
        $open = [];
        foreach ($categories as $category) {
            while ($open !== [] && end($open) < $category->rght) {
                array_pop($open);
            }
            $depths[$category->id] = count($open);
            $open[] = $category->rght;
        }
        /** @var \Crier\Model\Table\PostsTable $posts */
        $posts = $this->fetchTable('Crier.Posts');

        $this->set('categories', $categories);
        $this->set('depths', $depths);
        $this->set('postCounts', $posts->countsBy('category_id'));
    }

    /**
     * @return \Cake\Http\Response|null
     */
    public function add(): ?Response
    {
        $category = $this->Categories->newEmptyEntity();
        $category->active = true;
        $parent = $this->intQuery('parent');
        if ($parent !== null) {
            $category->parent_id = $parent;
        }

        return $this->form($category);
    }

    /**
     * @param string $id Category id
     * @return \Cake\Http\Response|null
     */
    public function edit(string $id): ?Response
    {
        return $this->form($this->Categories->get($id));
    }

    /**
     * @param string $id Category id
     * @return \Cake\Http\Response|null
     */
    public function delete(string $id): ?Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $category = $this->Categories->get($id);
        if ($this->Categories->delete($category)) {
            $this->Flash->success(__d('crier', 'The category "{0}" is deleted.', $category->name));
        } else {
            $this->Flash->error(__d('crier', 'Move or delete its subcategories first.'));
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * One place up among its siblings.
     *
     * @param string $id Category id
     * @return \Cake\Http\Response|null
     */
    public function moveUp(string $id): ?Response
    {
        $this->request->allowMethod(['post']);
        $this->Categories->tree()->moveUp($this->Categories->get($id));

        return $this->redirect(['action' => 'index']);
    }

    /**
     * One place down among its siblings.
     *
     * @param string $id Category id
     * @return \Cake\Http\Response|null
     */
    public function moveDown(string $id): ?Response
    {
        $this->request->allowMethod(['post']);
        $this->Categories->tree()->moveDown($this->Categories->get($id));

        return $this->redirect(['action' => 'index']);
    }

    /**
     * @param \Crier\Model\Entity\Category $category Category
     * @return \Cake\Http\Response|null
     */
    protected function form(Category $category): ?Response
    {
        if ($this->request->is(['post', 'put', 'patch'])) {
            $category = $this->Categories->patchEntity($category, (array)$this->request->getData());
            if ($this->Categories->save($category)) {
                $this->Flash->success(__d('crier', 'The category "{0}" is saved.', $category->name));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__d('crier', 'Please check your entries.'));
        }

        $this->set('category', $category);
        $this->set('parents', $this->Categories->options($category->isNew() ? null : $category->id));
        $this->render('form');

        return null;
    }
}
