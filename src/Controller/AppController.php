<?php
declare(strict_types=1);

namespace Crier\Controller;

use App\Controller\AppController as BaseController;
use Cake\Core\Configure;
use Cake\Event\EventInterface;

/**
 * Base of Crier's controllers. Extends the application's AppController,
 * so its authentication, authorization and theme apply here too.
 */
class AppController extends BaseController
{
    /**
     * Layout from `Crier.manage.layout`.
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
    }
}
