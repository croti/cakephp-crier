<?php
/**
 * @var \Cake\View\View $this
 * @var \Crier\Model\Entity\Author $author
 * @var array<int|string, string> $accounts
 */
use function Cake\I18n\__d;

$title = $author->isNew() ? __d('crier', 'New author') : (string)$author->getOriginal('name');
echo $this->element('Crier.crier/manage/header', [
    'title' => $title,
    'crumbs' => [[__d('crier', 'Authors'), ['action' => 'index']], [$title]],
]);
$field = fn(string $name, array $options): string => $this->element('Crier.crier/manage/field', ['field' => $name, 'options' => $options]);
?>
<div class="card" style="max-width: 40rem;">
    <div class="card-body">
        <?= $this->Form->create($author, ['novalidate' => true]) ?>
        <?= $field('name', ['label' => __d('crier', 'Name'), 'required' => false]) ?>
        <?= $field('slug', [
            'label' => __d('crier', 'Address'),
            'help' => __d('crier', 'Lowercase letters, digits and hyphens. Made from the name when empty.'),
            'required' => false,
        ]) ?>
        <?= $field('bio', ['type' => 'textarea', 'rows' => 4, 'label' => __d('crier', 'About the author')]) ?>
        <?= $field('avatar', [
            'type' => 'text',
            'inputmode' => 'url',
            'label' => __d('crier', 'Picture'),
            'placeholder' => __d('crier', 'https://… or /…'),
        ]) ?>
        <?php if (!empty($accounts)) : ?>
            <?= $field('user_id', [
                'label' => __d('crier', 'User account'),
                'options' => $accounts,
                'empty' => __d('crier', '(none)'),
                'help' => __d('crier', 'The user writes as this author; new posts of the user get this author.'),
            ]) ?>
        <?php endif; ?>
        <?= $field('active', [
            'type' => 'checkbox',
            'label' => __d('crier', 'Active: can be chosen for posts'),
        ]) ?>
        <?= $this->Form->button(__d('crier', 'Save'), ['class' => 'btn btn-primary']) ?>
        <?= $this->Html->link(__d('crier', 'Cancel'), ['action' => 'index'], ['class' => 'btn btn-link']) ?>
        <?= $this->Form->end() ?>
    </div>
</div>
