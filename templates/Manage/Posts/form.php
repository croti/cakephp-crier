<?php
/**
 * @var \Cake\View\View $this
 * @var \Crier\Model\Entity\Post $post
 * @var array<int, string> $categories
 * @var array<int, string> $authors
 * @var string|false|null $authorEmpty
 * @var array{latest: list<\Crier\Model\Entity\Revision>, count: int}|null $revisions
 * @var \Crier\Model\Entity\Autosave|null $autosave Automatic save to offer
 */
use Crier\Comment\CommentConfig;
use Crier\Model\Enum\PostStatus;
use function Cake\Core\h;
use function Cake\I18n\__d;
use function Cake\I18n\__dn;

$title = $post->isNew() ? __d('crier', 'New post') : (string)$post->getOriginal('title');
echo $this->element('Crier.crier/manage/header', [
    'title' => $title,
    'crumbs' => [[$title]],
]);
$field = fn(string $name, array $options): string => $this->element('Crier.crier/manage/field', ['field' => $name, 'options' => $options]);
?>
<?php if (($autosave ?? null) !== null) : ?>
    <?php
    $here = $post->isNew() ? ['action' => 'add'] : ['action' => 'edit', $post->id];
    $later = !$post->isNew() && $post->modified !== null && $autosave->modified !== null
        && $post->modified->greaterThan($autosave->modified);
    ?>
    <div class="alert alert-info d-flex flex-wrap align-items-center gap-2 crier-autosave-notice">
        <span class="me-auto">
            <?= h(__d(
                'crier',
                'There is an automatic save of {0} with changes that are not saved.',
                $autosave->modified?->i18nFormat() ?? '',
            )) ?>
            <?php if ($later) : ?>
                <?= h(__d('crier', 'The post was saved after it.')) ?>
            <?php endif; ?>
        </span>
        <?= $this->Html->link(
            __d('crier', 'Restore'),
            $here + ['?' => ['autosave' => 'restore']],
            ['class' => 'btn btn-sm btn-primary'],
        ) ?>
        <?= $this->Form->postLink(
            __d('crier', 'Discard'),
            $here + ['?' => ['autosave' => 'discard']],
            ['class' => 'btn btn-sm btn-outline-secondary', 'confirm' => __d('crier', 'Discard the automatic save?')],
        ) ?>
    </div>
<?php endif; ?>
<?= $this->Form->create($post, $this->Crier->autosaveOptions(['class' => 'crier-post-form', 'novalidate' => true])) ?>
<div class="row g-4">
    <div class="col-lg-8">
        <?= $field('title', [
            'label' => __d('crier', 'Title'),
            'class' => 'form-control form-control-lg',
            'required' => false,
        ]) ?>
        <?= $field('slug', [
            'label' => __d('crier', 'Address'),
            'help' => __d('crier', 'Lowercase letters, digits and hyphens. Made from the title when empty.'),
            'required' => false,
        ]) ?>
        <?= $field('teaser', [
            'type' => 'textarea',
            'rows' => 3,
            'label' => __d('crier', 'Teaser'),
            'help' => __d('crier', 'A few sentences for lists and feeds.'),
        ]) ?>
        <?= $this->BlockEditor->control('blocks') ?>
    </div>
    <div class="col-lg-4">
        <div class="card mb-4">
            <div class="card-header d-flex align-items-center justify-content-between">
                <span class="fw-semibold"><?= __d('crier', 'Publishing') ?></span>
                <?php if (!$post->isNew()) : ?>
                    <?= $this->element('Crier.crier/manage/state', ['post' => $post]) ?>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?= $field('status', [
                    'type' => 'select',
                    'label' => __d('crier', 'Status'),
                    'options' => PostStatus::options(),
                    'value' => $post->status instanceof PostStatus ? $post->status->value : $post->status,
                ]) ?>
                <?= $field('published', [
                    'type' => 'datetime',
                    'label' => __d('crier', 'Publication date'),
                    'help' => __d('crier', 'Empty: the time of publishing. A date ahead: the post appears then.'),
                    'step' => 60,
                ]) ?>
                <div class="d-flex flex-wrap gap-2">
                    <?= $this->Form->button(__d('crier', 'Save'), ['class' => 'btn btn-primary']) ?>
                    <?= $this->Html->link(__d('crier', 'Back to the list'), ['action' => 'index'], ['class' => 'btn btn-link']) ?>
                </div>
                <?= $this->Crier->autosaveStatus() ?>
                <?php $public = !$post->isNew() && !$post->isDirty() && $post->isVisible() ? $this->Crier->postUrl($post) : null; ?>
                <?php if ($public !== null) : ?>
                    <p class="small mt-3 mb-0">
                        <?= $this->Crier->link(__d('crier', 'View on the blog'), $public, ['target' => '_blank']) ?>
                    </p>
                <?php endif; ?>
            </div>
        </div>
        <?php if (($revisions ?? null) !== null) : ?>
            <div class="card mb-4">
                <div class="card-header fw-semibold d-flex justify-content-between align-items-center">
                    <span><?= __d('crier', 'Versions') ?></span>
                    <span class="badge text-bg-light"><?= (int)$revisions['count'] ?></span>
                </div>
                <?php if ($revisions['latest'] === []) : ?>
                    <div class="card-body small text-body-secondary"><?= __d('crier', 'There are no versions yet; the next save keeps one.') ?></div>
                <?php else : ?>
                    <ul class="list-group list-group-flush small">
                        <?php foreach ($revisions['latest'] as $revision) : ?>
                            <li class="list-group-item">
                                <?= $this->Html->link(
                                    h($revision->modified?->i18nFormat() ?? '#' . $revision->id),
                                    ['action' => 'compare', $post->id, $revision->id],
                                    ['escape' => false],
                                ) ?>
                                <?php if ($revision->user_name) : ?>
                                    <span class="text-body-secondary">· <?= h($revision->user_name) ?></span>
                                <?php endif; ?>
                                <div class="text-body-secondary"><?= h($this->Crier->revisionSummary($revision)) ?></div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <div class="card-body py-2">
                        <?= $this->Html->link(__d('crier', 'All versions'), ['action' => 'revisions', $post->id], ['class' => 'small']) ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if (CommentConfig::enabled()) : ?>
            <div class="card mb-4">
                <div class="card-header fw-semibold"><?= __d('crier', 'Comments') ?></div>
                <div class="card-body">
                    <?= $field('comments_open', [
                        'type' => 'checkbox',
                        'label' => __d('crier', 'Allow comments'),
                    ]) ?>
                    <?php if (($commentCount ?? null) !== null && $this->Crier->may(['controller' => 'Comments', 'action' => 'index'])) : ?>
                        <p class="small mb-0">
                            <?= $this->Html->link(
                                __dn('crier', '{0} comment', '{0} comments', $commentCount, $commentCount),
                                ['controller' => 'Comments', 'action' => 'index', '?' => ['post' => $post->id, 'status' => 'all']],
                            ) ?>
                        </p>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
        <div class="card mb-4">
            <div class="card-header fw-semibold"><?= __d('crier', 'Sorting') ?></div>
            <div class="card-body">
                <?= $field('category_id', [
                    'label' => __d('crier', 'Category'),
                    'options' => $categories,
                    'empty' => __d('crier', '(none)'),
                ]) ?>
                <?= $field('author_id', [
                    'label' => __d('crier', 'Author'),
                    'options' => $authors,
                    'empty' => $authorEmpty ?? __d('crier', '(none)'),
                ]) ?>
                <?= $field('tag_string', $this->Crier->tagInputOptions([
                    'label' => __d('crier', 'Tags'),
                    'help' => __d('crier', 'Separated by commas. New tags are created.'),
                ])) ?>
            </div>
        </div>
        <div class="card mb-4">
            <div class="card-header fw-semibold"><?= __d('crier', 'Search engines and sharing') ?></div>
            <div class="card-body">
                <?= $field('cover_image', [
                    'type' => 'text',
                    'inputmode' => 'url',
                    'id' => 'crier-cover-image',
                    'label' => __d('crier', 'Cover image'),
                    'placeholder' => __d('crier', 'https://… or /…'),
                ]) ?>
                <?= $this->BlockEditor->mediaPicker(['target' => 'crier-cover-image']) ?>
                <?= $field('meta_description', [
                    'type' => 'textarea',
                    'rows' => 3,
                    'maxlength' => 300,
                    'label' => __d('crier', 'Description for search engines'),
                    'help' => __d('crier', 'Empty: the teaser.'),
                ]) ?>
            </div>
        </div>
    </div>
</div>
<?= $this->Form->end() ?>
<?php if (!$post->isNew()) : ?>
    <div class="mt-2">
        <?= $this->Form->postLink(
            __d('crier', 'Delete post'),
            ['action' => 'delete', $post->id],
            ['class' => 'btn btn-sm btn-outline-danger', 'confirm' => __d('crier', 'Delete the post "{0}"?', $post->title)],
        ) ?>
    </div>
<?php endif; ?>
