<?php
declare(strict_types=1);

namespace Crier\Model\Behavior;

use ArrayObject;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\Behavior;
use Crier\Block\BlockList;
use Crier\Block\BlockRegistry;

/**
 * Block content for any table.
 *
 *     $this->addBehavior('Crier.Blocks', [
 *         'field' => 'blocks',      // JSON column with the blocks
 *         'html' => 'body_html',    // column for the rendered HTML, or null
 *         'text' => 'body_text',    // column for the plain text, or null
 *     ]);
 *
 * - `newEntity()` and `patchEntity()` clean the blocks (HTML filtered,
 *   unknown fields dropped, ids given) and put errors on the field,
 *   shaped like the form fields: `blocks.0.data.text`.
 * - Saving cleans and checks blocks set directly as well, then renders the
 *   `html` and `text` columns.
 * - `blocks` (option) limits the block types for this table: a list of
 *   names out of `Crier.blocks`, or name => class for types of its own.
 */
class BlocksBehavior extends Behavior
{
    /**
     * @var array<string, mixed>
     */
    protected array $_defaultConfig = [
        'field' => 'blocks',
        'html' => 'body_html',
        'text' => null,
        'blocks' => null,
    ];

    protected ?BlockList $list = null;

    /**
     * @param array<string, mixed> $config Config
     * @return void
     */
    public function initialize(array $config): void
    {
        $field = $this->field();
        $schema = $this->table()->getSchema();
        if ($schema->hasColumn($field)) {
            $schema->setColumnType($field, 'json');
        }
    }

    /**
     * The block list this table uses.
     *
     * @return \Crier\Block\BlockList
     */
    public function blockList(): BlockList
    {
        if ($this->list === null) {
            $this->list = new BlockList(new BlockRegistry($this->types()));
        }

        return $this->list;
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \ArrayObject<string, mixed> $data Request data
     * @param \ArrayObject<string, mixed> $options Options
     * @return void
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $data, ArrayObject $options): void
    {
        $field = $this->field();
        if ($data->offsetExists($field)) {
            $data[$field] = $this->blockList()->normalize($data[$field]);
        }
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @param \ArrayObject<string, mixed> $data Request data
     * @param \ArrayObject<string, mixed> $options Options
     * @return void
     */
    public function afterMarshal(
        EventInterface $event,
        EntityInterface $entity,
        ArrayObject $data,
        ArrayObject $options,
    ): void {
        $field = $this->field();
        if (!$data->offsetExists($field) || $entity->getError($field) !== []) {
            return;
        }
        $errors = $this->blockList()->validate($this->blocks($entity));
        if ($errors !== []) {
            $entity->setError($field, $errors);
        }
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @param \ArrayObject<string, mixed> $options Options
     * @return void
     */
    public function beforeSave(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        $field = $this->field();
        if (!$entity->isDirty($field)) {
            return;
        }

        $list = $this->blockList();
        $blocks = $list->normalize($entity->get($field) ?? []);
        $entity->set($field, $blocks);
        $errors = $list->validate($blocks);
        if ($errors !== []) {
            $entity->setError($field, $errors);
            $event->setResult(false);
            $event->stopPropagation();

            return;
        }

        $html = $this->getConfig('html');
        if (is_string($html) && $html !== '') {
            $entity->set($html, $list->html($blocks));
        }
        $text = $this->getConfig('text');
        if (is_string($text) && $text !== '') {
            $entity->set($text, $list->text($blocks));
        }
    }

    /**
     * Cleaned blocks of an entity.
     *
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @return list<array{id: string, type: string, data: array<string, mixed>}>
     */
    protected function blocks(EntityInterface $entity): array
    {
        return $this->blockList()->normalize($entity->get($this->field()) ?? []);
    }

    /**
     * @return string
     */
    protected function field(): string
    {
        return (string)$this->getConfig('field');
    }

    /**
     * Block types of this table: all of `Crier.blocks`, a subset or own ones.
     *
     * @return array<string, mixed>|null
     */
    protected function types(): ?array
    {
        $types = $this->getConfig('blocks');
        if (!is_array($types)) {
            return null;
        }
        if (array_is_list($types)) {
            $all = (array)Configure::read('Crier.blocks', []);

            return array_intersect_key($all, array_flip(array_filter($types, 'is_string')));
        }

        return $types;
    }
}
