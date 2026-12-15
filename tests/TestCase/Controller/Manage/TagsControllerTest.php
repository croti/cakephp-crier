<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Controller\Manage;

/**
 * Tags in the admin (Crier\Controller\Manage\TagsController).
 */
class TagsControllerTest extends ManageTestCase
{
    public function testListWithCounts(): void
    {
        $this->makePost(['title' => 'A', 'tag_string' => 'PHP, Blog']);
        $this->makePost(['title' => 'B', 'tag_string' => 'PHP']);
        $this->Posts->Tags->saveOrFail($this->Posts->Tags->newEntity(['name' => 'Leer']));
        $php = $this->Posts->Tags->find()->where(['slug' => 'php'])->firstOrFail();

        $this->get('/admin/blog/tags');

        $this->assertResponseOk();
        $this->assertResponseContains('href="/admin/blog?tag=' . $php->id . '">2</a>');
        $this->assertMatchesRegularExpression('/>Leer<.*?>0<\/a>/s', (string)$this->_response->getBody());

        $this->get('/admin/blog/tags?sort=post_count&direction=desc');
        $this->assertResponseOk();
        $body = (string)$this->_response->getBody();
        $this->assertLessThan(strpos($body, 'fw-semibold">Blog<'), strpos($body, 'fw-semibold">PHP<'));

        $this->get('/admin/blog/tags?q=le');
        $this->assertResponseContains('>Leer<');
        $this->assertResponseNotContains('>PHP<');
    }

    public function testCreateRenameDelete(): void
    {
        $this->post('/admin/blog/tags/add', ['name' => 'CakePHP', 'slug' => '']);
        $this->assertRedirect('/admin/blog/tags');
        $tag = $this->Posts->Tags->find()->firstOrFail();
        $this->assertSame('cakephp', $tag->slug);

        $this->post('/admin/blog/tags/add', ['name' => 'cakephp']);
        $this->assertResponseOk();
        $this->assertResponseContains('This tag exists already.');

        $this->makePost(['title' => 'A', 'tag_string' => 'CakePHP']);
        $this->put('/admin/blog/tags/edit/' . $tag->id, ['name' => 'Cake PHP', 'slug' => 'cake-php']);
        $this->assertRedirect('/admin/blog/tags');

        $this->post('/admin/blog/tags/delete/' . $tag->id);
        $this->assertFlashMessage('The tag "Cake PHP" is deleted.');
        $this->assertSame(1, $this->Posts->find()->count(), 'the post stays');
        $this->assertSame(0, $this->getTableLocator()->get('Crier.PostsTags')->find()->count());
    }
}
