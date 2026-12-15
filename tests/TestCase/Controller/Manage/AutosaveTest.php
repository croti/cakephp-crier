<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Controller\Manage;

use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Crier\Model\Entity\Autosave;
use Crier\Model\Table\AutosavesTable;
use Crier\Revision\Snapshot;

/**
 * Automatic saves of the post form (Crier.autosave).
 */
class AutosaveTest extends ManageTestCase
{
    protected AutosavesTable $Autosaves;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        /** @var \Crier\Model\Table\AutosavesTable $autosaves */
        $autosaves = $this->getTableLocator()->get('Crier.Autosaves');
        $this->Autosaves = $autosaves;
        $this->enableCsrfToken();
    }

    /**
     * An automatic save of the form at the URL.
     *
     * @param string $url Form address
     * @param array<string, mixed> $data Form data
     * @return array<string, mixed> JSON answer
     */
    protected function autosave(string $url, array $data): array
    {
        $this->configRequest(['headers' => ['X-Crier-Autosave' => '1', 'Accept' => 'application/json']]);
        $this->post($url, $data);
        $this->configRequest(['headers' => []]);
        $this->assertResponseOk();
        $this->assertContentType('application/json');

        return (array)json_decode((string)$this->_response->getBody(), true);
    }

    /**
     * @param array<string, mixed> $data Changes
     * @return array<string, mixed>
     */
    protected function form(array $data = []): array
    {
        return $data + [
            'title' => 'Hallo',
            'slug' => 'hallo',
            'teaser' => '',
            'status' => 'draft',
            'published' => '',
            'category_id' => '',
            'author_id' => '',
            'tag_string' => 'PHP',
            'cover_image' => '',
            'meta_description' => '',
            'comments_open' => '1',
            'blocks' => [['type' => 'text', 'data' => ['html' => '<p>Eins</p>']]],
        ];
    }

    public function testFormIsReady(): void
    {
        $post = $this->makePost(['title' => 'Hallo']);
        $this->get('/admin/blog/posts/edit/' . $post->id);

        $this->assertResponseOk();
        $this->assertResponseRegExp('/<form [^>]*data-crier-autosave="\{&quot;interval&quot;:30,&quot;warn&quot;:true/');
        $this->assertResponseContains('data-crier-autosave-status');
        $this->assertResponseContains('/crier/js/crier-autosave.js');
        $this->assertResponseNotContains('crier-autosave-notice');

        Configure::write('Crier.autosave.enabled', false);
        $this->get('/admin/blog/posts/edit/' . $post->id);
        $this->assertResponseNotContains('data-crier-autosave');
        $this->assertResponseNotContains('crier-autosave.js');
    }

    public function testKeepsTheFormWithoutSavingThePost(): void
    {
        $post = $this->makePost($this->form());
        $revisions = $this->Posts->Revisions->find()->count();

        $answer = $this->autosave('/admin/blog/posts/edit/' . $post->id, $this->form([
            'title' => 'Hallo Welt',
            'tag_string' => 'PHP, CakePHP',
            '_method' => 'PUT',
        ]));

        $this->assertTrue($answer['saved']);
        $this->assertStringStartsWith('Saved automatically at ', $answer['message']);
        $this->assertSame('Hallo', $this->Posts->get($post->id)->title, 'the post is not saved');
        $this->assertSame($revisions, $this->Posts->Revisions->find()->count(), 'no version');
        $autosave = $this->Autosaves->findFor($post->id, null);
        $this->assertInstanceOf(Autosave::class, $autosave);
        $this->assertSame('Hallo Welt', $autosave->data['title']);
        $this->assertSame(['CakePHP', 'PHP'], $autosave->data['tags']);
        $this->assertSame(0, $this->Posts->Tags->find()->where(['name' => 'CakePHP'])->count(), 'no new tags yet');

        // The next one replaces it; an unknown status stays the stored one.
        $this->autosave('/admin/blog/posts/edit/' . $post->id, $this->form(['title' => 'Hallo Welt!', 'status' => 'bogus']));
        $this->assertSame('draft', $this->Autosaves->findFor($post->id, null)?->data['status']);
        $this->assertSame(1, $this->Autosaves->find()->count());
        $this->assertSame('Hallo Welt!', $this->Autosaves->findFor($post->id, null)?->data['title']);

        // Back to the saved post (the form sends the ids of the blocks): nothing to keep.
        $this->autosave('/admin/blog/posts/edit/' . $post->id, $this->form([
            'blocks' => $this->Posts->get($post->id)->blocks,
        ]));
        $this->assertSame(0, $this->Autosaves->find()->count());
    }

    public function testRestoreAndDiscard(): void
    {
        $post = $this->makePost($this->form());
        $this->autosave('/admin/blog/posts/edit/' . $post->id, $this->form([
            'title' => 'Ungespeichert',
            'blocks' => [['type' => 'text', 'data' => ['html' => '<p>Zwei</p>']]],
        ]));

        $this->get('/admin/blog/posts/edit/' . $post->id);
        $this->assertResponseContains('crier-autosave-notice');
        $this->assertResponseContains('There is an automatic save of ');
        $this->assertResponseNotContains('The post was saved after it.');
        $this->assertResponseContains('href="/admin/blog/posts/edit/' . $post->id . '?autosave=restore"');
        $this->assertResponseContains('action="/admin/blog/posts/edit/' . $post->id . '?autosave=discard"');
        $this->assertResponseContains('value="Hallo"');

        $this->get('/admin/blog/posts/edit/' . $post->id . '?autosave=restore');
        $this->assertResponseOk();
        $this->assertResponseContains('value="Ungespeichert"');
        $this->assertResponseContains('Zwei');
        $this->assertResponseNotContains('crier-autosave-notice');
        $this->assertSame('Hallo', $this->Posts->get($post->id)->title);
        $this->assertSame(1, $this->Autosaves->find()->count(), 'kept until saved');

        $this->post('/admin/blog/posts/edit/' . $post->id . '?autosave=discard');
        $this->assertRedirect('/admin/blog/posts/edit/' . $post->id);
        $this->assertSame(0, $this->Autosaves->find()->count());
        $this->assertSame('Hallo', $this->Posts->get($post->id)->title);
    }

    public function testSavingRemovesIt(): void
    {
        $post = $this->makePost($this->form());
        $this->autosave('/admin/blog/posts/edit/' . $post->id, $this->form(['title' => 'Neu']));
        $this->assertSame(1, $this->Autosaves->find()->count());

        $this->post('/admin/blog/posts/edit/' . $post->id, $this->form(['title' => 'Neu']));

        $this->assertRedirect('/admin/blog/posts/edit/' . $post->id);
        $this->assertSame('Neu', $this->Posts->get($post->id)->title);
        $this->assertSame(0, $this->Autosaves->find()->count());
    }

    public function testSavedLater(): void
    {
        $post = $this->makePost($this->form());
        $this->autosave('/admin/blog/posts/edit/' . $post->id, $this->form(['title' => 'Alt']));
        $this->Autosaves->updateAll(['modified' => DateTime::now()->subHours(1)], []);
        $this->Posts->updateAll(['title' => 'Jemand anders', 'modified' => DateTime::now()], ['id' => $post->id]);

        $this->get('/admin/blog/posts/edit/' . $post->id);

        $this->assertResponseContains('The post was saved after it.');
    }

    public function testNewPost(): void
    {
        $this->autosave('/admin/blog/posts/add', $this->form(['title' => 'Entwurf', 'slug' => '']));
        $autosave = $this->Autosaves->findFor(null, null);
        $this->assertInstanceOf(Autosave::class, $autosave);
        $this->assertSame(0, $this->Posts->find()->count(), 'no post yet');

        $this->get('/admin/blog/posts/add');
        $this->assertResponseContains('href="/admin/blog/posts/add?autosave=restore"');
        $this->get('/admin/blog/posts/add?autosave=restore');
        $this->assertResponseContains('value="Entwurf"');
        $this->assertResponseContains('PHP');

        $this->post('/admin/blog/posts/add', $this->form(['title' => 'Entwurf', 'slug' => '']));
        $this->assertRedirect();
        $this->assertSame(1, $this->Posts->find()->count());
        $this->assertSame(0, $this->Autosaves->find()->count());

        // An empty new form keeps nothing.
        $this->autosave('/admin/blog/posts/add', [
            'title' => '', 'slug' => '', 'teaser' => '', 'status' => 'draft', 'published' => '',
            'category_id' => '', 'author_id' => '', 'tag_string' => '', 'cover_image' => '',
            'meta_description' => '', 'comments_open' => '1',
        ]);
        $this->assertSame(0, $this->Autosaves->find()->count());
    }

    public function testDeletingThePostRemovesIt(): void
    {
        $post = $this->makePost($this->form());
        $this->autosave('/admin/blog/posts/edit/' . $post->id, $this->form(['title' => 'Weg']));

        $this->post('/admin/blog/posts/delete/' . $post->id);

        $this->assertSame(0, $this->Autosaves->find()->count());
    }

    public function testOff(): void
    {
        Configure::write('Crier.autosave.enabled', false);
        $post = $this->makePost($this->form());
        $this->configRequest(['headers' => ['X-Crier-Autosave' => '1']]);

        $this->post('/admin/blog/posts/edit/' . $post->id, $this->form(['title' => 'Neu']));

        $this->assertResponseCode(404);
        $this->assertSame('Hallo', $this->Posts->get($post->id)->title);
    }

    public function testOldOnesArePruned(): void
    {
        $old = $this->Autosaves->store(5, null, ['title' => 'Alt']);
        $this->Autosaves->updateAll(['modified' => DateTime::now()->subDays(31)], ['id' => $old->id]);

        $this->Autosaves->store(6, null, ['title' => 'Neu']);

        $this->assertSame([6], $this->Autosaves->find()->all()->extract('post_id')->toList());

        Configure::write('Crier.autosave.keepDays', 0);
        $this->Autosaves->updateAll(['modified' => DateTime::now()->subDays(400)], []);
        $this->Autosaves->store(7, null, ['title' => 'Neu']);
        $this->assertSame(2, $this->Autosaves->find()->count());
    }

    public function testSameCountsToTheMinute(): void
    {
        $a = ['title' => 'A', 'published' => '2026-12-15 10:30:00'];

        $this->assertTrue(Snapshot::same($a, ['title' => 'A', 'published' => '2026-12-15 10:30:42']));
        $this->assertFalse(Snapshot::same($a, ['title' => 'A', 'published' => '2026-12-15 10:31:00']));
        $this->assertFalse(Snapshot::same($a, ['title' => 'B', 'published' => '2026-12-15 10:30:00']));
    }
}
