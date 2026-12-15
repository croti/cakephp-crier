<?php
/**
 * @var \Cake\View\View $this
 * @var \Crier\Model\Entity\Category $category
 * @var array<int, string> $parents
 */
use function Cake\I18n\__d;

$title = $category->isNew() ? __d('crier', 'New category') : (string)$category->getOriginal('name');
echo $this->element('Crier.crier/manage/header', [
    'title' => $title,
    'crumbs' => [[__d('crier', 'Categories'), ['action' => 'index']], [$title]],
]);
$field = fn(string $name, array $options): string => $this->element('Crier.crier/manage/field', ['field' => $name, 'options' => $options]);
?>
<div class="card" style="max-width: 40rem;">
    <div class="card-body">
        <?= $this->Form->create($category, ['novalidate' => true]) ?>
        <?= $field('name', ['label' => __d('crier', 'Name'), 'required' => false]) ?>
        <?= $field('slug', [
            'label' => __d('crier', 'Address'),
            'help' => __d('crier', 'Lowercase letters, digits and hyphens. Made from the name when empty.'),
            'required' => false,
        ]) ?>
        <?= $field('parent_id', [
            'label' => __d('crier', 'Parent category'),
            'options' => $parents,
            'empty' => __d('crier', '(none: top level)'),
        ]) ?>
        <?= $field('description', ['type' => 'textarea', 'rows' => 3, 'label' => __d('crier', 'Description')]) ?>
        <?= $field('active', [
            'type' => 'checkbox',
            'label' => __d('crier', 'Visible on the blog'),
        ]) ?>
        <?= $this->Form->button(__d('crier', 'Save'), ['class' => 'btn btn-primary']) ?>
        <?= $this->Html->link(__d('crier', 'Cancel'), ['action' => 'index'], ['class' => 'btn btn-link']) ?>
        <?= $this->Form->end() ?>
    </div>
</div>
