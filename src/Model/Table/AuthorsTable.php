<?php
declare(strict_types=1);

namespace Crier\Model\Table;

use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use Crier\Html\HtmlFilter;
use Crier\Model\Entity\Author;
use function Cake\I18n\__d;

/**
 * Authors.
 *
 * @method \Crier\Model\Entity\Author newEmptyEntity()
 * @method \Crier\Model\Entity\Author newEntity(array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \Crier\Model\Entity\Author patchEntity(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \Crier\Model\Entity\Author get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @property \Cake\ORM\Association\HasMany<\Crier\Model\Table\PostsTable> $Posts
 * @mixin \Crier\Model\Behavior\SlugBehavior
 * @extends \Cake\ORM\Table<array{Slug: \Crier\Model\Behavior\SlugBehavior, Timestamp: \Cake\ORM\Behavior\TimestampBehavior}, \Crier\Model\Entity\Author>
 */
class AuthorsTable extends Table
{
    /**
     * @param array<string, mixed> $config Config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('crier_authors');
        $this->setDisplayField('name');
        $this->setEntityClass(Author::class);

        $this->addBehavior('Timestamp');
        $this->addBehavior('Crier.Slug', ['source' => 'name', 'fallback' => 'author']);

        $this->hasMany('Posts', [
            'className' => 'Crier.Posts',
            'foreignKey' => 'author_id',
        ]);
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->requirePresence('name', 'create', __d('crier', 'This field is required.'))
            ->notBlank('name', __d('crier', 'This field is required.'))
            ->maxLength('name', 100, __d('crier', 'At most {0} characters.', 100))
            ->allowEmptyString('slug')
            ->maxLength('slug', 100, __d('crier', 'At most {0} characters.', 100))
            ->allowEmptyString('bio')
            ->maxLength('bio', 5000, __d('crier', 'At most {0} characters.', 5000))
            ->allowEmptyString('avatar')
            ->maxLength('avatar', 2048, __d('crier', 'At most {0} characters.', 2048))
            ->add('avatar', 'url', [
                'rule' => fn($value): bool => is_string($value) && HtmlFilter::isSafeUrl($value),
                'message' => __d('crier', 'Enter a web address (https://…) or a path (/…).'),
            ])
            ->boolean('active');
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->isUnique(['slug'], __d('crier', 'This address is taken already.')));
        $rules->add($rules->isUnique(
            ['user_id'],
            ['allowMultipleNulls' => true, 'message' => __d('crier', 'This account has an author already.')],
        ));

        return $rules;
    }

    /**
     * The author's posts keep their content but lose the author.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Author
     * @param \ArrayObject<string, mixed> $options Options
     * @return void
     */
    public function afterDelete(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        $this->Posts->updateAll(['author_id' => null], ['author_id' => $entity->get('id')]);
    }

    /**
     * The author a user account writes as.
     *
     * @param string|int $userId Account
     * @return \Crier\Model\Entity\Author|null
     */
    public function forUser(string|int $userId): ?Author
    {
        /** @var \Crier\Model\Entity\Author|null */
        return $this->find()->where(['Authors.user_id' => $userId])->first();
    }

    /**
     * The author of a user account; a new one with the given name if the
     * account has none yet.
     *
     * @param string|int $userId Account
     * @param string $name Name of a new author
     * @return \Crier\Model\Entity\Author|null Null if it could not be saved
     */
    public function findOrCreateForUser(string|int $userId, string $name): ?Author
    {
        $author = $this->forUser($userId);
        if ($author !== null) {
            return $author;
        }
        $author = $this->newEntity(['name' => $name, 'active' => true]);
        $author->user_id = (int)$userId;
        $saved = $this->save($author);

        return $saved instanceof Author ? $saved : null;
    }

    /**
     * Active authors for a select box, plus the given one even if inactive.
     *
     * @param int|null $current Author of the post being edited
     * @return array<int, string>
     */
    public function options(?int $current = null): array
    {
        $conditions = ['Authors.active' => true];
        if ($current !== null) {
            $conditions = ['OR' => [$conditions, 'Authors.id' => $current]];
        }

        /** @var array<int, string> */
        return $this->find('list')->where($conditions)->orderBy(['Authors.name' => 'ASC'])->toArray();
    }
}
