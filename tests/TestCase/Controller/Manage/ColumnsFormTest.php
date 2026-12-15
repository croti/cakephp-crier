<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Controller\Manage;

use Cake\Form\FormProtector;

/**
 * Columns through the post form, as the editor posts them: the blocks of a
 * column under its path, keyed by any number.
 */
class ColumnsFormTest extends ManageTestCase
{
    /**
     * @return array<string, mixed>
     */
    protected function blocks(): array
    {
        return [
            '7' => ['type' => 'heading', 'id' => '', 'data' => ['text' => 'Vorher', 'level' => '2', 'anchor' => '']],
            '3' => ['type' => 'columns', 'id' => '', 'data' => [
                'layout' => '1-2',
                'columns' => [
                    ['12' => ['type' => 'text', 'id' => '', 'data' => ['html' => '<p>Links</p>']]],
                    [
                        '0' => ['type' => 'quote', 'id' => '', 'data' => ['text' => 'Rechts', 'source' => '']],
                        '1' => ['type' => 'divider', 'id' => ''],
                    ],
                ],
            ]],
        ];
    }

    public function testSave(): void
    {
        $this->enableCsrfToken();
        $this->post('/admin/blog/posts/add', ['title' => 'Mit Spalten', 'status' => 'published', 'blocks' => $this->blocks()]);

        $post = $this->Posts->find()->where(['title' => 'Mit Spalten'])->firstOrFail();
        $this->assertRedirect('/admin/blog/posts/edit/' . $post->id);
        $this->assertSame(['heading', 'columns'], array_column((array)$post->blocks, 'type'));
        $columns = $post->blocks[1]['data']['columns'];
        $this->assertSame(['text'], array_column($columns[0], 'type'));
        $this->assertSame(['quote', 'divider'], array_column($columns[1], 'type'));
        $this->assertStringContainsString('<div class="crier-columns crier-columns-1-2">', (string)$post->body_html);
        $this->assertStringContainsString("Vorher\n\nLinks\n\nRechts", (string)$post->body_text);

        $this->get('/blog/' . $post->slug);
        $this->assertResponseOk();
        $this->assertResponseContains('<div class="crier-columns crier-columns-1-2"><div class="crier-column"><p>Links</p></div>');

        $this->get('/admin/blog/posts/edit/' . $post->id);
        $this->assertResponseContains('name="blocks[1][data][columns][1][0][data][text]"');
    }

    /**
     * The editor unlocks its field for form protection; that covers the
     * blocks in columns, too (the field's name comes once in their path).
     *
     * @return void
     */
    public function testFormProtection(): void
    {
        $protector = new FormProtector();
        $protector->addField('title');
        $protector->unlockField('blocks');
        $token = $protector->buildTokenData('/admin/blog/posts/add', 'session');
        $data = ['title' => 'x', 'blocks' => $this->blocks(), '_Token' => $token + ['debug' => '']];

        $check = new FormProtector();
        $this->assertTrue($check->validate($data, '/admin/blog/posts/add', 'session'), (string)$check->getError());
    }

    public function testErrorInAColumn(): void
    {
        $blocks = $this->blocks();
        $blocks['3']['data']['columns'][1]['0']['data']['text'] = '';

        $this->enableCsrfToken();
        $this->post('/admin/blog/posts/add', ['title' => 'Fehler', 'blocks' => $blocks]);

        $this->assertResponseOk();
        $this->assertResponseContains('crier-card-invalid');
        $this->assertResponseContains('This field is required.');
        $this->assertSame(0, $this->Posts->find()->where(['title' => 'Fehler'])->count());
    }

    public function testPreview(): void
    {
        $this->enableCsrfToken();
        $this->post('/admin/blog/preview', ['title' => 'Vorschau', 'blocks' => $this->blocks(), '_crier_preview' => 'blocks']);

        $this->assertResponseOk();
        $this->assertResponseContains('<div class="crier-columns crier-columns-1-2">');
        $this->assertResponseContains('<blockquote><p>Rechts</p></blockquote>');
    }
}
