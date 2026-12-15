<?php
declare(strict_types=1);

namespace Crier\Controller\Manage;

use Cake\Http\Response;
use Crier\Model\Entity\Post;
use Crier\Model\Entity\Tag;
use Crier\Model\Enum\PostStatus;
use Crier\Model\Table\PostsTable;
use function Cake\I18n\__d;

/**
 * Posts: list with filters, write, edit, delete.
 */
class PostsController extends AppController
{
    protected PostsTable $Posts;

    /**
     * @var array<string, mixed>
     */
    protected array $paginate = [
        'sortableFields' => ['Posts.title', 'Posts.published', 'Posts.modified', 'Categories.name', 'Authors.name'],
        'order' => ['Posts.modified' => 'desc'],
    ];

    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        /** @var \Crier\Model\Table\PostsTable $posts */
        $posts = $this->fetchTable('Crier.Posts');
        $this->Posts = $posts;
    }

    /**
     * Posts, newest change first; filter by state, category, author, tag
     * and title.
     *
     * @return void
     */
    public function index(): void
    {
        $state = $this->request->getQuery('state');
        $states = [Post::STATE_DRAFT, Post::STATE_SCHEDULED, Post::STATE_PUBLISHED];
        $state = is_string($state) && in_array($state, $states, true) ? $state : null;
        $query = $this->Posts->find('inState', state: $state ?? '')->contain(['Categories', 'Authors']);
        $category = $this->intQuery('category');
        if ($category !== null) {
            $query->where(['Posts.category_id' => $category]);
        }
        $author = $this->intQuery('author');
        if ($author !== null) {
            $query->where(['Posts.author_id' => $author]);
        }
        $tag = $this->intQuery('tag');
        if ($tag !== null) {
            $query->matching('Tags', fn($q) => $q->where(['Tags.id' => $tag]));
        }
        $search = $this->searchText();
        if ($search !== '') {
            $query->where(['Posts.title LIKE' => '%' . $search . '%']);
        }

        $this->set('posts', $this->paginate($query));
        $this->set('filters', compact('state', 'category', 'author', 'tag', 'search'));
        $this->set('stateCounts', $this->Posts->stateCounts());
        $this->set('categories', $this->Posts->Categories->options());
        $this->set('authors', $this->Posts->Authors->options($author));
        $tagEntity = $tag !== null ? $this->Posts->Tags->find()->where(['Tags.id' => $tag])->first() : null;
        $this->set('tagName', $tagEntity instanceof Tag ? $tagEntity->name : null);
    }

    /**
     * @return \Cake\Http\Response|null
     */
    public function add(): ?Response
    {
        $post = $this->Posts->newEmptyEntity();
        $post->status = PostStatus::Draft;
        $authors = $this->Posts->Authors->options();
        if (count($authors) === 1) {
            $post->author_id = (int)array_key_first($authors);
        }

        return $this->form($post);
    }

    /**
     * @param string $id Post id
     * @return \Cake\Http\Response|null
     */
    public function edit(string $id): ?Response
    {
        return $this->form($this->Posts->get($id, contain: ['Tags']));
    }

    /**
     * @param string $id Post id
     * @return \Cake\Http\Response|null
     */
    public function delete(string $id): ?Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $post = $this->Posts->get($id);
        $this->Posts->deleteOrFail($post);
        $this->Flash->success(__d('crier', 'The post "{0}" is deleted.', $post->title));

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Save the form, then stay on the post.
     *
     * @param \Crier\Model\Entity\Post $post Post
     * @return \Cake\Http\Response|null
     */
    protected function form(Post $post): ?Response
    {
        if ($this->request->is(['post', 'put', 'patch'])) {
            $post = $this->Posts->patchEntity($post, (array)$this->request->getData(), [
                'associated' => ['Tags'],
            ]);
            if ($this->Posts->save($post)) {
                $this->Flash->success($this->savedMessage($post));

                return $this->redirect(['action' => 'edit', $post->id]);
            }
            $this->Flash->error(__d('crier', 'Please check your entries.'));
        }

        $this->set('post', $post);
        $this->set('categories', $this->Posts->Categories->options());
        $this->set('authors', $this->Posts->Authors->options($post->author_id));
        $this->render('form');

        return null;
    }

    /**
     * @param \Crier\Model\Entity\Post $post Saved post
     * @return string
     */
    protected function savedMessage(Post $post): string
    {
        return match ($post->state()) {
            Post::STATE_PUBLISHED => __d('crier', 'The post is saved and published.'),
            Post::STATE_SCHEDULED => __d(
                'crier',
                'The post is saved and will appear on {0}.',
                $post->published?->i18nFormat() ?? '',
            ),
            default => __d('crier', 'The post is saved as a draft.'),
        };
    }
}
