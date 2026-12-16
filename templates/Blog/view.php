<?php
/**
 * One post.
 *
 * @var \Cake\View\View $this
 * @var \Crier\Model\Entity\Post $post
 * @var \Crier\Model\Entity\Post|null $newer
 * @var \Crier\Model\Entity\Post|null $older
 * @var string $blogTitle
 * @var array<string, mixed> $comments See BlogController::view()
 */
use function Cake\Core\h;
use function Cake\I18n\__d;

$this->Crier->assets();
$this->Crier->seo($post);
$this->assign('title', $post->title . ' – ' . $blogTitle);
// Full address: HtmlHelper would add the base path to a built path again.
$feed = $this->Crier->feedUrl(true);
if ($feed !== null) {
    $this->Html->meta('rss', $feed, ['title' => $blogTitle, 'block' => true]);
}
?>
<article class="crier-blog crier-post">
    <header class="crier-post-header">
        <p class="crier-kicker">
            <?= $this->Crier->link($blogTitle, $this->Crier->indexUrl()) ?>
            <?php $category = $this->Crier->visibleCategory($post); ?>
            <?php if ($category) : ?>
                <span aria-hidden="true">›</span>
                <?= $this->Crier->link($category->name, $this->Crier->categoryUrl($category)) ?>
            <?php endif; ?>
        </p>
        <h1 class="crier-post-title"><?= h($post->title) ?></h1>
        <?= $this->element('Crier.crier/blog/meta', ['post' => $post]) ?>
        <?php if ($post->teaser) : ?>
            <p class="crier-lead"><?= nl2br(h($post->teaser)) ?></p>
        <?php endif; ?>
    </header>

    <?php if ($post->cover_image) : ?>
        <figure class="crier-cover">
            <img src="<?= h($this->Crier->appUrl($post->cover_image)) ?>" alt="">
        </figure>
    <?php endif; ?>

    <div class="crier-post-body">
        <?= $this->Crier->blocks($post->blocks) ?>
    </div>

    <?php if ($post->tags) : ?>
        <ul class="crier-tags" aria-label="<?= h(__d('crier', 'Tags')) ?>">
            <?php foreach ($post->tags as $tag) : ?>
                <li><?= $this->Crier->link('#' . $tag->name, $this->Crier->tagUrl($tag), ['rel' => 'tag']) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if ($post->author && $post->author->bio) : ?>
        <aside class="crier-author-box">
            <?php $picture = $this->Crier->authorPicture($post->author); ?>
            <?php if ($picture !== null) : ?>
                <img class="crier-avatar" src="<?= h($picture) ?>" alt="" width="64" height="64">
            <?php endif; ?>
            <div>
                <p class="crier-author-name">
                    <?= $this->Crier->link($post->author->name, $this->Crier->authorUrl($post->author), ['rel' => 'author']) ?>
                </p>
                <p class="crier-author-bio"><?= nl2br(h($post->author->bio)) ?></p>
            </div>
        </aside>
    <?php endif; ?>

    <?php if ($newer || $older) : ?>
        <nav class="crier-neighbours" aria-label="<?= h(__d('crier', 'More posts')) ?>">
            <?php if ($older) : ?>
                <a class="crier-older" rel="prev" href="<?= h($this->Crier->postUrl($older)) ?>">
                    <span class="crier-neighbour-label"><?= __d('crier', 'Older post') ?></span>
                    <span class="crier-neighbour-title"><?= h($older->title) ?></span>
                </a>
            <?php endif; ?>
            <?php if ($newer) : ?>
                <a class="crier-newer" rel="next" href="<?= h($this->Crier->postUrl($newer)) ?>">
                    <span class="crier-neighbour-label"><?= __d('crier', 'Newer post') ?></span>
                    <span class="crier-neighbour-title"><?= h($newer->title) ?></span>
                </a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>

    <?= $this->element('Crier.crier/blog/comments', ['post' => $post, 'comments' => $comments]) ?>
</article>
