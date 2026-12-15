<?php
declare(strict_types=1);

namespace Crier\Controller\Manage;

use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\I18n\DateTime;
use Crier\Integration\Plugins;
use Crier\Integration\UserAccounts;
use Crier\Model\Entity\Author;
use Crier\Model\Entity\Autosave;
use Crier\Model\Entity\Post;
use Crier\Model\Entity\Revision;
use Crier\Model\Entity\Tag;
use Crier\Model\Enum\PostStatus;
use Crier\Model\Table\AutosavesTable;
use Crier\Model\Table\PostsTable;
use Crier\Model\Table\RevisionsTable;
use Crier\Revision\Differ;
use Crier\Revision\Snapshot;
use Croute\Attribute\Nav;
use Crowd\Attribute\OwnRecords;
use Crowd\Controller\Component\OwnerComponent;
use IntlDateFormatter;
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
     * The saved versions of a post, newest first.
     *
     * @param string $id Post id
     * @return void
     */
    public function revisions(string $id): void
    {
        $post = $this->Posts->get($id);
        $this->owner()?->check($post, 'edit');

        $this->set('post', $post);
        $this->set('revisions', $this->Posts->Revisions->find()
            ->where(['post_id' => $post->id])
            ->orderByDesc('Revisions.id')
            ->all()
            ->toList());
    }

    /**
     * Compare a version with the one before it, or with `?with=` another
     * version of the same post (`?with=current` the post as it is now).
     *
     * @param string $id Post id
     * @param string $revisionId Version
     * @return void
     */
    public function compare(string $id, string $revisionId): void
    {
        $post = $this->Posts->get($id, contain: ['Tags']);
        $this->owner()?->check($post, 'edit');
        $revisions = $this->revisionsTable();
        $revision = $revisions->get($revisionId);
        if ($revision->post_id !== $post->id) {
            throw new NotFoundException(__d('crier', 'This version does not exist.'));
        }

        $with = $this->request->getQuery('with');
        $other = null;
        if (is_string($with) && ctype_digit($with)) {
            $other = $revisions->find()->where(['id' => (int)$with, 'post_id' => $post->id])->first();
        }
        if ($with === 'current') {
            [$older, $newer] = [$revision->data, Snapshot::of($post)];
            $labels = [$revision, null];
        } elseif ($other instanceof Revision) {
            [$first, $second] = $other->id < $revision->id ? [$other, $revision] : [$revision, $other];
            [$older, $newer] = [$first->data, $second->data];
            $labels = [$first, $second];
        } else {
            $previous = $revisions->previous($revision);
            [$older, $newer] = [$previous !== null ? $previous->data : [], $revision->data];
            $labels = [$previous, $revision];
        }

        $differ = new Differ();
        $this->set('post', $post);
        $this->set('revision', $revision);
        $this->set('labels', $labels);
        $this->set('older', $older);
        $this->set('newer', $newer);
        $this->set('fields', $older === [] ? Snapshot::FIELDS : $differ->changedFields($older, $newer));
        $this->set('blocks', $differ->blocks((array)($older['blocks'] ?? []), (array)($newer['blocks'] ?? [])));
        $this->set('lines', fn(string $a, string $b): array => $differ->lines($a, $b));
        $this->set('names', [
            'categories' => $this->Posts->Categories->find('list')->toArray(),
            'authors' => $this->Posts->Authors->find('list')->toArray(),
        ]);
        $this->set('versions', $revisions->find()
            ->where(['post_id' => $post->id])
            ->orderByDesc('id')
            ->all()
            ->toList());
    }

    /**
     * Bring back the content of a version: title, teaser, blocks, category,
     * tags, cover image and description. Address, status, date and author
     * stay. The restore is a version of its own.
     *
     * @param string $id Post id
     * @param string $revisionId Version
     * @return \Cake\Http\Response|null
     */
    public function restore(string $id, string $revisionId): ?Response
    {
        $this->request->allowMethod(['post']);
        $post = $this->Posts->get($id, contain: ['Tags']);
        $this->owner()?->check($post, 'edit');
        $revision = $this->revisionsTable()->get($revisionId);
        if ($revision->post_id !== $post->id) {
            throw new NotFoundException(__d('crier', 'This version does not exist.'));
        }

        $data = Snapshot::restoreData($revision->data);
        // A category deleted since then: the post keeps none.
        if ($data['category_id'] !== null && !$this->Posts->Categories->exists(['id' => $data['category_id']])) {
            $data['category_id'] = null;
        }
        $this->Posts->patchEntity($post, $data, ['associated' => ['Tags']]);
        if (
            !$this->Posts->save($post, [
            'revisionUser' => $this->revisionUser(),
            'revisionMerge' => false,
            'revisionRestored' => $revision->id,
            ])
        ) {
            $this->Flash->error(__d('crier', 'The version could not be restored: {0}', implode(' ', array_map(
                fn(array $messages): string => implode(' ', array_map('strval', $messages)),
                $post->getErrors(),
            ))));

            return $this->redirect(['action' => 'revisions', $post->id]);
        }
        $saved = $revision->modified ?? $revision->created;
        $this->Flash->success(__d('crier', 'The version of {0} is restored.', $saved?->i18nFormat() ?? ''));

        return $this->redirect(['action' => 'edit', $post->id]);
    }

    /**
     * The versions table.
     *
     * @return \Crier\Model\Table\RevisionsTable
     */
    protected function revisionsTable(): RevisionsTable
    {
        /** @var \Crier\Model\Table\RevisionsTable $revisions */
        $revisions = $this->fetchTable('Crier.Revisions');

        return $revisions;
    }

    /**
     * Who saves, for the versions.
     *
     * @return array{id: int|null, name: string|null}
     */
    protected function revisionUser(): array
    {
        return ['id' => $this->userId(), 'name' => UserAccounts::name($this->request)];
    }

    /**
     * Save the form, then stay on the post.
     *
     * The same address answers the automatic saves of the open form (a POST
     * with the header `X-Crier-Autosave`, see `autosave()`), so they need
     * the same rights as saving. `?autosave=restore` loads the automatic
     * save into the form, a POST with `?autosave=discard` removes it.
     *
     * @param \Crier\Model\Entity\Post $post Post
     * @return \Cake\Http\Response|null
     */
    protected function form(Post $post): ?Response
    {
        $postId = $post->isNew() ? null : $post->id;
        $autosaves = $this->autosavesTable();
        $restored = false;
        if ($this->request->is(['post', 'put', 'patch'])) {
            if ($this->request->getHeaderLine('X-Crier-Autosave') !== '') {
                return $this->autosave($post);
            }
            if ($this->request->getQuery('autosave') === 'discard') {
                $autosaves?->discard($postId, $this->userId());
                $this->Flash->success(__d('crier', 'The automatic save is discarded.'));

                return $this->redirect($postId === null ? ['action' => 'add'] : ['action' => 'edit', $postId]);
            }
            $post = $this->Posts->patchEntity($post, (array)$this->request->getData(), [
                'associated' => ['Tags'],
            ]);
            $this->assignAuthor($post);
            if ($this->Posts->save($post, ['revisionUser' => $this->revisionUser()])) {
                $autosaves?->discard($postId, $this->userId());
                $this->Flash->success($this->savedMessage($post));

                return $this->redirect(['action' => 'edit', $post->id]);
            }
            $this->Flash->error(__d('crier', 'Please check your entries.'));
        } elseif ($autosaves !== null && $this->request->getQuery('autosave') === 'restore') {
            $autosave = $autosaves->findFor($postId, $this->userId());
            if ($autosave !== null) {
                $this->Posts->patchEntity($post, Snapshot::formData($autosave->data), [
                    'associated' => ['Tags'],
                    'validate' => false,
                ]);
                $restored = true;
                $this->Flash->success(__d(
                    'crier',
                    'The automatic save of {0} is in the form. Save to keep it.',
                    $autosave->modified?->i18nFormat() ?? '',
                ));
            }
        }

        $this->set('post', $post);
        // Offered when the form is opened, not after a failed save.
        $offer = $autosaves !== null && !$restored && $this->request->is('get');
        $this->set('autosave', $offer ? $this->pendingAutosave($post) : null);
        $this->set('categories', $this->Posts->Categories->options());
        $this->set('authors', $this->authorOptions($post->author_id));
        $this->set('authorEmpty', $this->authorEmpty());
        $this->set('commentCount', $post->isNew()
            ? null
            : $this->Posts->Comments->find()->where(['post_id' => $post->id])->count());
        $this->set('revisions', $post->isNew() || !RevisionsTable::enabled() ? null : [
            'latest' => $this->Posts->Revisions->find()->where(['post_id' => $post->id])
                ->orderByDesc('Revisions.id')->limit(5)->all()->toList(),
            'count' => $this->Posts->Revisions->find()->where(['post_id' => $post->id])->count(),
        ]);
        $this->render('form');

        return null;
    }

    /**
     * Keep the form as typed, without saving the post: answers the
     * automatic saves of the post form with JSON. A form that is the same
     * as the saved post removes the automatic save.
     *
     * @param \Crier\Model\Entity\Post $post Post as stored (or new)
     * @return \Cake\Http\Response
     */
    protected function autosave(Post $post): Response
    {
        $autosaves = $this->autosavesTable();
        if ($autosaves === null) {
            throw new NotFoundException(__d('crier', 'Automatic saving is off.'));
        }
        $postId = $post->isNew() ? null : $post->id;
        $saved = Snapshot::of($post);
        $form = (array)$this->request->getData();
        // An unknown status keeps the stored one (older CakePHP versions
        // throw when marshalling it).
        if (isset($form['status']) && PostStatus::tryFrom((string)$form['status']) === null) {
            unset($form['status']);
        }
        $draft = $this->Posts->patchEntity($post, $form, [
            'associated' => ['Tags'],
            'validate' => false,
        ]);
        $data = Snapshot::of($draft);
        if (Snapshot::same($data, $saved)) {
            $autosaves->discard($postId, $this->userId());
        } else {
            $autosaves->store($postId, $this->userId(), $data);
        }
        $time = DateTime::now()->i18nFormat([IntlDateFormatter::NONE, IntlDateFormatter::SHORT]);

        return $this->response
            ->withType('json')
            ->withStringBody((string)json_encode([
                'saved' => true,
                'message' => __d('crier', 'Saved automatically at {0}.', $time),
            ]));
    }

    /**
     * The automatic save to offer in the form: one that differs from the
     * post as stored. One without differences is removed.
     *
     * @param \Crier\Model\Entity\Post $post Post as stored (or new)
     * @return \Crier\Model\Entity\Autosave|null
     */
    protected function pendingAutosave(Post $post): ?Autosave
    {
        $autosaves = $this->autosavesTable();
        $postId = $post->isNew() ? null : $post->id;
        $autosave = $autosaves?->findFor($postId, $this->userId());
        if ($autosaves === null || $autosave === null) {
            return null;
        }
        if (Snapshot::same($autosave->data, Snapshot::of($post))) {
            $autosaves->discard($postId, $this->userId());

            return null;
        }

        return $autosave;
    }

    /**
     * The automatic saves, or null when they are off.
     *
     * @return \Crier\Model\Table\AutosavesTable|null
     */
    protected function autosavesTable(): ?AutosavesTable
    {
        if (!AutosavesTable::enabled()) {
            return null;
        }
        /** @var \Crier\Model\Table\AutosavesTable $autosaves */
        $autosaves = $this->fetchTable('Crier.Autosaves');

        return $autosaves;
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
