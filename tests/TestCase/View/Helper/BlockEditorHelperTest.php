<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\View\Helper;

use Cake\Core\Configure;
use Cake\Core\Plugin;
use Cake\Datasource\ConnectionManager;
use Cake\Http\ServerRequest;
use Cake\ORM\Entity;
use Cake\Routing\Router;
use Cake\TestSuite\TestCase;
use Cake\View\View;
use Crier\CrierPlugin;
use Crier\View\Helper\BlockEditorHelper;

class BlockEditorHelperTest extends TestCase
{
    protected View $View;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        Router::reload();
        $builder = Router::createRouteBuilder('/');
        Plugin::getCollection()->get('Crier')->routes($builder);
        $builder->connect('/articles/edit', ['controller' => 'Articles', 'action' => 'edit']);

        $request = new ServerRequest(['url' => '/articles/edit', 'webroot' => '/', 'params' => [
            'plugin' => null, 'controller' => 'Articles', 'action' => 'edit',
        ]]);
        Router::setRequest($request);
        $this->View = new View($request);
        $this->View->loadHelper('Crier.BlockEditor');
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
     * @param \Cake\ORM\Entity|null $entity Entity
     * @param array<string, mixed> $options Editor options
     * @return string
     */
    protected function render(?Entity $entity = null, array $options = []): string
    {
        $entity ??= new Entity(['blocks' => [
            ['id' => 'b1', 'type' => 'heading', 'data' => ['text' => 'Hallo', 'level' => '3', 'anchor' => 'hallo']],
            ['id' => 'b2', 'type' => 'text', 'data' => ['html' => '<p>Erster <b>Absatz</b></p>']],
        ]]);
        if ($entity->getSource() === '') {
            $entity->setSource('Articles');
        }
        $form = $this->View->Form->create($entity);

        return $form . $this->View->BlockEditor->control('blocks', $options) . $this->View->Form->end();
    }

    /**
     * Stored blocks become cards with normal form controls, in order.
     *
     * @return void
     */
    public function testCards(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('<input type="hidden" name="blocks" value="">', $html);
        $this->assertStringContainsString('name="blocks[0][type]" value="heading"', $html);
        $this->assertStringContainsString('name="blocks[0][id]" value="b1"', $html);
        $this->assertStringContainsString('name="blocks[0][data][text]"', $html);
        $this->assertStringContainsString('value="Hallo"', $html);
        $this->assertMatchesRegularExpression('/<option value="3" selected="selected">H3<\/option>/', $html);
        $this->assertStringContainsString('name="blocks[1][type]" value="text"', $html);
        $this->assertMatchesRegularExpression(
            '/<textarea name="blocks\[1\]\[data\]\[html\]"[^>]*data-crier-richtext="rich"[^>]*>&lt;p&gt;Erster &lt;b&gt;Absatz&lt;\/b&gt;&lt;\/p&gt;<\/textarea>/',
            $html,
        );
        $this->assertLessThan(strpos($html, 'blocks[1][type]'), strpos($html, 'blocks[0][type]'));
        $this->assertStringContainsString('data-crier-next="2"', $html);
        $this->assertStringContainsString('data-crier-empty hidden', $html);
    }

    /**
     * One template per type; the placeholder survives in names and ids.
     *
     * @return void
     */
    public function testTemplates(): void
    {
        $html = $this->render();

        foreach (['text', 'heading', 'image', 'quote', 'notice', 'code', 'button', 'divider'] as $type) {
            $this->assertStringContainsString('<template data-crier-template="' . $type . '">', $html);
            $this->assertStringContainsString('data-crier-add="' . $type . '"', $html);
        }
        $this->assertStringContainsString('name="blocks[crierindex][data][html]"', $html);
        $this->assertStringContainsString('id="blocks-crierindex-data-html"', $html);
        $this->assertStringContainsString('name="blocks[crierindex][id]" value=""', $html);
        // Defaults are preselected in new cards.
        $this->assertMatchesRegularExpression('/name="blocks\[crierindex\]\[data\]\[size\]".*?<option value="normal" selected="selected">/s', $html);
    }

    /**
     * Columns: a list of cards per column, named after the column; the
     * columns the layout does not use wait hidden. Columns are offered on
     * top only.
     *
     * @return void
     */
    public function testColumns(): void
    {
        $html = $this->render(new Entity(['blocks' => [
            ['id' => 'c1', 'type' => 'columns', 'data' => ['layout' => '2-1', 'columns' => [
                [['id' => 'i1', 'type' => 'heading', 'data' => ['text' => 'Links', 'level' => '2', 'anchor' => '']]],
                [['id' => 'i2', 'type' => 'divider', 'data' => []]],
            ]]],
        ]]));

        $this->assertStringContainsString('data-crier-name="blocks"', $html);
        $this->assertStringContainsString('class="crier-card crier-card-container" data-crier-card data-crier-type="columns" data-crier-container', $html);
        $this->assertStringContainsString('<div class="crier-slots crier-columns-2-1" data-crier-slots>', $html);
        $this->assertStringContainsString('data-crier-slot="0" data-crier-slot-name="blocks[0][data][columns][0]">', $html);
        $this->assertStringContainsString('data-crier-slot="2" data-crier-slot-name="blocks[0][data][columns][2]" hidden>', $html);
        $this->assertStringContainsString('name="blocks[0][data][columns][0][0][type]" value="heading"', $html);
        $this->assertStringContainsString('name="blocks[0][data][columns][0][0][id]" value="i1"', $html);
        $this->assertStringContainsString('name="blocks[0][data][columns][0][0][data][text]"', $html);
        $this->assertStringContainsString('name="blocks[0][data][columns][1][0][type]" value="divider"', $html);
        $this->assertStringContainsString('data-crier-add="columns" data-crier-container', $html);
        $this->assertStringContainsString('<template data-crier-template="columns">', $html);
        $this->assertStringContainsString('data-crier-slot-name="blocks[crierindex][data][columns][0]"', $html);
    }

    /**
     * An error inside a column shows at that block.
     *
     * @return void
     */
    public function testErrorsInColumns(): void
    {
        ConnectionManager::get('test')->execute('DELETE FROM articles');
        $articles = $this->getTableLocator()->get('Articles');
        $articles->addBehavior('Crier.Blocks');
        $article = $articles->newEntity(['title' => 'x', 'blocks' => [
            ['type' => 'columns', 'data' => ['layout' => '1-1', 'columns' => [
                [],
                [['type' => 'button', 'data' => ['label' => 'Los', 'url' => 'javascript:alert(1)']]],
            ]]],
        ]]);

        $html = $this->render($article);

        $this->assertMatchesRegularExpression('/<div class="crier-card crier-card-invalid" data-crier-card data-crier-type="button">/', $html);
        $this->assertMatchesRegularExpression('/name="blocks\[0\]\[data\]\[columns\]\[1\]\[0\]\[data\]\[url\]"[^>]*value="javascript:alert\(1\)"/', $html);
        $this->assertStringContainsString('Enter a web address (https://…) or a path (/…).', $html);
    }

    /**
     * @return void
     */
    public function testEmptyEditor(): void
    {
        $html = $this->render(new Entity());

        $this->assertStringContainsString('data-crier-next="0"', $html);
        $this->assertStringContainsString('<p class="crier-editor-empty" data-crier-empty>', $html);
        $this->assertStringNotContainsString('name="blocks[0]', $html);
    }

    /**
     * Errors from the behavior show at the field of the block.
     *
     * @return void
     */
    public function testErrorsAtTheBlock(): void
    {
        ConnectionManager::get('test')->execute('DELETE FROM articles');
        $articles = $this->getTableLocator()->get('Articles');
        $articles->addBehavior('Crier.Blocks');
        $article = $articles->newEntity(['title' => 'x', 'blocks' => [
            ['type' => 'divider'],
            ['type' => 'button', 'data' => ['label' => 'Los', 'url' => 'javascript:alert(1)']],
        ]]);

        $html = $this->render($article);

        $this->assertMatchesRegularExpression('/<div class="crier-card crier-card-invalid" data-crier-card data-crier-type="button">/', $html);
        $this->assertStringContainsString('Enter a web address (https://…) or a path (/…).', $html);
        $this->assertStringContainsString('<div class="crier-card" data-crier-card data-crier-type="divider">', $html);
    }

    /**
     * Unknown types are shown, not silently lost.
     *
     * @return void
     */
    public function testUnknownType(): void
    {
        $html = $this->render(new Entity(['blocks' => [['id' => 'v', 'type' => 'video', 'data' => []]]]));

        $this->assertStringContainsString('crier-card-unknown', $html);
        $this->assertStringContainsString('Unknown block type &quot;video&quot;', $html);
        $this->assertStringContainsString('The block will be dropped when you save.', $html);
    }

    /**
     * Image cards get the library buttons with a hidden id field; the
     * dialog comes once, outside the card templates. Fields of type
     * `hidden` are not shown.
     *
     * @return void
     */
    public function testMediaPicker(): void
    {
        $html = $this->render(new Entity(['blocks' => [
            ['id' => 'i1', 'type' => 'image', 'data' => ['media' => 7, 'url' => '/files/crier/a.jpg', 'srcset' => 'x 1w']],
        ]]));

        $this->assertMatchesRegularExpression('/<input type="hidden" name="blocks\[0\]\[data\]\[media\]"[^>]*value="7"[^>]*>/', $html);
        $this->assertMatchesRegularExpression('/<input type="hidden" name="blocks\[0\]\[data\]\[media\]"[^>]*data-crier-media-id/', $html);
        $this->assertStringContainsString('data-crier-media-choose', $html);
        $this->assertStringContainsString('name="blocks[crierindex][data][media]"', $html);
        $this->assertStringNotContainsString('[srcset]', $html);
        $this->assertStringNotContainsString('[width]', $html);
        $this->assertSame(1, substr_count($html, 'data-crier-media-dialog '));
        $this->assertStringContainsString('data-browse="/admin/blog/media/browse" data-upload="/admin/blog/media/upload"', $html);
        $this->assertLessThan(strpos($html, '<template'), strpos($html, 'data-crier-media-dialog '));
        $this->assertStringContainsString('accept="image/jpeg,image/png,image/gif,image/webp"', $html);

        // A picker for a field of its own reuses the dialog.
        $picker = $this->View->BlockEditor->mediaPicker(['target' => 'cover']);
        $this->assertStringContainsString('data-crier-media data-crier-media-target="cover" hidden', $picker);
        $this->assertStringNotContainsString('data-crier-media-dialog', $picker);
    }

    /**
     * Without the admin routes there is nothing to upload to.
     *
     * @return void
     */
    public function testMediaPickerWithoutRoutes(): void
    {
        Router::reload();
        $builder = Router::createRouteBuilder('/');
        $builder->connect('/articles/edit', ['controller' => 'Articles', 'action' => 'edit']);

        $html = $this->render(new Entity(['blocks' => [['id' => 'i1', 'type' => 'image', 'data' => ['media' => 7]]]]), ['preview' => false]);
        $this->assertMatchesRegularExpression('/<input type="hidden" name="blocks\[0\]\[data\]\[media\]"[^>]*value="7"[^>]*>/', $html);
        $this->assertStringNotContainsString('data-crier-media ', $html);
        $this->assertStringNotContainsString('data-crier-media-dialog', $html);
        $this->assertSame('', $this->View->BlockEditor->mediaPicker(['target' => 'cover']));
    }

    /**
     * Editors without image blocks need no dialog.
     *
     * @return void
     */
    public function testNoDialogWithoutImages(): void
    {
        $html = $this->render(null, ['blocks' => ['text', 'heading']]);

        $this->assertStringNotContainsString('data-crier-media', $html);
    }

    /**
     * @return void
     */
    public function testTypeSubsetAndPreview(): void
    {
        $html = $this->render(null, ['blocks' => ['text', 'heading'], 'preview' => false, 'label' => false]);

        $this->assertStringContainsString('data-crier-add="text"', $html);
        $this->assertStringNotContainsString('data-crier-add="image"', $html);
        $this->assertStringNotContainsString('formaction=', $html);
        $this->assertStringNotContainsString('crier-editor-label', $html);
    }

    /**
     * The preview button posts the form to Crier's route in a new tab.
     *
     * @return void
     */
    public function testPreviewButton(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('formaction="/admin/blog/preview" formtarget="crier-preview"', $html);
        $this->assertStringContainsString('name="_crier_preview" value="blocks"', $html);
    }

    /**
     * @return void
     */
    public function testAssets(): void
    {
        $this->render();
        $css = $this->View->fetch('css');
        $script = $this->View->fetch('script');

        $this->assertStringContainsString('/crier/vendor/quill/quill.snow.css', $css);
        $this->assertStringContainsString('/crier/css/crier-editor.css', $css);
        $this->assertStringContainsString('/crier/vendor/quill/quill.js', $script);
        $this->assertStringContainsString('/crier/vendor/sortable/sortable.min.js', $script);
        $this->assertStringContainsString('/crier/js/crier-editor.js', $script);
        $this->assertSame(1, substr_count($script, 'crier-editor.js'));

        $this->View->BlockEditor->control('blocks');
        $this->assertSame(1, substr_count($this->View->fetch('script'), 'crier-editor.js'), 'Once per page.');
    }

    /**
     * @return void
     */
    public function testAssetsWithoutBundledLibraries(): void
    {
        Configure::write('Crier.editor.quill', false);
        Configure::write('Crier.editor.sortable', false);
        $this->render();

        $this->assertStringNotContainsString('quill', $this->View->fetch('script'));
        $this->assertStringNotContainsString('sortable', $this->View->fetch('script'));
        $this->assertStringContainsString('crier-editor.js', $this->View->fetch('script'));
    }

    /**
     * Cards come and go in the browser, so the field is unlocked for
     * form protection.
     *
     * @return void
     */
    public function testUnlockedForFormProtection(): void
    {
        $request = $this->View->getRequest()->withAttribute('formTokenData', ['session_id' => 'x']);
        $this->View->setRequest($request);
        $this->View->Form->setConfig('formProtector', true);
        $html = $this->render();

        $this->assertMatchesRegularExpression('/name="_Token\[unlocked\]"[^>]*value="[^"]*blocks/', $html);
    }

    /**
     * PHP reads the empty field first, then the cards: the cards win,
     * and without any card the field stays empty (an empty list).
     *
     * @return void
     */
    public function testEmptyFieldBeforeCards(): void
    {
        parse_str('blocks=&blocks[5][type]=divider&blocks[2][type]=text', $data);
        $this->assertSame([5 => ['type' => 'divider'], 2 => ['type' => 'text']], $data['blocks']);

        parse_str('blocks=', $data);
        $this->assertSame('', $data['blocks']);
    }

    /**
     * @return void
     */
    public function testFieldOptions(): void
    {
        $html = $this->View->BlockEditor->fieldControl('blocks', '0', 'url', [
            'type' => 'url',
            'label' => 'Adresse',
            'help' => 'Wohin <führt> der Link?',
            'maxLength' => 50,
        ], null);

        $this->assertStringContainsString('inputmode="url"', $html);
        $this->assertStringContainsString('maxlength="50"', $html);
        $this->assertStringContainsString('placeholder="https://… or /…"', $html);
        $this->assertStringContainsString('<div class="crier-help form-text">Wohin &lt;führt&gt; der Link?</div>', $html);
        $this->assertStringNotContainsString('help=', $html);
        $this->assertStringNotContainsString('required', $html);

        $html = $this->View->BlockEditor->fieldControl('blocks', '0', 'newTab', [
            'type' => 'checkbox',
            'label' => 'Neuer Tab',
        ], true);
        $this->assertStringContainsString('checked="checked"', $html);
        $this->assertStringContainsString('<input type="hidden" name="blocks[0][data][newTab]" value="0"', $html);
    }

    /**
     * @return void
     */
    public function testPlaceholderIsLettersOnly(): void
    {
        $this->assertMatchesRegularExpression('/^[a-z]+$/', BlockEditorHelper::PLACEHOLDER);
    }
}
