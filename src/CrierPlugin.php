<?php
declare(strict_types=1);

namespace Crier;

use Cake\Console\CommandCollection;
use Cake\Core\BasePlugin;
use Cake\Core\Configure;
use Cake\Core\PluginApplicationInterface;
use Cake\Routing\Route\DashedRoute;
use Cake\Routing\RouteBuilder;
use Crier\Command\RevisionsPruneCommand;
use Crier\Command\RolesCommand;
use Crier\Integration\CrouteSetup;
use Crier\Integration\Plugins;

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
    protected bool $consoleEnabled = true;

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
        if (Plugins::uses(Plugins::CROUTE)) {
            CrouteSetup::apply();
        }
    }

    /**
     * @param \Cake\Console\CommandCollection $commands Commands
     * @return \Cake\Console\CommandCollection
     */
    public function console(CommandCollection $commands): CommandCollection
    {
        return $commands
            ->add('crier roles', RolesCommand::class)
            ->add('crier revisions prune', RevisionsPruneCommand::class);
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
        $this->blogRoutes($routes);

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
     * The public blog at `Crier.blog.path`, by default /blog. All routes are
     * named (`crier.blog`, `crier.post`, …), so links do not depend on the
     * path; see `Crier\Routing\BlogUrl`.
     *
     * @param \Cake\Routing\RouteBuilder $routes Route builder
     * @return void
     */
    protected function blogRoutes(RouteBuilder $routes): void
    {
        $path = Configure::read('Crier.blog.path');
        if (!is_string($path) || $path === '') {
            return;
        }

        $routes->scope(
            '/' . trim($path, '/'),
            ['plugin' => 'Crier'],
            function (RouteBuilder $routes): void {
                $slug = '[a-z0-9]+(?:-[a-z0-9]+)*';
                $routes->connect('/', ['controller' => 'Blog', 'action' => 'index'], ['_name' => 'crier.blog']);
                $routes->connect('/feed', ['controller' => 'Feed', 'action' => 'rss'], ['_name' => 'crier.feed']);
                $routes->connect('/sitemap.xml', ['controller' => 'Feed', 'action' => 'sitemap'], [
                    '_name' => 'crier.sitemap',
                ]);
                foreach (['category', 'tag', 'author'] as $kind) {
                    $routes->connect('/' . $kind . '/{slug}', ['controller' => 'Blog', 'action' => $kind], [
                        '_name' => 'crier.' . $kind,
                        'pass' => ['slug'],
                        'slug' => $slug,
                    ]);
                }
                $routes->connect('/archive/{year}', ['controller' => 'Blog', 'action' => 'archive'], [
                    '_name' => 'crier.year',
                    'pass' => ['year'],
                    'year' => '[12][0-9]{3}',
                ]);
                $routes->connect('/archive/{year}/{month}', ['controller' => 'Blog', 'action' => 'archive'], [
                    '_name' => 'crier.month',
                    'pass' => ['year', 'month'],
                    'year' => '[12][0-9]{3}',
                    'month' => '0[1-9]|1[0-2]',
                ]);
                $routes->connect('/{slug}', ['controller' => 'Blog', 'action' => 'view'], [
                    '_name' => 'crier.post',
                    'pass' => ['slug'],
                    'slug' => $slug,
                ]);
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
