<?php
declare(strict_types=1);

namespace Crier\Routing;

use Cake\Core\Configure;
use Cake\Routing\Router;

/**
 * Paths inside the app (`/files/crier/a.png`, `/pages/about`) are stored
 * without the base path the app runs under (`/CakeTheme`), so posts keep
 * working when the app moves. The base is added when a page shows them.
 * Addresses with a scheme (`https://…`), `//host/…`, `#anchor` and
 * relative ones are left alone.
 */
final class AppPath
{
    /**
     * The address as stored: an app path without the base path.
     *
     * @param string $url Address
     * @return string
     */
    public static function strip(string $url): string
    {
        if (!self::isAppPath($url)) {
            return $url;
        }
        $base = self::base();
        if ($base !== '' && ($url === $base || str_starts_with($url, $base . '/'))) {
            $url = substr($url, strlen($base));
        }

        return $url === '' ? '/' : $url;
    }

    /**
     * The address for a page: app paths get the base path (and with
     * `$full` scheme and host). Also takes addresses stored with the base.
     *
     * @param string $url Address
     * @param bool $full With scheme and host
     * @return string
     */
    public static function url(string $url, bool $full = false): string
    {
        return self::isAppPath($url) ? Router::url(self::strip($url), $full) : $url;
    }

    /**
     * `strip()` for every address of a `srcset`.
     *
     * @param string $srcset Addresses with widths, separated by commas
     * @return string
     */
    public static function stripSrcset(string $srcset): string
    {
        return self::mapSrcset($srcset, self::strip(...));
    }

    /**
     * `url()` for every address of a `srcset`.
     *
     * @param string $srcset Addresses with widths, separated by commas
     * @return string
     */
    public static function srcset(string $srcset): string
    {
        return self::mapSrcset($srcset, fn(string $url): string => self::url($url));
    }

    /**
     * @param string $url Address
     * @return bool
     */
    private static function isAppPath(string $url): bool
    {
        return str_starts_with($url, '/') && !str_starts_with($url, '//');
    }

    /**
     * @return string The base path, '' at the root
     */
    private static function base(): string
    {
        $request = Router::getRequest();
        $base = $request !== null ? $request->getAttribute('base') : Configure::read('App.base');

        return is_string($base) ? rtrim($base, '/') : '';
    }

    /**
     * @param string $srcset Srcset
     * @param callable(string): string $map Change of each address
     * @return string
     */
    private static function mapSrcset(string $srcset, callable $map): string
    {
        if (trim($srcset) === '') {
            return $srcset;
        }
        $parts = [];
        foreach (explode(',', $srcset) as $candidate) {
            $pieces = preg_split('/\s+/', trim($candidate), 2) ?: [''];
            $parts[] = trim($map($pieces[0]) . ' ' . ($pieces[1] ?? ''));
        }

        return implode(', ', $parts);
    }
}
