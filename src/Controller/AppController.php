<?php
declare(strict_types=1);

namespace Crier\Controller;

use App\Controller\AppController as BaseController;

/**
 * Base of Crier's controllers. Extends the application's AppController,
 * so its authentication, authorization and theme apply here too.
 *
 * @property \Cake\Controller\Component\FlashComponent $Flash
 */
class AppController extends BaseController
{
    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        if (!$this->components()->has('Flash')) {
            $this->loadComponent('Flash');
        }
    }
}
