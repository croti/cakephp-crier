<?php
declare(strict_types=1);

namespace Crier\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Crier\Integration\CrowdRoles;
use Crier\Integration\Plugins;
use RuntimeException;

/**
 * `bin/cake crier roles`: the Crowd roles author and editor with their
 * permissions for the blog's admin pages.
 */
class RolesCommand extends Command
{
    /**
     * @return string
     */
    public static function defaultName(): string
    {
        return 'crier roles';
    }

    /**
     * @return string
     */
    public static function getDescription(): string
    {
        return 'Create the Crowd roles author and editor for the blog.';
    }

    /**
     * @param \Cake\Console\ConsoleOptionParser $parser Parser
     * @return \Cake\Console\ConsoleOptionParser
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser->setDescription([
            static::getDescription(),
            '',
            'author: writes posts and edits their own; uploads images.',
            'editor: all posts, categories, tags, authors and media.',
            'Existing roles keep their other permissions; missing ones are added.',
        ]);
    }

    /**
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console
     * @return int
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        if (!Plugins::uses(Plugins::CROWD)) {
            $io->error('Crowd is not loaded (or switched off with Crier.crowd = false).');

            return static::CODE_ERROR;
        }
        try {
            $result = (new CrowdRoles())->apply();
        } catch (RuntimeException $e) {
            $io->error($e->getMessage());

            return static::CODE_ERROR;
        }
        foreach ($result as $alias => $done) {
            $io->out(sprintf(
                '%s: %s, %d permission(s) added.',
                $alias,
                $done['created'] ? 'created' : 'exists',
                $done['added'],
            ));
            if (!$done['created'] && $done['added'] > 0) {
                $io->warning(sprintf(
                    'The existing role %s got the blog permissions above; check it with: bin/cake crowd permissions',
                    $alias,
                ));
            }
        }
        $io->success('Assign them with: bin/cake crowd role assign author someone@example.com');

        return static::CODE_SUCCESS;
    }
}
