<?php
/**
 * One block in the editor.
 *
 * @var \Cake\View\View $this
 * @var string $field Field name
 * @var string $index Position (or the template placeholder)
 * @var string $type Block type
 * @var \Crier\Block\BlockInterface $block Block type object
 * @var array<string, mixed> $data Block data
 * @var string $id Block id, empty for new blocks
 */
use Crier\Block\ContainerBlockInterface;
use function Cake\Core\h;
use function Cake\I18n\__d;

$prefix = $field . '.' . $index;
$fields = $block->fields();
$invalid = false;
foreach (array_keys($fields) as $name) {
    $invalid = $invalid || $this->Form->isFieldError($prefix . '.data.' . $name);
}
$tools = [
    'up' => ['up', __d('crier', 'Move up')],
    'down' => ['down', __d('crier', 'Move down')],
    'insert' => ['plus', __d('crier', 'Add block below')],
    'duplicate' => ['copy', __d('crier', 'Duplicate')],
    'collapse' => ['chevron', __d('crier', 'Collapse')],
    'remove' => ['x', __d('crier', 'Remove')],
];
?>
<div class="crier-card<?= $invalid ? ' crier-card-invalid' : '' ?><?= $block instanceof ContainerBlockInterface ? ' crier-card-container' : '' ?>" data-crier-card data-crier-type="<?= h($type) ?>"<?= $block instanceof ContainerBlockInterface ? ' data-crier-container' : '' ?>>
    <?= $this->Form->hidden($prefix . '.type', ['value' => $type, 'id' => false]) ?>
    <?= $this->Form->hidden($prefix . '.id', ['value' => $id, 'id' => false]) ?>
    <div class="crier-card-header">
        <span class="crier-card-handle" data-crier-handle title="<?= h(__d('crier', 'Drag to move')) ?>" aria-hidden="true"><?= $this->element('Crier.crier/editor/icon', ['name' => 'grip']) ?></span>
        <span class="crier-card-title">
            <i class="bi bi-<?= h($block->icon()) ?>" aria-hidden="true"></i>
            <?= h($block->label()) ?>
        </span>
        <span class="crier-card-summary" data-crier-summary></span>
        <span class="crier-card-tools">
            <?php foreach ($tools as $action => [$icon, $title]) : ?>
                <button type="button" class="crier-tool crier-tool-<?= $action ?>" data-crier-action="<?= $action ?>"
                    title="<?= h($title) ?>" aria-label="<?= h($title) ?>"<?= $action === 'collapse' ? ' aria-expanded="true"' : '' ?>><?= $this->element('Crier.crier/editor/icon', ['name' => $icon]) ?></button>
            <?php endforeach; ?>
        </span>
    </div>
    <div class="crier-card-body">
        <?php if ($fields === []) : ?>
            <p class="crier-card-note"><?= h(__d('crier', 'This block has no settings.')) ?></p>
        <?php endif; ?>
        <?php foreach ($fields as $name => $definition) :
            if (($definition['type'] ?? null) === 'hidden') {
                continue;
            } ?>
            <div class="crier-field crier-field-<?= h((string)($definition['type'] ?? 'text')) ?>" data-crier-field="<?= h($name) ?>">
                <?= $this->BlockEditor->fieldControl($field, $index, $name, $definition, $data[$name] ?? null) ?>
            </div>
        <?php endforeach; ?>
        <?php if ($block instanceof ContainerBlockInterface) : ?>
            <?= $this->BlockEditor->slots($field, $index, $block, $data) ?>
        <?php endif; ?>
    </div>
</div>
