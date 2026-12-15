<?php
/**
 * The slots of a container block in the editor: one list of cards per
 * column. Columns beyond the layout stay hidden until it asks for them.
 *
 * @var \Cake\View\View $this
 * @var \Crier\Block\ContainerBlockInterface $block Container type
 * @var array<string, mixed> $data Its data
 * @var list<list<array{id: string, type: string, data: array<string, mixed>}>> $slots Blocks per slot
 * @var array<int, string> $paths Field path of each slot's blocks
 * @var \Crier\Block\BlockRegistry $registry Block types allowed inside
 */
use function Cake\Core\h;
use function Cake\I18n\__d;

$layout = is_string($data['layout'] ?? null) ? $data['layout'] : '1-1';
$count = max(1, count($slots));
?>
<div class="crier-slots crier-columns-<?= h($layout) ?>" data-crier-slots>
    <?php foreach ($paths as $slot => $path) :
        $parts = explode('.', $path);
        $name = array_shift($parts) . implode('', array_map(fn(string $part): string => '[' . $part . ']', $parts));
        ?>
        <div class="crier-slot" data-crier-slot="<?= $slot ?>" data-crier-slot-name="<?= h($name) ?>"<?= $slot >= $count ? ' hidden' : '' ?>>
            <div class="crier-slot-title"><?= h(__d('crier', 'Column {0}', $slot + 1)) ?></div>
            <div class="crier-slot-blocks" data-crier-slot-list>
                <?php foreach ($slots[$slot] ?? [] as $index => $stored) : ?>
                    <?php if ($registry->has($stored['type'])) : ?>
                        <?= $this->BlockEditor->card($path, $index, $stored['type'], $registry->get($stored['type']), $stored['data'], $stored['id']) ?>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
            <button type="button" class="crier-slot-add" data-crier-action="add-in-slot">
                <?= $this->element('Crier.crier/editor/icon', ['name' => 'plus']) ?> <?= h(__d('crier', 'Add block')) ?>
            </button>
        </div>
    <?php endforeach; ?>
</div>
