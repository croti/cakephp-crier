<?php
/**
 * @var \Cake\View\View $this
 * @var iterable<\Crier\Model\Entity\Post> $posts
 * @var array{state: string|null, category: int|null, author: int|null, tag: int|null, search: string} $filters
 * @var array<string, int> $stateCounts
 * @var array<int, string> $categories
 * @var array<int, string> $authors
 * @var string|null $tagName
 */
use Crier\Model\Entity\Post;
use function Cake\Core\h;
use function Cake\I18n\__d;

echo $this->element('Crier.crier/manage/header', [
    'title' => __d('crier', 'Posts'),
    'actions' => $this->Html->link(__d('crier', 'New post'), ['action' => 'add'], ['class' => 'btn btn-primary']),
]);

$query = array_filter([
    'category' => $filters['category'],
    'author' => $filters['author'],
    'tag' => $filters['tag'],
    'q' => $filters['search'] !== '' ? $filters['search'] : null,
], fn($value) => $value !== null);
$states = [
    null => [__d('crier', 'All'), array_sum($stateCounts)],
    Post::STATE_DRAFT => [__d('crier', 'Drafts'), $stateCounts[Post::STATE_DRAFT]],
    Post::STATE_SCHEDULED => [__d('crier', 'Scheduled'), $stateCounts[Post::STATE_SCHEDULED]],
    Post::STATE_PUBLISHED => [__d('crier', 'Published'), $stateCounts[Post::STATE_PUBLISHED]],
];
$filtered = $query !== [];
?>
<ul class="crier-states nav nav-pills mb-3">
    <?php foreach ($states as $state => [$label, $count]) :
        $state = $state === '' ? null : $state;
        $active = $state === $filters['state']; ?>
        <li class="nav-item">
            <?= $this->Html->link(
                h($label) . ' <span class="badge text-bg-light">' . (int)$count . '</span>',
                ['action' => 'index', '?' => $query + array_filter(['state' => $state])],
                ['class' => 'nav-link' . ($active ? ' active' : ''), 'aria-current' => $active ? 'page' : false, 'escape' => false],
            ) ?>
        </li>
    <?php endforeach; ?>
</ul>

<?= $this->Form->create(null, ['type' => 'get', 'valueSources' => ['query'], 'class' => 'crier-filters row g-2 align-items-end mb-3']) ?>
    <?php if ($filters['state'] !== null) : ?>
        <?= $this->Form->hidden('state', ['value' => $filters['state']]) ?>
    <?php endif; ?>
    <?php if ($filters['tag'] !== null) : ?>
        <?= $this->Form->hidden('tag', ['value' => $filters['tag']]) ?>
    <?php endif; ?>
    <div class="col-sm-6 col-lg-4">
        <?= $this->Form->control('q', [
            'label' => ['text' => __d('crier', 'Title contains'), 'class' => 'form-label small'],
            'class' => 'form-control form-control-sm',
            'type' => 'search',
            'required' => false,
            'templates' => ['inputContainer' => '{{content}}'],
        ]) ?>
    </div>
    <div class="col-sm-6 col-lg-3">
        <?= $this->Form->control('category', [
            'label' => ['text' => __d('crier', 'Category'), 'class' => 'form-label small'],
            'class' => 'form-select form-select-sm',
            'options' => $categories,
            'empty' => __d('crier', 'All'),
            'templates' => ['inputContainer' => '{{content}}'],
        ]) ?>
    </div>
    <div class="col-sm-6 col-lg-3">
        <?= $this->Form->control('author', [
            'label' => ['text' => __d('crier', 'Author'), 'class' => 'form-label small'],
            'class' => 'form-select form-select-sm',
            'options' => $authors,
            'empty' => __d('crier', 'All'),
            'templates' => ['inputContainer' => '{{content}}'],
        ]) ?>
    </div>
    <div class="col-sm-6 col-lg-2 d-flex gap-2">
        <?= $this->Form->button(__d('crier', 'Filter'), ['class' => 'btn btn-sm btn-outline-primary']) ?>
        <?php if ($filtered) : ?>
            <?= $this->Html->link(
                __d('crier', 'Reset'),
                ['action' => 'index', '?' => array_filter(['state' => $filters['state']])],
                ['class' => 'btn btn-sm btn-link'],
            ) ?>
        <?php endif; ?>
    </div>
<?= $this->Form->end() ?>

<?php if ($tagName !== null) : ?>
    <p class="mb-3">
        <?= __d('crier', 'Tag') ?>:
        <span class="badge text-bg-secondary"><?= h($tagName) ?></span>
        <?= $this->Html->link(
            __d('crier', 'Show all tags'),
            ['action' => 'index', '?' => array_diff_key($query, ['tag' => 0]) + array_filter(['state' => $filters['state']])],
            ['class' => 'small ms-1'],
        ) ?>
    </p>
<?php endif; ?>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col"><?= $this->Paginator->sort('Posts.title', __d('crier', 'Title')) ?></th>
                    <th scope="col"><?= __d('crier', 'Status') ?></th>
                    <th scope="col"><?= $this->Paginator->sort('Categories.name', __d('crier', 'Category')) ?></th>
                    <th scope="col"><?= $this->Paginator->sort('Authors.name', __d('crier', 'Author')) ?></th>
                    <th scope="col"><?= $this->Paginator->sort('Posts.published', __d('crier', 'Date'), ['direction' => 'desc']) ?></th>
                    <th scope="col"><span class="visually-hidden"><?= __d('crier', 'Actions') ?></span></th>
                </tr>
            </thead>
            <tbody>
                <?php $empty = true; ?>
                <?php foreach ($posts as $post) :
                    $empty = false; ?>
                    <tr>
                        <td>
                            <?= $this->Html->link($post->title, ['action' => 'edit', $post->id], ['class' => 'fw-semibold']) ?>
                            <div class="small text-body-secondary">/<?= h($post->slug) ?></div>
                        </td>
                        <td><?= $this->element('Crier.crier/manage/state', ['post' => $post]) ?></td>
                        <td><?= $post->category ? h($post->category->name) : '<span class="text-body-secondary">–</span>' ?></td>
                        <td><?= $post->author ? h($post->author->name) : '<span class="text-body-secondary">–</span>' ?></td>
                        <td class="text-nowrap">
                            <?= $post->published
                                ? h($post->published->i18nFormat([IntlDateFormatter::MEDIUM, IntlDateFormatter::SHORT]))
                                : '<span class="text-body-secondary">–</span>' ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <?php $public = $post->isVisible() ? $this->Crier->postUrl($post) : null; ?>
                            <?php if ($public !== null) : ?>
                                <?= $this->Crier->link(__d('crier', 'View'), $public, [
                                    'class' => 'btn btn-sm btn-outline-secondary',
                                    'target' => '_blank',
                                ]) ?>
                            <?php endif; ?>
                            <?= $this->Html->link(__d('crier', 'Edit'), ['action' => 'edit', $post->id], ['class' => 'btn btn-sm btn-outline-secondary']) ?>
                            <?= $this->Form->postLink(
                                __d('crier', 'Delete'),
                                ['action' => 'delete', $post->id],
                                [
                                    'class' => 'btn btn-sm btn-outline-danger',
                                    'confirm' => __d('crier', 'Delete the post "{0}"?', $post->title),
                                ],
                            ) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($empty) : ?>
                    <tr>
                        <td colspan="6" class="text-center text-body-secondary py-4">
                            <?= $filtered || $filters['state'] !== null
                                ? __d('crier', 'No posts match.')
                                : __d('crier', 'There are no posts yet.') ?>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?= $this->element('Crier.crier/manage/pagination') ?>
