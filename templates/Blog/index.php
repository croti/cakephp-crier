<?php
/**
 * A list of posts: the overview, a category, a tag, an author or a month.
 *
 * @var \Cake\View\View $this
 * @var iterable<\Crier\Model\Entity\Post> $posts
 * @var array{title: string, description: string, kind: string, category?: \Crier\Model\Entity\Category, children?: list<\Crier\Model\Entity\Category>, tag?: \Crier\Model\Entity\Tag, author?: \Crier\Model\Entity\Author} $page
 * @var string $blogTitle
 * @var array<string, mixed>|null $sidebar
 */
use function Cake\Core\h;
use function Cake\I18n\__d;

$this->Crier->assets();
$this->assign('title', $page['kind'] === 'index' ? $page['title'] : $page['title'] . ' – ' . $blogTitle);
if ($page['description'] !== '') {
    $this->Html->meta('description', mb_strimwidth($page['description'], 0, 300, '…'), ['block' => true]);
}
// Full address: HtmlHelper would add the base path to a built path again.
$feed = $this->Crier->feedUrl(true);
if ($feed !== null) {
    $this->Html->meta('rss', $feed, ['title' => $blogTitle, 'block' => true]);
}
if ($this->Paginator->current() > 1) {
    $this->Html->meta(['name' => 'robots', 'content' => 'noindex, follow'], null, ['block' => true]);
}
$empty = true;
?>
<div class="crier-blog crier-blog-<?= h($page['kind']) ?><?= !empty($sidebar) ? ' crier-with-sidebar' : '' ?>">
    <div class="crier-main">
        <header class="crier-list-header">
            <?php if ($page['kind'] !== 'index') : ?>
                <p class="crier-kicker">
                    <?= $this->Crier->link($blogTitle, $this->Crier->indexUrl()) ?>
                </p>
            <?php endif; ?>
            <h1 class="crier-list-title"><?= h($page['title']) ?></h1>
            <?php if ($page['description'] !== '') : ?>
                <p class="crier-list-description"><?= nl2br(h($page['description'])) ?></p>
            <?php endif; ?>
            <?php if (!empty($page['children'])) : ?>
                <ul class="crier-subcategories">
                    <?php foreach ($page['children'] as $child) : ?>
                        <li><?= $this->Crier->link($child->name, $this->Crier->categoryUrl($child)) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </header>

        <div class="crier-posts">
            <?php foreach ($posts as $post) :
                $empty = false; ?>
                <?= $this->element('Crier.crier/blog/teaser', ['post' => $post]) ?>
            <?php endforeach; ?>
        </div>
        <?php if ($empty) : ?>
            <p class="crier-empty"><?= __d('crier', 'There are no posts here yet.') ?></p>
        <?php endif; ?>

        <?= $this->element('Crier.crier/blog/pagination') ?>
    </div>
    <?php if (!empty($sidebar)) : ?>
        <?= $this->element('Crier.crier/blog/sidebar', $sidebar) ?>
    <?php endif; ?>
</div>
