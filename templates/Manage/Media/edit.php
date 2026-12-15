<?php
/**
 * @var \Cake\View\View $this
 * @var \Crier\Model\Entity\Medium $medium
 */
use Cake\I18n\Number;
use function Cake\Core\h;
use function Cake\I18n\__d;

$title = (string)$medium->getOriginal('name');
echo $this->element('Crier.crier/manage/header', [
    'title' => $title,
    'crumbs' => [[__d('crier', 'Media'), ['action' => 'index']], [$title]],
]);
$field = fn(string $name, array $options): string => $this->element('Crier.crier/manage/field', ['field' => $name, 'options' => $options]);
$original = $medium->url(null, true);
?>
<div class="row g-4">
    <div class="col-lg-7">
        <figure class="mb-0">
            <img src="<?= h($medium->displayUrl()) ?>" alt="<?= h((string)$medium->alt) ?>" class="img-fluid rounded border"
                <?= $medium->width && $medium->height ? 'width="' . $medium->width . '" height="' . $medium->height . '"' : '' ?>>
        </figure>
    </div>
    <div class="col-lg-5">
        <div class="card mb-4">
            <div class="card-body">
                <?= $this->Form->create($medium, ['novalidate' => true]) ?>
                <?= $field('name', ['label' => __d('crier', 'Name'), 'required' => false]) ?>
                <?= $field('alt', [
                    'label' => __d('crier', 'Alternative text'),
                    'help' => __d('crier', 'Describes the image for people who cannot see it. Filled into image blocks that leave it empty.'),
                ]) ?>
                <?= $this->Form->button(__d('crier', 'Save'), ['class' => 'btn btn-primary']) ?>
                <?= $this->Html->link(__d('crier', 'Back to the library'), ['action' => 'index'], ['class' => 'btn btn-link']) ?>
                <?= $this->Form->end() ?>
            </div>
        </div>
        <dl class="crier-facts small">
            <dt><?= h(__d('crier', 'Address')) ?></dt>
            <dd><a href="<?= h($original) ?>" target="_blank" class="text-break"><?= h($original) ?></a></dd>
            <dt><?= h(__d('crier', 'Type')) ?></dt>
            <dd><?= h($medium->mime) ?>, <?= h(Number::toReadableSize($medium->filesize)) ?></dd>
            <?php if ($medium->width && $medium->height) : ?>
                <dt><?= h(__d('crier', 'Size')) ?></dt>
                <dd><?= h($medium->width . ' × ' . $medium->height) ?> px</dd>
            <?php endif; ?>
            <dt><?= h(__d('crier', 'Smaller copies')) ?></dt>
            <dd>
                <?php $copies = $medium->copies(); ?>
                <?= $copies === []
                    ? h(__d('crier', 'none'))
                    : h(implode(', ', array_map(fn(array $copy): string => $copy['width'] . ' × ' . $copy['height'], $copies))) ?>
            </dd>
            <dt><?= h(__d('crier', 'Uploaded')) ?></dt>
            <dd><?= $medium->created ? h($medium->created->i18nFormat()) : '–' ?></dd>
        </dl>
        <?= $this->Form->postLink(
            __d('crier', 'Delete image'),
            ['action' => 'delete', $medium->id],
            [
                'class' => 'btn btn-sm btn-outline-danger',
                'confirm' => __d('crier', 'Delete the image "{0}"? Posts that show it lose the image.', $medium->name),
            ],
        ) ?>
    </div>
</div>
