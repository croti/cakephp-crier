<?php
/**
 * Badge for the state of a post: draft, scheduled or published.
 *
 * @var \Cake\View\View $this
 * @var \Crier\Model\Entity\Post $post
 */
use Crier\Model\Entity\Post;
use function Cake\Core\h;
use function Cake\I18n\__d;

[$label, $tone] = match ($post->state()) {
    Post::STATE_PUBLISHED => [__d('crier', 'Published'), 'success'],
    Post::STATE_SCHEDULED => [__d('crier', 'Scheduled'), 'warning'],
    default => [__d('crier', 'Draft'), 'secondary'],
};
?>
<span class="crier-state crier-state-<?= h($post->state()) ?> badge text-bg-<?= $tone ?>"><?= h($label) ?></span>
