<?php
declare(strict_types=1);

/**
 * Test bootstrap for Crier.
 *
 * Works standalone (vendor/ inside the plugin, as in CI) and when the plugin
 * lives inside an application (vendor/ further up). It never loads the host
 * application's bootstrap, so the tests only see Crier's own setup.
 * The database is SQLite in memory, built from the plugin's migrations.
 */

use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Core\Plugin;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\I18n;
use Cake\Utility\Security;
use Crier\CrierPlugin;
use Crowd\CrowdPlugin;
use Migrations\TestSuite\Migrator;
use TestApp\Controller\AppController;

$findRoot = function (string $root): string {
    do {
        $lastRoot = $root;
        $root = dirname($root);
        if (is_dir($root . '/vendor/cakephp/cakephp')) {
            return $root;
        }
    } while ($root !== $lastRoot);

    throw new RuntimeException('Cannot find vendor/cakephp/cakephp, run composer install first.');
};
$vendorRoot = $findRoot(__FILE__);
unset($findRoot);

require_once $vendorRoot . '/vendor/autoload.php';

$pluginRoot = dirname(__DIR__);

// Crier's own classes and the test app, also when the host application's
// autoloader does not know the plugin yet.
spl_autoload_register(function (string $class) use ($pluginRoot): void {
    $map = [
        'Crier\\Test\\' => '/tests/',
        'Crier\\' => '/src/',
        'TestApp\\' => '/tests/TestApp/src/',
    ];
    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $pluginRoot . $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }

            return;
        }
    }
});

// Crier's controllers extend the application's AppController; use the
// test app's, also when the plugin lives inside an application.
class_alias(AppController::class, 'App\Controller\AppController');

$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'crier-tests' . DIRECTORY_SEPARATOR;

if (!defined('DS')) {
    define('DS', DIRECTORY_SEPARATOR);
}
define('ROOT', $pluginRoot);
define('APP_DIR', 'TestApp');
define('APP', ROOT . DS . 'tests' . DS . 'TestApp' . DS . 'src' . DS);
define('WWW_ROOT', ROOT . DS . 'webroot' . DS);
define('CONFIG', ROOT . DS . 'tests' . DS . 'config' . DS);
define('TMP', $tmp);
define('LOGS', $tmp . 'logs' . DS);
define('CACHE', $tmp . 'cache' . DS);
define('CAKE_CORE_INCLUDE_PATH', $vendorRoot . DS . 'vendor' . DS . 'cakephp' . DS . 'cakephp');
define('CORE_PATH', CAKE_CORE_INCLUDE_PATH . DS);
define('CAKE', CORE_PATH . 'src' . DS);

foreach ([TMP, LOGS, CACHE] as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
}

require_once CORE_PATH . 'config' . DS . 'bootstrap.php';
// Global h(), __d() etc., as an app's bootstrap loads them for templates.
require_once CAKE . 'functions.php';

date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');

Configure::write('debug', true);
Configure::write('App', [
    'namespace' => 'TestApp',
    'encoding' => 'UTF-8',
    'defaultLocale' => 'en_US',
    'base' => false,
    'baseUrl' => false,
    'dir' => APP_DIR,
    'webroot' => 'webroot',
    'wwwRoot' => WWW_ROOT,
    'fullBaseUrl' => 'http://localhost',
    'imageBaseUrl' => 'img/',
    'jsBaseUrl' => 'js/',
    'cssBaseUrl' => 'css/',
    'paths' => [
        'plugins' => [ROOT . DS . 'tests' . DS . 'plugins' . DS],
        'templates' => [ROOT . DS . 'tests' . DS . 'TestApp' . DS . 'templates' . DS],
        'locales' => [ROOT . DS . 'resources' . DS . 'locales' . DS],
    ],
]);

// Form protection tokens in the editor tests.
Security::setSalt('crier-tests-salt-crier-tests-salt-crier-tests-salt');

// Independent of the machine's locale.
I18n::setLocale('en_US');

Cache::setConfig([
    '_cake_translations_' => ['className' => 'Array'],
    '_cake_model_' => ['className' => 'Array'],
    // Crowd's permissions, when the integration tests load Crowd.
    '_crowd_' => ['className' => 'Array'],
]);

ConnectionManager::setConfig('test', [
    'className' => 'Cake\\Database\\Connection',
    'driver' => 'Cake\\Database\\Driver\\Sqlite',
    'database' => ':memory:',
    'cacheMetadata' => false,
    'quoteIdentifiers' => true,
]);
ConnectionManager::alias('test', 'default');

Plugin::getCollection()->add(new CrierPlugin(['path' => $pluginRoot . DS]));
CrierPlugin::loadConfig();
CrierPlugin::aliasControllers();

// Crowd's tables too when Crowd is installed (dev dependency), for the
// integration tests; the plugin is loaded only while they run.
if (class_exists(CrowdPlugin::class)) {
    Plugin::getCollection()->add(new CrowdPlugin());
    (new Migrator())->runMany([['plugin' => 'Crier'], ['plugin' => 'Crowd']]);
    Plugin::getCollection()->remove('Crowd');
} else {
    (new Migrator())->run(['plugin' => 'Crier']);
}

// A plain app table with block content for the behavior tests.
ConnectionManager::get('test')->execute(
    'CREATE TABLE IF NOT EXISTS articles (id INTEGER PRIMARY KEY AUTOINCREMENT, title VARCHAR(100) NOT NULL, '
    . 'blocks TEXT NULL, body_html TEXT NULL, body_text TEXT NULL)',
);
