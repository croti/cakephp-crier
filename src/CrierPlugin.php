<?php
declare(strict_types=1);

namespace Crier;

use Cake\Core\BasePlugin;
use Cake\Core\Configure;
use Cake\Core\PluginApplicationInterface;
use Cake\Routing\Route\DashedRoute;
use Cake\Routing\RouteBuilder;

/**
 * Crier blog plugin.
 */
class CrierPlugin extends BasePlugin
{
    /**
     * @var bool
     */
    protected bool $routesEnabled = true;

    /**
     * @var bool
     */
    protected bool $middlewareEnabled = false;

    /**
     * @var bool
     */
    protected bool $consoleEnabled = false;

    /**
     * @var bool
     */
    protected bool $servicesEnabled = false;

    /**
     * @param \Cake\Core\PluginApplicationInterface $app The host application
     * @return void
     */
    public function bootstrap(PluginApplicationInterface $app): void
    {
        static::loadConfig();
    }

    /**
     * The admin area at `Crier.manage.path`, by default /admin/blog. The path
     * may lie in any area or none; the controllers always use the plugin's
     * own `Manage` prefix. Set the path to false (or load the plugin with
     * `['routes' => false]`) to connect your own routes.
     *
     * @param \Cake\Routing\RouteBuilder $routes Route builder
     * @return void
     */
    public function routes(RouteBuilder $routes): void
    {
        $path = Configure::read('Crier.manage.path');
        if (!is_string($path) || trim($path, '/') === '') {
            return;
        }

        $routes->scope(
            '/' . trim($path, '/'),
            ['plugin' => 'Crier', 'prefix' => 'Manage'],
            function (RouteBuilder $routes): void {
                $routes->setRouteClass(DashedRoute::class);
                $routes->connect('/', ['controller' => 'Posts', 'action' => 'index']);
                $routes->connect('/preview', ['controller' => 'Preview', 'action' => 'blocks']);
                $routes->fallbacks();
            },
        );
    }

    /**
     * Write the merged configuration to `Configure::read('Crier')`.
     *
     * App values win over the defaults; lists are replaced as a whole.
     *
     * @return void
     */
    public static function loadConfig(): void
    {
        /** @var array<string, mixed> $defaults */
        $defaults = require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'crier.php';
        Configure::write('Crier', static::merge($defaults, (array)Configure::read('Crier', [])));
    }

    /**
     * Recursive merge for associative arrays; lists replace the default.
     *
     * @param array<array-key, mixed> $defaults Defaults
     * @param array<array-key, mixed> $values App values
     * @return array<array-key, mixed>
     */
    public static function merge(array $defaults, array $values): array
    {
        foreach ($values as $key => $value) {
            if (
                is_array($value)
                && isset($defaults[$key])
                && is_array($defaults[$key])
                && !array_is_list($value)
                && !array_is_list($defaults[$key])
            ) {
                $defaults[$key] = static::merge($defaults[$key], $value);
            } else {
                $defaults[$key] = $value;
            }
        }

        return $defaults;
    }
}
