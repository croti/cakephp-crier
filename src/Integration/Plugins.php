<?php
declare(strict_types=1);

namespace Crier\Integration;

use Cake\Core\Configure;
use Cake\Core\Plugin;

/**
 * Which plugins of the family Crier works with: `Crier.cronyx`,
 * `Crier.croute` and `Crier.crowd` (null: when loaded; false: never).
 */
final class Plugins
{
    public const CRONYX = 'Cronyx';
    public const CROUTE = 'Croute';
    public const CROWD = 'Crowd';

    /**
     * Whether Crier uses a plugin.
     *
     * @param string $plugin Plugin name, e.g. `Plugins::CROWD`
     * @return bool
     */
    public static function uses(string $plugin): bool
    {
        $setting = Configure::read('Crier.' . strtolower($plugin));
        if ($setting === false) {
            return false;
        }

        return Plugin::isLoaded($plugin);
    }

    /**
     * Whether Crowd checks rights: used, and its `authorization` not
     * switched off (then it only signs people in).
     *
     * @return bool
     */
    public static function crowdRights(): bool
    {
        return self::uses(self::CROWD) && Configure::read('Crowd.authorization') !== false;
    }
}
