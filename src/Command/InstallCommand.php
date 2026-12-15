<?php
declare(strict_types=1);

namespace Crier\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Core\Configure;
use Crier\CrierPlugin;
use Crier\Install\InstallTrait;
use Crier\Integration\Plugins;
use Crier\Media\MediaStorage;
use RuntimeException;

/**
 * `bin/cake crier install`: addresses and routing prefix (written to the
 * app's config/crier.php), the tables, the media folder and, with Crowd,
 * the roles author and editor. Safe to run again.
 */
class InstallCommand extends Command
{
    use InstallTrait;

    /**
     * @return string
     */
    public static function defaultName(): string
    {
        return 'crier install';
    }

    /**
     * @return string
     */
    public static function getDescription(): string
    {
        return 'Set up Crier: addresses, routing prefix, tables, media folder and (with Crowd) the roles.';
    }

    /**
     * @param \Cake\Console\ConsoleOptionParser $parser Parser
     * @return \Cake\Console\ConsoleOptionParser
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription([
                static::getDescription(),
                '',
                'Asks for each setting; options answer the questions, --yes keeps the current values.',
                'The settings go to config/crier.php of your app; config/app.php still wins over them.',
            ])
            ->addOption('blog-path', ['help' => 'Address of the blog, e.g. /blog; false: no routes'])
            ->addOption('path', ['help' => 'Address of the admin pages, e.g. /admin/blog; false: no routes'])
            ->addOption('prefix', ['help' => 'Routing prefix of the admin pages, e.g. Manage or Admin'])
            ->addOption('connection', ['help' => 'Database connection', 'default' => 'default'])
            ->addOption('skip-migrations', ['boolean' => true, 'help' => 'Do not run the migrations'])
            ->addOption('no-roles', ['boolean' => true, 'help' => 'Do not create the Crowd roles'])
            ->addOption('yes', ['short' => 'y', 'boolean' => true, 'help' => 'Ask nothing: options or current values']);
    }

    /**
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console
     * @return int
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $oldPrefix = CrierPlugin::prefix();
        $io->out('<info>1. Settings</info>');
        try {
            $settings = [
                'blog' => [
                    'path' => $this->askPath(
                        $args,
                        $io,
                        'blog-path',
                        'Address of the blog',
                        Configure::read('Crier.blog.path'),
                    ),
                ],
                'manage' => [
                    'path' => $this->askPath(
                        $args,
                        $io,
                        'path',
                        'Address of the admin pages',
                        Configure::read('Crier.manage.path') ?? CrierPlugin::path(),
                    ),
                    'prefix' => $this->askPrefix($args, $io, 'prefix', 'Routing prefix of the admin pages', $oldPrefix),
                ],
            ];
            $this->saveSettings($settings, $io);
        } catch (RuntimeException $e) {
            $io->error($e->getMessage());

            return static::CODE_ERROR;
        }
        CrierPlugin::announcePrefix();
        $prefixChanged = CrierPlugin::prefix() !== $oldPrefix;

        $io->out('<info>2. Tables</info>');
        $ok = $this->migrate($args, $io);

        $io->out('<info>3. Media folder</info>');
        $ok = $this->mediaFolder($io) && $ok;

        if (Plugins::uses(Plugins::CROWD)) {
            $io->out('<info>4. Crowd roles</info>');
            if ($prefixChanged) {
                $io->warning(sprintf(
                    'The prefix changed from %s to %s: permissions given under %s no longer apply.',
                    $oldPrefix,
                    CrierPlugin::prefix(),
                    $oldPrefix,
                ));
            }
            if ($args->getOption('no-roles')) {
                $io->out('Roles skipped.');
            } elseif ($this->confirm($args, $io, 'Create (or complete) the roles author and editor?')) {
                $ok = $this->executeCommand(RolesCommand::class, [], $io) === static::CODE_SUCCESS && $ok;
            }
        }

        if (!$ok) {
            $io->error('Crier is not fully set up; see the messages above.');

            return static::CODE_ERROR;
        }
        $path = CrierPlugin::path();
        $io->success('Crier is set up.' . ($path !== null ? sprintf(' Admin pages: %s', $path) : ''));

        return static::CODE_SUCCESS;
    }

    /**
     * Create the media folder; it must be writable.
     *
     * @param \Cake\Console\ConsoleIo $io Console
     * @return bool
     */
    protected function mediaFolder(ConsoleIo $io): bool
    {
        $dir = MediaStorage::fromConfig()->path();
        if (!is_dir($dir)) {
            set_error_handler(fn(): bool => true);
            try {
                mkdir($dir, 0775, true);
            } finally {
                restore_error_handler();
            }
        }
        if (!is_dir($dir)) {
            $io->error(sprintf('Cannot create the media folder %s.', $dir));

            return false;
        }
        if (!is_writable($dir)) {
            $io->error(sprintf('The media folder %s is not writable.', $dir));

            return false;
        }
        $io->out(sprintf('Media folder: %s', $dir));

        return true;
    }
}
