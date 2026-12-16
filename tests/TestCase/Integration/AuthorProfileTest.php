<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Integration;

use Cake\Core\Configure;
use Cake\Event\EventManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Crier\Integration\AuthorProfile;
use Crier\Model\Entity\Author;
use Crier\Model\Entity\Post;
use Crier\Model\Table\AuthorsTable;
use Crier\Test\TestCase\IntegrationsTrait;
use Crowd\Model\Entity\User;
use Crowd\Model\Table\UsersTable;

/**
 * The author as a section of Crowd's profile page.
 */
class AuthorProfileTest extends TestCase
{
    use IntegrationTestTrait;
    use IntegrationsTrait;

    /**
     * @var list<string>
     */
    protected array $fixtures = [
        'plugin.Crier.Authors',
        'plugin.Crier.Posts',
        'plugin.Crowd.Users',
        'plugin.Crowd.Profiles',
        'plugin.Crowd.Roles',
        'plugin.Crowd.RolesUsers',
        'plugin.Crowd.Permissions',
        'plugin.Crowd.Access',
        'plugin.Crowd.Log',
        'plugin.Crowd.Tokens',
    ];

    protected AuthorsTable $Authors;

    protected UsersTable $Users;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->loadFamily('Crowd');
        /** @var \Crier\Model\Table\AuthorsTable $authors */
        $authors = $this->getTableLocator()->get('Crier.Authors');
        $this->Authors = $authors;
        /** @var \Crowd\Model\Table\UsersTable $users */
        $users = $this->getTableLocator()->get('Crowd.Users');
        $this->Users = $users;
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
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
     * Only users linked to an author get the section.
     *
     * @return void
     */
    public function testSectionForLinkedUsers(): void
    {
        $ann = $this->user('ann@example.com', 'Ann');
        $this->session(['Auth' => $ann->id]);
        $this->get('/profile');
        $this->assertResponseOk();
        $this->assertResponseNotContains('Author in the blog');

        $this->author($ann, 'Ann Writer', 'About Ann.');
        $this->get('/profile');
        $this->assertResponseOk();
        $this->assertResponseContains('Author in the blog');
        $this->assertResponseContains('name="crier_author[name]"');
        $this->assertResponseContains('value="Ann Writer"');
        $this->assertResponseContains('About Ann.');
        $this->assertResponseContains('href="/blog/author/ann-writer"');
        $this->assertResponseNotContains('This author is inactive');

        // In a sub folder the link carries the base path once.
        Configure::write('App.base', '/app');
        $this->get('/profile');
        $this->assertResponseContains('href="/app/blog/author/ann-writer"');
    }

    /**
     * Name, text and picture are saved with the profile; the address and
     * the other fields stay.
     *
     * @return void
     */
    public function testSave(): void
    {
        $ann = $this->user('ann@example.com', 'Ann');
        $author = $this->author($ann, 'Ann Writer', 'About Ann.');
        $this->session(['Auth' => $ann->id]);

        $this->post('/profile', [
            'name' => 'Ann B.',
            'email' => 'ann@example.com',
            'crier_author' => [
                'name' => 'Ann B. Writer',
                'bio' => 'Writes about cakes.',
                'avatar' => '/img/ann.png',
                'slug' => 'taken-over',
                'active' => '0',
                'user_id' => '99',
            ],
        ]);
        $this->assertRedirect('/profile');
        $saved = $this->Authors->get($author->id);
        $this->assertSame('Ann B. Writer', $saved->name);
        $this->assertSame('Writes about cakes.', $saved->bio);
        $this->assertSame('/img/ann.png', $saved->avatar);
        $this->assertSame('ann-writer', $saved->slug);
        $this->assertTrue($saved->active);
        $this->assertSame($ann->id, $saved->user_id);
        // Crowd's log lists the account fields only.
        $log = $this->getTableLocator()->get('Crowd.Log')->find()->orderByDesc('id')->first();
        $this->assertNotNull($log);
        $this->assertStringNotContainsString('crier_author', (string)json_encode($log->toArray()));
    }

    /**
     * Wrong entries keep the form and save nothing, not the account either.
     *
     * @return void
     */
    public function testErrors(): void
    {
        $ann = $this->user('ann@example.com', 'Ann');
        $author = $this->author($ann, 'Ann Writer', null);
        $this->session(['Auth' => $ann->id]);
        // A later listener does not turn the result back.
        $later = fn(): bool => true;
        EventManager::instance()->on('Crowd.Profile.beforeSave', ['priority' => 100], $later);

        $this->post('/profile', [
            'name' => 'Ann Changed',
            'email' => 'ann@example.com',
            'crier_author' => ['name' => '', 'bio' => 'Kept in the form.', 'avatar' => 'javascript:alert(1)'],
        ]);
        EventManager::instance()->off('Crowd.Profile.beforeSave', $later);
        $this->assertResponseOk();
        $this->assertResponseContains('This field is required.');
        $this->assertResponseContains('Enter a web address');
        $this->assertResponseContains('Kept in the form.');
        $this->assertSame('Ann Writer', $this->Authors->get($author->id)->name);
        $this->assertSame('Ann', $this->Users->get($ann->id)->name);

        // Errors of the account keep the author's entries too.
        $this->post('/profile', [
            'name' => 'Ann',
            'email' => 'not an address',
            'crier_author' => ['name' => 'Typed again'],
        ]);
        $this->assertResponseOk();
        $this->assertResponseContains('value="Typed again"');
        $this->assertSame('Ann Writer', $this->Authors->get($author->id)->name);
    }

    /**
     * An inactive author gets a note.
     *
     * @return void
     */
    public function testInactive(): void
    {
        $ann = $this->user('ann@example.com', 'Ann');
        $author = $this->author($ann, 'Ann Writer', null);
        $author->active = false;
        $this->Authors->saveOrFail($author);
        $this->session(['Auth' => $ann->id]);

        $this->get('/profile');
        $this->assertResponseContains('This author is inactive');
    }

    /**
     * Switched off, or with another accounts table: no section, the data
     * is not taken.
     *
     * @return void
     */
    public function testSwitchedOff(): void
    {
        $ann = $this->user('ann@example.com', 'Ann');
        $author = $this->author($ann, 'Ann Writer', null);
        $this->session(['Auth' => $ann->id]);

        Configure::write('Crier.users.profile', false);
        $this->get('/profile');
        $this->assertResponseOk();
        $this->assertResponseNotContains('Author in the blog');
        $this->post('/profile', ['name' => 'Ann', 'email' => 'ann@example.com', 'crier_author' => ['name' => 'X']]);
        $this->assertSame('Ann Writer', $this->Authors->get($author->id)->name);

        Configure::write('Crier.users.profile', true);
        Configure::write('Crier.users.table', 'Users');
        $this->assertFalse(AuthorProfile::enabled());
        Configure::write('Crier.users.table', null);
        Configure::write('Crier.crowd', false);
        $this->assertFalse(AuthorProfile::enabled());
    }

    /**
     * The box below a post: the author's own picture, else the profile
     * picture of the linked account, else none.
     *
     * @return void
     */
    public function testPictureFallback(): void
    {
        Configure::write('Crowd.profile.avatar.url', '/pictures');
        Configure::write('Crowd.access.public', ['Crier.Blog::*']);
        $ann = $this->user('ann@example.com', 'Ann');
        $author = $this->author($ann, 'Ann Writer', 'About Ann.');
        $post = $this->publish('Anns Beitrag', $author);

        // Neither the author nor the account has a picture.
        $this->get('/blog/' . $post->slug);
        $this->assertResponseOk();
        $this->assertResponseContains('About Ann.');
        $this->assertResponseNotContains('crier-avatar');

        // A profile picture, but the profile page is not public: none.
        $profiles = $this->getTableLocator()->get('Crowd.Profiles');
        $profile = $profiles->newEmptyEntity();
        $profile->patch(['user_id' => $ann->id, 'avatar' => '0123456789abcdef.png'], ['guard' => false]);
        $profiles->saveOrFail($profile);
        $this->get('/blog/' . $post->slug);
        $this->assertResponseNotContains('crier-avatar');

        // Public: the profile picture fills in.
        $profile->set('public', true);
        $profiles->saveOrFail($profile);
        $this->get('/blog/' . $post->slug);
        $this->assertResponseContains('class="crier-avatar" src="/pictures/0123456789abcdef.png"');

        // Not for a blocked account.
        $users = $this->getTableLocator()->get('Crowd.Users');
        $users->updateAll(['status' => User::STATUS_BLOCKED], ['id' => $ann->id]);
        $this->get('/blog/' . $post->slug);
        $this->assertResponseNotContains('crier-avatar');
        $users->updateAll(['status' => User::STATUS_ACTIVE], ['id' => $ann->id]);

        // Switched off.
        Configure::write('Crier.users.picture', false);
        $this->get('/blog/' . $post->slug);
        $this->assertResponseNotContains('crier-avatar');
        Configure::write('Crier.users.picture', true);

        // The author's own picture wins.
        $author->avatar = '/img/ann.png';
        $this->Authors->saveOrFail($author);
        $this->get('/blog/' . $post->slug);
        $this->assertResponseContains('class="crier-avatar" src="/img/ann.png"');
        $this->assertResponseNotContains('0123456789abcdef.png');
    }

    /**
     * The profile section says what an empty picture does.
     *
     * @return void
     */
    public function testPictureHint(): void
    {
        $ann = $this->user('ann@example.com', 'Ann');
        $this->author($ann, 'Ann Writer', null);
        $this->session(['Auth' => $ann->id]);

        $this->get('/profile');
        $this->assertResponseContains('Empty: your profile picture is shown while your profile page is public.');
        Configure::write('Crier.users.picture', false);
        $this->get('/profile');
        $this->assertResponseNotContains('Empty: your profile picture is shown while your profile page is public.');

        // Without public profile pages the picture never stands in.
        Configure::write('Crier.users.picture', true);
        Configure::write('Crowd.people.path', null);
        $this->get('/profile');
        $this->assertResponseNotContains('Empty: your profile picture is shown while your profile page is public.');
    }

    /**
     * Crowd's public profile page lists the latest listed posts of the
     * person's author, with a link to all of them.
     *
     * @return void
     */
    public function testPublicPagePosts(): void
    {
        Configure::write('Crowd.access.public', ['Crier.Blog::*']);
        $ann = $this->user('ann@example.com', 'Ann');
        $profiles = $this->getTableLocator()->get('Crowd.Profiles');
        $profile = $profiles->newEmptyEntity();
        $profile->patch(['user_id' => $ann->id, 'public' => true], ['guard' => false]);
        $profiles->saveOrFail($profile);

        // No author yet: no section.
        $this->get('/people/' . $ann->id);
        $this->assertResponseOk();
        $this->assertResponseNotContains('In the blog');

        // An author without listed posts: still none.
        $author = $this->author($ann, 'Ann Writer', null);
        $draft = $this->publish('Entwurf', $author);
        $draft->status = 'draft';
        $this->getTableLocator()->get('Crier.Posts')->saveOrFail($draft);
        $this->get('/people/' . $ann->id);
        $this->assertResponseNotContains('In the blog');

        Configure::write('Crier.users.posts', 2);
        $this->publish('Erster', $author, '2026-11-01 10:00:00');
        $this->publish('Zweiter', $author, '2026-11-02 10:00:00');
        $this->publish('Dritter', $author, '2026-11-03 10:00:00');
        $this->publish('Später', $author, '2999-01-01 10:00:00');
        $this->get('/people/' . $ann->id);
        $this->assertResponseContains('<h2 class="h5 mb-3">In the blog</h2>');
        $this->assertResponseContains('>Dritter</a>');
        $this->assertResponseContains('>Zweiter</a>');
        $this->assertResponseNotContains('>Erster</a>');
        $this->assertResponseNotContains('Später');
        $this->assertResponseNotContains('Entwurf');
        $this->assertResponseContains('href="/blog/author/ann-writer"');
        $this->assertResponseContains('All posts by Ann Writer (3)');
        $this->assertResponseNotContains('ann@example.com');

        Configure::write('Crier.users.posts', 0);
        $this->get('/people/' . $ann->id);
        $this->assertResponseNotContains('In the blog');
    }

    /**
     * The listener is added once, however often the plugin boots.
     *
     * @return void
     */
    public function testRegisterOnce(): void
    {
        $events = new EventManager();
        AuthorProfile::register($events);
        AuthorProfile::register($events);

        $this->assertCount(1, $events->listeners('Crowd.Profile.sections'));
        $this->assertCount(1, $events->listeners('Crowd.Profile.afterSave'));
    }

    /**
     * @param string $email E-mail address
     * @param string $name Name
     * @return \Crowd\Model\Entity\User
     */
    protected function user(string $email, string $name): User
    {
        return $this->Users->saveOrFail(
            $this->Users->newEntity(['email' => $email, 'name' => $name, 'password' => 'Secret-123-xyz']),
        );
    }

    /**
     * @param string $title Title
     * @param \Crier\Model\Entity\Author $author Author
     * @param string $published Publishing time
     * @return \Crier\Model\Entity\Post
     */
    protected function publish(string $title, Author $author, string $published = '2026-11-03 10:00:00'): Post
    {
        $posts = $this->getTableLocator()->get('Crier.Posts');
        $post = $posts->newEntity([
            'title' => $title,
            'status' => 'published',
            'published' => $published,
            'author_id' => $author->id,
        ]);

        /** @var \Crier\Model\Entity\Post */
        return $posts->saveOrFail($post);
    }

    /**
     * @param \Crowd\Model\Entity\User $user Account
     * @param string $name Name
     * @param string|null $bio Text
     * @return \Crier\Model\Entity\Author
     */
    protected function author(User $user, string $name, ?string $bio): Author
    {
        $author = $this->Authors->newEntity(['name' => $name, 'bio' => $bio, 'active' => true]);
        $author->user_id = $user->id;

        return $this->Authors->saveOrFail($author);
    }
}
