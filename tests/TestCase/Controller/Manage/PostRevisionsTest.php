<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Controller\Manage;

use Crier\Model\Entity\Post;

/**
 * Versions of a post in the admin: list, compare, restore.
 */
class PostRevisionsTest extends ManageTestCase
{
    /**
     * A post with three versions: "Erste" (category News, tag PHP),
     * "Zweite" (blocks), "Dritte" (no category, tag Blog).
     *
     * @return array{0: \Crier\Model\Entity\Post, 1: list<int>}
     */
    protected function history(): array
    {
        $news = $this->Posts->Categories->saveOrFail($this->Posts->Categories->newEntity(['name' => 'News']));
        $post = $this->makePost(['title' => 'Erste', 'category_id' => $news->id, 'tag_string' => 'PHP', 'slug' => 'post']);
        $steps = [
            ['title' => 'Zweite', 'blocks' => [['id' => 'h1', 'type' => 'heading', 'data' => ['text' => 'Neue Überschrift', 'level' => 2]]]],
            ['title' => 'Dritte', 'category_id' => null, 'tag_string' => 'Blog', 'slug' => 'neu'],
        ];
        foreach ($steps as $data) {
            $post = $this->Posts->get($post->id, contain: ['Tags']);
            $this->Posts->saveOrFail($this->Posts->patchEntity($post, $data, ['associated' => ['Tags']]), ['revisionMerge' => false]);
        }
        $ids = $this->Posts->Revisions->find()->where(['post_id' => $post->id])->orderByAsc('id')->all()->extract('id')->toList();

        return [$this->Posts->get($post->id, contain: ['Tags']), array_map('intval', $ids)];
    }

    public function testList(): void
    {
        [$post, $ids] = $this->history();

        $this->get('/admin/blog/posts/revisions/' . $post->id);

        $this->assertResponseOk();
        $this->assertResponseContains('Versions of Dritte');
        $this->assertResponseContains('First saved version');
        $this->assertResponseContains('Title, Content (1 new)');
        $this->assertResponseContains('href="/admin/blog/posts/compare/' . $post->id . '/' . $ids[0] . '"');
        $this->assertResponseContains('action="/admin/blog/posts/restore/' . $post->id . '/' . $ids[0] . '"');
        $this->assertResponseNotContains('action="/admin/blog/posts/restore/' . $post->id . '/' . $ids[2] . '"');
    }

    public function testFormShowsTheVersions(): void
    {
        [$post] = $this->history();

        $this->get('/admin/blog/posts/edit/' . $post->id);

        $this->assertResponseOk();
        $this->assertResponseContains('href="/admin/blog/posts/revisions/' . $post->id . '"');
        $this->assertResponseContains('Address, Category, Tags');
    }

    public function testCompareWithTheVersionBefore(): void
    {
        [$post, $ids] = $this->history();

        $this->get('/admin/blog/posts/compare/' . $post->id . '/' . $ids[1]);

        $this->assertResponseOk();
        $this->assertResponseContains('<del>Erste</del>');
        $this->assertResponseContains('Zweite</ins>');
        $this->assertResponseContains('Neue Überschrift');
        $this->assertResponseContains('text-bg-success">new<');
        $this->assertResponseContains('action="/admin/blog/posts/restore/' . $post->id . '/' . $ids[1] . '"');
    }

    public function testCompareWithAnotherVersion(): void
    {
        [$post, $ids] = $this->history();

        $this->get('/admin/blog/posts/compare/' . $post->id . '/' . $ids[2] . '?with=' . $ids[0]);

        $this->assertResponseOk();
        $this->assertResponseContains('<del class="text-danger-emphasis">News</del>');
        $this->assertResponseContains('(none)</ins>');
        $this->assertResponseContains('<del class="text-danger-emphasis">PHP</del>');
        $this->assertResponseNotContains('action="/admin/blog/posts/restore/', 'the newer one is the current state');

        $this->get('/admin/blog/posts/compare/' . $post->id . '/' . $ids[2] . '?with=current');
        $this->assertResponseOk();
        $this->assertResponseContains('The two versions are the same.');
    }

    public function testFirstVersion(): void
    {
        [$post, $ids] = $this->history();

        $this->get('/admin/blog/posts/compare/' . $post->id . '/' . $ids[0]);

        $this->assertResponseOk();
        $this->assertResponseContains('(nothing)');
        $this->assertResponseContains('Erste');
    }

    public function testVersionOfAnotherPost(): void
    {
        [, $ids] = $this->history();
        $other = $this->makePost(['title' => 'Andere']);

        $this->get('/admin/blog/posts/compare/' . $other->id . '/' . $ids[0]);
        $this->assertResponseCode(404);

        $this->enableCsrfToken();
        $this->post('/admin/blog/posts/restore/' . $other->id . '/' . $ids[0]);
        $this->assertResponseCode(404);
        $this->assertSame('Andere', $this->Posts->get($other->id)->title);
    }

    public function testRestore(): void
    {
        [$post, $ids] = $this->history();
        $this->Posts->Categories->deleteAll(['name' => 'News']);

        $this->get('/admin/blog/posts/restore/' . $post->id . '/' . $ids[0]);
        $this->assertResponseCode(405);

        $this->enableCsrfToken();
        $this->post('/admin/blog/posts/restore/' . $post->id . '/' . $ids[0]);

        $this->assertRedirect('/admin/blog/posts/edit/' . $post->id);
        $this->assertFlashMessage(__d('crier', 'The version of {0} is restored.', $this->Posts->Revisions->get($ids[0])->modified->i18nFormat()));
        $restored = $this->Posts->get($post->id, contain: ['Tags']);
        $this->assertInstanceOf(Post::class, $restored);
        $this->assertSame('Erste', $restored->title);
        $this->assertSame('neu', $restored->slug, 'the address stays');
        $this->assertNull($restored->category_id, 'the category is gone');
        $this->assertSame(['PHP'], array_map(fn($tag) => $tag->name, $restored->tags));

        $latest = $this->Posts->Revisions->find()->where(['post_id' => $post->id])->orderByDesc('id')->firstOrFail();
        $this->assertSame($ids[0], $latest->changes['restored']);
        $this->get('/admin/blog/posts/revisions/' . $post->id);
        $this->assertResponseContains('Restored from version #' . $ids[0]);
    }
}
