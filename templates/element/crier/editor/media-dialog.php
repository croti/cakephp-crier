<?php
/**
 * Dialog of the media library: search, upload, choose. One per page
 * (BlockEditorHelper::mediaDialog()); it sits inside the post form, so it
 * holds no form of its own and its fields have no names.
 *
 * @var \Cake\View\View $this
 * @var array{browse: string, upload: string, library: string} $urls
 * @var string $accept Accepted MIME types
 * @var string|null $csrfToken
 */
use function Cake\Core\h;
use function Cake\I18n\__d;

$texts = [
    'loading' => __d('crier', 'Loading…'),
    'empty' => __d('crier', 'No images yet. Upload the first one.'),
    'nothing' => __d('crier', 'No images match.'),
    'failed' => __d('crier', 'Something went wrong. Please try again.'),
    'uploading' => __d('crier', 'Uploading {0}…'),
    'uploaded' => __d('crier', '{0} is uploaded.'),
];
$textAttributes = '';
foreach ($texts as $key => $text) {
    $textAttributes .= sprintf(' data-text-%s="%s"', $key, h($text));
}
?>
<dialog class="crier-media-dialog" data-crier-media-dialog aria-labelledby="crier-media-dialog-title"
    data-browse="<?= h($urls['browse']) ?>" data-upload="<?= h($urls['upload']) ?>" data-csrf="<?= h((string)$csrfToken) ?>"
   <?= $textAttributes ?>>
    <div class="crier-media-dialog-head">
        <h2 class="crier-media-dialog-title" id="crier-media-dialog-title"><?= h(__d('crier', 'Media library')) ?></h2>
        <button type="button" class="crier-tool" data-crier-media-close title="<?= h(__d('crier', 'Close')) ?>" aria-label="<?= h(__d('crier', 'Close')) ?>"><?= $this->element('Crier.crier/editor/icon', ['name' => 'x']) ?></button>
    </div>
    <div class="crier-media-dialog-tools">
        <input type="search" class="crier-media-search" data-crier-media-search placeholder="<?= h(__d('crier', 'Search by name or text')) ?>"
            aria-label="<?= h(__d('crier', 'Search by name or text')) ?>">
        <label class="crier-media-button">
            <?= h(__d('crier', 'Upload')) ?>
            <input type="file" data-crier-media-dialog-file accept="<?= h($accept) ?>" multiple hidden>
        </label>
        <a class="crier-media-manage" href="<?= h($urls['library']) ?>" target="_blank"><?= h(__d('crier', 'Manage the library')) ?></a>
    </div>
    <div class="crier-media-dialog-status" data-crier-media-dialog-status role="status" aria-live="polite"></div>
    <div class="crier-media-grid" data-crier-media-grid></div>
    <div class="crier-media-dialog-foot">
        <button type="button" class="crier-media-button" data-crier-media-more hidden><?= h(__d('crier', 'Show more')) ?></button>
    </div>
</dialog>
