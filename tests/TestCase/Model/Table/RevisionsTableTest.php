<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Model\Table;

use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use Crier\CrierPlugin;
use Crier\Model\Entity\Post;
use Crier\Model\Table\PostsTable;
use Crier\Model\Table\RevisionsTable;

/**
 * Versions of posts, kept on every save.
 */
class RevisionsTableTest extends TestCase
{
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

    protected PostsTable $Posts;

    protected RevisionsTable $Revisions;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        DateTime::setTestNow('2026-12-10 10:00:00');
        /** @var \Crier\Model\Table\PostsTable $posts */
        $posts = $this->getTableLocator()->get('Crier.Posts');
        $this->Posts = $posts;
        $this->Revisions = $posts->Revisions->getTarget();
    }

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

    /**
     * @param \Crier\Model\Entity\Post|null $post Post to change, a new one when null
     * @param array<string, mixed> $data Data
     * @param array<string, mixed> $options Save options
     * @return \Crier\Model\Entity\Post
     */
    protected function save(?Post $post, array $data, array $options = []): Post
    {
        $post = $post === null
            ? $this->Posts->newEntity($data + ['status' => 'draft'], ['associated' => ['Tags']])
            : $this->Posts->patchEntity($post, $data, ['associated' => ['Tags']]);

        return $this->Posts->saveOrFail($post, $options);
    }

    /**
     * @param int $postId Post
     * @return list<\Crier\Model\Entity\Revision> Oldest first
     */
    protected function versions(int $postId): array
    {
        return $this->Revisions->find()->where(['post_id' => $postId])->orderByAsc('id')->all()->toList();
    }

    public function testFirstSaveKeepsAVersion(): void
    {
        $post = $this->save(null, ['title' => 'Hallo', 'tag_string' => 'PHP, Blog'], ['revisionUser' => ['id' => 3, 'name' => 'Erika']]);

        $versions = $this->versions($post->id);
        $this->assertCount(1, $versions);
        $this->assertSame(['created' => true], $versions[0]->changes);
        $this->assertSame('Hallo', $versions[0]->data['title']);
        $this->assertSame(['Blog', 'PHP'], $versions[0]->data['tags']);
        $this->assertSame(3, $versions[0]->user_id);
        $this->assertSame('Erika', $versions[0]->user_name);
    }

    public function testUnchangedSaveKeepsNothing(): void
    {
        $post = $this->save(null, ['title' => 'Hallo']);
        $post->setDirty('title');
        $this->Posts->saveOrFail($post);

        $this->assertCount(1, $this->versions($post->id));
    }

    public function testSavesOfOnePersonAreMerged(): void
    {
        $erika = ['revisionUser' => ['id' => 3, 'name' => 'Erika']];
        $post = $this->save(null, ['title' => 'Eins'], $erika);
        $this->save($post, ['title' => 'Zwei'], $erika);
        DateTime::setTestNow('2026-12-10 10:05:00');
        $this->save($post, ['title' => 'Drei'], $erika);

        $versions = $this->versions($post->id);
        $this->assertCount(2, $versions, 'the first version stays alone');
        $this->assertSame('Drei', $versions[1]->data['title']);
        $this->assertSame(['fields' => ['title']], $versions[1]->changes);

        // Later than the merge time: a new version.
        DateTime::setTestNow('2026-12-10 10:20:00');
        $this->save($post, ['title' => 'Vier'], $erika);
        $this->assertCount(3, $this->versions($post->id));

        // Someone else: a new version at once.
        $this->save($post, ['title' => 'Fünf'], ['revisionUser' => ['id' => 4, 'name' => 'Max']]);
        $this->assertCount(4, $this->versions($post->id));
    }

    public function testMergedBackToTheStateBefore(): void
    {
        $post = $this->save(null, ['title' => 'Eins']);
        $this->save($post, ['title' => 'Zwei']);
        $this->save($post, ['title' => 'Eins']);

        $this->assertCount(1, $this->versions($post->id));
    }

    public function testRestoredVersionsAreNotMerged(): void
    {
        $post = $this->save(null, ['title' => 'Eins']);
        $this->save($post, ['title' => 'Zwei']);
        $this->save($post, ['title' => 'Eins'], ['revisionMerge' => false, 'revisionRestored' => 1]);
        $this->save($post, ['title' => 'Drei']);

        $versions = $this->versions($post->id);
        $this->assertCount(4, $versions);
        $this->assertSame(1, $versions[2]->changes['restored']);
    }

    public function testSwitchedOff(): void
    {
        Configure::write('Crier.revisions.enabled', false);
        $post = $this->save(null, ['title' => 'Eins']);
        $this->save($post, ['title' => 'Zwei'], ['revision' => true]);

        $this->assertSame([], $this->versions($post->id));

        Configure::write('Crier.revisions.enabled', true);
        $this->save($post, ['title' => 'Drei'], ['revision' => false]);
        $this->assertSame([], $this->versions($post->id));
    }

    public function testKeep(): void
    {
        Configure::write('Crier.revisions.keep', 3);
        $post = $this->save(null, ['title' => 'T0'], ['revisionMerge' => false]);
        foreach (range(1, 5) as $n) {
            $this->save($post, ['title' => 'T' . $n], ['revisionMerge' => false]);
        }

        $this->assertSame(['T3', 'T4', 'T5'], array_map(fn($v) => $v->data['title'], $this->versions($post->id)));
    }

    public function testPruneOlderThan(): void
    {
        $post = $this->save(null, ['title' => 'Alt']);
        DateTime::setTestNow('2026-12-12 10:00:00');
        $this->save($post, ['title' => 'Neuer']);
        $other = $this->save(null, ['title' => 'Andere']);
        DateTime::setTestNow('2027-02-01 10:00:00');

        $this->assertSame(1, $this->Revisions->pruneOlderThan(30));

        $this->assertSame(['Neuer'], array_map(fn($v) => $v->data['title'], $this->versions($post->id)));
        $this->assertCount(1, $this->versions($other->id), 'the newest version of a post stays');
    }

    public function testDeletedWithThePost(): void
    {
        $post = $this->save(null, ['title' => 'Weg']);
        $this->Posts->deleteOrFail($post);

        $this->assertSame(0, $this->Revisions->find()->count());
    }
}
