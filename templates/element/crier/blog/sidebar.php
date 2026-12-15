<?php
/**
 * Beside the lists: categories, archive by month, tags.
 *
 * @var \Cake\View\View $this
 * @var list<array{category: \Crier\Model\Entity\Category, depth: int}> $categories
 * @var list<array{year: int, month: int, count: int}> $archive
 * @var list<array{tag: \Crier\Model\Entity\Tag, count: int}> $tags
 */
use Cake\I18n\DateTime;
use function Cake\Core\h;
use function Cake\I18n\__d;

$current = $this->getRequest()->getAttribute('base') . $this->getRequest()->getPath();
$link = function (string $text, ?string $url, string $extra = '') use ($current): string {
    if ($url === null) {
        return h($text) . $extra;
    }
    $here = $url === $current;

    return $this->Crier->link($text, $url, ['aria-current' => $here ? 'page' : false]) . $extra;
};
$years = [];
foreach ($archive as $month) {
    $years[$month['year']][] = $month;
}
?>
<aside class="crier-sidebar">
    <?php if ($categories) : ?>
        <section class="crier-sidebar-section">
            <h2 class="crier-sidebar-title"><?= __d('crier', 'Categories') ?></h2>
            <ul class="crier-sidebar-list">
                <?php foreach ($categories as ['category' => $category, 'depth' => $depth]) : ?>
                    <li class="crier-depth-<?= min($depth, 3) ?>"><?= $link($category->name, $this->Crier->categoryUrl($category)) ?></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
    <?php if ($years) : ?>
        <section class="crier-sidebar-section">
            <h2 class="crier-sidebar-title"><?= __d('crier', 'Archive') ?></h2>
            <ul class="crier-sidebar-list">
                <?php foreach ($years as $year => $months) : ?>
                    <li>
                        <?= $link((string)$year, $this->Crier->archiveUrl($year)) ?>
                        <ul>
                            <?php foreach ($months as $month) :
                                $name = (string)(new DateTime(sprintf('%04d-%02d-01', $year, $month['month'])))->i18nFormat('MMMM'); ?>
                                <li><?= $link(
                                    $name,
                                    $this->Crier->archiveUrl($year, $month['month']),
                                    ' <span class="crier-count">(' . $month['count'] . ')</span>',
                                ) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
    <?php if ($tags) : ?>
        <section class="crier-sidebar-section">
            <h2 class="crier-sidebar-title"><?= __d('crier', 'Tags') ?></h2>
            <ul class="crier-tags">
                <?php foreach ($tags as ['tag' => $tag, 'count' => $count]) : ?>
                    <li><?= $link('#' . $tag->name, $this->Crier->tagUrl($tag), ' <span class="crier-count">' . $count . '</span>') ?></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
</aside>
