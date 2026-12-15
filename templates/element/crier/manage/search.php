<?php
/**
 * Search box above a list (GET parameter `q`).
 *
 * @var \Cake\View\View $this
 * @var string $search Current search text
 * @var string $label Label of the box
 */
use function Cake\I18n\__d;
?>
<?= $this->Form->create(null, ['type' => 'get', 'class' => 'crier-search row g-2 align-items-end mb-3']) ?>
    <div class="col-sm-6 col-lg-4">
        <?= $this->Form->control('q', [
            'label' => ['text' => $label, 'class' => 'form-label small'],
            'class' => 'form-control form-control-sm',
            'type' => 'search',
            'value' => $search,
            'required' => false,
            'templates' => ['inputContainer' => '{{content}}'],
        ]) ?>
    </div>
    <div class="col-auto d-flex gap-2">
        <?= $this->Form->button(__d('crier', 'Search'), ['class' => 'btn btn-sm btn-outline-primary']) ?>
        <?php if ($search !== '') : ?>
            <?= $this->Html->link(__d('crier', 'Reset'), ['action' => 'index'], ['class' => 'btn btn-sm btn-link']) ?>
        <?php endif; ?>
    </div>
<?= $this->Form->end() ?>
