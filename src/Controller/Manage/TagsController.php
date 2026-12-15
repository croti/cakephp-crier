<?php
declare(strict_types=1);

namespace Crier\Controller\Manage;

use Cake\Http\Response;
use Crier\Model\Entity\Tag;
use Crier\Model\Table\TagsTable;
use Croute\Attribute\Nav;
use function Cake\I18n\__d;

/**
 * Tags: list with the number of posts, create, rename, delete. Tags are
 * also created by typing them into a post.
 */
#[Nav(label: 'Tags', icon: 'tags', group: 'Blog', menu: 'admin', order: 30, domain: 'crier')]
class TagsController extends AppController
{
    protected TagsTable $Tags;

    /**
     * @var array<string, mixed>
     */
    protected array $paginate = [
        'sortableFields' => ['Tags.name', 'post_count'],
        'order' => ['Tags.name' => 'asc'],
    ];

    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        /** @var \Crier\Model\Table\TagsTable $tags */
        $tags = $this->fetchTable('Crier.Tags');
        $this->Tags = $tags;
    }

    /**
     * @return void
     */
    public function index(): void
    {
        $query = $this->Tags->find();
        $query
            ->select($this->Tags)
            ->select(['post_count' => $query->func()->count('PostsTags.post_id')])
            ->leftJoin(['PostsTags' => 'crier_posts_tags'], ['PostsTags.tag_id = Tags.id'])
            ->groupBy(['Tags.id', 'Tags.name', 'Tags.slug', 'Tags.created', 'Tags.modified']);
        $search = $this->searchText();
        if ($search !== '') {
            $query->where(['Tags.name LIKE' => '%' . $search . '%']);
        }

        $this->set('tags', $this->paginate($query));
        $this->set('search', $search);
    }

    /**
     * @return \Cake\Http\Response|null
     */
    public function add(): ?Response
    {
        return $this->form($this->Tags->newEmptyEntity());
    }

    /**
     * @param string $id Tag id
     * @return \Cake\Http\Response|null
     */
    public function edit(string $id): ?Response
    {
        return $this->form($this->Tags->get($id));
    }

    /**
     * The tag goes; its posts stay.
     *
     * @param string $id Tag id
     * @return \Cake\Http\Response|null
     */
    public function delete(string $id): ?Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $tag = $this->Tags->get($id);
        $this->Tags->deleteOrFail($tag);
        $this->Flash->success(__d('crier', 'The tag "{0}" is deleted.', $tag->name));

        return $this->redirect(['action' => 'index']);
    }

    /**
     * @param \Crier\Model\Entity\Tag $tag Tag
     * @return \Cake\Http\Response|null
     */
    protected function form(Tag $tag): ?Response
    {
        if ($this->request->is(['post', 'put', 'patch'])) {
            $tag = $this->Tags->patchEntity($tag, (array)$this->request->getData());
            if ($this->Tags->save($tag)) {
                $this->Flash->success(__d('crier', 'The tag "{0}" is saved.', $tag->name));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__d('crier', 'Please check your entries.'));
        }

        $this->set('tag', $tag);
        $this->render('form');

        return null;
    }
}
