<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Integration;

use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Core\Configure;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Crier\Comment\SpamGuard;
use Crier\CrierPlugin;
use Crier\Install\AppConfigFile;
use Crier\Integration\CrowdRoles;
use Crier\Model\Entity\Post;
use Crier\Model\Enum\CommentStatus;
use Crier\Model\Table\PostsTable;
use Crier\Test\TestCase\IntegrationsTrait;
use Crowd\Model\Entity\User;
use Crowd\Model\Table\UsersTable;
use Crowd\Permission\ActionScanner;

/**
 * Crier with Crowd: own posts, the roles author and editor, authors as
 * users.
 */
class CrowdTest extends TestCase
{
    use ConsoleIntegrationTestTrait;
    use IntegrationTestTrait;
    use IntegrationsTrait;

    /**
     * @var list<string>
     */
    protected array $fixtures = [
        'plugin.Crier.Authors',
        'plugin.Crier.Categories',
        'plugin.Crier.Tags',
        'plugin.Crier.Posts',
        'plugin.Crier.Revisions',
        'plugin.Crier.Autosaves',
        'plugin.Crier.PostsTags',
        'plugin.Crier.Media',
        'plugin.Crier.Comments',
        'plugin.Crowd.Users',
        'plugin.Crowd.Roles',
        'plugin.Crowd.RolesUsers',
        'plugin.Crowd.Permissions',
        'plugin.Crowd.Access',
        'plugin.Crowd.Log',
        'plugin.Crowd.Tokens',
    ];

    protected PostsTable $Posts;

    protected UsersTable $Users;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->loadFamily('Crowd');
        /** @var \Crier\Model\Table\PostsTable $posts */
        $posts = $this->getTableLocator()->get('Crier.Posts');
        $this->Posts = $posts;
        /** @var \Crowd\Model\Table\UsersTable $users */
        $users = $this->getTableLocator()->get('Crowd.Users');
        $this->Users = $users;
        (new CrowdRoles())->apply();
        $this->resetFamily();
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        $this->unloadFamily();
        parent::tearDown();
    }

    /**
     * The roles are created once; a second run adds nothing.
     *
     * @return void
     */
    public function testRoles(): void
    {
        $roles = $this->Users->Roles->find()->where(['alias IN' => ['author', 'editor']])->all()->combine('alias', 'name')->toArray();
        $this->assertSame(['author' => 'Author', 'editor' => 'Editor'], $roles);

        $again = (new CrowdRoles())->apply();
        $this->assertSame(['created' => false, 'added' => 0], $again['author']);
        $this->assertSame(['created' => false, 'added' => 0], $again['editor']);
    }

    /**
     * `bin/cake crier roles` reports what it did.
     *
     * @return void
     */
    public function testRolesCommand(): void
    {
        $role = $this->Users->Roles->find()->where(['alias' => 'author'])->firstOrFail();
        $this->getTableLocator()->get('Crowd.Permissions')->deleteAll(['role_id' => $role->id, 'action' => 'upload']);

        $this->exec('crier roles');
        $this->assertExitSuccess();
        $this->assertOutputContains('author: exists, 1 permission(s) added.');
        $this->assertOutputContains('editor: exists, 0 permission(s) added.');
    }

    /**
     * Guests are sent to the sign-in page.
     *
     * @return void
     */
    public function testGuest(): void
    {
        $this->get('/admin/blog/posts');
        $this->assertRedirectContains('/login');
    }

    /**
     * An author sees and edits only their own posts, writes as their own
     * author (created from the account) and may not open the categories.
     *
     * @return void
     */
    public function testAuthor(): void
    {
        $ann = $this->user('ann@example.com', 'Ann Author', 'author');
        $bob = $this->user('bob@example.com', 'Bob Author', 'author');
        $own = $this->makePost('Anns Beitrag', $ann);
        $other = $this->makePost('Bobs Beitrag', $bob);

        $this->session(['Auth' => $ann->id]);
        $this->get('/admin/blog/posts');
        $this->assertResponseOk();
        $this->assertResponseContains('Anns Beitrag');
        $this->assertResponseNotContains('Bobs Beitrag');
        // Tabs: only what the role may open.
        $this->assertResponseContains('/admin/blog/media');
        $this->assertResponseNotContains('/admin/blog/categories');

        $this->get('/admin/blog/posts/edit/' . $other->id);
        $this->assertResponseCode(403);
        $this->get('/admin/blog/categories');
        $this->assertResponseCode(403);

        $this->get('/admin/blog/posts/edit/' . $own->id);
        $this->assertResponseOk();

        $this->get('/admin/blog/posts/add');
        $this->assertResponseOk();
        $this->assertResponseContains('Ann Author (new author)');

        $this->enableCsrfToken();
        $this->post('/admin/blog/posts/add', ['title' => 'Neu von Ann', 'status' => 'draft', 'author_id' => '']);
        $post = $this->Posts->find()->where(['title' => 'Neu von Ann'])->contain(['Authors'])->firstOrFail();
        $this->assertSame($ann->id, $post->user_id);
        $this->assertSame('Ann Author', $post->author?->name);
        $this->assertSame($ann->id, $post->author->user_id);

        // The next post: the same author, chosen already.
        $this->get('/admin/blog/posts/add');
        $this->assertResponseNotContains('(new author)');
        $this->assertResponseContains('<option value="' . $post->author_id . '" selected="selected">Ann Author</option>');

        // Another author cannot be forced in.
        $erika = $this->Posts->Authors->saveOrFail($this->Posts->Authors->newEntity(['name' => 'Erika']));
        $this->post('/admin/blog/posts/edit/' . $post->id, ['title' => 'Neu von Ann', 'author_id' => $erika->id]);
        $this->assertSame($post->author_id, $this->Posts->get($post->id)->author_id);

        $this->post('/admin/blog/posts/delete/' . $other->id);
        $this->assertResponseCode(403);
        $this->assertTrue($this->Posts->exists(['id' => $other->id]));
    }

    /**
     * Another routing prefix: the roles carry it, own posts still apply.
     *
     * @return void
     */
    public function testAuthorUnderOtherPrefix(): void
    {
        Configure::write('Crier.manage.prefix', 'Admin');
        Configure::write('Crier.manage.path', null);
        CrierPlugin::announcePrefix();
        $this->assertSame('Admin', Configure::read('Crowd.discovery.prefixes.Crier.Manage'));
        // The matrix lists the actions under the prefix.
        $actions = (new ActionScanner())->scan();
        $this->assertArrayHasKey('Crier.Admin/Posts::edit', $actions);
        $this->assertArrayNotHasKey('Crier.Manage/Posts::edit', $actions);
        (new CrowdRoles())->apply();
        $this->resetFamily();
        $ann = $this->user('ann@example.com', 'Ann Author', 'author');
        $bob = $this->user('bob@example.com', 'Bob Author', 'author');
        $own = $this->makePost('Anns Beitrag', $ann);
        $other = $this->makePost('Bobs Beitrag', $bob);

        $this->session(['Auth' => $ann->id]);
        $this->get('/admin/blog/posts');
        $this->assertResponseOk();
        $this->assertSame('Admin', $this->_controller?->getRequest()->getParam('prefix'));
        $this->assertResponseContains('Anns Beitrag');
        $this->assertResponseNotContains('Bobs Beitrag');
        $this->assertResponseContains('/admin/blog/media');
        $this->assertResponseNotContains('/admin/blog/categories');

        $this->get('/admin/blog/posts/edit/' . $own->id);
        $this->assertResponseOk();
        $this->get('/admin/blog/posts/edit/' . $other->id);
        $this->assertResponseCode(403);
        $this->get('/admin/blog/categories');
        $this->assertResponseCode(403);
    }

    /**
     * `crier install` with Crowd: the roles get the new prefix.
     *
     * @return void
     */
    public function testInstallWithPrefix(): void
    {
        $dir = TMP . 'crier-install-crowd' . DS;
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        AppConfigFile::$directory = $dir;
        AppConfigFile::$appDirectory = $dir;
        Configure::write('Crier.media.path', $dir . 'media');
        try {
            $this->exec('crier install --yes --skip-migrations --prefix Admin');
        } finally {
            AppConfigFile::$directory = null;
            AppConfigFile::$appDirectory = null;
            if (is_file($dir . 'crier.php')) {
                unlink($dir . 'crier.php');
            }
            if (is_dir($dir . 'media')) {
                rmdir($dir . 'media');
            }
        }

        $this->assertExitSuccess();
        $this->assertErrorContains('The prefix changed from Manage to Admin');
        $this->assertOutputContains('author: exists');
        $this->assertSame('Admin', Configure::read('Crowd.discovery.prefixes.Crier.Manage'));
        $permissions = $this->getTableLocator()->get('Crowd.Permissions')->find()
            ->where(['resource' => 'Crier.Admin/Posts'])->count();
        // author: seven actions, editor: all (*).
        $this->assertSame(8, $permissions);
    }

    /**
     * An editor works on all posts and chooses any author.
     *
     * @return void
     */
    public function testEditor(): void
    {
        $ann = $this->user('ann@example.com', 'Ann Author', 'author');
        $eve = $this->user('eve@example.com', 'Eve Editor', 'editor');
        $erika = $this->Posts->Authors->saveOrFail($this->Posts->Authors->newEntity(['name' => 'Erika']));
        $other = $this->makePost('Anns Beitrag', $ann);

        $this->session(['Auth' => $eve->id]);
        $this->get('/admin/blog/posts');
        $this->assertResponseContains('Anns Beitrag');
        $this->assertResponseContains('/admin/blog/categories');

        $this->enableCsrfToken();
        $this->post('/admin/blog/posts/edit/' . $other->id, ['title' => 'Anns Beitrag', 'author_id' => $erika->id]);
        $this->assertRedirect(['plugin' => 'Crier', 'prefix' => 'Manage', 'controller' => 'Posts', 'action' => 'edit', $other->id]);
        $this->assertSame($erika->id, $this->Posts->get($other->id)->author_id);
        $this->assertSame($ann->id, $this->Posts->get($other->id)->user_id);

        // An empty author on a new post: the editor's own.
        $this->post('/admin/blog/posts/add', ['title' => 'Von Eve', 'author_id' => '']);
        $post = $this->Posts->find()->where(['title' => 'Von Eve'])->contain(['Authors'])->firstOrFail();
        $this->assertSame('Eve Editor', $post->author?->name);
        $this->assertSame($eve->id, $post->user_id);
    }

    /**
     * Versions: authors see and restore those of their own posts; the name
     * of whoever saved is kept.
     *
     * @return void
     */
    public function testRevisions(): void
    {
        $ann = $this->user('ann@example.com', 'Ann Author', 'author');
        $bob = $this->user('bob@example.com', 'Bob Author', 'author');
        $eve = $this->user('eve@example.com', 'Eve Editor', 'editor');
        $own = $this->makePost('Anns Beitrag', $ann);
        $other = $this->makePost('Bobs Beitrag', $bob);
        $first = $this->Posts->Revisions->find()->where(['post_id' => $own->id])->firstOrFail();

        $this->session(['Auth' => $ann->id]);
        $this->enableCsrfToken();
        $this->post('/admin/blog/posts/edit/' . $own->id, ['title' => 'Anns neuer Titel']);
        $latest = $this->Posts->Revisions->find()->where(['post_id' => $own->id])->orderByDesc('id')->firstOrFail();
        $this->assertSame($ann->id, $latest->user_id);
        $this->assertSame('Ann Author', $latest->user_name);

        $this->get('/admin/blog/posts/revisions/' . $own->id);
        $this->assertResponseOk();
        $this->assertResponseContains('Ann Author');
        $this->get('/admin/blog/posts/compare/' . $own->id . '/' . $latest->id);
        $this->assertResponseOk();
        $this->post('/admin/blog/posts/restore/' . $own->id . '/' . $first->id);
        $this->assertRedirect();
        $this->assertSame('Anns Beitrag', $this->Posts->get($own->id)->title);

        $bobs = $this->Posts->Revisions->find()->where(['post_id' => $other->id])->firstOrFail();
        $this->get('/admin/blog/posts/revisions/' . $other->id);
        $this->assertResponseCode(403);
        $this->get('/admin/blog/posts/compare/' . $other->id . '/' . $bobs->id);
        $this->assertResponseCode(403);
        $this->post('/admin/blog/posts/restore/' . $other->id . '/' . $bobs->id);
        $this->assertResponseCode(403);

        $this->session(['Auth' => $eve->id]);
        $this->get('/admin/blog/posts/revisions/' . $other->id);
        $this->assertResponseOk();
    }

    /**
     * Automatic saves belong to the person who typed; they need the right
     * to edit the post, like saving.
     *
     * @return void
     */
    public function testAutosaves(): void
    {
        $ann = $this->user('ann@example.com', 'Ann Author', 'author');
        $bob = $this->user('bob@example.com', 'Bob Author', 'author');
        $eve = $this->user('eve@example.com', 'Eve Editor', 'editor');
        $own = $this->makePost('Anns Beitrag', $ann);
        $other = $this->makePost('Bobs Beitrag', $bob);
        $autosaves = $this->getTableLocator()->get('Crier.Autosaves');
        $this->enableCsrfToken();
        $this->configRequest(['headers' => ['X-Crier-Autosave' => '1', 'Accept' => 'application/json']]);

        $this->session(['Auth' => $ann->id]);
        $this->post('/admin/blog/posts/edit/' . $own->id, ['title' => 'Anns Entwurf']);
        $this->assertResponseOk();
        $this->post('/admin/blog/posts/edit/' . $other->id, ['title' => 'Übernommen']);
        $this->assertResponseCode(403);
        $this->assertSame(
            [[$own->id, $ann->id]],
            $autosaves->find()->all()->map(fn($a) => [$a->post_id, $a->user_id])->toList(),
        );

        $this->configRequest(['headers' => []]);
        $this->get('/admin/blog/posts/edit/' . $own->id);
        $this->assertResponseContains('crier-autosave-notice');

        // The editor sees the post, not Ann's automatic save.
        $this->session(['Auth' => $eve->id]);
        $this->get('/admin/blog/posts/edit/' . $own->id);
        $this->assertResponseOk();
        $this->assertResponseNotContains('crier-autosave-notice');
        $this->post('/admin/blog/posts/edit/' . $own->id . '?autosave=discard');
        $this->assertSame(1, $autosaves->find()->count(), 'only one\'s own');
    }

    /**
     * With Crowd's authorization switched off, Crowd only signs people in:
     * no limits on own posts.
     *
     * @return void
     */
    public function testWithoutAuthorization(): void
    {
        Configure::write('Crowd.authorization', false);
        $ann = $this->user('ann@example.com', 'Ann Author', 'author');
        $bob = $this->user('bob@example.com', 'Bob Author', 'author');
        $other = $this->makePost('Bobs Beitrag', $bob);

        $this->session(['Auth' => $ann->id]);
        $this->get('/admin/blog/posts');
        $this->assertResponseOk();
        $this->assertResponseContains('Bobs Beitrag');
        $this->assertResponseContains('/admin/blog/categories');
        $this->get('/admin/blog/posts/edit/' . $other->id);
        $this->assertResponseOk();
    }

    /**
     * Authors can be linked to accounts in their form.
     *
     * @return void
     */
    public function testAuthorAccount(): void
    {
        $eve = $this->user('eve@example.com', 'Eve Editor', 'editor');
        $ann = $this->user('ann@example.com', 'Ann Author', 'author');
        $this->session(['Auth' => $eve->id]);

        $this->get('/admin/blog/authors/add');
        $this->assertResponseContains('name="user_id"');
        $this->assertResponseContains('>Ann Author</option>');

        $this->enableCsrfToken();
        $this->post('/admin/blog/authors/add', ['name' => 'Ann', 'user_id' => $ann->id, 'active' => '1']);
        $author = $this->Posts->Authors->find()->where(['name' => 'Ann'])->firstOrFail();
        $this->assertSame($ann->id, $author->user_id);

        $this->post('/admin/blog/authors/add', ['name' => 'Ann zwei', 'user_id' => $ann->id]);
        $this->assertResponseContains('This account has an author already.');
        $this->post('/admin/blog/authors/add', ['name' => 'Niemand', 'user_id' => 999]);
        $this->assertResponseContains('Choose one of the options.');
        $this->assertFalse($this->Posts->Authors->exists(['name' => 'Niemand']));
    }

    /**
     * A signed-in user comments under the account's name, without e-mail
     * field; the post's owner gets the badge "Author". Editors moderate.
     *
     * @return void
     */
    public function testSignedInComment(): void
    {
        // The blog is open to guests and to every signed-in user.
        Configure::write('Crowd.access.public', ['Crier.Blog::*']);
        Configure::write('Crowd.access.signedIn', ['Crowd.Profile::*', 'Crier.Blog::*']);
        $this->resetFamily();
        $ann = $this->user('ann@example.com', 'Ann Author', 'author');
        $post = $this->makePost('Anns Beitrag', $ann);
        $this->Posts->updateAll(['status' => 'published', 'published' => '2026-01-01 10:00:00'], ['id' => $post->id]);

        $this->session(['Auth' => $ann->id]);
        $this->get('/blog/anns-beitrag');
        $this->assertResponseOk();
        $this->assertResponseContains('You write as Ann Author.');
        $this->assertResponseNotContains('name="email"');

        $this->enableCsrfToken();
        $this->post('/blog/anns-beitrag', [
            'body' => 'Danke fürs Lesen!',
            'name' => 'Jemand anderes',
            SpamGuard::TOKEN => SpamGuard::token(time() - 30),
        ]);
        $this->assertRedirectContains('/blog/anns-beitrag#comment');
        /** @var \Crier\Model\Table\CommentsTable $comments */
        $comments = $this->getTableLocator()->get('Crier.Comments');
        $comment = $comments->find()->firstOrFail();
        $this->assertSame('Ann Author', $comment->name);
        $this->assertSame('ann@example.com', $comment->email);
        $this->assertSame($ann->id, $comment->user_id);
        $this->assertSame(CommentStatus::Pending, $comment->status, 'the first comment waits');

        $comments->setStatus($comment, CommentStatus::Approved);
        $this->get('/blog/anns-beitrag');
        $this->assertResponseContains('<span class="crier-comment-badge">Author</span>');

        // Authors do not moderate; editors do.
        $this->get('/admin/blog/comments');
        $this->assertResponseCode(403);
        $eve = $this->user('eve@example.com', 'Eve Editor', 'editor');
        $this->session(['Auth' => $eve->id]);
        $this->get('/admin/blog/comments?status=all');
        $this->assertResponseOk();
        $this->assertResponseContains('Danke fürs Lesen!');
    }

    /**
     * @param string $email E-mail address
     * @param string $name Name
     * @param string $role Role alias
     * @return \Crowd\Model\Entity\User
     */
    protected function user(string $email, string $name, string $role): User
    {
        $user = $this->Users->newEntity(['email' => $email, 'name' => $name, 'password' => 'Secret-123-xyz']);
        $user->roles = [$this->Users->Roles->find()->where(['alias' => $role])->firstOrFail()];

        return $this->Users->saveOrFail($user);
    }

    /**
     * @param string $title Title
     * @param \Crowd\Model\Entity\User $user Owner
     * @return \Crier\Model\Entity\Post
     */
    protected function makePost(string $title, User $user): Post
    {
        $post = $this->Posts->newEntity(['title' => $title, 'status' => 'draft']);
        $post->user_id = $user->id;

        return $this->Posts->saveOrFail($post);
    }
}
