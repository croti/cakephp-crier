<?php
/**
 * @var \Cake\View\View $this
 * @var iterable<\Crier\Model\Entity\Tag> $tags
 * @var string $search
 */
use function Cake\Core\h;
use function Cake\I18n\__d;

echo $this->element('Crier.crier/manage/header', [
    'title' => __d('crier', 'Tags'),
    'actions' => $this->Html->link(__d('crier', 'New tag'), ['action' => 'add'], ['class' => 'btn btn-primary']),
]);
echo $this->element('Crier.crier/manage/search', ['search' => $search, 'label' => __d('crier', 'Name contains')]);
?>
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col"><?= $this->Paginator->sort('Tags.name', __d('crier', 'Name')) ?></th>
                    <th scope="col"><?= __d('crier', 'Address') ?></th>
                    <th scope="col" class="text-end"><?= $this->Paginator->sort('post_count', __d('crier', 'Posts'), ['direction' => 'desc']) ?></th>
                    <th scope="col"><span class="visually-hidden"><?= __d('crier', 'Actions') ?></span></th>
                </tr>
            </thead>
            <tbody>
                <?php $empty = true; ?>
                <?php foreach ($tags as $tag) :
                    $empty = false; ?>
                    <tr>
                        <td><?= $this->Html->link($tag->name, ['action' => 'edit', $tag->id], ['class' => 'fw-semibold']) ?></td>
                        <td class="small text-body-secondary"><?= h($tag->slug) ?></td>
                        <td class="text-end">
                            <?= $this->Html->link(
                                (string)(int)$tag->get('post_count'),
                                ['controller' => 'Posts', 'action' => 'index', '?' => ['tag' => $tag->id]],
                            ) ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <?= $this->Html->link(__d('crier', 'Edit'), ['action' => 'edit', $tag->id], ['class' => 'btn btn-sm btn-outline-secondary']) ?>
                            <?= $this->Form->postLink(
                                __d('crier', 'Delete'),
                                ['action' => 'delete', $tag->id],
                                [
                                    'class' => 'btn btn-sm btn-outline-danger',
                                    'confirm' => __d('crier', 'Delete the tag "{0}"? Its posts stay.', $tag->name),
                                ],
                            ) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($empty) : ?>
                    <tr>
                        <td colspan="4" class="text-center text-body-secondary py-4">
                            <?= $search !== '' ? __d('crier', 'No tags match.') : __d('crier', 'There are no tags yet.') ?>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?= $this->element('Crier.crier/manage/pagination') ?>
