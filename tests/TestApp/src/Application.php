<?php
declare(strict_types=1);

namespace TestApp;

use Cake\Core\Configure;
use Cake\Http\BaseApplication;
use Cake\Http\Middleware\BodyParserMiddleware;
use Cake\Http\MiddlewareQueue;
use Cake\Routing\Middleware\RoutingMiddleware;
use Cake\Routing\RouteBuilder;
use Crier\CrierPlugin;

/**
 * Minimal application for the integration tests.
 */
class Application extends BaseApplication
{
    /**
     * @return void
     */
    public function bootstrap(): void
    {
        // The constructor replaced the global plugin collection.
        $this->addPlugin(new CrierPlugin(['path' => ROOT . DS]));
        // Plugins of the family for the integration tests
        // (Crier\Test\TestCase\IntegrationsTrait).
        foreach ((array)Configure::read('TestApp.plugins') as $plugin) {
            $this->addPlugin($plugin);
        }
    }

    /**
     * @param \Cake\Http\MiddlewareQueue $middlewareQueue Queue
     * @return \Cake\Http\MiddlewareQueue
     */
    public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
    {
        return $middlewareQueue
            ->add(new RoutingMiddleware($this))
            ->add(new BodyParserMiddleware());
    }

    /**
     * @param \Cake\Routing\RouteBuilder $routes Routes
     * @return void
     */
    public function routes(RouteBuilder $routes): void
    {
    }
}
