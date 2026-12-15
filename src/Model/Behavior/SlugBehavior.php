<?php
declare(strict_types=1);

namespace Crier\Model\Behavior;

use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\Behavior;
use Cake\Utility\Text;

/**
 * URL names (slugs) for a table.
 *
 * - A slug that was entered is cleaned up when the data is marshalled:
 *   "Mein Beitrag!" becomes "mein-beitrag".
 * - An empty slug is made from the source field before the save rules run.
 *   With `unique` on, a number is added while the slug is taken
 *   ("news-2"); without, the table's own rule reports the clash.
 *
 *     $this->addBehavior('Crier.Slug', ['source' => 'title', 'maxLength' => 200]);
 */
class SlugBehavior extends Behavior
{
    /**
     * @var array<string, mixed>
     */
    protected array $_defaultConfig = [
        'source' => 'name',
        'field' => 'slug',
        'maxLength' => 100,
        // Used when the source gives no slug (e.g. only punctuation).
        'fallback' => 'item',
        // Add a number to generated slugs while they are taken.
        'unique' => true,
    ];

    /**
     * Clean up an entered slug.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \ArrayObject<string, mixed> $data Request data
     * @param \ArrayObject<string, mixed> $options Options
     * @return void
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $data, ArrayObject $options): void
    {
        $field = $this->getConfig('field');
        if (isset($data[$field]) && is_string($data[$field])) {
            $data[$field] = $this->slug($data[$field]);
        }
    }

    /**
     * Make a missing slug before the rules (e.g. isUnique) check it.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @param \ArrayObject<string, mixed> $options Options
     * @param string $operation create or update
     * @return void
     */
    public function beforeRules(
        EventInterface $event,
        EntityInterface $entity,
        ArrayObject $options,
        string $operation,
    ): void {
        $field = $this->getConfig('field');
        $slug = $entity->get($field);
        if (is_string($slug) && $slug !== '') {
            return;
        }
        $slug = $this->slug((string)$entity->get($this->getConfig('source')));
        if ($slug === '') {
            $slug = (string)$this->getConfig('fallback');
        }
        if ($this->getConfig('unique')) {
            $slug = $this->free($slug, $entity);
        }
        $entity->set($field, $slug);
    }

    /**
     * Lowercase ASCII words joined by hyphens, at most `maxLength` long.
     *
     * @param string $text Text
     * @return string
     */
    public function slug(string $text): string
    {
        $slug = strtolower(Text::slug(trim($text)));
        $max = (int)$this->getConfig('maxLength');
        if (strlen($slug) > $max) {
            $slug = rtrim(substr($slug, 0, $max), '-');
        }

        return $slug;
    }

    /**
     * The slug, or the slug with the lowest free number.
     *
     * @param string $slug Wanted slug
     * @param \Cake\Datasource\EntityInterface $entity Entity (its own row does not count)
     * @return string
     */
    protected function free(string $slug, EntityInterface $entity): string
    {
        $field = $this->getConfig('field');
        $alias = $this->table()->getAlias();
        $max = (int)$this->getConfig('maxLength');
        // Candidates only: the exact check below decides. (A "_" in the
        // pattern would match any character; that just reads more rows.)
        $query = $this->table()->find()
            ->select([$alias . '.' . $field])
            ->where(['OR' => [
                $alias . '.' . $field => $slug,
                // Short enough for long slugs cut down to make room for "-123".
                $alias . '.' . $field . ' LIKE' => substr($slug, 0, max(1, $max - 6)) . '%',
            ]]);
        $primaryKey = (array)$this->table()->getPrimaryKey();
        if (!$entity->isNew()) {
            foreach ($primaryKey as $key) {
                $query->where([$alias . '.' . $key . ' !=' => $entity->get($key)]);
            }
        }
        $taken = array_flip($query->all()->extract($field)->toList());
        if (!isset($taken[$slug])) {
            return $slug;
        }
        for ($number = 2;; $number++) {
            $suffix = '-' . $number;
            $candidate = rtrim(substr($slug, 0, $max - strlen($suffix)), '-') . $suffix;
            if (!isset($taken[$candidate])) {
                return $candidate;
            }
        }
    }
}
