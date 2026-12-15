<?php
/**
 * Buttons to upload an image or choose one from the media library
 * (BlockEditorHelper::mediaPicker()). Shown once the script runs.
 *
 * @var \Cake\View\View $this
 * @var string|null $target Id of the text field for the address; null in a block card
 * @var string $label Label
 * @var string $input Hidden field for the image id (HTML), or empty
 */
use Cake\Core\Configure;
use function Cake\Core\h;
use function Cake\I18n\__d;

$types = (array)Configure::read('Crier.media.types', []);
?>
<div class="crier-media" data-crier-media<?= $target !== null ? ' data-crier-media-target="' . h($target) . '"' : '' ?> hidden>
    <?= $input ?>
    <?php if ($label !== '') : ?>
        <div class="crier-media-label"><?= h($label) ?></div>
    <?php endif; ?>
    <div class="crier-media-body">
        <img class="crier-media-preview" data-crier-media-preview alt="" hidden>
        <div class="crier-media-buttons">
            <button type="button" class="crier-media-button" data-crier-media-choose><?= h(__d('crier', 'Choose from the library')) ?></button>
            <button type="button" class="crier-media-button" data-crier-media-upload><?= h(__d('crier', 'Upload')) ?></button>
            <button type="button" class="crier-media-button crier-media-clear" data-crier-media-clear hidden><?= h(__d('crier', 'Remove image')) ?></button>
            <input type="file" data-crier-media-file accept="<?= h(implode(',', array_filter(array_keys($types), 'is_string'))) ?>" hidden>
        </div>
    </div>
    <div class="crier-media-status" data-crier-media-status role="status" aria-live="polite"></div>
</div>
