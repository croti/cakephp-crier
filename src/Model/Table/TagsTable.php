<?php
declare(strict_types=1);

namespace Crier\Model\Table;

use Cake\I18n\DateTime;
use Cake\ORM\Association\BelongsToMany;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use Crier\Model\Entity\Tag;
use function Cake\I18n\__d;

/**
 * Tags.
 *
 * @method \Crier\Model\Entity\Tag newEmptyEntity()
 * @method \Crier\Model\Entity\Tag newEntity(array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \Crier\Model\Entity\Tag patchEntity(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \Crier\Model\Entity\Tag get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @property \Cake\ORM\Association\BelongsToMany<\Crier\Model\Table\PostsTable> $Posts
 * @mixin \Crier\Model\Behavior\SlugBehavior
 * @extends \Cake\ORM\Table<array{Slug: \Crier\Model\Behavior\SlugBehavior, Timestamp: \Cake\ORM\Behavior\TimestampBehavior}, \Crier\Model\Entity\Tag>
 */
class TagsTable extends Table
{
    /**
     * @param array<string, mixed> $config Config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('crier_tags');
        $this->setDisplayField('name');
        $this->setEntityClass(Tag::class);

        $this->addBehavior('Timestamp');
        // Two tags with the same slug are the same tag: no numbering.
        $this->addBehavior('Crier.Slug', ['source' => 'name', 'fallback' => 'tag', 'unique' => false]);

        $this->belongsToMany('Posts', [
            'className' => 'Crier.Posts',
            'through' => 'Crier.PostsTags',
            'foreignKey' => 'tag_id',
            'targetForeignKey' => 'post_id',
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
            ->maxLength('slug', 100, __d('crier', 'At most {0} characters.', 100));
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->isUnique(['slug'], __d('crier', 'This tag exists already.')), 'uniqueSlug', [
            'errorField' => 'slug',
        ]);

        return $rules;
    }

    /**
     * Tags with the number of visible posts, most used first.
     *
     * @param int $limit At most this many
     * @param \Cake\I18n\DateTime|null $now Point in time; now by default
     * @param int $min Only tags with at least this many posts
     * @param list<int>|null $categoryIds Only posts in these categories; null: all
     * @return list<array{tag: \Crier\Model\Entity\Tag, count: int}>
     */
    public function popular(int $limit = 30, ?DateTime $now = null, int $min = 1, ?array $categoryIds = null): array
    {
        if ($categoryIds === []) {
            return [];
        }
        $query = $this->find();
        $count = $query->func()->count('Posts.id');
        $query
            ->select($this)
            ->select(['post_count' => $count])
            ->innerJoinWith('Posts', function ($posts) use ($now, $categoryIds) {
                $posts = $posts->find('published', now: $now);

                return $categoryIds === null ? $posts : $posts->where(['Posts.category_id IN' => $categoryIds]);
            })
            ->groupBy(['Tags.id', 'Tags.name', 'Tags.slug', 'Tags.created', 'Tags.modified'])
            ->orderBy(['post_count' => 'DESC', 'Tags.name' => 'ASC'])
            ->limit($limit);
        if ($min > 1) {
            $query->having(fn($exp) => $exp->gte($count, $min, 'integer'));
        }
        $popular = [];
        foreach ($query->all() as $tag) {
            $popular[] = ['tag' => $tag, 'count' => (int)$tag->get('post_count')];
        }

        return $popular;
    }

    /**
     * Names of all tags for suggestions while typing: the most used first
     * (posts of every state count), then by name.
     *
     * @param int $limit At most this many
     * @return list<string>
     */
    public function names(int $limit = 1000): array
    {
        if ($limit < 1) {
            return [];
        }
        $posts = $this->getAssociation('Posts');
        assert($posts instanceof BelongsToMany);
        $query = $this->find();
        $count = $query->func()->count('PostsTags.post_id');
        $tags = $query
            ->select(['Tags.name', 'post_count' => $count])
            ->leftJoin(['PostsTags' => $posts->junction()->getTable()], [
                'PostsTags.tag_id = Tags.id',
            ])
            ->groupBy(['Tags.id', 'Tags.name'])
            ->orderBy(['post_count' => 'DESC', 'Tags.name' => 'ASC'])
            ->limit($limit)
            ->disableHydration()
            ->all();
        $names = [];
        foreach ($tags as $row) {
            $names[] = (string)$row['name'];
        }

        return $names;
    }

    /**
     * Tag data for the names in a comma-separated list: `['id' => …]` for
     * tags that exist (same slug), `['name' => …]` for new ones. Repeated
     * names count once.
     *
     * @param string $names Names, separated by commas
     * @return list<array<string, mixed>>
     */
    public function fromNames(string $names): array
    {
        /** @var \Crier\Model\Behavior\SlugBehavior $slugger */
        $slugger = $this->getBehavior('Slug');
        $wanted = [];
        foreach (explode(',', $names) as $name) {
            $name = trim((string)preg_replace('/\s+/u', ' ', $name));
            $slug = $slugger->slug($name);
            if ($slug !== '' && !isset($wanted[$slug])) {
                $wanted[$slug] = mb_substr($name, 0, 100);
            }
        }
        if ($wanted === []) {
            return [];
        }
        $existing = $this->find('list', keyField: 'slug', valueField: 'id')
            ->where(['Tags.slug IN' => array_map('strval', array_keys($wanted))])
            ->toArray();
        $tags = [];
        foreach ($wanted as $slug => $name) {
            $tags[] = isset($existing[$slug]) ? ['id' => $existing[$slug]] : ['name' => $name];
        }

        return $tags;
    }
}
