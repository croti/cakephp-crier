<?php
/**
 * Comments below a post: the approved ones with their replies, then the
 * form (or why there is none).
 *
 * @var \Cake\View\View $this
 * @var \Crier\Model\Entity\Post $post
 * @var array{enabled: bool, list: list<\Crier\Model\Entity\Comment>, open: bool, canWrite: bool, replies: bool, replyTo: \Crier\Model\Entity\Comment|null, form: \Crier\Model\Entity\Comment, user: string|null, signedIn: bool} $comments
 */
use Crier\Comment\SpamGuard;
use function Cake\Core\h;
use function Cake\I18n\__d;
use function Cake\I18n\__dn;

if (!$comments['enabled']) {
    return;
}
$count = 0;
foreach ($comments['list'] as $comment) {
    $count += 1 + count($comment->replies);
}
$postUrl = (string)$this->Crier->postUrl($post);
$isAuthor = fn($comment): bool => $comment->user_id !== null && $comment->user_id === $post->user_id;
$entry = function ($comment, bool $reply) use ($comments, $postUrl, $isAuthor): string {
    $initial = mb_strtoupper(mb_substr(trim($comment->name), 0, 1)) ?: '?';
    $html = '<article class="crier-comment' . ($reply ? ' crier-comment-reply' : '') . '" id="comment-' . (int)$comment->id . '">';
    $html .= '<span class="crier-comment-avatar" aria-hidden="true">' . h($initial) . '</span>';
    $html .= '<div class="crier-comment-main"><p class="crier-comment-head">';
    $html .= '<span class="crier-comment-name">' . h($comment->name) . '</span>';
    if ($isAuthor($comment)) {
        $html .= ' <span class="crier-comment-badge">' . h(__d('crier', 'Author')) . '</span>';
    }
    $html .= ' <a class="crier-comment-date" href="#comment-' . (int)$comment->id . '">' . h($this->Crier->date($comment->created)) . '</a>';
    $html .= '</p><div class="crier-comment-body"><p>' . nl2br(h($comment->body)) . '</p></div>';
    if (!$reply && $comments['canWrite'] && $comments['replies']) {
        $html .= '<p class="crier-comment-actions"><a href="' . h($postUrl . '?reply=' . (int)$comment->id . '#comment-form') . '">'
            . h(__d('crier', 'Reply')) . '<span class="crier-visually-hidden"> ' . h(__d('crier', 'to {0}', $comment->name)) . '</span></a></p>';
    }

    return $html . '</div></article>';
};
?>
<section class="crier-comments" id="comments" aria-labelledby="comments-title">
    <h2 class="crier-comments-title" id="comments-title">
        <?= $count > 0
            ? h(__dn('crier', '{0} comment', '{0} comments', $count, $count))
            : h(__d('crier', 'Comments')) ?>
    </h2>

    <?= $this->Flash->render('crierComment') ?>

    <?php if ($comments['list'] !== []) : ?>
        <ol class="crier-comment-list">
            <?php foreach ($comments['list'] as $comment) : ?>
                <li>
                    <?= $entry($comment, false) ?>
                    <?php if ($comment->replies) : ?>
                        <ol class="crier-comment-replies">
                            <?php foreach ($comment->replies as $reply) : ?>
                                <li><?= $entry($reply, true) ?></li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php elseif ($comments['canWrite']) : ?>
        <p class="crier-comments-empty"><?= h(__d('crier', 'No comments yet. Be the first!')) ?></p>
    <?php endif; ?>

    <?php if (!$comments['open']) : ?>
        <p class="crier-comments-closed"><?= h(__d('crier', 'Comments on this post are closed.')) ?></p>
    <?php elseif (!$comments['canWrite']) : ?>
        <p class="crier-comments-closed"><?= h(__d('crier', 'Please sign in to write a comment.')) ?></p>
    <?php else : ?>
        <div class="crier-comment-form" id="comment-form">
            <?php $replyTo = $comments['replyTo']; ?>
            <h3 class="crier-comment-form-title">
                <?= $replyTo !== null
                    ? h(__d('crier', 'Reply to {0}', $replyTo->name))
                    : h(__d('crier', 'Write a comment')) ?>
            </h3>
            <?php if ($replyTo !== null) : ?>
                <p class="crier-comment-cancel">
                    <a href="<?= h($postUrl . '#comment-' . (int)$replyTo->id) ?>"><?= h(__d('crier', 'Cancel reply')) ?></a>
                </p>
            <?php endif; ?>
            <?= $this->Form->create($comments['form'], [
                'url' => ['_name' => 'crier.post', 'slug' => $post->slug, '#' => 'comment-form'],
                'novalidate' => false,
            ]) ?>
            <?php if ($replyTo !== null) : ?>
                <?= $this->Form->hidden('parent_id', ['value' => $replyTo->id]) ?>
            <?php endif; ?>
            <?= $this->Form->hidden(SpamGuard::TOKEN, ['value' => SpamGuard::token()]) ?>
            <?php if ($comments['signedIn']) : ?>
                <p class="crier-comment-as"><?= h(__d('crier', 'You write as {0}.', (string)$comments['user'])) ?></p>
            <?php else : ?>
                <div class="crier-comment-fields">
                    <?= $this->Form->control('name', [
                        'label' => __d('crier', 'Name'),
                        'required' => true,
                        'maxlength' => 100,
                        'autocomplete' => 'name',
                    ]) ?>
                    <?= $this->Form->control('email', [
                        'type' => 'email',
                        'label' => __d('crier', 'E-mail (not shown)'),
                        'required' => true,
                        'maxlength' => 254,
                        'autocomplete' => 'email',
                    ]) ?>
                </div>
            <?php endif; ?>
            <?= $this->Form->control('body', [
                'type' => 'textarea',
                'label' => __d('crier', 'Comment'),
                'required' => true,
                'rows' => 5,
            ]) ?>
            <div class="crier-hp" aria-hidden="true">
                <label for="crier-hp-field"><?= h(__d('crier', 'Leave this field empty')) ?></label>
                <input type="text" id="crier-hp-field" name="<?= SpamGuard::HONEYPOT ?>" value="" tabindex="-1" autocomplete="off">
            </div>
            <p class="crier-comment-hint">
                <?= h($comments['signedIn']
                    ? __d('crier', 'Plain text; line breaks are kept.')
                    : __d('crier', 'Plain text; line breaks are kept. Your e-mail address is not published.')) ?>
            </p>
            <?= $this->Form->button(__d('crier', 'Send comment'), ['class' => 'crier-submit']) ?>
            <?= $this->Form->end() ?>
        </div>
    <?php endif; ?>
</section>
