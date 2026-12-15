<?php
/**
 * Block editor (BlockEditorHelper::control()).
 *
 * @var \Cake\View\View $this
 * @var string $field Field name
 * @var list<array{id: string, type: string, data: array<string, mixed>}> $blocks Stored blocks
 * @var \Crier\Block\BlockRegistry $registry Block types offered
 * @var string|false $label Heading
 * @var string|null $previewUrl Preview URL, null for none
 * @var string $placeholder Index placeholder of the templates
 */
use Crier\Block\ContainerBlockInterface;
use function Cake\Core\h;
use function Cake\I18n\__d;

$types = $registry->all();
// The field's name in the form (`blocks`, `page[blocks]`), for the script.
$parts = explode('.', $field);
$name = array_shift($parts) . implode('', array_map(fn(string $part): string => '[' . $part . ']', $parts));
?>
<div class="crier-editor" data-crier-editor data-crier-name="<?= h($name) ?>" data-crier-placeholder="<?= h($placeholder) ?>" data-crier-next="<?= count($blocks) ?>"
    data-crier-confirm="<?= h(__d('crier', 'Remove this block?')) ?>">
    <?php if ($label !== false) : ?>
        <div class="crier-editor-label"><?= h($label) ?></div>
    <?php endif; ?>
    <?php
    // The media dialog goes outside the card templates, which would copy it.
    foreach ($types as $block) {
        if (in_array('media', array_column($block->fields(), 'type'), true)) {
            echo $this->BlockEditor->mediaDialog();
            break;
        }
    }
    ?>
    <?php // Sent even when every card was removed, so an empty list is saved too. ?>
    <?= $this->Form->hidden($field, ['value' => '', 'id' => false]) ?>

    <div class="crier-editor-blocks" data-crier-list>
        <?php foreach ($blocks as $index => $stored) : ?>
            <?php if ($registry->has($stored['type'])) : ?>
                <?= $this->BlockEditor->card($field, $index, $stored['type'], $registry->get($stored['type']), $stored['data'], $stored['id']) ?>
            <?php else : ?>
                <div class="crier-card crier-card-unknown" data-crier-card>
                    <div class="crier-card-header">
                        <span class="crier-card-title"><?= h(__d('crier', 'Unknown block type "{0}"', $stored['type'])) ?></span>
                        <span class="crier-card-tools">
                            <button type="button" class="crier-tool crier-tool-remove" data-crier-action="remove" title="<?= h(__d('crier', 'Remove')) ?>" aria-label="<?= h(__d('crier', 'Remove')) ?>"><?= $this->element('Crier.crier/editor/icon', ['name' => 'x']) ?></button>
                        </span>
                    </div>
                    <div class="crier-card-body">
                        <p class="crier-card-note"><?= h(__d('crier', 'This type is not available here. The block will be dropped when you save.')) ?></p>
                    </div>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>

    <p class="crier-editor-empty" data-crier-empty<?= $blocks ? ' hidden' : '' ?>>
        <?= h(__d('crier', 'No blocks yet. Add the first one.')) ?>
    </p>

    <div class="crier-editor-bar" data-crier-home>
        <div class="crier-picker-wrap" data-crier-picker-wrap>
            <button type="button" class="crier-add-button" data-crier-picker-toggle aria-expanded="false">
                <?= $this->element('Crier.crier/editor/icon', ['name' => 'plus']) ?> <?= h(__d('crier', 'Add block')) ?>
            </button>
            <div class="crier-picker" data-crier-picker role="menu" aria-label="<?= h(__d('crier', 'Block types')) ?>" hidden>
                <?php foreach ($types as $type => $block) : ?>
                    <button type="button" class="crier-picker-item" role="menuitem" data-crier-add="<?= h($type) ?>"<?= $block instanceof ContainerBlockInterface ? ' data-crier-container' : '' ?>>
                        <i class="bi bi-<?= h($block->icon()) ?>" aria-hidden="true"></i>
                        <span><?= h($block->label()) ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($previewUrl !== null) : ?>
            <button type="submit" class="crier-preview-button" formaction="<?= h($previewUrl) ?>" formtarget="crier-preview"
                formnovalidate name="_crier_preview" value="<?= h($field) ?>">
                <?= h(__d('crier', 'Preview')) ?>
            </button>
        <?php endif; ?>
    </div>

    <?php foreach ($types as $type => $block) : ?>
        <template data-crier-template="<?= h($type) ?>"><?= $this->BlockEditor->card($field, $placeholder, $type, $block, $block->normalize([])) ?></template>
    <?php endforeach; ?>
</div>
