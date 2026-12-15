<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Command;

use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use Crier\CrierPlugin;

/**
 * `bin/cake crier revisions prune`.
 */
class RevisionsPruneCommandTest extends TestCase
{
    use ConsoleIntegrationTestTrait;

    /**
     * @var array<string>
     */
    protected array $fixtures = [
        'plugin.Crier.Authors',
        'plugin.Crier.Categories',
        'plugin.Crier.Tags',
        'plugin.Crier.Posts',
        'plugin.Crier.Revisions',
        'plugin.Crier.PostsTags',
        'plugin.Crier.Comments',
    ];

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        DateTime::setTestNow(null);
        Configure::delete('Crier');
        CrierPlugin::loadConfig();
        parent::tearDown();
    }

    public function testPrune(): void
    {
        DateTime::setTestNow('2026-01-01 10:00:00');
        $posts = $this->getTableLocator()->get('Crier.Posts');
        $post = $posts->saveOrFail($posts->newEntity(['title' => 'T0', 'status' => 'draft']));
        foreach (range(1, 4) as $n) {
            $posts->saveOrFail($posts->patchEntity($post, ['title' => 'T' . $n]), ['revisionMerge' => false]);
        }
        Configure::write('Crier.revisions.keep', 3);
        DateTime::setTestNow('2026-12-01 10:00:00');

        $this->exec('crier revisions prune');
        $this->assertExitSuccess();
        $this->assertOutputContains('2 version(s) deleted.');

        $this->exec('crier revisions prune --days 30');
        $this->assertExitSuccess();
        $this->assertOutputContains('2 version(s) deleted.');
        $this->assertSame(1, $this->getTableLocator()->get('Crier.Revisions')->find()->count());

        $this->exec('crier revisions prune --days x');
        $this->assertExitError();
    }
}
