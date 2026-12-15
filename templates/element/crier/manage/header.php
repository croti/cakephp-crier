<?php
/**
 * Head of the admin pages: breadcrumbs, title, actions and the tabs.
 *
 * With `Crier.manage.useBlocks` the title, breadcrumbs and actions go to the
 * layout (blocks `title`, `actions` and the Breadcrumbs helper), otherwise
 * they are rendered here.
 *
 * @var \Cake\View\View $this
 * @var string $title Page title
 * @var array<array{0: string, 1?: array<string, mixed>|string|null}> $crumbs Breadcrumbs after "Blog"
 * @var string $actions Buttons (HTML)
 * @var bool $crierUseBlocks
 */
use Crier\Integration\Plugins;
use Crowd\View\Helper\UserHelper;
use function Cake\Core\h;
use function Cake\I18n\__d;

$actions ??= '';
$crumbs ??= [];
$tabs = [
    'Posts' => __d('crier', 'Posts'),
    'Categories' => __d('crier', 'Categories'),
    'Tags' => __d('crier', 'Tags'),
    'Authors' => __d('crier', 'Authors'),
    'Media' => __d('crier', 'Media'),
];
$current = $this->getRequest()->getParam('controller');
// With Crowd: only the tabs the user may open.
if (Plugins::crowdRights() && class_exists(UserHelper::class)) {
    if (!$this->helpers()->has('User')) {
        $this->loadHelper('User', ['className' => 'Crowd.User']);
    }
    $user = $this->helpers()->get('User');
    $tabs = array_filter(
        $tabs,
        fn(string $controller): bool => $controller === $current
            || !$user instanceof UserHelper
            || $user->can(['controller' => $controller, 'action' => 'index']),
        ARRAY_FILTER_USE_KEY,
    );
}

// Bootstrap markup, also for a layout that renders the breadcrumbs.
if (!str_starts_with(get_class($this->Breadcrumbs), 'BootstrapUI\\')) {
    $this->Breadcrumbs->setTemplates([
        'wrapper' => '<nav aria-label="' . h(__d('crier', 'Breadcrumbs')) . '"><ol{{attrs}}>{{content}}</ol></nav>',
        'item' => '<li class="breadcrumb-item"{{attrs}}><a href="{{url}}"{{innerAttrs}}>{{title}}</a></li>',
        'itemWithoutLink' => '<li class="breadcrumb-item active" aria-current="page"{{attrs}}>'
            . '<span{{innerAttrs}}>{{title}}</span></li>',
    ]);
}
$this->Breadcrumbs->add(__d('crier', 'Blog'), ['controller' => 'Posts', 'action' => 'index']);
foreach ($crumbs as $crumb) {
    $this->Breadcrumbs->add($crumb[0], $crumb[1] ?? null);
}
$this->assign('title', $title);

if (!empty($crierUseBlocks)) :
    $this->append('actions', $actions);
else : ?>
    <div class="crier-page-header d-flex flex-wrap align-items-end justify-content-between gap-3 mb-3">
        <div>
            <?= $this->Breadcrumbs->render(['class' => 'breadcrumb mb-1']) ?>
            <h1 class="h3 mb-0"><?= h($title) ?></h1>
        </div>
        <?php if ($actions !== '') : ?>
            <div class="d-flex flex-wrap gap-2"><?= $actions ?></div>
        <?php endif; ?>
    </div>
<?php endif; ?>
<ul class="crier-tabs nav nav-tabs mb-4">
    <?php foreach ($tabs as $controller => $label) :
        $active = $controller === $current; ?>
        <li class="nav-item">
            <?= $this->Html->link($label, ['controller' => $controller, 'action' => 'index'], [
                'class' => 'nav-link' . ($active ? ' active' : ''),
                'aria-current' => $active ? 'page' : false,
            ]) ?>
        </li>
    <?php endforeach; ?>
</ul>
