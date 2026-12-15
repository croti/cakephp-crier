<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Model\Table;

use Cake\TestSuite\TestCase;
use Crier\Model\Table\TagsTable;

/**
 * Tags: one tag per slug.
 */
class TagsTableTest extends TestCase
{
    /**
     * @var array<string>
     */
    protected array $fixtures = [
        'plugin.Crier.Tags',
        'plugin.Crier.PostsTags',
        'plugin.Crier.Posts',
        'plugin.Crier.Revisions',
        'plugin.Crier.Categories',
        'plugin.Crier.Authors',
    ];

    protected TagsTable $Tags;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        /** @var \Crier\Model\Table\TagsTable $tags */
        $tags = $this->getTableLocator()->get('Crier.Tags');
        $this->Tags = $tags;
    }

    public function testSameNameIsAnError(): void
    {
        $this->Tags->saveOrFail($this->Tags->newEntity(['name' => 'CakePHP']));
        $tag = $this->Tags->newEntity(['name' => 'cakephp']);

        $this->assertFalse($this->Tags->save($tag));
        $this->assertSame(['uniqueSlug' => 'This tag exists already.'], $tag->getError('slug'));
    }

    public function testFromNames(): void
    {
        $php = $this->Tags->saveOrFail($this->Tags->newEntity(['name' => 'PHP']));

        $this->assertSame(
            [['id' => $php->id], ['name' => 'Blog']],
            $this->Tags->fromNames(' php , Blog,BLOG, ,'),
        );
        $this->assertSame([], $this->Tags->fromNames(' , '));
    }
}
