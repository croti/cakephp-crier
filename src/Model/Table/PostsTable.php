<?php
declare(strict_types=1);

namespace Crier\Model\Table;

use ArrayObject;
use Cake\Database\Type\EnumType;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\I18n\DateTime;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use Crier\Html\HtmlFilter;
use Crier\Model\Entity\Category;
use Crier\Model\Entity\Post;
use Crier\Model\Enum\PostStatus;
use Crier\Routing\AppPath;
use function Cake\I18n\__d;

/**
 * Posts.
 *
 * @method \Crier\Model\Entity\Post newEmptyEntity()
 * @method \Crier\Model\Entity\Post newEntity(array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \Crier\Model\Entity\Post patchEntity(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \Crier\Model\Entity\Post get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @property \Cake\ORM\Association\BelongsTo<\Crier\Model\Table\CategoriesTable> $Categories
 * @property \Cake\ORM\Association\BelongsTo<\Crier\Model\Table\AuthorsTable> $Authors
 * @property \Cake\ORM\Association\BelongsToMany<\Crier\Model\Table\TagsTable> $Tags
 * @property \Cake\ORM\Association\HasMany<\Crier\Model\Table\CommentsTable> $Comments
 * @property \Cake\ORM\Association\HasMany<\Crier\Model\Table\RevisionsTable> $Revisions
 * @property \Cake\ORM\Association\HasMany<\Crier\Model\Table\AutosavesTable> $Autosaves
 * @mixin \Crier\Model\Behavior\BlocksBehavior
 * @mixin \Crier\Model\Behavior\SlugBehavior
 * @extends \Cake\ORM\Table<array{Blocks: \Crier\Model\Behavior\BlocksBehavior, Slug: \Crier\Model\Behavior\SlugBehavior, Timestamp: \Cake\ORM\Behavior\TimestampBehavior}, \Crier\Model\Entity\Post>
 */
class PostsTable extends Table
{
    /**
     * @param array<string, mixed> $config Config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('crier_posts');
        $this->setDisplayField('title');
        $this->setEntityClass(Post::class);
        $this->getSchema()->setColumnType('status', EnumType::from(PostStatus::class));

        $this->addBehavior('Timestamp');
        $this->addBehavior('Crier.Slug', ['source' => 'title', 'maxLength' => 200, 'fallback' => 'post']);
        $this->addBehavior('Crier.Blocks', ['field' => 'blocks', 'html' => 'body_html', 'text' => 'body_text']);

        $this->belongsTo('Categories', [
            'className' => 'Crier.Categories',
            'foreignKey' => 'category_id',
        ]);
        $this->belongsTo('Authors', [
            'className' => 'Crier.Authors',
            'foreignKey' => 'author_id',
        ]);
        $this->belongsToMany('Tags', [
            'className' => 'Crier.Tags',
            'through' => 'Crier.PostsTags',
            'foreignKey' => 'post_id',
            'targetForeignKey' => 'tag_id',
            'sort' => ['Tags.name' => 'ASC'],
        ]);
        $this->hasMany('Comments', [
            'className' => 'Crier.Comments',
            'foreignKey' => 'post_id',
            'dependent' => true,
        ]);
        $this->hasMany('Revisions', [
            'className' => 'Crier.Revisions',
            'foreignKey' => 'post_id',
            'dependent' => true,
            'sort' => ['Revisions.id' => 'DESC'],
        ]);
        $this->hasMany('Autosaves', [
            'className' => 'Crier.Autosaves',
            'foreignKey' => 'post_id',
            'dependent' => true,
        ]);
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->requirePresence('title', 'create', __d('crier', 'This field is required.'))
            ->notBlank('title', __d('crier', 'This field is required.'))
            ->maxLength('title', 200, __d('crier', 'At most {0} characters.', 200))
            ->allowEmptyString('slug')
            ->maxLength('slug', 200, __d('crier', 'At most {0} characters.', 200))
            ->allowEmptyString('teaser')
            ->maxLength('teaser', 1000, __d('crier', 'At most {0} characters.', 1000))
            ->notEmptyString('status', __d('crier', 'This field is required.'))
            ->enum('status', PostStatus::class, __d('crier', 'Choose one of the options.'))
            ->allowEmptyDateTime('published')
            ->dateTime('published', ['ymd'], __d('crier', 'Enter a date and time.'))
            ->allowEmptyString('category_id')
            ->integer('category_id')
            ->allowEmptyString('author_id')
            ->integer('author_id')
            ->allowEmptyString('cover_image')
            ->maxLength('cover_image', 2048, __d('crier', 'At most {0} characters.', 2048))
            ->add('cover_image', 'url', [
                'rule' => fn($value): bool => is_string($value) && HtmlFilter::isSafeUrl($value),
                'message' => __d('crier', 'Enter a web address (https://…) or a path (/…).'),
            ])
            ->allowEmptyString('meta_description')
            ->maxLength('meta_description', 300, __d('crier', 'At most {0} characters.', 300))
            ->boolean('comments_open')
            ->allowEmptyString('tag_string')
            ->maxLength('tag_string', 1000, __d('crier', 'At most {0} characters.', 1000));
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->isUnique(['slug'], __d('crier', 'This address is taken already.')));
        $rules->add($rules->existsIn('category_id', 'Categories', __d('crier', 'Choose one of the options.')));
        $rules->add($rules->existsIn('author_id', 'Authors', __d('crier', 'Choose one of the options.')));

        return $rules;
    }

    /**
     * Turn the entered tag names (`tag_string`) into the post's tags:
     * existing ones by their slug, the others new. A cover image inside the
     * app is stored without the base path (see `AppPath`).
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \ArrayObject<string, mixed> $data Request data
     * @param \ArrayObject<string, mixed> $options Options
     * @return void
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $data, ArrayObject $options): void
    {
        if (isset($data['cover_image']) && is_string($data['cover_image'])) {
            $data['cover_image'] = AppPath::strip(trim($data['cover_image']));
        }
        if (!isset($data['tag_string']) || !is_string($data['tag_string'])) {
            return;
        }
        $data['tags'] = $this->Tags->fromNames($data['tag_string']);
    }

    /**
     * A post that is published without a date gets the current time.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Post
     * @param \ArrayObject<string, mixed> $options Options
     * @return void
     */
    public function beforeSave(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        if ($entity->get('status') === PostStatus::Published && $entity->get('published') === null) {
            $entity->set('published', DateTime::now());
        }
    }

    /**
     * Keep a version of the saved post (`Crier.revisions`). Save options:
     * `revision` false to skip it; `revisionUser` (`['id' => …, 'name' => …]`)
     * who saved; `revisionMerge` false for a version of its own;
     * `revisionRestored` the id of a restored version.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Post
     * @param \ArrayObject<string, mixed> $options Options
     * @return void
     */
    public function afterSave(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        $revisions = $this->Revisions->getTarget();
        if (
            ($options['revision'] ?? true) === false
            || !RevisionsTable::enabled()
            || !$revisions instanceof RevisionsTable
        ) {
            return;
        }
        // As stored, with all its tags (also when the save did not touch them).
        $post = $this->get($entity->get('id'), contain: ['Tags']);
        $user = $options['revisionUser'] ?? null;
        $restored = $options['revisionRestored'] ?? null;
        $revisions->record(
            $post,
            is_array($user) ? $user : null,
            ($options['revisionMerge'] ?? true) !== false,
            is_int($restored) ? $restored : null,
        );
    }

    /**
     * Posts visitors may see: published, with a date that has come.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Crier\Model\Entity\Post> $query Query
     * @param \Cake\I18n\DateTime|null $now Point in time; now by default
     * @return \Cake\ORM\Query\SelectQuery<\Crier\Model\Entity\Post>
     */
    public function findPublished(SelectQuery $query, ?DateTime $now = null): SelectQuery
    {
        return $query->where([
            $this->aliasField('status') => PostStatus::Published->value,
            $this->aliasField('published') . ' <=' => $now ?? DateTime::now(),
        ]);
    }

    /**
     * Posts in one state: draft, scheduled or published (see `Post::state()`).
     *
     * @param \Cake\ORM\Query\SelectQuery<\Crier\Model\Entity\Post> $query Query
     * @param string $state One of the Post::STATE_ constants
     * @param \Cake\I18n\DateTime|null $now Point in time; now by default
     * @return \Cake\ORM\Query\SelectQuery<\Crier\Model\Entity\Post>
     */
    public function findInState(SelectQuery $query, string $state, ?DateTime $now = null): SelectQuery
    {
        $now ??= DateTime::now();

        return match ($state) {
            Post::STATE_DRAFT => $query->where([$this->aliasField('status') => PostStatus::Draft->value]),
            Post::STATE_SCHEDULED => $query->where([
                $this->aliasField('status') => PostStatus::Published->value,
                $this->aliasField('published') . ' >' => $now,
            ]),
            Post::STATE_PUBLISHED => $this->findPublished($query, $now),
            default => $query,
        };
    }

    /**
     * Visible posts for a list on the blog: newest first, with category,
     * author and tags.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Crier\Model\Entity\Post> $query Query
     * @param \Cake\I18n\DateTime|null $now Point in time; now by default
     * @return \Cake\ORM\Query\SelectQuery<\Crier\Model\Entity\Post>
     */
    public function findListed(SelectQuery $query, ?DateTime $now = null): SelectQuery
    {
        return $this->findPublished($query, $now)
            ->contain(['Categories', 'Authors', 'Tags'])
            ->orderBy([$this->aliasField('published') => 'DESC', $this->aliasField('id') => 'DESC']);
    }

    /**
     * Posts in a category or any of its subcategories.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Crier\Model\Entity\Post> $query Query
     * @param \Crier\Model\Entity\Category $category Category
     * @return \Cake\ORM\Query\SelectQuery<\Crier\Model\Entity\Post>
     */
    public function findInCategory(SelectQuery $query, Category $category): SelectQuery
    {
        $branch = $this->Categories->find()
            ->select(['Categories.id'])
            ->where(['Categories.lft >=' => $category->lft, 'Categories.rght <=' => $category->rght]);

        return $query->where([$this->aliasField('category_id') . ' IN' => $branch]);
    }

    /**
     * Visible posts per month, newest month first.
     *
     * @param \Cake\I18n\DateTime|null $now Point in time; now by default
     * @return list<array{year: int, month: int, count: int}>
     */
    public function archive(?DateTime $now = null): array
    {
        $query = $this->find('published', now: $now);
        $year = $query->func()->extract('year', $this->aliasField('published'));
        $month = $query->func()->extract('month', $this->aliasField('published'));
        $rows = $query
            ->select(['year' => $year, 'month' => $month, 'count' => $query->func()->count('*')])
            ->groupBy([$year, $month])
            ->disableHydration()
            ->all();
        $archive = [];
        foreach ($rows as $row) {
            $archive[] = ['year' => (int)$row['year'], 'month' => (int)$row['month'], 'count' => (int)$row['count']];
        }
        usort($archive, fn(array $a, array $b): int => [$b['year'], $b['month']] <=> [$a['year'], $a['month']]);

        return $archive;
    }

    /**
     * The visible post just before (older) or after (newer) the given one.
     *
     * @param \Crier\Model\Entity\Post $post Post
     * @param bool $newer Newer instead of older
     * @param \Cake\I18n\DateTime|null $now Point in time; now by default
     * @return \Crier\Model\Entity\Post|null
     */
    public function neighbour(Post $post, bool $newer, ?DateTime $now = null): ?Post
    {
        $published = $this->aliasField('published');
        $id = $this->aliasField('id');
        $direction = $newer ? 'ASC' : 'DESC';
        $neighbour = $this->find('published', now: $now)
            ->select([$id, $this->aliasField('title'), $this->aliasField('slug'), $published])
            ->where(['OR' => [
                [$published . ($newer ? ' >' : ' <') => $post->published],
                [$published => $post->published, $id . ($newer ? ' >' : ' <') => $post->id],
            ]])
            ->orderBy([$published => $direction, $id => $direction])
            ->first();

        return $neighbour instanceof Post ? $neighbour : null;
    }

    /**
     * Number of posts per state.
     *
     * @param array<array-key, mixed> $conditions Only posts matching these
     * @return array<string, int> state ⇒ count
     */
    public function stateCounts(array $conditions = []): array
    {
        $counts = [];
        foreach ([Post::STATE_DRAFT, Post::STATE_SCHEDULED, Post::STATE_PUBLISHED] as $state) {
            $counts[$state] = $this->find('inState', state: $state)->where($conditions)->count();
        }

        return $counts;
    }

    /**
     * Number of posts per value of a foreign key.
     *
     * @param string $field category_id or author_id
     * @return array<int, int> id ⇒ count
     */
    public function countsBy(string $field): array
    {
        $rows = $this->find()
            ->select(['id' => $this->aliasField($field), 'n' => $this->find()->func()->count('*')])
            ->where([$this->aliasField($field) . ' IS NOT' => null])
            ->groupBy([$this->aliasField($field)])
            ->disableHydration()
            ->all();
        $counts = [];
        foreach ($rows as $row) {
            $counts[(int)$row['id']] = (int)$row['n'];
        }

        return $counts;
    }
}
