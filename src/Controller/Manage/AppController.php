<?php
declare(strict_types=1);

namespace Crier\Controller\Manage;

use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Crier\Controller\AppController as BaseController;
use Crier\Integration\Plugins;

/**
 * Base of the admin pages at `Crier.manage.path`, with the routing prefix
 * `Crier.manage.prefix` (see `CrierPlugin::aliasControllers()`). Crier checks no rights
 * of its own: protect the path with your app's authentication, or let
 * Crowd do it.
 */
class AppController extends BaseController
{
    /**
     * Whether the page belongs to the admin area (layout `Crier.manage.layout`
     * or Cronyx's admin layout).
     *
     * @var bool
     */
    protected bool $adminLayout = true;

    /**
     * @var array<string, mixed>
     */
    protected array $paginate = [];

    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        // The templates live in Manage/ whatever the routing prefix.
        $this->viewBuilder()->setTemplatePath('Manage/' . $this->getName());
        $this->paginate['limit'] = (int)Configure::read('Crier.manage.limit', 25);
    }

    /**
     * Layout from `Crier.manage.layout`; without one, Cronyx's admin layout
     * when Cronyx is used and the app has not chosen a layout. Whether the
     * layout shows the title, actions and breadcrumbs: `Crier.manage.useBlocks`,
     * by default true with Cronyx's layout.
     *
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event Event
     * @return void
     */
    public function beforeRender(EventInterface $event): void
    {
        parent::beforeRender($event);

        $useBlocks = Configure::read('Crier.manage.useBlocks');
        $layout = Configure::read('Crier.manage.layout');
        if ($this->adminLayout && is_string($layout) && $layout !== '') {
            $this->viewBuilder()->setLayout($layout);
        } elseif ($this->adminLayout && Plugins::uses(Plugins::CRONYX) && $this->viewBuilder()->getLayout() === null) {
            $builder = $this->viewBuilder();
            $builder->setLayout($builder->getTheme() === 'Cronyx' ? 'admin' : 'Cronyx.admin');
            $this->set('cronyxArea', 'admin');
            $useBlocks ??= true;
        }
        $this->viewBuilder()->addHelper('Crier.BlockEditor')->addHelper('Crier.Crier');
        $this->set('crierUseBlocks', (bool)$useBlocks);
    }

    /**
     * A whole-number query parameter, or null.
     *
     * @param string $name Parameter
     * @return int|null
     */
    protected function intQuery(string $name): ?int
    {
        $value = $this->request->getQuery($name);

        return is_string($value) && ctype_digit($value) ? (int)$value : null;
    }

    /**
     * The trimmed search text of the `q` parameter.
     *
     * @return string
     */
    protected function searchText(): string
    {
        $value = $this->request->getQuery('q');

        return is_string($value) ? mb_substr(trim($value), 0, 100) : '';
    }
}
