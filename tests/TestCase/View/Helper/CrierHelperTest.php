<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\View\Helper;

use Cake\TestSuite\TestCase;
use Cake\View\View;
use Crier\Block\BlockList;
use Crier\Model\Entity\Author;
use Crier\View\Helper\CrierHelper;

class CrierHelperTest extends TestCase
{
    protected CrierHelper $Crier;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->Crier = new CrierHelper(new View());
    }

    /**
     * @return void
     */
    public function testBlocksUsesBlockHtml(): void
    {
        $blocks = (new BlockList())->normalize([
            ['type' => 'heading', 'data' => ['text' => 'Titel']],
            ['type' => 'divider'],
        ]);

        $this->assertSame("<h2 id=\"titel\">Titel</h2>\n<hr class=\"crier-divider\">", $this->Crier->blocks($blocks));
        $this->assertSame(
            $this->Crier->blocks($blocks),
            $this->Crier->blocks((string)json_encode($blocks)),
            'Accepts JSON as stored.',
        );
    }

    /**
     * The app's element for a type wins over the block's HTML.
     *
     * @return void
     */
    public function testBlocksUsesAppElement(): void
    {
        $blocks = (new BlockList())->normalize([
            ['id' => 'n1', 'type' => 'notice', 'data' => ['tone' => 'warning', 'html' => '<p>Vorsicht</p>']],
        ]);

        $this->assertSame(
            '<div class="alert alert-warning" id="n1"><p>Vorsicht</p></div>',
            trim($this->Crier->blocks($blocks)),
        );
    }

    /**
     * Blocks in columns go through their elements too.
     *
     * @return void
     */
    public function testBlocksInColumns(): void
    {
        $blocks = (new BlockList())->normalize([['type' => 'columns', 'data' => ['layout' => '1-1', 'columns' => [
            [['id' => 'n2', 'type' => 'notice', 'data' => ['tone' => 'warning', 'html' => '<p>Tipp</p>']]],
            [['type' => 'divider']],
        ]]]]);

        $html = $this->Crier->blocks($blocks);

        $this->assertStringStartsWith('<div class="crier-columns crier-columns-1-1"><div class="crier-column">', $html);
        $this->assertStringContainsString('<div class="alert alert-warning" id="n2"><p>Tipp</p></div>', $html);
        $this->assertStringContainsString('<div class="crier-column"><hr class="crier-divider"></div></div>', $html);
    }

    /**
     * @return void
     */
    public function testBlocksSkipsUnknownAndJunk(): void
    {
        $this->assertSame('', $this->Crier->blocks(null));
        $this->assertSame('', $this->Crier->blocks('kein json'));
        $this->assertSame(
            '<hr class="crier-divider">',
            $this->Crier->blocks([['type' => 'video'], 'x', ['type' => 'divider']]),
        );
    }

    /**
     * @return void
     */
    public function testText(): void
    {
        $this->assertSame(
            "Titel\n\nAbsatz",
            $this->Crier->blocksText([
                ['type' => 'heading', 'data' => ['text' => 'Titel']],
                ['type' => 'text', 'data' => ['html' => '<p>Absatz</p>']],
            ]),
        );
    }

    /**
     * An author's own picture; without one and without a user plugin none.
     *
     * @return void
     */
    public function testAuthorPicture(): void
    {
        $author = new Author(['name' => 'Ann', 'avatar' => 'https://example.com/ann.png']);
        $this->assertSame('https://example.com/ann.png', $this->Crier->authorPicture($author));

        $author = new Author(['name' => 'Ann', 'avatar' => '', 'user_id' => 3]);
        $this->assertNull($this->Crier->authorPicture($author));
        $this->assertNull($this->Crier->authorPicture(new Author(['name' => 'Bob'])));
    }
}
