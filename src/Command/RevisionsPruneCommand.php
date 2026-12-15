<?php
declare(strict_types=1);

namespace Crier\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;

/**
 * `bin/cake crier revisions prune`: delete old versions of posts.
 */
class RevisionsPruneCommand extends Command
{
    /**
     * @return string
     */
    public static function defaultName(): string
    {
        return 'crier revisions prune';
    }

    /**
     * @return string
     */
    public static function getDescription(): string
    {
        return 'Delete old versions of blog posts.';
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
                'Keeps at most Crier.revisions.keep versions of each post. With --days,',
                'versions older than that go too; the newest version of a post always stays.',
            ])
            ->addOption('days', [
                'help' => 'Also delete versions older than this many days.',
            ]);
    }

    /**
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console
     * @return int
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $days = $args->getOption('days');
        if ($days !== null && (!is_string($days) || !ctype_digit($days))) {
            $io->error('--days needs a whole number.');

            return static::CODE_ERROR;
        }
        /** @var \Crier\Model\Table\RevisionsTable $revisions */
        $revisions = $this->fetchTable('Crier.Revisions');
        $deleted = 0;
        $postIds = $revisions->find()->select(['post_id'])->distinct(['post_id'])->all()->extract('post_id');
        foreach ($postIds as $postId) {
            $deleted += $revisions->prune((int)$postId);
        }
        if ($days !== null) {
            $deleted += $revisions->pruneOlderThan((int)$days);
        }
        $io->success(sprintf('%d version(s) deleted.', $deleted));

        return static::CODE_SUCCESS;
    }
}
