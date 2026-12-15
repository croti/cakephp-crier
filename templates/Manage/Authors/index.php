<?php
/**
 * @var \Cake\View\View $this
 * @var iterable<\Crier\Model\Entity\Author> $authors
 * @var string $search
 * @var array<int, int> $postCounts
 */
use function Cake\Core\h;
use function Cake\I18n\__d;

echo $this->element('Crier.crier/manage/header', [
    'title' => __d('crier', 'Authors'),
    'actions' => $this->Html->link(__d('crier', 'New author'), ['action' => 'add'], ['class' => 'btn btn-primary']),
]);
echo $this->element('Crier.crier/manage/search', ['search' => $search, 'label' => __d('crier', 'Name contains')]);
?>
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col"><?= $this->Paginator->sort('Authors.name', __d('crier', 'Name')) ?></th>
                    <th scope="col"><?= __d('crier', 'Address') ?></th>
                    <th scope="col" class="text-end"><?= __d('crier', 'Posts') ?></th>
                    <th scope="col"><span class="visually-hidden"><?= __d('crier', 'Actions') ?></span></th>
                </tr>
            </thead>
            <tbody>
                <?php $empty = true; ?>
                <?php foreach ($authors as $author) :
                    $empty = false; ?>
                    <tr>
                        <td>
                            <?= $this->Html->link($author->name, ['action' => 'edit', $author->id], ['class' => 'fw-semibold']) ?>
                            <?php if (!$author->active) : ?>
                                <span class="badge text-bg-secondary"><?= __d('crier', 'Inactive') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="small text-body-secondary"><?= h($author->slug) ?></td>
                        <td class="text-end">
                            <?= $this->Html->link(
                                (string)($postCounts[$author->id] ?? 0),
                                ['controller' => 'Posts', 'action' => 'index', '?' => ['author' => $author->id]],
                            ) ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <?= $this->Html->link(__d('crier', 'Edit'), ['action' => 'edit', $author->id], ['class' => 'btn btn-sm btn-outline-secondary']) ?>
                            <?= $this->Form->postLink(
                                __d('crier', 'Delete'),
                                ['action' => 'delete', $author->id],
                                [
                                    'class' => 'btn btn-sm btn-outline-danger',
                                    'confirm' => __d('crier', 'Delete the author "{0}"? Their posts stay, without author.', $author->name),
                                ],
                            ) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($empty) : ?>
                    <tr>
                        <td colspan="4" class="text-center text-body-secondary py-4">
                            <?= $search !== '' ? __d('crier', 'No authors match.') : __d('crier', 'There are no authors yet.') ?>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?= $this->element('Crier.crier/manage/pagination') ?>
