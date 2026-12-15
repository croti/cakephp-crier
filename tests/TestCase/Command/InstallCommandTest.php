<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Command;

use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Core\Configure;
use Cake\TestSuite\TestCase;
use Crier\CrierPlugin;
use Crier\Install\AppConfigFile;

/**
 * `bin/cake crier install`.
 */
class InstallCommandTest extends TestCase
{
    use ConsoleIntegrationTestTrait;

    protected string $dir;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = TMP . 'crier-install' . DS;
        $this->clean();
        mkdir($this->dir . 'media', 0775, true);
        AppConfigFile::$directory = $this->dir;
        AppConfigFile::$appDirectory = $this->dir;
        Configure::write('Crier.media.path', $this->dir . 'media' . DS . 'files');
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        AppConfigFile::$directory = null;
        AppConfigFile::$appDirectory = null;
        $this->clean();
        Configure::delete('Crier');
        CrierPlugin::loadConfig();
        parent::tearDown();
    }

    protected function clean(): void
    {
        foreach (['crier.php', 'app.php'] as $file) {
            if (is_file($this->dir . $file)) {
                unlink($this->dir . $file);
            }
        }
        foreach ([$this->dir . 'media' . DS . 'files', $this->dir . 'media'] as $folder) {
            if (is_dir($folder)) {
                rmdir($folder);
            }
        }
    }

    /**
     * Options answer the questions; the settings go to config/crier.php,
     * apply at once and are read again by loadConfig().
     */
    public function testOptionsAndFile(): void
    {
        $this->exec('crier install --yes --skip-migrations --prefix admin --path backend/blog');

        $this->assertExitSuccess();
        $this->assertOutputContains('Settings written to');
        $this->assertOutputContains('Crier is set up. Admin pages: /backend/blog');
        $this->assertSame('Admin', CrierPlugin::prefix());
        $this->assertDirectoryExists($this->dir . 'media' . DS . 'files');

        $file = (string)file_get_contents($this->dir . 'crier.php');
        $this->assertStringContainsString("'prefix' => 'Admin',", $file);
        $this->assertStringContainsString("'path' => '/backend/blog',", $file);
        $this->assertStringContainsString("'path' => '/blog',", $file);

        Configure::delete('Crier');
        CrierPlugin::loadConfig();
        $this->assertSame('Admin', Configure::read('Crier.manage.prefix'));
        $this->assertSame('/backend/blog', Configure::read('Crier.manage.path'));
        $this->assertSame(25, Configure::read('Crier.manage.limit'), 'the defaults stay');
    }

    /**
     * Without options the command asks; `false` switches routes off. A
     * second run keeps what the file has.
     */
    public function testQuestions(): void
    {
        $this->exec('crier install --skip-migrations', ['/news', 'false', 'Admin/Blog']);

        $this->assertExitSuccess();
        $this->assertOutputContains('Address of the blog');
        $this->assertSame('/news', Configure::read('Crier.blog.path'));
        $this->assertFalse(Configure::read('Crier.manage.path'));
        $this->assertSame('Admin/Blog', CrierPlugin::prefix());

        file_put_contents($this->dir . 'crier.php', str_replace(
            "    ],\n];",
            "        'limit' => 50,\n    ],\n];",
            (string)file_get_contents($this->dir . 'crier.php'),
        ));
        $this->exec('crier install --yes --skip-migrations --path /admin/news');
        $file = (string)file_get_contents($this->dir . 'crier.php');
        $this->assertStringContainsString("'limit' => 50,", $file, 'other keys of the file stay');
        $this->assertStringContainsString("'prefix' => 'Admin/Blog',", $file);
    }

    public function testInvalidValues(): void
    {
        $this->exec('crier install --yes --skip-migrations --prefix 1admin');
        $this->assertExitError();
        $this->assertErrorContains('Not a routing prefix: 1admin');
        $this->assertFileDoesNotExist($this->dir . 'crier.php');
    }

    /**
     * A wrong answer is asked again.
     */
    public function testInvalidAnswerIsAskedAgain(): void
    {
        $this->exec('crier install --skip-migrations', ['/blog', '/admin/<x>', '/admin/blog', 'Manage']);
        $this->assertExitSuccess();
        $this->assertErrorContains('Not a URL path: /admin/<x>');
        $this->assertSame('/admin/blog', Configure::read('Crier.manage.path'));
    }

    /**
     * A value that config/app.php sets wins: the command says so.
     */
    public function testAppConfigWins(): void
    {
        file_put_contents($this->dir . 'app.php', "<?php\nreturn ['Crier' => ['manage' => ['prefix' => 'Backend']]];\n");

        $this->exec('crier install --yes --skip-migrations --prefix Admin');

        $this->assertExitSuccess();
        $this->assertErrorContains('Crier.manage.prefix is also set in config/app.php');
        $this->assertSame('Manage', CrierPlugin::prefix());
        $this->assertTrue(AppConfigFile::setInApp('manage.prefix'));
        $this->assertFalse(AppConfigFile::setInApp('manage.path'));
    }
}
