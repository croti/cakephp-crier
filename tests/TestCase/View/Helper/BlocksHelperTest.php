<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\View\Helper;

use Cake\TestSuite\TestCase;
use Cake\View\View;
use Crier\Block\BlockList;
use Crier\View\Helper\BlocksHelper;

class BlocksHelperTest extends TestCase
{
    protected BlocksHelper $Blocks;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->Blocks = new BlocksHelper(new View());
    }

    /**
     * @return void
     */
    public function testRenderUsesBlockHtml(): void
    {
        $blocks = (new BlockList())->normalize([
            ['type' => 'heading', 'data' => ['text' => 'Titel']],
            ['type' => 'divider'],
        ]);

        $this->assertSame("<h2 id=\"titel\">Titel</h2>\n<hr class=\"crier-divider\">", $this->Blocks->render($blocks));
        $this->assertSame(
            $this->Blocks->render($blocks),
            $this->Blocks->render((string)json_encode($blocks)),
            'Accepts JSON as stored.',
        );
    }

    /**
     * The app's element for a type wins over the block's HTML.
     *
     * @return void
     */
    public function testRenderUsesAppElement(): void
    {
        $blocks = (new BlockList())->normalize([
            ['id' => 'n1', 'type' => 'notice', 'data' => ['tone' => 'warning', 'html' => '<p>Vorsicht</p>']],
        ]);

        $this->assertSame(
            '<div class="alert alert-warning" id="n1"><p>Vorsicht</p></div>',
            trim($this->Blocks->render($blocks)),
        );
    }

    /**
     * @return void
     */
    public function testRenderSkipsUnknownAndJunk(): void
    {
        $this->assertSame('', $this->Blocks->render(null));
        $this->assertSame('', $this->Blocks->render('kein json'));
        $this->assertSame(
            '<hr class="crier-divider">',
            $this->Blocks->render([['type' => 'video'], 'x', ['type' => 'divider']]),
        );
    }

    /**
     * @return void
     */
    public function testText(): void
    {
        $this->assertSame(
            "Titel\n\nAbsatz",
            $this->Blocks->text([
                ['type' => 'heading', 'data' => ['text' => 'Titel']],
                ['type' => 'text', 'data' => ['html' => '<p>Absatz</p>']],
            ]),
        );
    }
}
