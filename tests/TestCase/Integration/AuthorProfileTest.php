<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Integration;

use Cake\Core\Configure;
use Cake\Event\EventManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Crier\Integration\AuthorProfile;
use Crier\Model\Entity\Author;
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

        $this->post('/profile', [
            'name' => 'Ann Changed',
            'email' => 'ann@example.com',
            'crier_author' => ['name' => '', 'bio' => 'Kept in the form.', 'avatar' => 'javascript:alert(1)'],
        ]);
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
