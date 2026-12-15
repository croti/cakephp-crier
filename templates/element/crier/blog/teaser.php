<?php
/**
 * A post in a list: picture, title, date and author, teaser.
 *
 * @var \Cake\View\View $this
 * @var \Crier\Model\Entity\Post $post
 */
use function Cake\Core\h;
use function Cake\I18n\__d;

$url = (string)$this->Crier->postUrl($post);
$summary = $post->teaser ?: $this->Crier->summary($post, 220);
?>
<article class="crier-teaser">
    <?php if ($post->cover_image) : ?>
        <a class="crier-teaser-image" href="<?= h($url) ?>" tabindex="-1" aria-hidden="true">
            <img src="<?= h($this->Crier->appUrl($post->cover_image)) ?>" alt="" loading="lazy">
        </a>
    <?php endif; ?>
    <div class="crier-teaser-body">
        <h2 class="crier-teaser-title"><?= $this->Crier->link($post->title, $url) ?></h2>
        <?= $this->element('Crier.crier/blog/meta', ['post' => $post]) ?>
        <?php if ($summary !== '') : ?>
            <p class="crier-teaser-text"><?= h($summary) ?></p>
        <?php endif; ?>
        <p class="crier-more">
            <?= $this->Html->tag(
                'a',
                h(__d('crier', 'Read more')) . '<span class="crier-visually-hidden">: ' . h($post->title) . '</span>',
                ['href' => $url],
            ) ?>
        </p>
    </div>
</article>
