<?php
/**
 * @var \Cake\View\View $this
 * @var iterable<\Crier\Model\Entity\Medium> $media
 * @var string $search
 * @var string $accept Accepted MIME types
 */
use Cake\Core\Configure;
use Cake\I18n\Number;
use function Cake\Core\h;
use function Cake\I18n\__d;

echo $this->element('Crier.crier/manage/header', ['title' => __d('crier', 'Media')]);
$this->Html->css('Crier.crier-editor', ['block' => true]);
?>
<div class="card mb-4">
    <div class="card-body">
        <?= $this->Form->create(null, ['url' => ['action' => 'add'], 'type' => 'file', 'class' => 'd-flex flex-wrap align-items-end gap-3']) ?>
        <div class="flex-grow-1">
            <?= $this->Form->control('files[]', [
                'type' => 'file',
                'multiple' => true,
                'accept' => $accept,
                'label' => ['text' => __d('crier', 'Upload images'), 'class' => 'form-label'],
                'class' => 'form-control',
                'id' => 'crier-media-files',
                'templates' => ['inputContainer' => '{{content}}'],
            ]) ?>
            <div class="form-text">
                <?= h(__d(
                    'crier',
                    'JPG, PNG, GIF or WebP, at most {0} each.',
                    Number::toReadableSize((int)Configure::read('Crier.media.maxSize')),
                )) ?>
            </div>
        </div>
        <div class="mb-4"><?= $this->Form->button(__d('crier', 'Upload'), ['class' => 'btn btn-primary']) ?></div>
        <?= $this->Form->end() ?>
    </div>
</div>
<?= $this->element('Crier.crier/manage/search', ['search' => $search, 'label' => __d('crier', 'Name or text contains')]) ?>
<?php $empty = true; ?>
<div class="crier-library">
    <?php foreach ($media as $medium) :
        $empty = false; ?>
        <div class="crier-library-item card">
            <a href="<?= h($this->Url->build(['action' => 'edit', $medium->id])) ?>" class="crier-library-thumb">
                <img src="<?= h($medium->thumbUrl()) ?>" alt="<?= h((string)$medium->alt) ?>" loading="lazy">
            </a>
            <div class="card-body p-2">
                <div class="crier-library-name text-truncate" title="<?= h($medium->name) ?>">
                    <?= $this->Html->link($medium->name, ['action' => 'edit', $medium->id]) ?>
                </div>
                <div class="small text-body-secondary">
                    <?= $medium->width && $medium->height ? h($medium->width . ' × ' . $medium->height) . ' · ' : '' ?><?= h(Number::toReadableSize($medium->filesize)) ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php if ($empty) : ?>
    <p class="text-center text-body-secondary py-4">
        <?= $search !== '' ? h(__d('crier', 'No images match.')) : h(__d('crier', 'No images yet. Upload the first one.')) ?>
    </p>
<?php endif; ?>
<?= $this->element('Crier.crier/manage/pagination') ?>
