<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Controller\Manage;

use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Crier\Model\Enum\PostStatus;

/**
 * Posts in the admin (Crier\Controller\Manage\PostsController).
 */
class PostsControllerTest extends ManageTestCase
{
    public function testListIsTheStartPage(): void
    {
        $this->makePost(['title' => 'Hallo <Welt>']);

        $this->get('/admin/blog');

        $this->assertResponseOk();
        $this->assertResponseContains('<title>Posts</title>');
        $this->assertResponseContains('Hallo &lt;Welt&gt;');
        $this->assertResponseContains('href="/admin/blog/posts/edit/');
        $this->assertResponseContains('crier-state-draft');
        $this->assertResponseContains('href="/admin/blog/categories"');
    }

    public function testEmptyList(): void
    {
        $this->get('/admin/blog/posts');

        $this->assertResponseOk();
        $this->assertResponseContains('There are no posts yet.');
    }

    public function testFilters(): void
    {
        $news = $this->Posts->Categories->saveOrFail($this->Posts->Categories->newEntity(['name' => 'News']));
        $erika = $this->Posts->Authors->saveOrFail($this->Posts->Authors->newEntity(['name' => 'Erika']));
        $this->makePost(['title' => 'Entwurf', 'category_id' => $news->id, 'tag_string' => 'PHP']);
        $this->makePost(['title' => 'Bald', 'status' => 'published', 'published' => '2999-01-01 00:00:00', 'author_id' => $erika->id]);
        $this->makePost(['title' => 'Live', 'status' => 'published', 'category_id' => $news->id, 'author_id' => $erika->id]);
        $tag = $this->Posts->Tags->find()->firstOrFail();

        $titles = function (string $url): array {
            $this->get($url);
            $this->assertResponseOk();
            preg_match_all('/class="fw-semibold">([^<]+)</', (string)$this->_response->getBody(), $m);
            sort($m[1]);

            return $m[1];
        };

        $this->assertSame(['Bald', 'Entwurf', 'Live'], $titles('/admin/blog/posts'));
        $this->assertSame(['Entwurf'], $titles('/admin/blog/posts?state=draft'));
        $this->assertSame(['Bald'], $titles('/admin/blog/posts?state=scheduled'));
        $this->assertSame(['Live'], $titles('/admin/blog/posts?state=published'));
        $this->assertSame(['Entwurf', 'Live'], $titles('/admin/blog/posts?category=' . $news->id));
        $this->assertSame(['Live'], $titles('/admin/blog/posts?category=' . $news->id . '&author=' . $erika->id));
        $this->assertSame(['Entwurf'], $titles('/admin/blog/posts?tag=' . $tag->id));
        $this->assertResponseContains('<span class="badge text-bg-secondary">PHP</span>');
        $this->assertSame(['Bald'], $titles('/admin/blog/posts?q=al'));
        $this->assertSame(['Bald', 'Entwurf', 'Live'], $titles('/admin/blog/posts?state=nonsense&category=x'));
        $this->assertSame([], $titles('/admin/blog/posts?q=zzz'));
        $this->assertResponseContains('No posts match.');
    }

    public function testStateCountsInTabs(): void
    {
        $this->makePost(['title' => 'A']);
        $this->makePost(['title' => 'B']);
        $this->makePost(['title' => 'C', 'status' => 'published']);

        $this->get('/admin/blog/posts');

        $this->assertResponseContains('Drafts <span class="badge text-bg-light">2</span>');
        $this->assertResponseContains('Published <span class="badge text-bg-light">1</span>');
        $this->assertResponseContains('All <span class="badge text-bg-light">3</span>');
    }

    public function testNewPostForm(): void
    {
        $this->Posts->Authors->saveOrFail($this->Posts->Authors->newEntity(['name' => 'Erika']));

        $this->get('/admin/blog/posts/add');

        $this->assertResponseOk();
        $this->assertResponseContains('<title>New post</title>');
        $this->assertResponseContains('data-crier-editor');
        $this->assertResponseContains('formaction="/admin/blog/preview"');
        $this->assertResponseContains('<option value="draft" selected="selected">Draft</option>');
        $this->assertMatchesRegularExpression('/<option value="\d+" selected="selected">Erika<\/option>/', (string)$this->_response->getBody());
        $this->assertResponseContains('type="datetime-local"');
        // Tags with the tag input.
        $this->assertResponseRegExp('/name="tag_string"[^>]*data-crier-tags="\{/');
        $this->assertResponseContains('/crier/js/crier-tags.js');
    }

    public function testCreate(): void
    {
        $news = $this->Posts->Categories->saveOrFail($this->Posts->Categories->newEntity(['name' => 'News']));

        $this->post('/admin/blog/posts/add', [
            'title' => 'Erster Beitrag',
            'slug' => '',
            'teaser' => 'Kurz',
            'status' => 'published',
            'published' => '',
            'category_id' => (string)$news->id,
            'author_id' => '',
            'tag_string' => 'Neu, Blog',
            'cover_image' => '',
            'meta_description' => '',
            'blocks' => [
                ['type' => 'heading', 'data' => ['text' => 'Hallo', 'level' => '2', 'anchor' => '']],
                ['type' => 'text', 'data' => ['html' => '<p>Welt</p>']],
            ],
        ]);

        $post = $this->Posts->find()->contain(['Tags'])->firstOrFail();
        $this->assertRedirect('/admin/blog/posts/edit/' . $post->id);
        $this->assertFlashMessage('The post is saved and published.');
        $this->assertSame('erster-beitrag', $post->slug);
        $this->assertSame(PostStatus::Published, $post->status);
        $this->assertNotNull($post->published);
        $this->assertSame($news->id, $post->category_id);
        $this->assertNull($post->author_id);
        $this->assertSame('Blog, Neu', $post->tag_string, 'sorted by name');
        $this->assertSame('<h2 id="hallo">Hallo</h2>' . "\n" . '<p>Welt</p>', $post->body_html);
        $this->assertNull($post->cover_image ?: null);
    }

    public function testScheduleMessage(): void
    {
        $this->post('/admin/blog/posts/add', ['title' => 'Später', 'status' => 'published', 'published' => '2999-01-01T09:30']);

        $this->assertFlashMessageAt(0, 'The post is saved and will appear on ' . (new DateTime('2999-01-01 09:30'))->i18nFormat() . '.');
    }

    public function testErrorsStayOnTheForm(): void
    {
        $this->post('/admin/blog/posts/add', [
            'title' => '',
            'status' => 'draft',
            'cover_image' => 'javascript:alert(1)',
            'blocks' => [['type' => 'button', 'data' => ['label' => '', 'url' => '']]],
        ]);

        $this->assertResponseOk();
        $this->assertResponseContains('Please check your entries.');
        $this->assertResponseContains('This field is required.');
        $this->assertResponseContains('Enter a web address (https://…) or a path (/…).');
        $this->assertResponseContains('crier-card-invalid');
        $this->assertSame(0, $this->Posts->find()->count());
    }

    public function testEdit(): void
    {
        $post = $this->makePost(['title' => 'Alt', 'tag_string' => 'PHP, Blog']);

        $this->get('/admin/blog/posts/edit/' . $post->id);
        $this->assertResponseOk();
        $this->assertResponseContains('value="Blog, PHP"');
        $this->assertResponseContains('crier-state-draft');
        $this->assertResponseContains('Delete post');

        $this->put('/admin/blog/posts/edit/' . $post->id, ['title' => 'Neu', 'tag_string' => 'PHP', 'status' => 'draft']);

        $this->assertRedirect('/admin/blog/posts/edit/' . $post->id);
        $this->assertFlashMessage('The post is saved as a draft.');
        $post = $this->Posts->get($post->id, contain: ['Tags']);
        $this->assertSame('Neu', $post->title);
        $this->assertSame('alt', $post->slug, 'the address stays');
        $this->assertSame('PHP', $post->tag_string);
    }

    public function testDelete(): void
    {
        $post = $this->makePost(['title' => 'Weg']);

        $this->get('/admin/blog/posts/delete/' . $post->id);
        $this->assertResponseCode(405);

        $this->post('/admin/blog/posts/delete/' . $post->id);
        $this->assertRedirect('/admin/blog');
        $this->assertFlashMessage('The post "Weg" is deleted.');
        $this->assertSame(0, $this->Posts->find()->count());
    }

    public function testOtherPathAndHeaderInLayout(): void
    {
        Configure::write('Crier.manage.path', '/backend/news');
        Configure::write('Crier.manage.useBlocks', true);

        $this->get('/backend/news');

        $this->assertResponseOk();
        $this->assertResponseContains('href="/backend/news/categories"');
        $this->assertResponseNotContains('crier-page-header');
        $this->assertResponseNotContains('/admin/blog');
    }
}
