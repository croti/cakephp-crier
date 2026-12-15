<?php
declare(strict_types=1);

namespace Crier\Controller;

use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\I18n\DateTime;
use Cake\ORM\Query\SelectQuery;
use Crier\Comment\CommentConfig;
use Crier\Comment\SpamGuard;
use Crier\Integration\UserAccounts;
use Crier\Model\Entity\Author;
use Crier\Model\Entity\Comment;
use Crier\Model\Entity\Post;
use Crier\Model\Entity\Tag;
use Crier\Model\Table\CommentsTable;
use Crier\Model\Table\PostsTable;
use Crier\Routing\BlogUrl;
use Croute\Attribute\Nav;
use function Cake\I18n\__d;

/**
 * The public blog: overview, posts, and the lists by category, tag,
 * author and month. Only published posts whose date has come are shown.
 */
#[Nav(label: 'Blog', icon: 'journal-text', domain: 'crier')]
class BlogController extends AppController
{
    /**
     * @var \Crier\Model\Table\CommentsTable
     */
    protected CommentsTable $Comments;

    protected PostsTable $Posts;

    /**
     * @var array<string, mixed>
     */
    protected array $paginate = [
        // The lists keep their own order (newest first).
        'sortableFields' => [],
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
        /** @var \Crier\Model\Table\CommentsTable $comments */
        $comments = $this->fetchTable('Crier.Comments');
        $this->Comments = $comments;
        $this->paginate['limit'] = (int)Configure::read('Crier.blog.limit', 10);
    }

    /**
     * Layout from `Crier.blog.layout`; the sidebar, unless switched off.
     *
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event Event
     * @return void
     */
    public function beforeRender(EventInterface $event): void
    {
        parent::beforeRender($event);

        $layout = Configure::read('Crier.blog.layout');
        if (is_string($layout) && $layout !== '') {
            $this->viewBuilder()->setLayout($layout);
        }
        $this->viewBuilder()->addHelper('Crier.Crier');
        $categories = $this->Posts->Categories->visibleTree();
        // Posts in hidden categories stay visible, but without their category.
        $this->set('crierVisibleCategories', array_map(fn(array $entry): int => $entry['category']->id, $categories));
        if (Configure::read('Crier.blog.sidebar') && $this->request->getParam('action') !== 'view') {
            $this->set('sidebar', [
                'categories' => $categories,
                'archive' => $this->Posts->archive(),
                'tags' => $this->Posts->Tags->popular(),
            ]);
        }
    }

    /**
     * Newest posts.
     *
     * @return void
     */
    public function index(): void
    {
        $this->listing($this->Posts->find('listed'), [
            'title' => $this->blogTitle(),
            'description' => (string)Configure::read('Crier.blog.description'),
            'kind' => 'index',
        ]);
    }

    /**
     * One post, with its comments. A POST adds a comment (see
     * `Crier.comments`); with errors the page shows the form again.
     *
     * @param string $slug Address of the post
     * @return \Cake\Http\Response|null
     * @throws \Cake\Http\Exception\NotFoundException When the post is not visible
     */
    public function view(string $slug): ?Response
    {
        $post = $this->Posts->find('published')
            ->contain(['Categories', 'Authors', 'Tags'])
            ->where(['Posts.slug' => $slug])
            ->first();
        if (!$post instanceof Post) {
            throw new NotFoundException(__d('crier', 'This post does not exist.'));
        }

        $comments = $this->Comments;
        $userId = $this->userId();
        $open = CommentConfig::open($post);
        $canWrite = $open && ($userId !== null || CommentConfig::guests());
        $comment = $comments->newEmptyEntity();
        if ($this->request->is('post')) {
            if (!$canWrite) {
                throw new ForbiddenException(__d('crier', 'Comments on this post are closed.'));
            }
            $response = $this->addComment($post, $comment, $userId);
            if ($response !== null) {
                return $response;
            }
        }

        $this->set('post', $post);
        $this->set('newer', $this->Posts->neighbour($post, true));
        $this->set('older', $this->Posts->neighbour($post, false));
        $this->set('blogTitle', $this->blogTitle());
        $this->set('comments', [
            'enabled' => CommentConfig::enabled(),
            'list' => CommentConfig::enabled() ? $comments->thread($post) : [],
            'open' => $open,
            'canWrite' => $canWrite,
            'replies' => CommentConfig::replies(),
            'replyTo' => $canWrite ? $this->replyTo($post) : null,
            'form' => $comment,
            'user' => $userId !== null ? UserAccounts::name($this->request) : null,
            'signedIn' => $userId !== null,
        ]);

        return null;
    }

    /**
     * Save a comment from the form. Returns the redirect on success, null
     * to show the form again.
     *
     * @param \Crier\Model\Entity\Post $post Post
     * @param \Crier\Model\Entity\Comment $comment Empty comment
     * @param int|null $userId Signed-in account
     * @return \Cake\Http\Response|null
     */
    protected function addComment(Post $post, Comment $comment, ?int $userId): ?Response
    {
        $comments = $this->Comments;
        $data = (array)$this->request->getData();
        $input = [
            'parent_id' => $data['parent_id'] ?? null,
            'body' => $data['body'] ?? null,
        ];
        if ($userId === null) {
            $input['name'] = $data['name'] ?? null;
            $input['email'] = $data['email'] ?? null;
        } else {
            $input['name'] = UserAccounts::name($this->request) ?? __d('crier', 'User');
            $input['email'] = UserAccounts::email($this->request);
        }
        $comments->patchEntity($comment, $input, ['validate' => $userId === null ? 'guest' : 'default']);
        $comment->post_id = $post->id;
        $comment->user_id = $userId;

        if (!SpamGuard::isHuman($data, CommentConfig::minSeconds())) {
            $this->Flash->error(
                __d('crier', 'Your comment could not be sent. Please send it again.'),
                ['key' => 'crierComment'],
            );

            return null;
        }
        $comment->ip_hash = SpamGuard::ipHash((string)$this->request->clientIp());
        if ($comments->tooMany($comment->ip_hash)) {
            $this->Flash->error(
                __d('crier', 'You have written many comments just now. Please wait a few minutes.'),
                ['key' => 'crierComment'],
            );

            return null;
        }

        $comment->status = $comments->statusFor($comment);
        if (!$comments->save($comment)) {
            $this->Flash->error(__d('crier', 'Please check your entries.'), ['key' => 'crierComment']);

            return null;
        }

        // Full address: redirect() would add the base path to a built path again.
        $url = (string)BlogUrl::post($post, true);
        if ($comment->isApproved()) {
            $this->Flash->success(__d('crier', 'Thank you for your comment.'), ['key' => 'crierComment']);

            return $this->redirect($url . '#comment-' . $comment->id);
        }
        $this->Flash->success(
            __d('crier', 'Thank you! Your comment will appear once it is approved.'),
            ['key' => 'crierComment'],
        );

        return $this->redirect($url . '#comments');
    }

    /**
     * The comment named by `?reply=`, if it can be answered.
     *
     * @param \Crier\Model\Entity\Post $post Post
     * @return \Crier\Model\Entity\Comment|null
     */
    protected function replyTo(Post $post): ?Comment
    {
        $id = $this->request->getData('parent_id') ?? $this->request->getQuery('reply');
        if (!CommentConfig::replies() || !is_scalar($id) || !ctype_digit((string)$id)) {
            return null;
        }
        $comment = $this->Comments->find('approved')
            ->where(['Comments.id' => (int)$id, 'Comments.post_id' => $post->id, 'Comments.parent_id IS' => null])
            ->first();

        return $comment instanceof Comment ? $comment : null;
    }

    /**
     * The signed-in account as a whole number (comments store integers).
     *
     * @return int|null
     */
    protected function userId(): ?int
    {
        $id = UserAccounts::id($this->request);

        return is_int($id) || (is_string($id) && ctype_digit($id)) ? (int)$id : null;
    }

    /**
     * Posts of a category and its subcategories.
     *
     * @param string $slug Category slug
     * @return void
     */
    public function category(string $slug): void
    {
        $category = $this->Posts->Categories->findVisibleBySlug($slug);
        if ($category === null) {
            throw new NotFoundException(__d('crier', 'This category does not exist.'));
        }
        $children = $this->Posts->Categories->find('children', for: $category->id, direct: true)
            ->where(['Categories.active' => true])
            ->all()
            ->toList();

        $this->listing($this->Posts->find('listed')->find('inCategory', category: $category), [
            'title' => $category->name,
            'description' => (string)$category->description,
            'kind' => 'category',
            'category' => $category,
            'children' => $children,
        ]);
    }

    /**
     * Posts with a tag.
     *
     * @param string $slug Tag slug
     * @return void
     */
    public function tag(string $slug): void
    {
        $tag = $this->Posts->Tags->find()->where(['Tags.slug' => $slug])->first();
        if (!$tag instanceof Tag) {
            throw new NotFoundException(__d('crier', 'This tag does not exist.'));
        }

        $this->listing(
            $this->Posts->find('listed')->matching('Tags', fn($q) => $q->where(['Tags.id' => $tag->id])),
            ['title' => __d('crier', 'Tag: {0}', $tag->name), 'description' => '', 'kind' => 'tag', 'tag' => $tag],
        );
    }

    /**
     * Posts of an author.
     *
     * @param string $slug Author slug
     * @return void
     */
    public function author(string $slug): void
    {
        $author = $this->Posts->Authors->find()->where(['Authors.slug' => $slug])->first();
        if (!$author instanceof Author) {
            throw new NotFoundException(__d('crier', 'This author does not exist.'));
        }

        $this->listing($this->Posts->find('listed')->where(['Posts.author_id' => $author->id]), [
            'title' => $author->name,
            'description' => (string)$author->bio,
            'kind' => 'author',
            'author' => $author,
        ]);
    }

    /**
     * Posts of a year or a month.
     *
     * @param string $year Year
     * @param string|null $month Month 01–12
     * @return void
     */
    public function archive(string $year, ?string $month = null): void
    {
        $start = new DateTime(sprintf('%04d-%02d-01 00:00:00', (int)$year, $month === null ? 1 : (int)$month));
        $end = $month === null ? $start->addYears(1) : $start->addMonths(1);
        $title = $month === null
            ? __d('crier', 'Archive {0}', $year)
            : __d('crier', 'Archive {0}', $start->i18nFormat('MMMM yyyy'));

        $this->listing(
            $this->Posts->find('listed')->where(['Posts.published >=' => $start, 'Posts.published <' => $end]),
            ['title' => $title, 'description' => '', 'kind' => 'archive'],
        );
    }

    /**
     * Paginate a list of posts for the `index` template.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Crier\Model\Entity\Post> $query Posts
     * @param array<string, mixed> $page Heading, description, kind and the thing listed
     * @return void
     */
    protected function listing(SelectQuery $query, array $page): void
    {
        $this->set('posts', $this->paginate($query));
        $this->set('page', $page);
        $this->set('blogTitle', $this->blogTitle());
        $this->render('index');
    }

    /**
     * The blog's name: `Crier.blog.title` or "Blog".
     *
     * @return string
     */
    protected function blogTitle(): string
    {
        $title = Configure::read('Crier.blog.title');

        return is_string($title) && $title !== '' ? $title : __d('crier', 'Blog');
    }
}
