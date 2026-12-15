<?php
/**
 * Older and newer pages of a list.
 *
 * @var \Cake\View\View $this
 */
use function Cake\Core\h;
use function Cake\I18n\__d;

if (!$this->Paginator->hasPrev() && !$this->Paginator->hasNext()) {
    return;
}
$page = $this->Paginator->current();
$pages = $this->Paginator->total();
?>
<nav class="crier-pagination" aria-label="<?= h(__d('crier', 'Pages')) ?>">
    <?php if ($this->Paginator->hasNext()) : ?>
        <a class="crier-older" rel="next" href="<?= h($this->Paginator->generateUrl(['page' => $page + 1])) ?>">
            <?= __d('crier', '← Older posts') ?>
        </a>
    <?php endif; ?>
    <span class="crier-page-of"><?= __d('crier', 'Page {0} of {1}', $page, $pages) ?></span>
    <?php if ($this->Paginator->hasPrev()) : ?>
        <a class="crier-newer" rel="prev" href="<?= h($this->Paginator->generateUrl(['page' => $page - 1])) ?>">
            <?= __d('crier', 'Newer posts →') ?>
        </a>
    <?php endif; ?>
</nav>
