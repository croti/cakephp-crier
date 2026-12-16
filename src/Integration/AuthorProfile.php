<?php
declare(strict_types=1);

namespace Crier\Integration;

use Cake\Controller\Controller;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\Event\EventListenerInterface;
use Cake\Event\EventManager;
use Cake\ORM\Locator\LocatorAwareTrait;
use Crier\Model\Entity\Author;
use Crier\Model\Table\AuthorsTable;
use Crier\Routing\BlogUrl;
use Crowd\CrowdPlugin;
use WeakMap;
use function Cake\I18n\__d;

/**
 * The author on Crowd's profile pages.
 *
 * - Own profile page: a user whose account is linked to an author changes
 *   the author's name, text and picture there (section "Author in the
 *   blog", fields `crier_author.<column>`). Saved with the profile, in its
 *   transaction. `Crier.users.profile` false switches it off.
 * - Public profile page: the latest posts of the author (section "In the
 *   blog"); `Crier.users.posts` sets how many, 0 switches it off.
 */
class AuthorProfile implements EventListenerInterface
{
    use LocatorAwareTrait;

    /**
     * Property of the user entity that carries the author while the
     * profile page is built and saved, and prefix of the form fields.
     *
     * @var string
     */
    public const FIELD = 'crier_author';

    /**
     * Fields a user may change of their own author.
     *
     * @var list<string>
     */
    public const FIELDS = ['name', 'bio', 'avatar'];

    /**
     * Event managers listened on already.
     *
     * @var \WeakMap<\Cake\Event\EventManager, true>|null
     */
    protected static ?WeakMap $registered = null;

    /**
     * Listen on an event manager (the global one by default), once.
     *
     * @param \Cake\Event\EventManager|null $events Event manager
     * @return void
     */
    public static function register(?EventManager $events = null): void
    {
        $events ??= EventManager::instance();
        static::$registered ??= new WeakMap();
        if (isset(static::$registered[$events])) {
            return;
        }
        static::$registered[$events] = true;
        $events->on(new self());
    }

    /**
     * Whether the section is shown: Crowd used, its accounts are the ones
     * authors are linked to, and `Crier.users.profile` not false.
     *
     * @return bool
     */
    public static function enabled(): bool
    {
        if (!Plugins::uses(Plugins::CROWD) || Configure::read('Crier.users.profile') === false) {
            return false;
        }
        $table = Configure::read('Crier.users.table');

        return $table === null || $table === '' || $table === 'Crowd.Users';
    }

    /**
     * @return array<string, mixed>
     */
    public function implementedEvents(): array
    {
        return [
            'Crowd.Profile.sections' => 'sections',
            'Crowd.Profile.beforeSave' => 'beforeSave',
            'Crowd.Profile.afterSave' => 'afterSave',
            'Crowd.Person.sections' => 'personSections',
        ];
    }

    /**
     * Add the section when the user has an author.
     *
     * @param \Cake\Event\EventInterface<object> $event Event
     * @return void
     */
    public function sections(EventInterface $event): void
    {
        $user = $event->getData('user');
        if (!static::enabled() || !$user instanceof EntityInterface) {
            return;
        }
        $data = null;
        $subject = $event->getSubject();
        if ($subject instanceof Controller && $subject->getRequest()->is(['post', 'put', 'patch'])) {
            $data = (array)$subject->getRequest()->getData();
        }
        $author = $this->author($user, $data);
        if ($author === null) {
            return;
        }
        $sections = (array)$event->getData('sections');
        $sections[] = [
            'title' => __d('crier', 'Author in the blog'),
            'element' => 'Crier.crier/profile/author',
            'data' => [
                'author' => $author,
                'authorUrl' => BlogUrl::author($author),
                'pictureFallback' => Configure::read('Crier.users.picture') !== false
                    && static::publicProfiles(),
            ],
        ];
        $event->setData('sections', $sections);
    }

    /**
     * Whether Crowd offers public profile pages (and so the switch that
     * lets the profile picture stand in for an author's own). Called only
     * when Crowd is used.
     *
     * @return bool
     */
    protected static function publicProfiles(): bool
    {
        return CrowdPlugin::publicProfiles();
    }

    /**
     * Whether a person's posts are shown on Crowd's public profile pages,
     * and how many: `Crier.users.posts` (default 5), 0 when not.
     *
     * @return int
     */
    public static function personPosts(): int
    {
        if (!Plugins::uses(Plugins::CROWD)) {
            return 0;
        }
        $table = Configure::read('Crier.users.table');
        if ($table !== null && $table !== '' && $table !== 'Crowd.Users') {
            return 0;
        }
        $limit = Configure::read('Crier.users.posts', 5);

        return is_numeric($limit) ? max(0, (int)$limit) : 0;
    }

    /**
     * The public profile page: the author's latest posts, when there are any.
     *
     * @param \Cake\Event\EventInterface<object> $event Event
     * @return void
     */
    public function personSections(EventInterface $event): void
    {
        $user = $event->getData('user');
        $limit = static::personPosts();
        if ($limit === 0 || !$user instanceof EntityInterface) {
            return;
        }
        $id = $user->get('id');
        if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
            return;
        }
        $author = $this->authors()->forUser($id);
        if ($author === null) {
            return;
        }
        $query = $this->authors()->Posts->find('listed')->where(['Posts.author_id' => $author->id]);
        $count = $query->count();
        if ($count === 0) {
            return;
        }
        $sections = (array)$event->getData('sections');
        $sections[] = [
            'title' => __d('crier', 'In the blog'),
            'element' => 'Crier.crier/profile/posts',
            'data' => [
                'author' => $author,
                'posts' => $query->limit($limit)->all()->toList(),
                'count' => $count,
                'authorUrl' => BlogUrl::author($author),
            ],
        ];
        $event->setData('sections', $sections);
    }

    /**
     * Take the form data; entries with errors stop the save.
     *
     * @param \Cake\Event\EventInterface<object> $event Event
     * @return void
     */
    public function beforeSave(EventInterface $event): void
    {
        $user = $event->getData('user');
        if (!static::enabled() || !$user instanceof EntityInterface) {
            return;
        }
        $author = $this->author($user, (array)$event->getData('data'));
        if ($author !== null && $author->hasErrors()) {
            // Stopped, so that no later listener turns the result back.
            $event->stopPropagation();
            $event->setResult(false);
        }
    }

    /**
     * Save the author, in the profile's transaction.
     *
     * @param \Cake\Event\EventInterface<object> $event Event
     * @return void
     */
    public function afterSave(EventInterface $event): void
    {
        $user = $event->getData('user');
        if (!static::enabled() || !$user instanceof EntityInterface) {
            return;
        }
        $author = $user->get(self::FIELD);
        if (!$author instanceof Author || !$author->isDirty()) {
            return;
        }
        if (!$this->authors()->save($author, ['atomic' => false])) {
            $event->stopPropagation();
            $event->setResult(false);
        }
    }

    /**
     * The user's author, with the form data when there is some. Kept on
     * the user entity (not dirty, so neither saved nor logged by Crowd),
     * so that the form shows entries and errors.
     *
     * @param \Cake\Datasource\EntityInterface $user Account
     * @param array<array-key, mixed>|null $data Form data
     * @return \Crier\Model\Entity\Author|null
     */
    protected function author(EntityInterface $user, ?array $data): ?Author
    {
        $author = $user->get(self::FIELD);
        if ($author instanceof Author) {
            return $author;
        }
        $id = $user->get('id');
        if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
            return null;
        }
        $author = $this->authors()->forUser($id);
        if ($author === null) {
            return null;
        }
        $entries = $data[self::FIELD] ?? null;
        if (is_array($entries)) {
            $author = $this->authors()->patchEntity($author, $entries, ['fields' => self::FIELDS]);
        }
        $user->set(self::FIELD, $author, ['guard' => false]);
        $user->setDirty(self::FIELD, false);

        return $author;
    }

    /**
     * @return \Crier\Model\Table\AuthorsTable
     */
    protected function authors(): AuthorsTable
    {
        /** @var \Crier\Model\Table\AuthorsTable */
        return $this->fetchTable('Crier.Authors');
    }
}
