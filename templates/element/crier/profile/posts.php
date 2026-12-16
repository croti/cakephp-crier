<?php
/**
 * Section of Crowd's public profile page (event Crowd.Person.sections): the
 * latest posts of the person's author; see Crier\Integration\AuthorProfile.
 *
 * @var \Cake\View\View $this
 * @var \Crier\Model\Entity\Author $author
 * @var list<\Crier\Model\Entity\Post> $posts
 * @var int $count All listed posts of the author
 * @var string|null $authorUrl
 */
use function Cake\Core\h;
use function Cake\I18n\__d;

$crier = $this->helpers()->has('Crier') ? $this->Crier : $this->loadHelper('Crier', ['className' => 'Crier.Crier']);
?>
<ul class="list-unstyled crier-person-posts mb-3">
    <?php foreach ($posts as $post) : ?>
        <?php $url = $crier->postUrl($post); ?>
        <li class="mb-2">
            <?php if ($url !== null) : ?>
                <a href="<?= h($url) ?>" class="fw-semibold"><?= h($post->title) ?></a>
            <?php else : ?>
                <span class="fw-semibold"><?= h($post->title) ?></span>
            <?php endif; ?>
            <?php if ($post->published) : ?>
                <br><time class="small text-body-secondary" datetime="<?= h($post->published->format(DATE_ATOM)) ?>">
                    <?= h($crier->date($post->published)) ?>
                </time>
            <?php endif; ?>
        </li>
    <?php endforeach; ?>
</ul>
<?php if (!empty($authorUrl)) : ?>
    <p class="mb-0">
        <?php /* BlogUrl gives the address with the base path already. */ ?>
        <a href="<?= h($authorUrl) ?>">
            <?= h(__d('crier', 'All posts by {0}', $author->name)) ?> (<?= $count ?>)
        </a>
    </p>
<?php endif; ?>
