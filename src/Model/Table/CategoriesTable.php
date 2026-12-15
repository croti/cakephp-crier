<?php
declare(strict_types=1);

namespace Crier\Model\Table;

use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\Behavior\TreeBehavior;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use Crier\Model\Entity\Category;
use function Cake\I18n\__d;

/**
 * Categories, as a tree.
 *
 * @method \Crier\Model\Entity\Category newEmptyEntity()
 * @method \Crier\Model\Entity\Category newEntity(array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \Crier\Model\Entity\Category patchEntity(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \Crier\Model\Entity\Category get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @property \Cake\ORM\Association\BelongsTo<\Crier\Model\Table\CategoriesTable> $ParentCategories
 * @property \Cake\ORM\Association\HasMany<\Crier\Model\Table\CategoriesTable> $ChildCategories
 * @property \Cake\ORM\Association\HasMany<\Crier\Model\Table\PostsTable> $Posts
 * @mixin \Crier\Model\Behavior\SlugBehavior
 * @extends \Cake\ORM\Table<array{Slug: \Crier\Model\Behavior\SlugBehavior, Timestamp: \Cake\ORM\Behavior\TimestampBehavior, Tree: \Cake\ORM\Behavior\TreeBehavior}, \Crier\Model\Entity\Category>
 */
class CategoriesTable extends Table
{
    /**
     * @param array<string, mixed> $config Config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('crier_categories');
        $this->setDisplayField('name');
        $this->setEntityClass(Category::class);

        $this->addBehavior('Timestamp');
        $this->addBehavior('Tree');
        $this->addBehavior('Crier.Slug', ['source' => 'name', 'fallback' => 'category']);

        $this->belongsTo('ParentCategories', [
            'className' => 'Crier.Categories',
            'foreignKey' => 'parent_id',
        ]);
        $this->hasMany('ChildCategories', [
            'className' => 'Crier.Categories',
            'foreignKey' => 'parent_id',
            'sort' => ['ChildCategories.lft' => 'ASC'],
        ]);
        $this->hasMany('Posts', [
            'className' => 'Crier.Posts',
            'foreignKey' => 'category_id',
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
            ->allowEmptyString('description')
            ->maxLength('description', 5000, __d('crier', 'At most {0} characters.', 5000))
            ->allowEmptyString('parent_id')
            ->integer('parent_id')
            ->boolean('active');
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->isUnique(['slug'], __d('crier', 'This address is taken already.')));
        $rules->add($rules->existsIn('parent_id', 'ParentCategories', __d('crier', 'Choose one of the options.')));
        $rules->add(
            fn(EntityInterface $category): bool => !$this->isOwnBranch($category),
            'parentOutsideBranch',
            ['errorField' => 'parent_id', 'message' => __d('crier', 'A category cannot lie inside itself.')],
        );
        $rules->addDelete(
            fn(EntityInterface $category): bool => $this->tree()->childCount($category, true) === 0,
            'noChildren',
            ['errorField' => 'id', 'message' => __d('crier', 'Move or delete its subcategories first.')],
        );

        return $rules;
    }

    /**
     * The category's posts lose it (as the foreign key does on databases
     * that enforce it).
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Category
     * @param \ArrayObject<string, mixed> $options Options
     * @return void
     */
    public function afterDelete(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        $this->Posts->updateAll(['category_id' => null], ['category_id' => $entity->get('id')]);
    }

    /**
     * Names indented by depth, in tree order: id ⇒ name.
     *
     * @param int|null $without This category and its subcategories are left out
     * @return array<int, string>
     */
    public function options(?int $without = null): array
    {
        $query = $this->find('treeList', spacer: '— ');
        if ($without !== null) {
            $node = $this->find()->select(['lft', 'rght'])->where(['id' => $without])->first();
            if ($node !== null) {
                $query->where(['NOT' => [
                    'Categories.lft >=' => $node->get('lft'),
                    'Categories.rght <=' => $node->get('rght'),
                ]]);
            }
        }

        /** @var array<int, string> */
        return $query->toArray();
    }

    /**
     * The tree behavior, for moving nodes and counting children.
     *
     * @return \Cake\ORM\Behavior\TreeBehavior
     */
    public function tree(): TreeBehavior
    {
        return $this->getBehavior('Tree');
    }

    /**
     * Categories shown on the blog, in tree order with their depth: active
     * ones whose parents are all active.
     *
     * @return list<array{category: \Crier\Model\Entity\Category, depth: int}>
     */
    public function visibleTree(): array
    {
        $tree = [];
        $open = [];
        $hiddenUntil = null;
        foreach ($this->find()->orderBy(['Categories.lft' => 'ASC'])->all() as $category) {
            while ($open !== [] && end($open) < $category->lft) {
                array_pop($open);
            }
            $depth = count($open);
            $open[] = $category->rght;
            if ($hiddenUntil !== null && $category->lft < $hiddenUntil) {
                continue;
            }
            $hiddenUntil = null;
            if (!$category->active) {
                $hiddenUntil = $category->rght;
                continue;
            }
            $tree[] = ['category' => $category, 'depth' => $depth];
        }

        return $tree;
    }

    /**
     * An active category whose parents are all active, by its slug.
     *
     * @param string $slug Slug
     * @return \Crier\Model\Entity\Category|null
     */
    public function findVisibleBySlug(string $slug): ?Category
    {
        $category = $this->find()->where(['Categories.slug' => $slug])->first();
        if (!$category instanceof Category) {
            return null;
        }
        $hidden = $this->find()
            ->where([
                'Categories.lft <=' => $category->lft,
                'Categories.rght >=' => $category->rght,
                'Categories.active' => false,
            ])
            ->count();

        return $hidden === 0 ? $category : null;
    }

    /**
     * Whether the chosen parent is the category itself or lies below it.
     *
     * @param \Cake\Datasource\EntityInterface $category Category
     * @return bool
     */
    protected function isOwnBranch(EntityInterface $category): bool
    {
        $parentId = $category->get('parent_id');
        if ($category->isNew() || $parentId === null || $parentId === '') {
            return false;
        }
        if ((int)$parentId === (int)$category->get('id')) {
            return true;
        }
        $parent = $this->find()->select(['lft'])->where(['id' => $parentId])->first();
        $lft = $category->getOriginal('lft');
        $rght = $category->getOriginal('rght');

        return $parent !== null && $parent->get('lft') > $lft && $parent->get('lft') < $rght;
    }
}
