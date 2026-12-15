<?php
/**
 * Tag cloud or list, from `$this->Crier->tagCloud()`.
 *
 * @var \Cake\View\View $this
 * @var list<array{tag: \Crier\Model\Entity\Tag, count: int, step: int, url: string|null, label: string}> $items
 * @var string $style 'cloud' or 'list'
 * @var string|null $title Heading
 * @var string|null $class More CSS classes
 */
use function Cake\Core\h;
use function Cake\I18n\__d;

$classes = trim('crier-tag-cloud crier-tag-cloud-' . $style . ' ' . ($class ?? ''));
?>
<nav class="<?= h($classes) ?>" aria-label="<?= h($title ?? __d('crier', 'Tags')) ?>">
    <?php if ($title !== null) : ?>
        <h2 class="crier-tag-cloud-title"><?= h($title) ?></h2>
    <?php endif; ?>
    <ul class="crier-tags">
        <?php foreach ($items as $item) : ?>
            <li class="crier-tag-step-<?= (int)$item['step'] ?>">
                <?php if ($style === 'list') : ?>
                    <?= $this->Crier->link('#' . $item['tag']->name, $item['url'], ['rel' => 'tag']) ?>
                    <span class="crier-count"><?= (int)$item['count'] ?></span>
                <?php else : ?>
                    <?= $this->Crier->link('#' . $item['tag']->name, $item['url'], ['rel' => 'tag', 'title' => $item['label']]) ?>
                    <span class="crier-visually-hidden">(<?= h($item['label']) ?>)</span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
</nav>
