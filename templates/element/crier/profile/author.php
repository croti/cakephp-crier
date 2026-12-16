<?php
/**
 * Section of Crowd's profile page (event Crowd.Profile.sections): the
 * author the signed-in user writes as. The fields are named
 * "crier_author.<column>"; see Crier\Integration\AuthorProfile.
 *
 * @var \Cake\View\View $this
 * @var \Crier\Model\Entity\Author $author
 * @var string|null $authorUrl
 * @var bool|null $pictureFallback Whether an empty picture shows the profile picture
 */
use function Cake\Core\h;
use function Cake\I18n\__d;

$pictureFallback ??= false;
$field = fn(string $name, array $options): string => $this->element('Crier.crier/manage/field', [
    'field' => 'crier_author.' . $name,
    'options' => $options + ['required' => false],
]);
?>
<p class="form-text mt-0 mb-3">
    <?= h(__d('crier', 'Shown with your posts.')) ?>
    <?php if (!empty($authorUrl)) : ?>
        <?php /* BlogUrl gives the address with the base path already. */ ?>
        <a href="<?= h($authorUrl) ?>"><?= h(__d('crier', 'View your author page')) ?></a>
    <?php endif; ?>
</p>
<?php if (!$author->active) : ?>
    <p class="form-text mt-0 mb-3">
        <?= h(__d('crier', 'This author is inactive: it is not offered for new posts.')) ?>
    </p>
<?php endif; ?>
<?= $field('name', ['type' => 'text', 'label' => __d('crier', 'Name'), 'maxlength' => 100]) ?>
<?= $field('bio', ['type' => 'textarea', 'rows' => 4, 'label' => __d('crier', 'About you as an author')]) ?>
<?= $field('avatar', [
    'type' => 'text',
    'inputmode' => 'url',
    'label' => __d('crier', 'Picture'),
    'placeholder' => __d('crier', 'https://… or /…'),
    'maxlength' => 2048,
] + ($pictureFallback
    ? ['help' => __d('crier', 'Empty: your profile picture is shown while your profile page is public.')]
    : [])) ?>
