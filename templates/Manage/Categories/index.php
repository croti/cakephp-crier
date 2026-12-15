<?php
/**
 * @var \Cake\View\View $this
 * @var list<\Crier\Model\Entity\Category> $categories
 * @var array<int, int> $depths
 * @var array<int, int> $postCounts
 */
use function Cake\Core\h;
use function Cake\I18n\__d;

echo $this->element('Crier.crier/manage/header', [
    'title' => __d('crier', 'Categories'),
    'actions' => $this->Html->link(__d('crier', 'New category'), ['action' => 'add'], ['class' => 'btn btn-primary']),
]);
$last = [];
foreach ($categories as $category) {
    $last[(int)$category->parent_id] = $category->id;
}
$up = $this->element('Crier.crier/editor/icon', ['name' => 'up']);
$down = $this->element('Crier.crier/editor/icon', ['name' => 'down']);
$first = [];
foreach (array_reverse($categories) as $category) {
    $first[(int)$category->parent_id] = $category->id;
}
?>
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col"><?= __d('crier', 'Name') ?></th>
                    <th scope="col"><?= __d('crier', 'Address') ?></th>
                    <th scope="col" class="text-end"><?= __d('crier', 'Posts') ?></th>
                    <th scope="col"><span class="visually-hidden"><?= __d('crier', 'Actions') ?></span></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($categories as $category) :
                    $depth = $depths[$category->id] ?? 0; ?>
                    <tr>
                        <td>
                            <span class="crier-depth" style="padding-left: <?= $depth * 1.5 ?>rem">
                                <?php if ($depth > 0) : ?>
                                    <span class="text-body-secondary" aria-hidden="true">└</span>
                                <?php endif; ?>
                                <?= $this->Html->link($category->name, ['action' => 'edit', $category->id], ['class' => 'fw-semibold']) ?>
                            </span>
                            <?php if (!$category->active) : ?>
                                <span class="badge text-bg-secondary"><?= __d('crier', 'Hidden') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="small text-body-secondary"><?= h($category->slug) ?></td>
                        <td class="text-end">
                            <?= $this->Html->link(
                                (string)($postCounts[$category->id] ?? 0),
                                ['controller' => 'Posts', 'action' => 'index', '?' => ['category' => $category->id]],
                            ) ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <?php if ($first[(int)$category->parent_id] !== $category->id) : ?>
                                <?= $this->Form->postLink($up, ['action' => 'moveUp', $category->id], [
                                    'escapeTitle' => false,
                                    'class' => 'btn btn-sm btn-outline-secondary',
                                    'title' => __d('crier', 'Move up'),
                                    'aria-label' => __d('crier', 'Move up'),
                                ]) ?>
                            <?php endif; ?>
                            <?php if ($last[(int)$category->parent_id] !== $category->id) : ?>
                                <?= $this->Form->postLink($down, ['action' => 'moveDown', $category->id], [
                                    'escapeTitle' => false,
                                    'class' => 'btn btn-sm btn-outline-secondary',
                                    'title' => __d('crier', 'Move down'),
                                    'aria-label' => __d('crier', 'Move down'),
                                ]) ?>
                            <?php endif; ?>
                            <?= $this->Html->link(
                                __d('crier', 'Subcategory'),
                                ['action' => 'add', '?' => ['parent' => $category->id]],
                                ['class' => 'btn btn-sm btn-outline-secondary'],
                            ) ?>
                            <?= $this->Html->link(__d('crier', 'Edit'), ['action' => 'edit', $category->id], ['class' => 'btn btn-sm btn-outline-secondary']) ?>
                            <?= $this->Form->postLink(
                                __d('crier', 'Delete'),
                                ['action' => 'delete', $category->id],
                                [
                                    'class' => 'btn btn-sm btn-outline-danger',
                                    'confirm' => __d('crier', 'Delete the category "{0}"? Its posts stay, without category.', $category->name),
                                ],
                            ) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($categories === []) : ?>
                    <tr><td colspan="4" class="text-center text-body-secondary py-4"><?= __d('crier', 'There are no categories yet.') ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
