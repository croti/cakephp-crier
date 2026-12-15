<?php
/**
 * @var \Cake\View\View $this
 * @var \Crier\Model\Entity\Comment $comment
 * @var array<string, mixed> $back
 */
use Crier\Model\Enum\CommentStatus;
use function Cake\Core\h;
use function Cake\I18n\__d;

$title = __d('crier', 'Comment by {0}', (string)$comment->getOriginal('name'));
echo $this->element('Crier.crier/manage/header', [
    'title' => $title,
    'crumbs' => [[__d('crier', 'Comments'), $back], [$title]],
]);
$field = fn(string $name, array $options): string => $this->element('Crier.crier/manage/field', ['field' => $name, 'options' => $options]);
?>
<div class="card" style="max-width: 48rem;">
    <div class="card-body">
        <?php if ($comment->post) : ?>
            <p class="small text-body-secondary">
                <?= __d('crier', 'On {0}, written {1}', '<strong>' . h($comment->post->title) . '</strong>', h($this->Crier->date($comment->created))) ?>
            </p>
        <?php endif; ?>
        <?= $this->Form->create($comment, ['novalidate' => true]) ?>
        <?= $this->Form->hidden('back', ['value' => http_build_query((array)($back['?'] ?? []))]) ?>
        <div class="row">
            <div class="col-md-6"><?= $field('name', ['label' => __d('crier', 'Name'), 'required' => false]) ?></div>
            <div class="col-md-6"><?= $field('email', ['label' => __d('crier', 'E-mail'), 'type' => 'email', 'required' => false]) ?></div>
        </div>
        <?= $field('body', ['label' => __d('crier', 'Comment'), 'type' => 'textarea', 'rows' => 8, 'required' => false]) ?>
        <?= $field('status', [
            'label' => __d('crier', 'Status'),
            'type' => 'select',
            'options' => CommentStatus::options(),
            'value' => $comment->status->value,
        ]) ?>
        <?= $this->Form->button(__d('crier', 'Save'), ['class' => 'btn btn-primary']) ?>
        <?= $this->Html->link(__d('crier', 'Cancel'), $back, ['class' => 'btn btn-link']) ?>
        <?= $this->Form->end() ?>
    </div>
</div>
