<?php
/**
 * @var \Cake\View\View $this
 * @var iterable<\Crier\Model\Entity\Comment> $comments
 * @var array{status: string, post: int|null, search: string} $filters
 * @var array<string, int> $counts
 * @var \Crier\Model\Entity\Post|null $post
 */
use Crier\Model\Enum\CommentStatus;
use function Cake\Core\h;
use function Cake\I18n\__d;

echo $this->element('Crier.crier/manage/header', ['title' => __d('crier', 'Comments')]);

$query = array_filter([
    'post' => $filters['post'],
    'q' => $filters['search'] !== '' ? $filters['search'] : null,
], fn($value) => $value !== null);
$tabs = [
    CommentStatus::Pending->value => __d('crier', 'Waiting'),
    CommentStatus::Approved->value => __d('crier', 'Approved'),
    CommentStatus::Spam->value => __d('crier', 'Spam'),
    'all' => __d('crier', 'All'),
];
$tones = [
    CommentStatus::Pending->value => 'warning',
    CommentStatus::Approved->value => 'success',
    CommentStatus::Spam->value => 'danger',
];
// Sent with every action, so that the list comes back as it was.
$back = http_build_query(array_filter([
    'status' => $filters['status'],
    'post' => $filters['post'],
    'q' => $filters['search'] !== '' ? $filters['search'] : null,
    'page' => $this->getRequest()->getQuery('page'),
], fn($value) => $value !== null && $value !== ''));
$action = fn(string $label, string $do, int $id, string $class, ?string $confirm = null): string => $this->Form->postLink(
    $label,
    ['action' => $do, $id],
    array_filter([
        'class' => 'btn btn-sm ' . $class,
        'data' => ['back' => $back],
        'confirm' => $confirm,
        // Outside the form of the list (forms cannot be nested).
        'block' => true,
    ]),
);
?>
<ul class="crier-states nav nav-pills mb-3">
    <?php foreach ($tabs as $status => $label) :
        $active = $status === $filters['status']; ?>
        <li class="nav-item">
            <?= $this->Html->link(
                h($label) . ' <span class="badge text-bg-light">' . (int)($counts[$status] ?? 0) . '</span>',
                ['action' => 'index', '?' => $query + ['status' => $status]],
                ['class' => 'nav-link' . ($active ? ' active' : ''), 'aria-current' => $active ? 'page' : false, 'escape' => false],
            ) ?>
        </li>
    <?php endforeach; ?>
</ul>

<?= $this->Form->create(null, ['type' => 'get', 'valueSources' => ['query'], 'class' => 'crier-filters row g-2 align-items-end mb-3']) ?>
    <?= $this->Form->hidden('status', ['value' => $filters['status']]) ?>
    <?php if ($filters['post'] !== null) : ?>
        <?= $this->Form->hidden('post', ['value' => $filters['post']]) ?>
    <?php endif; ?>
    <div class="col-sm-6 col-lg-4">
        <?= $this->Form->control('q', [
            'label' => ['text' => __d('crier', 'Name, e-mail or text contains'), 'class' => 'form-label small'],
            'class' => 'form-control form-control-sm',
            'type' => 'search',
            'required' => false,
            'templates' => ['inputContainer' => '{{content}}'],
        ]) ?>
    </div>
    <div class="col-auto d-flex gap-2 align-items-center">
        <?= $this->Form->button(__d('crier', 'Search'), ['class' => 'btn btn-sm btn-outline-primary']) ?>
        <?php if ($query !== []) : ?>
            <?= $this->Html->link(__d('crier', 'Reset'), ['action' => 'index', '?' => ['status' => $filters['status']]], ['class' => 'btn btn-sm btn-link']) ?>
        <?php endif; ?>
    </div>
<?= $this->Form->end() ?>

<?php if ($post !== null) : ?>
    <p class="small text-body-secondary">
        <?= __d('crier', 'Comments on {0}', '<strong>' . h($post->title) . '</strong>') ?>
    </p>
<?php endif; ?>

<?= $this->Form->create(null, ['url' => ['action' => 'bulk']]) ?>
<?= $this->Form->hidden('back', ['value' => $back]) ?>
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col" class="text-center" style="width: 2.5rem;">
                        <input type="checkbox" class="form-check-input crier-check-all" aria-label="<?= h(__d('crier', 'Select all')) ?>">
                    </th>
                    <th scope="col"><?= $this->Paginator->sort('Comments.name', __d('crier', 'Comment')) ?></th>
                    <th scope="col"><?= __d('crier', 'Post') ?></th>
                    <th scope="col"><?= $this->Paginator->sort('Comments.created', __d('crier', 'Written'), ['direction' => 'desc']) ?></th>
                    <th scope="col"><span class="visually-hidden"><?= __d('crier', 'Actions') ?></span></th>
                </tr>
            </thead>
            <tbody>
                <?php $empty = true; ?>
                <?php foreach ($comments as $comment) :
                    $empty = false;
                    $status = $comment->status; ?>
                    <tr>
                        <td class="text-center">
                            <input type="checkbox" class="form-check-input crier-check" name="ids[]" value="<?= (int)$comment->id ?>"
                                aria-label="<?= h(__d('crier', 'Select the comment by {0}', $comment->name)) ?>">
                        </td>
                        <td>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <?= $this->Html->link($comment->name, ['action' => 'edit', $comment->id, '?' => ['back' => $back]], ['class' => 'fw-semibold']) ?>
                                <?php if ($comment->email) : ?>
                                    <span class="small text-body-secondary"><?= h($comment->email) ?></span>
                                <?php endif; ?>
                                <span class="badge text-bg-<?= $tones[$status->value] ?>"><?= h($status->label()) ?></span>
                                <?php if ($comment->parent_id !== null) : ?>
                                    <span class="badge text-bg-light"><?= __d('crier', 'Reply') ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="small text-body-secondary text-break"><?= h(mb_strimwidth($comment->body, 0, 220, '…')) ?></div>
                        </td>
                        <td class="small">
                            <?php if ($comment->post) : ?>
                                <?= $this->Html->link($comment->post->title, ['action' => 'index', '?' => ['post' => $comment->post_id, 'status' => $filters['status']]]) ?>
                                <?php $public = $comment->isApproved() && $comment->post->isVisible() ? $this->Crier->postUrl($comment->post) : null; ?>
                                <?php if ($public !== null) : ?>
                                    <a href="<?= h($public . '#comment-' . (int)$comment->id) ?>" target="_blank" class="ms-1" title="<?= h(__d('crier', 'View on the blog')) ?>">↗</a>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td class="small text-nowrap"><?= h($this->Crier->date($comment->created)) ?></td>
                        <td class="text-end text-nowrap">
                            <?php if ($status !== CommentStatus::Approved) : ?>
                                <?= $action(__d('crier', 'Approve'), 'approve', $comment->id, 'btn-outline-success') ?>
                            <?php else : ?>
                                <?= $action(__d('crier', 'Unapprove'), 'unapprove', $comment->id, 'btn-outline-secondary') ?>
                            <?php endif; ?>
                            <?php if ($status !== CommentStatus::Spam) : ?>
                                <?= $action(__d('crier', 'Spam'), 'spam', $comment->id, 'btn-outline-warning') ?>
                            <?php endif; ?>
                            <?= $action(
                                __d('crier', 'Delete'),
                                'delete',
                                $comment->id,
                                'btn-outline-danger',
                                __d('crier', 'Delete the comment by {0}? Its replies are deleted too.', $comment->name),
                            ) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($empty) : ?>
                    <tr>
                        <td colspan="5" class="text-center text-body-secondary py-4">
                            <?= $filters['status'] === CommentStatus::Pending->value && $query === []
                                ? __d('crier', 'No comments are waiting.')
                                : __d('crier', 'No comments match.') ?>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if (!$empty) : ?>
        <div class="card-footer d-flex flex-wrap gap-2 align-items-center">
            <label class="small" for="crier-bulk-do"><?= __d('crier', 'Selected comments:') ?></label>
            <select name="do" id="crier-bulk-do" class="form-select form-select-sm w-auto">
                <option value="approve"><?= __d('crier', 'Approve') ?></option>
                <option value="unapprove"><?= __d('crier', 'Unapprove') ?></option>
                <option value="spam"><?= __d('crier', 'Mark as spam') ?></option>
                <option value="delete"><?= __d('crier', 'Delete') ?></option>
            </select>
            <?= $this->Form->button(__d('crier', 'Apply'), ['class' => 'btn btn-sm btn-outline-primary']) ?>
        </div>
    <?php endif; ?>
</div>
<?= $this->Form->end() ?>
<?= $this->fetch('postLink') ?>

<?php if ($filters['status'] === CommentStatus::Spam->value && ($counts[CommentStatus::Spam->value] ?? 0) > 0) : ?>
    <div class="mt-3">
        <?= $this->Form->postLink(__d('crier', 'Delete all spam'), ['action' => 'emptySpam'], [
            'class' => 'btn btn-sm btn-outline-danger',
            'confirm' => __d('crier', 'Delete all comments marked as spam?'),
        ]) ?>
    </div>
<?php endif; ?>
<?= $this->element('Crier.crier/manage/pagination') ?>
<?php
// "Select all" for the list; the layout outputs the `script` block.
$this->Html->scriptBlock(<<<'JS'
document.querySelectorAll('.crier-check-all').forEach(function (all) {
    all.addEventListener('change', function () {
        all.closest('table').querySelectorAll('.crier-check').forEach(function (box) {
            box.checked = all.checked;
        });
    });
});
JS, ['block' => true]);
