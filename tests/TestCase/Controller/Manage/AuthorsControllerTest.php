<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Controller\Manage;

/**
 * Authors in the admin (Crier\Controller\Manage\AuthorsController).
 */
class AuthorsControllerTest extends ManageTestCase
{
    public function testCreateListDelete(): void
    {
        $this->get('/admin/blog/authors');
        $this->assertResponseContains('There are no authors yet.');

        $this->post('/admin/blog/authors/add', [
            'name' => 'Erika Muster',
            'slug' => '',
            'bio' => 'Schreibt.',
            'avatar' => 'https://example.org/erika.jpg',
            'active' => '1',
            'user_id' => '7',
        ]);
        $this->assertRedirect('/admin/blog/authors');
        $author = $this->Posts->Authors->find()->firstOrFail();
        $this->assertSame('erika-muster', $author->slug);
        $this->assertNull($author->user_id, 'not set by the form');

        $this->makePost(['title' => 'A', 'author_id' => $author->id]);
        $this->get('/admin/blog/authors');
        $this->assertResponseContains('href="/admin/blog?author=' . $author->id . '">1</a>');

        $this->post('/admin/blog/authors/delete/' . $author->id);
        $this->assertFlashMessage('The author "Erika Muster" is deleted.');
        $this->assertNull($this->Posts->find()->firstOrFail()->author_id);
    }

    public function testInactiveAuthorsAreOfferedOnlyForTheirPosts(): void
    {
        $erika = $this->Posts->Authors->saveOrFail($this->Posts->Authors->newEntity(['name' => 'Erika', 'active' => false]));
        $max = $this->Posts->Authors->saveOrFail($this->Posts->Authors->newEntity(['name' => 'Max']));
        $post = $this->makePost(['title' => 'A', 'author_id' => $erika->id]);

        $this->get('/admin/blog/posts/add');
        $this->assertResponseNotContains('>Erika</option>');
        $this->assertResponseContains('<option value="' . $max->id . '" selected="selected">Max</option>');

        $this->get('/admin/blog/posts/edit/' . $post->id);
        $this->assertResponseContains('<option value="' . $erika->id . '" selected="selected">Erika</option>');
    }

    public function testErrors(): void
    {
        $this->post('/admin/blog/authors/add', ['name' => '', 'avatar' => 'javascript:x']);

        $this->assertResponseOk();
        $this->assertResponseContains('This field is required.');
        $this->assertResponseContains('Enter a web address (https://…) or a path (/…).');
    }
}
