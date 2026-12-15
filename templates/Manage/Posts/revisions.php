<?php
/**
 * The saved versions of a post.
 *
 * @var \Cake\View\View $this
 * @var \Crier\Model\Entity\Post $post
 * @var list<\Crier\Model\Entity\Revision> $revisions Newest first
 */
use function Cake\Core\h;
use function Cake\I18n\__d;

$title = __d('crier', 'Versions of {0}', $post->title);
echo $this->element('Crier.crier/manage/header', [
    'title' => $title,
    'crumbs' => [
        [__d('crier', 'Posts'), ['action' => 'index']],
        [$post->title, ['action' => 'edit', $post->id]],
        [__d('crier', 'Versions')],
    ],
    'actions' => $this->Html->link(__d('crier', 'Back to the post'), ['action' => 'edit', $post->id], ['class' => 'btn btn-outline-secondary']),
]);
?>
<p class="text-body-secondary small">
    <?= __d('crier', 'Every save keeps a version; saves within a few minutes count as one. Restoring brings back title, teaser, content, category, tags, cover image and description; address, status, date and author stay.') ?>
</p>
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col"><?= __d('crier', 'Version') ?></th>
                    <th scope="col"><?= __d('crier', 'Saved') ?></th>
                    <th scope="col"><?= __d('crier', 'By') ?></th>
                    <th scope="col"><?= __d('crier', 'Changes') ?></th>
                    <th scope="col"><span class="visually-hidden"><?= __d('crier', 'Actions') ?></span></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($revisions as $index => $revision) : ?>
                    <tr>
                        <td class="text-nowrap">
                            #<?= (int)$revision->id ?>
                            <?php if ($index === 0) : ?>
                                <span class="badge text-bg-success ms-1"><?= __d('crier', 'Current') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="small text-nowrap"><?= h($revision->modified?->i18nFormat() ?? '') ?></td>
                        <td class="small"><?= h($revision->user_name ?? '–') ?></td>
                        <td class="small"><?= h($this->Crier->revisionSummary($revision)) ?></td>
                        <td class="text-end text-nowrap">
                            <?= $this->Html->link(
                                __d('crier', 'Compare'),
                                ['action' => 'compare', $post->id, $revision->id],
                                ['class' => 'btn btn-sm btn-outline-secondary'],
                            ) ?>
                            <?php if ($index > 0) : ?>
                                <?= $this->Form->postLink(__d('crier', 'Restore'), ['action' => 'restore', $post->id, $revision->id], [
                                    'class' => 'btn btn-sm btn-outline-primary',
                                    'confirm' => __d('crier', 'Restore the content of version #{0}? The current state stays as a version.', $revision->id),
                                ]) ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($revisions === []) : ?>
                    <tr>
                        <td colspan="5" class="text-center text-body-secondary py-4"><?= __d('crier', 'There are no versions yet; the next save keeps one.') ?></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
