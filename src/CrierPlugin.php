<?php
declare(strict_types=1);

namespace Crier;

use Cake\Console\CommandCollection;
use Cake\Core\BasePlugin;
use Cake\Core\Configure;
use Cake\Core\Plugin;
use Cake\Core\PluginApplicationInterface;
use Cake\Routing\Route\DashedRoute;
use Cake\Routing\RouteBuilder;
use Cake\Utility\Inflector;
use Crier\Command\InstallCommand;
use Crier\Command\RevisionsPruneCommand;
use Crier\Command\RolesCommand;
use Crier\Install\AppConfigFile;
use Crier\Integration\AuthorProfile;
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
     * Whether the controller alias autoloader is registered.
     *
     * @var bool
     */
    protected static bool $aliasing = false;

    /**
     * Routing prefix of the admin pages: `Crier.manage.prefix`, by default
     * `Manage`; e.g. "Admin", nested "Admin/Blog". Each segment is
     * camelized ("admin" becomes "Admin"). Empty: `Manage`.
     *
     * @return string
     */
    public static function prefix(): string
    {
        $prefix = Configure::read('Crier.manage.prefix');
        $prefix = is_string($prefix) ? trim($prefix, '/ ') : '';
        if ($prefix === '') {
            return 'Manage';
        }

        return implode('/', array_map(
            fn(string $part): string => Inflector::camelize(Inflector::underscore(trim($part))),
            explode('/', $prefix),
        ));
    }

    /**
     * URL path of the admin pages: `Crier.manage.path`, by default
     * /admin/blog; null: /<prefix>/blog (e.g. /admin/blog for the prefix
     * Admin); false or empty: no routes.
     *
     * @return string|null
     */
    public static function path(): ?string
    {
        $path = Configure::read('Crier.manage.path');
        if ($path === null) {
            $path = implode('/', array_map(
                [Inflector::class, 'dasherize'],
                explode('/', static::prefix()),
            )) . '/blog';
        }
        if (!is_string($path) || trim($path, '/') === '') {
            return null;
        }

        return '/' . trim($path, '/');
    }

    /**
     * URL array of an admin page with the configured prefix, for links from
     * outside the admin pages (inside them prefix and plugin are inherited).
     *
     * @param array<array-key, mixed> $url Controller, action, pass …
     * @return array<array-key, mixed>
     */
    public static function url(array $url): array
    {
        return ['prefix' => static::prefix(), 'plugin' => 'Crier'] + $url;
    }

    /**
     * Autoloader for the admin controllers under another prefix. They exist
     * once, in `Crier\Controller\Manage`; for the prefix Admin CakePHP looks
     * for `Crier\Controller\Admin\PostsController`, which this autoloader
     * answers with an alias of the real class (only for the prefix
     * configured at that moment).
     *
     * @return void
     */
    public static function aliasControllers(): void
    {
        if (static::$aliasing) {
            return;
        }
        static::$aliasing = true;
        spl_autoload_register(function (string $class): void {
            $prefix = static::prefix();
            if ($prefix === 'Manage') {
                return;
            }
            $namespace = 'Crier\\Controller\\' . str_replace('/', '\\', $prefix) . '\\';
            if (!str_starts_with($class, $namespace)) {
                return;
            }
            $name = substr($class, strlen($namespace));
            $isController = $name !== '' && !str_contains($name, '\\') && str_ends_with($name, 'Controller');
            if ($isController && class_exists('Crier\\Controller\\Manage\\' . $name)) {
                class_alias('Crier\\Controller\\Manage\\' . $name, $class);
            }
        });
    }

    /**
     * @param \Cake\Core\PluginApplicationInterface $app The host application
     * @return void
     */
    public function bootstrap(PluginApplicationInterface $app): void
    {
        static::loadConfig();
        static::aliasControllers();
        static::announcePrefix();
        if (Plugins::uses(Plugins::CROUTE)) {
            CrouteSetup::apply();
        }
        // Checks `AuthorProfile::enabled()` on each event: the app may
        // switch Crowd or the section off after the plugin booted.
        AuthorProfile::register();
    }

    /**
     * Tell the controller scanners of Crowd (permission matrix) and Croute
     * (route picker, automatic menus) that the controllers in Manage answer
     * to the configured prefix: `<Plugin>.discovery.prefixes`.
     *
     * @return void
     */
    public static function announcePrefix(): void
    {
        $prefix = static::prefix();
        foreach (['Crowd', 'Croute'] as $scanner) {
            if (!Plugin::isLoaded($scanner)) {
                continue;
            }
            $key = $scanner . '.discovery.prefixes.Crier.Manage';
            if ($prefix === 'Manage') {
                Configure::delete($key);
            } else {
                Configure::write($key, $prefix);
            }
        }
    }

    /**
     * @param \Cake\Console\CommandCollection $commands Commands
     * @return \Cake\Console\CommandCollection
     */
    public function console(CommandCollection $commands): CommandCollection
    {
        return $commands
            ->add('crier install', InstallCommand::class)
            ->add('crier roles', RolesCommand::class)
            ->add('crier revisions prune', RevisionsPruneCommand::class);
    }

    /**
     * The admin area at `Crier.manage.path`, by default /admin/blog, with
     * the routing prefix `Crier.manage.prefix` (default `Manage`). The path
     * may lie in any area or none. Set the path to false (or load the plugin
     * with `['routes' => false]`) to connect your own routes.
     *
     * @param \Cake\Routing\RouteBuilder $routes Route builder
     * @return void
     */
    public function routes(RouteBuilder $routes): void
    {
        $this->blogRoutes($routes);

        $path = static::path();
        if ($path === null) {
            return;
        }
        static::aliasControllers();

        $routes->scope(
            $path,
            ['plugin' => 'Crier', 'prefix' => static::prefix()],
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
        $defaults = static::merge($defaults, AppConfigFile::read());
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
