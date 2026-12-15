<?php
/**
 * @var \Cake\View\View $this
 * @var \Crier\Model\Entity\Tag $tag
 */
use function Cake\I18n\__d;

$title = $tag->isNew() ? __d('crier', 'New tag') : (string)$tag->getOriginal('name');
echo $this->element('Crier.crier/manage/header', [
    'title' => $title,
    'crumbs' => [[__d('crier', 'Tags'), ['action' => 'index']], [$title]],
]);
$field = fn(string $name, array $options): string => $this->element('Crier.crier/manage/field', ['field' => $name, 'options' => $options]);
?>
<div class="card" style="max-width: 40rem;">
    <div class="card-body">
        <?= $this->Form->create($tag, ['novalidate' => true]) ?>
        <?= $field('name', ['label' => __d('crier', 'Name'), 'required' => false]) ?>
        <?= $field('slug', [
            'label' => __d('crier', 'Address'),
            'help' => __d('crier', 'Lowercase letters, digits and hyphens. Made from the name when empty.'),
            'required' => false,
        ]) ?>
        <?= $this->Form->button(__d('crier', 'Save'), ['class' => 'btn btn-primary']) ?>
        <?= $this->Html->link(__d('crier', 'Cancel'), ['action' => 'index'], ['class' => 'btn btn-link']) ?>
        <?= $this->Form->end() ?>
    </div>
</div>
