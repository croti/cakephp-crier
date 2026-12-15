<?php
declare(strict_types=1);

namespace Crier\Controller\Manage;

use Cake\Http\Response;
use Crier\Integration\Plugins;
use Crier\Integration\UserAccounts;
use Crier\Model\Entity\Author;
use Crier\Model\Entity\Post;
use Crier\Model\Entity\Tag;
use Crier\Model\Enum\PostStatus;
use Crier\Model\Table\PostsTable;
use Croute\Attribute\Nav;
use Crowd\Attribute\OwnRecords;
use Crowd\Controller\Component\OwnerComponent;
use function Cake\I18n\__d;

/**
 * Posts: list with filters, write, edit, delete.
 *
 * A post belongs to the account that wrote it (`user_id`). With Crowd,
 * roles allowed `Posts::edit` work on their own posts and write as their
 * own author; `Posts::edit@all` opens all posts and authors.
 */
#[OwnRecords(field: 'user_id', actions: ['index', 'edit', 'delete'])]
#[Nav(label: 'Posts', icon: 'file-earmark-text', group: 'Blog', menu: 'admin', order: 10, domain: 'crier')]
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
        if (Plugins::crowdRights() && class_exists(OwnerComponent::class)) {
            $this->loadComponent('Crowd.Owner');
        }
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
        $this->owner()?->scope($query, 'index');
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
        $this->set('stateCounts', $this->Posts->stateCounts($this->allPosts() ? [] : [
            $this->userId() !== null ? ['Posts.user_id' => $this->userId()] : ['1 = 0'],
        ]));
        $this->set('categories', $this->Posts->Categories->options());
        $this->set('authors', $this->authorOptions($author));
        $tagEntity = $tag !== null ? $this->Posts->Tags->find()->where(['Tags.id' => $tag])->first() : null;
        $this->set('tagName', $tagEntity instanceof Tag ? $tagEntity->name : null);
    }

    /**
     * @return \Cake\Http\Response|null
     */
    #[Nav(label: 'New post', icon: 'plus-lg', group: 'Blog', menu: 'admin', order: 11, domain: 'crier')]
    public function add(): ?Response
    {
        $post = $this->Posts->newEmptyEntity();
        $post->status = PostStatus::Draft;
        $post->comments_open = true;
        $userId = $this->userId();
        if ($userId !== null) {
            $post->user_id = $userId;
        }
        $own = $this->ownAuthor();
        $authors = $this->authorOptions();
        if ($own !== null) {
            $post->author_id = $own->id;
        } elseif (count($authors) === 1) {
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
        $post = $this->Posts->get($id, contain: ['Tags']);
        $this->owner()?->check($post);

        return $this->form($post);
    }

    /**
     * @param string $id Post id
     * @return \Cake\Http\Response|null
     */
    public function delete(string $id): ?Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $post = $this->Posts->get($id);
        $this->owner()?->check($post);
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
            $this->assignAuthor($post);
            if ($this->Posts->save($post)) {
                $this->Flash->success($this->savedMessage($post));

                return $this->redirect(['action' => 'edit', $post->id]);
            }
            $this->Flash->error(__d('crier', 'Please check your entries.'));
        }

        $this->set('post', $post);
        $this->set('categories', $this->Posts->Categories->options());
        $this->set('authors', $this->authorOptions($post->author_id));
        $this->set('authorEmpty', $this->authorEmpty());
        $this->set('commentCount', $post->isNew()
            ? null
            : $this->Posts->Comments->find()->where(['post_id' => $post->id])->count());
        $this->render('form');

        return null;
    }

    /**
     * Who writes the post: someone limited to their own posts always as
     * their own author; anybody signed in as their own author when the
     * field is left empty on a new post. The author is created from the
     * account when there is none yet.
     *
     * @param \Crier\Model\Entity\Post $post Post
     * @return void
     */
    protected function assignAuthor(Post $post): void
    {
        $userId = $this->userId();
        if ($userId === null) {
            if (!$this->allPosts()) {
                $post->author_id = null;
            }

            return;
        }
        if ($this->allPosts() && ($post->author_id !== null || !$post->isNew())) {
            return;
        }
        $own = $this->ownAuthor();
        if ($own === null) {
            $name = UserAccounts::name($this->request);
            $own = $name !== null ? $this->Posts->Authors->findOrCreateForUser($userId, $name) : null;
        }
        $post->author_id = $own?->id;
    }

    /**
     * Authors to choose from: all active ones, or only the own author for
     * someone limited to their own posts.
     *
     * @param int|null $current Author of the post
     * @return array<int, string>
     */
    protected function authorOptions(?int $current = null): array
    {
        if ($this->allPosts()) {
            return $this->Posts->Authors->options($current);
        }
        $own = $this->ownAuthor();

        return $own !== null ? [$own->id => $own->name] : [];
    }

    /**
     * Empty option of the author field: "(none)", or the own name for a new
     * author made on saving; false when the own author is the only choice.
     *
     * @return string|false
     */
    protected function authorEmpty(): string|false
    {
        if ($this->allPosts()) {
            return __d('crier', '(none)');
        }
        if ($this->ownAuthor() !== null) {
            return false;
        }
        $name = UserAccounts::name($this->request);

        return $name !== null ? __d('crier', '{0} (new author)', $name) : __d('crier', '(none)');
    }

    /**
     * The signed-in user's author, if any.
     *
     * @return \Crier\Model\Entity\Author|null
     */
    protected function ownAuthor(): ?Author
    {
        $userId = $this->userId();

        return $userId !== null ? $this->Posts->Authors->forUser($userId) : null;
    }

    /**
     * Whether the user may work on all posts (always without Crowd).
     *
     * @return bool
     */
    protected function allPosts(): bool
    {
        $owner = $this->owner();

        return $owner === null || $owner->allRecords('edit');
    }

    /**
     * Crowd's owner component when Crowd is used.
     *
     * @return \Crowd\Controller\Component\OwnerComponent|null
     */
    protected function owner(): ?OwnerComponent
    {
        $owner = $this->components()->has('Owner') ? $this->components()->get('Owner') : null;

        return $owner instanceof OwnerComponent ? $owner : null;
    }

    /**
     * Numeric id of the signed-in account.
     *
     * @return int|null
     */
    protected function userId(): ?int
    {
        $id = UserAccounts::id($this->request);

        return is_int($id) || (is_string($id) && ctype_digit($id)) ? (int)$id : null;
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
