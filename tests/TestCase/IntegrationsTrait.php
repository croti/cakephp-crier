<?php
declare(strict_types=1);

namespace Crier\Test\TestCase;

use Cake\Core\Configure;
use Cake\Core\Plugin;
use Crier\CrierPlugin;
use Crowd\Permission\PermissionChecker;

/**
 * Loads plugins of the family (Cronyx, Croute, Crowd) for a test: into the
 * global plugin collection and, through `TestApp.plugins`, into the test
 * app of integration requests. Unloads them afterwards.
 */
trait IntegrationsTrait
{
    /**
     * @param string ...$plugins Plugin names
     * @return void
     */
    protected function loadFamily(string ...$plugins): void
    {
        foreach ($plugins as $plugin) {
            if (!class_exists($plugin . '\\' . $plugin . 'Plugin')) {
                $this->markTestSkipped($plugin . ' is not installed.');
            }
        }
        Configure::write('TestApp.plugins', $plugins);
        foreach ($plugins as $plugin) {
            $instance = Plugin::getCollection()->create($plugin);
            Plugin::getCollection()->add($instance);
            if (method_exists($instance, 'loadConfig')) {
                $instance::loadConfig();
            }
        }
        $this->resetFamily();
        CrierPlugin::loadConfig();
    }

    /**
     * @return void
     */
    protected function unloadFamily(): void
    {
        Configure::delete('TestApp.plugins');
        foreach (['Cronyx', 'Croute', 'Crowd'] as $plugin) {
            if (Plugin::getCollection()->has($plugin)) {
                Plugin::getCollection()->remove($plugin);
            }
            Configure::delete($plugin);
        }
        $this->resetFamily();
        Configure::delete('Crier');
        CrierPlugin::loadConfig();
    }

    /**
     * Static caches of the plugins.
     *
     * @return void
     */
    protected function resetFamily(): void
    {
        if (class_exists(PermissionChecker::class)) {
            PermissionChecker::reset();
        }
    }
}
