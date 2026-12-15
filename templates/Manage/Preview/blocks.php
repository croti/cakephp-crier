<?php
/**
 * Preview of unsaved blocks.
 *
 * @var \Cake\View\View $this
 * @var list<array{id: string, type: string, data: array<string, mixed>}> $blocks
 * @var array<int, array<string, mixed>> $errors
 * @var string $title
 */
use function Cake\Core\h;
use function Cake\I18n\__d;
use function Cake\I18n\__dn;

$this->assign('title', $title !== '' ? __d('crier', 'Preview: {0}', $title) : __d('crier', 'Preview'));
?>
<div class="crier-preview">
    <p class="crier-preview-note" role="status">
        <?= h(__d('crier', 'Preview – not saved. Close this tab to go back to the editor.')) ?>
    </p>
    <?php if ($errors) : ?>
        <p class="crier-preview-errors" role="alert">
            <?= h(__dn('crier', '{0} block has errors; it may look incomplete.', '{0} blocks have errors; they may look incomplete.', count($errors), count($errors))) ?>
        </p>
    <?php endif; ?>
    <article class="crier-post">
        <?php if ($title !== '') : ?>
            <h1 class="crier-post-title"><?= h($title) ?></h1>
        <?php endif; ?>
        <?= $this->Crier->blocks($blocks) ?>
    </article>
</div>
