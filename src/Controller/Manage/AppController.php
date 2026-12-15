<?php
declare(strict_types=1);

namespace Crier\Controller\Manage;

use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Crier\Controller\AppController as BaseController;

/**
 * Base of the admin pages at `Crier.manage.path`. Crier checks no rights
 * of its own: protect the path with your app's authentication.
 */
class AppController extends BaseController
{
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
        $this->paginate['limit'] = (int)Configure::read('Crier.manage.limit', 25);
    }

    /**
     * Layout from `Crier.manage.layout`; whether the layout shows the title,
     * actions and breadcrumbs (`Crier.manage.useBlocks`).
     *
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event Event
     * @return void
     */
    public function beforeRender(EventInterface $event): void
    {
        parent::beforeRender($event);

        $layout = Configure::read('Crier.manage.layout');
        if (is_string($layout) && $layout !== '') {
            $this->viewBuilder()->setLayout($layout);
        }
        $this->viewBuilder()->addHelper('Crier.BlockEditor')->addHelper('Crier.Crier');
        $this->set('crierUseBlocks', (bool)Configure::read('Crier.manage.useBlocks'));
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
