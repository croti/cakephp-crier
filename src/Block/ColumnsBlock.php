<?php
declare(strict_types=1);

namespace Crier\Block;

use function Cake\I18n\__d;

/**
 * Two to four columns side by side, each with blocks of its own. On small
 * screens the columns stand one below the other.
 *
 * Stored as `['layout' => '2-1', 'columns' => [[...blocks], [...blocks]]]`;
 * the layout gives the number of columns and their widths. (No key
 * between a column and its blocks: form protection unlocks the editor's
 * field by name, which must not come twice in a path.)
 */
class ColumnsBlock extends AbstractBlock implements ContainerBlockInterface
{
    /**
     * Layouts: relative widths of the columns.
     *
     * @var list<string>
     */
    public const LAYOUTS = ['1-1', '2-1', '1-2', '3-1', '1-3', '1-1-1', '1-1-1-1'];

    protected ?BlockRegistry $registry = null;

    protected ?BlockList $inner = null;

    /**
     * @inheritDoc
     */
    public function label(): string
    {
        return __d('crier', 'Columns');
    }

    /**
     * @inheritDoc
     */
    public function icon(): string
    {
        return 'layout-three-columns';
    }

    /**
     * @inheritDoc
     */
    public function fields(): array
    {
        return [
            'layout' => [
                'type' => 'select',
                'label' => __d('crier', 'Layout'),
                'options' => [
                    '1-1' => __d('crier', 'Two equal columns'),
                    '2-1' => __d('crier', 'Two columns, the left one wider (2/3 and 1/3)'),
                    '1-2' => __d('crier', 'Two columns, the right one wider (1/3 and 2/3)'),
                    '3-1' => __d('crier', 'Two columns, the left one much wider (3/4 and 1/4)'),
                    '1-3' => __d('crier', 'Two columns, the right one much wider (1/4 and 3/4)'),
                    '1-1-1' => __d('crier', 'Three equal columns'),
                    '1-1-1-1' => __d('crier', 'Four equal columns'),
                ],
                'default' => '1-1',
                'required' => true,
            ],
        ];
    }

    /**
     * @inheritDoc
     */
    public function setRegistry(BlockRegistry $registry): void
    {
        $this->registry = $registry;
        $this->inner = null;
    }

    /**
     * @inheritDoc
     */
    public function maxSlots(): int
    {
        return 4;
    }

    /**
     * @inheritDoc
     */
    public function normalize(array $data): array
    {
        $clean = parent::normalize($data);
        if (!in_array($clean['layout'], static::LAYOUTS, true)) {
            $clean['layout'] = '1-1';
        }
        $count = $this->count($clean);
        $columns = is_array($data['columns'] ?? null) ? array_values($data['columns']) : [];

        $slots = [];
        foreach ($columns as $index => $column) {
            $blocks = is_array($column) ? $column : [];
            // Columns beyond the layout go into the last one: nothing is lost.
            $slot = min($index, $count - 1);
            foreach ($this->inner()->normalize($blocks) as $block) {
                if (!$this->inner()->registry()->has($block['type']) && $this->isContainer($block['type'])) {
                    continue;
                }
                $slots[$slot][] = $block;
            }
        }

        return $this->withSlots($clean, array_map(fn(int $i): array => $slots[$i] ?? [], range(0, $count - 1)));
    }

    /**
     * @inheritDoc
     */
    public function validate(array $data): array
    {
        $errors = parent::validate($data);
        foreach ($this->slots($data) as $index => $blocks) {
            $blockErrors = $this->inner()->validate($blocks);
            if ($blockErrors !== []) {
                $errors['columns'][$index] = $blockErrors;
            }
        }

        return $errors;
    }

    /**
     * @inheritDoc
     */
    public function slots(array $data): array
    {
        $slots = [];
        $columns = is_array($data['columns'] ?? null) ? array_values($data['columns']) : [];
        foreach ($columns as $column) {
            $list = [];
            foreach (is_array($column) ? $column : [] as $block) {
                if (!is_array($block) || !is_string($block['type'] ?? null)) {
                    continue;
                }
                $list[] = [
                    'id' => is_string($block['id'] ?? null) ? $block['id'] : '',
                    'type' => $block['type'],
                    'data' => is_array($block['data'] ?? null) ? $block['data'] : [],
                ];
            }
            $slots[] = $list;
        }

        return $slots;
    }

    /**
     * @inheritDoc
     */
    public function withSlots(array $data, array $slots): array
    {
        $data['columns'] = $slots;

        return $data;
    }

    /**
     * @inheritDoc
     */
    public function slotPath(int $slot): string
    {
        return 'columns.' . $slot;
    }

    /**
     * @inheritDoc
     */
    public function html(array $data): string
    {
        return $this->wrap($data, array_map(
            fn(array $blocks): string => $this->inner()->html($blocks),
            $this->slots($data),
        ));
    }

    /**
     * @inheritDoc
     */
    public function wrap(array $data, array $slots): string
    {
        $layout = $this->string($data, 'layout');
        $layout = in_array($layout, static::LAYOUTS, true) ? $layout : '1-1';
        $html = '';
        foreach ($slots as $slot) {
            $html .= '<div class="crier-column">' . $slot . '</div>';
        }

        return '<div class="crier-columns crier-columns-' . $layout . '">' . $html . '</div>';
    }

    /**
     * @inheritDoc
     */
    public function text(array $data): string
    {
        $text = array_map(fn(array $blocks): string => $this->inner()->text($blocks), $this->slots($data));

        return implode("\n\n", array_filter($text, fn(string $part): bool => $part !== ''));
    }

    /**
     * Number of columns of a layout.
     *
     * @param array<string, mixed> $data Cleaned data
     * @return int
     */
    protected function count(array $data): int
    {
        return count(explode('-', $this->string($data, 'layout')));
    }

    /**
     * The blocks inside: every type around this one but containers.
     *
     * @return \Crier\Block\BlockList
     */
    protected function inner(): BlockList
    {
        return $this->inner ??= new BlockList(($this->registry ?? new BlockRegistry())->withoutContainers());
    }

    /**
     * Whether a type around this one holds blocks itself.
     *
     * @param string $type Block type
     * @return bool
     */
    protected function isContainer(string $type): bool
    {
        $registry = $this->registry ?? new BlockRegistry();

        return $registry->has($type) && $registry->get($type) instanceof ContainerBlockInterface;
    }
}
