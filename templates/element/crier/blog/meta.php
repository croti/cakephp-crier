<?php
/**
 * Date, author and category of a post.
 *
 * @var \Cake\View\View $this
 * @var \Crier\Model\Entity\Post $post
 */
use function Cake\Core\h;
use function Cake\I18n\__d;
?>
<p class="crier-meta">
    <?php if ($post->published) : ?>
        <time datetime="<?= h($post->published->format(DATE_ATOM)) ?>"><?= h($this->Crier->date($post->published)) ?></time>
    <?php endif; ?>
    <?php if ($post->author) : ?>
        <span class="crier-meta-author">
            <?= __d('crier', 'by {0}', $this->Html->link($post->author->name, (string)$this->Crier->authorUrl($post->author))) ?>
        </span>
    <?php endif; ?>
    <?php $category = $this->Crier->visibleCategory($post); ?>
    <?php if ($category) : ?>
        <span class="crier-meta-category">
            <?= __d('crier', 'in {0}', $this->Html->link($category->name, (string)$this->Crier->categoryUrl($category))) ?>
        </span>
    <?php endif; ?>
</p>
