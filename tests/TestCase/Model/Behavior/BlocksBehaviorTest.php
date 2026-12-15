<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Model\Behavior;

use Cake\Datasource\ConnectionManager;
use Cake\ORM\Table;
use Cake\TestSuite\TestCase;
use Crier\Block\DividerBlock;

class BlocksBehaviorTest extends TestCase
{
    protected Table $Articles;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        ConnectionManager::get('test')->execute('DELETE FROM articles');
        $this->Articles = $this->getTableLocator()->get('Articles');
        $this->Articles->addBehavior('Crier.Blocks', ['text' => 'body_text']);
    }

    /**
     * @return void
     */
    public function testSaveRendersHtmlAndText(): void
    {
        $article = $this->Articles->newEntity([
            'title' => 'Erster',
            'blocks' => [
                ['type' => 'heading', 'data' => ['text' => 'Hallo Welt']],
                ['type' => 'text', 'data' => ['html' => '<p onclick="x()">Schön, <b>dass</b> du da bist.</p>']],
            ],
        ]);
        $this->assertSame([], $article->getErrors());
        $this->assertSame('<p>Schön, <b>dass</b> du da bist.</p>', $article->get('blocks')[1]['data']['html']);

        $this->Articles->saveOrFail($article);
        $saved = $this->Articles->get($article->get('id'));

        $this->assertSame("<h2 id=\"hallo-welt\">Hallo Welt</h2>\n<p>Schön, <b>dass</b> du da bist.</p>", $saved->get('body_html'));
        $this->assertSame("Hallo Welt\n\nSchön, dass du da bist.", $saved->get('body_text'));
        $this->assertSame($article->get('blocks'), $saved->get('blocks'), 'Stored as JSON, read back as array.');
    }

    /**
     * Errors sit where the editor's fields are: blocks.1.data.html.
     *
     * @return void
     */
    public function testErrorsOnMarshal(): void
    {
        $article = $this->Articles->newEntity([
            'title' => 'Fehler',
            'blocks' => [
                ['type' => 'text', 'data' => ['html' => '<p>ok</p>']],
                ['type' => 'text', 'data' => ['html' => '<p> </p>']],
                ['type' => 'gallery'],
            ],
        ]);

        $errors = $article->getError('blocks');
        $this->assertArrayHasKey('required', $errors[1]['data']['html']);
        $this->assertArrayHasKey('known', $errors[2]['type']);
        $this->assertFalse($this->Articles->save($article));
    }

    /**
     * Blocks set directly are cleaned and checked when saving.
     *
     * @return void
     */
    public function testSetDirectlyIsCleanedOnSave(): void
    {
        $article = $this->Articles->newEntity(['title' => 'Direkt']);
        $article->set('blocks', [['type' => 'text', 'data' => ['html' => '<p>a</p><iframe src="x"></iframe>']]]);
        $this->Articles->saveOrFail($article);

        $this->assertSame('<p>a</p>', $this->Articles->get($article->get('id'))->get('body_html'));

        $article->set('blocks', [['type' => 'text', 'data' => ['html' => '']]]);
        $this->assertFalse($this->Articles->save($article));
        $this->assertArrayHasKey('required', $article->getError('blocks')[0]['data']['html']);
    }

    /**
     * Patching other fields keeps the blocks and their HTML.
     *
     * @return void
     */
    public function testPatchWithoutBlocks(): void
    {
        $article = $this->Articles->saveOrFail($this->Articles->newEntity([
            'title' => 'Alt',
            'blocks' => [['type' => 'divider']],
        ]));
        $article = $this->Articles->patchEntity($this->Articles->get($article->get('id')), ['title' => 'Neu']);
        $this->Articles->saveOrFail($article);

        $saved = $this->Articles->get($article->get('id'));
        $this->assertSame('Neu', $saved->get('title'));
        $this->assertSame('<hr class="crier-divider">', $saved->get('body_html'));
    }

    /**
     * An empty list is allowed; whether a post needs content is the app's rule.
     *
     * @return void
     */
    public function testEmptyList(): void
    {
        $article = $this->Articles->newEntity(['title' => 'Leer', 'blocks' => '']);
        $this->Articles->saveOrFail($article);

        $saved = $this->Articles->get($article->get('id'));
        $this->assertSame([], $saved->get('blocks'));
        $this->assertSame('', $saved->get('body_html'));
    }

    /**
     * A table may allow only some types, or bring its own.
     *
     * @return void
     */
    public function testOwnTypes(): void
    {
        $this->Articles->removeBehavior('Blocks');
        $this->Articles->addBehavior('Crier.Blocks', ['blocks' => ['text', 'heading']]);
        $article = $this->Articles->newEntity(['title' => 'Nur Text', 'blocks' => [['type' => 'divider']]]);
        $this->assertArrayHasKey('known', $article->getError('blocks')[0]['type']);

        $this->Articles->removeBehavior('Blocks');
        $this->Articles->addBehavior('Crier.Blocks', ['blocks' => ['line' => DividerBlock::class]]);
        $article = $this->Articles->newEntity(['title' => 'Linie', 'blocks' => [['type' => 'line']]]);
        $this->Articles->saveOrFail($article);
        $this->assertSame('<hr class="crier-divider">', $article->get('body_html'));
    }

    /**
     * @return void
     */
    public function testWithoutHtmlColumn(): void
    {
        $this->Articles->removeBehavior('Blocks');
        $this->Articles->addBehavior('Crier.Blocks', ['html' => null]);
        $article = $this->Articles->saveOrFail($this->Articles->newEntity([
            'title' => 'Ohne',
            'blocks' => [['type' => 'divider']],
        ]));

        $this->assertNull($this->Articles->get($article->get('id'))->get('body_html'));
    }
}
