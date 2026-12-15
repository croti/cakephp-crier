<?php
/**
 * Two versions of a post side by side: only what changed.
 *
 * @var \Cake\View\View $this
 * @var \Crier\Model\Entity\Post $post
 * @var \Crier\Model\Entity\Revision $revision The version asked for
 * @var array{0: \Crier\Model\Entity\Revision|null, 1: \Crier\Model\Entity\Revision|null} $labels Older and newer version (null: none / the post now)
 * @var array<string, mixed> $older Older snapshot (empty for the first version)
 * @var array<string, mixed> $newer Newer snapshot
 * @var list<string> $fields Changed fields
 * @var list<array{status: string, type: string, label: string, before: string, after: string, lines: list<array{op: string, text: string}>, settings: bool}> $blocks
 * @var \Closure(string, string): list<array{op: string, text: string}> $lines
 * @var array{categories: array<int, string>, authors: array<int, string>} $names
 * @var list<\Crier\Model\Entity\Revision> $versions Newest first
 */
use Crier\Model\Enum\PostStatus;
use Crier\Revision\Snapshot;
use function Cake\Core\h;
use function Cake\I18n\__d;

$title = __d('crier', 'Compare versions');
echo $this->element('Crier.crier/manage/header', [
    'title' => $title,
    'crumbs' => [
        [__d('crier', 'Posts'), ['action' => 'index']],
        [$post->title, ['action' => 'edit', $post->id]],
        [__d('crier', 'Versions'), ['action' => 'revisions', $post->id]],
        [$title],
    ],
    'actions' => $this->Html->link(__d('crier', 'All versions'), ['action' => 'revisions', $post->id], ['class' => 'btn btn-outline-secondary']),
]);
$labelOf = function ($version, bool $now = false): string {
    if ($version === null) {
        return $now ? __d('crier', 'Now') : __d('crier', '(nothing)');
    }

    return __d('crier', 'Version #{0}', $version->id) . ' · ' . ($version->modified?->i18nFormat() ?? '')
        . ($version->user_name ? ' · ' . $version->user_name : '');
};
$fieldLabels = Snapshot::labels();
$value = function (string $field, array $data) use ($names): string {
    $raw = $data[$field] ?? null;

    return match ($field) {
        'status' => is_string($raw) && PostStatus::tryFrom($raw) ? PostStatus::from($raw)->label() : '',
        'category_id' => $raw !== null ? ($names['categories'][$raw] ?? __d('crier', '(deleted)')) : __d('crier', '(none)'),
        'author_id' => $raw !== null ? ($names['authors'][$raw] ?? __d('crier', '(deleted)')) : __d('crier', '(none)'),
        'tags' => implode(', ', array_map('strval', (array)$raw)),
        'comments_open' => $raw ? __d('crier', 'allowed') : __d('crier', 'closed'),
        'published' => is_string($raw) ? (new \Cake\I18n\DateTime($raw))->i18nFormat() : '',
        'blocks' => '',
        default => is_scalar($raw) ? (string)$raw : '',
    };
};
$diff = function (array $rows): string {
    $html = '<div class="crier-diff font-monospace small">';
    foreach ($rows as $row) {
        [$class, $sign] = match ($row['op']) {
            '+' => ['crier-diff-add bg-success-subtle', '+'],
            '-' => ['crier-diff-del bg-danger-subtle', '−'],
            default => ['crier-diff-same text-body-secondary', ' '],
        };
        $html .= '<div class="' . $class . ' px-2"><span aria-hidden="true">' . $sign . '</span> '
            . ($row['op'] === '+' ? '<ins class="text-decoration-none">' : ($row['op'] === '-' ? '<del>' : ''))
            . h($row['text'] === '' ? ' ' : $row['text'])
            . ($row['op'] === '+' ? '</ins>' : ($row['op'] === '-' ? '</del>' : ''))
            . '</div>';
    }

    return $html . '</div>';
};
$statusBadges = [
    'added' => [__d('crier', 'new'), 'success'],
    'removed' => [__d('crier', 'removed'), 'danger'],
    'changed' => [__d('crier', 'changed'), 'warning'],
    'moved' => [__d('crier', 'moved'), 'info'],
    'same' => [__d('crier', 'unchanged'), 'light'],
];
[$from, $to] = $labels;
?>
<div class="card mb-3">
    <div class="card-body d-flex flex-wrap gap-3 align-items-center justify-content-between">
        <div class="small">
            <div><span class="badge text-bg-danger-subtle text-danger-emphasis me-1">−</span><?= h($labelOf($from)) ?></div>
            <div><span class="badge text-bg-success-subtle text-success-emphasis me-1">+</span><?= h($labelOf($to, true)) ?></div>
        </div>
        <?= $this->Form->create(null, ['type' => 'get', 'class' => 'd-flex gap-2 align-items-end']) ?>
            <div>
                <label class="form-label small mb-1" for="crier-compare-with"><?= __d('crier', 'Compare version #{0} with', $revision->id) ?></label>
                <select name="with" id="crier-compare-with" class="form-select form-select-sm">
                    <option value=""><?= __d('crier', 'the version before') ?></option>
                    <option value="current"<?= $this->getRequest()->getQuery('with') === 'current' ? ' selected' : '' ?>><?= __d('crier', 'the post now') ?></option>
                    <?php foreach ($versions as $version) : ?>
                        <?php if ($version->id !== $revision->id) : ?>
                            <option value="<?= (int)$version->id ?>"<?= (string)$this->getRequest()->getQuery('with') === (string)$version->id ? ' selected' : '' ?>>
                                <?= h($labelOf($version)) ?>
                            </option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
            </div>
            <?= $this->Form->button(__d('crier', 'Compare'), ['class' => 'btn btn-sm btn-outline-primary']) ?>
        <?= $this->Form->end() ?>
    </div>
</div>

<?php if ($fields === []) : ?>
    <div class="alert alert-info"><?= __d('crier', 'The two versions are the same.') ?></div>
<?php endif; ?>

<?php foreach ($fields as $field) : ?>
    <?php if ($field === 'blocks') : ?>
        <div class="card mb-3">
            <div class="card-header fw-semibold"><?= h($fieldLabels['blocks']) ?></div>
            <ul class="list-group list-group-flush">
                <?php foreach ($blocks as $block) : ?>
                    <?php if ($block['status'] === 'same') {
                        continue;
                    } ?>
                    <?php [$badge, $tone] = $statusBadges[$block['status']]; ?>
                    <li class="list-group-item">
                        <div class="d-flex gap-2 align-items-center mb-1">
                            <span class="fw-semibold small"><?= h($block['label']) ?></span>
                            <span class="badge text-bg-<?= $tone ?>"><?= h($badge) ?></span>
                            <?php if ($block['settings']) : ?>
                                <span class="small text-body-secondary"><?= __d('crier', 'Settings changed, the text is the same.') ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if ($block['lines'] !== [] && !$block['settings']) : ?>
                            <?= $diff($block['lines']) ?>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php elseif (in_array($field, ['title', 'teaser', 'meta_description', 'slug', 'cover_image'], true)) : ?>
        <div class="card mb-3">
            <div class="card-header fw-semibold"><?= h($fieldLabels[$field]) ?></div>
            <div class="card-body p-2"><?= $diff($lines($value($field, $older), $value($field, $newer))) ?></div>
        </div>
    <?php else : ?>
        <div class="card mb-3">
            <div class="card-header fw-semibold"><?= h($fieldLabels[$field] ?? $field) ?></div>
            <div class="card-body small">
                <?php if ($older !== []) : ?>
                    <del class="text-danger-emphasis"><?= h($value($field, $older)) ?: '–' ?></del>
                    <span aria-hidden="true" class="mx-2">→</span>
                <?php endif; ?>
                <ins class="text-success-emphasis text-decoration-none"><?= h($value($field, $newer)) ?: '–' ?></ins>
            </div>
        </div>
    <?php endif; ?>
<?php endforeach; ?>

<?php if ($to !== null && $to->id !== ($versions[0]->id ?? null)) : ?>
    <?= $this->Form->postLink(__d('crier', 'Restore version #{0}', $to->id), ['action' => 'restore', $post->id, $to->id], [
        'class' => 'btn btn-primary',
        'confirm' => __d('crier', 'Restore the content of version #{0}? The current state stays as a version.', $to->id),
    ]) ?>
<?php elseif ($from !== null && $this->getRequest()->getQuery('with') === 'current') : ?>
    <?= $this->Form->postLink(__d('crier', 'Restore version #{0}', $from->id), ['action' => 'restore', $post->id, $from->id], [
        'class' => 'btn btn-primary',
        'confirm' => __d('crier', 'Restore the content of version #{0}? The current state stays as a version.', $from->id),
    ]) ?>
<?php endif; ?>
