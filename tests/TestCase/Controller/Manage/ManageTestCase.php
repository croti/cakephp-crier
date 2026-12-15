<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Controller\Manage;

use Cake\Core\Configure;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Crier\CrierPlugin;
use Crier\Model\Entity\Post;
use Crier\Model\Table\PostsTable;

/**
 * Base of the admin page tests: all Crier tables, the posts table at hand.
 */
abstract class ManageTestCase extends TestCase
{
    use IntegrationTestTrait;

    /**
     * @var array<string>
     */
    protected array $fixtures = [
        'plugin.Crier.Authors',
        'plugin.Crier.Categories',
        'plugin.Crier.Tags',
        'plugin.Crier.Posts',
        'plugin.Crier.Revisions',
        'plugin.Crier.Autosaves',
        'plugin.Crier.PostsTags',
        'plugin.Crier.Comments',
    ];

    protected PostsTable $Posts;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        /** @var \Crier\Model\Table\PostsTable $posts */
        $posts = $this->getTableLocator()->get('Crier.Posts');
        $this->Posts = $posts;
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        Configure::delete('Crier');
        CrierPlugin::loadConfig();
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $data Data
     * @return \Crier\Model\Entity\Post
     */
    protected function makePost(array $data): Post
    {
        return $this->Posts->saveOrFail($this->Posts->newEntity($data + ['status' => 'draft'], ['associated' => ['Tags']]));
    }
}
