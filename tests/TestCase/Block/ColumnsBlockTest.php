<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Block;

use Cake\Core\Configure;
use Cake\TestSuite\TestCase;
use Crier\Block\BlockList;
use Crier\Block\BlockRegistry;
use Crier\Block\ColumnsBlock;
use Crier\Block\DividerBlock;
use Crier\Block\HeadingBlock;
use Crier\Block\TextBlock;
use Crier\CrierPlugin;

/**
 * Columns with blocks of their own.
 */
class ColumnsBlockTest extends TestCase
{
    protected BlockList $list;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->list = new BlockList();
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
     * @param list<array<string, mixed>> ...$columns Blocks per column
     * @return array<string, mixed>
     */
    protected function columns(string $layout, array ...$columns): array
    {
        return ['type' => 'columns', 'data' => [
            'layout' => $layout,
            'columns' => $columns,
        ]];
    }

    public function testNormalize(): void
    {
        $blocks = $this->list->normalize([$this->columns(
            '2-1',
            [['type' => 'text', 'data' => ['html' => '<p>Links<script>x</script></p>']]],
            [['type' => 'heading', 'data' => ['text' => ' Rechts ']]],
        )]);

        $data = $blocks[0]['data'];
        $this->assertSame('2-1', $data['layout']);
        $this->assertCount(2, $data['columns']);
        $this->assertSame('<p>Links</p>', $data['columns'][0][0]['data']['html'], 'cleaned like any block');
        $this->assertSame('Rechts', $data['columns'][1][0]['data']['text']);
        $this->assertMatchesRegularExpression('/^b[0-9a-f]{8}$/', $data['columns'][1][0]['id']);
    }

    public function testLayoutGivesTheColumns(): void
    {
        $data = $this->list->normalize([['type' => 'columns', 'data' => ['layout' => 'quer']]])[0]['data'];
        $this->assertSame(['layout' => '1-1', 'columns' => [[], []]], $data);

        // Columns beyond the layout go into the last one.
        $data = $this->list->normalize([$this->columns(
            '1-1',
            [['type' => 'divider']],
            [['type' => 'heading', 'data' => ['text' => 'Zwei']]],
            [['type' => 'heading', 'data' => ['text' => 'Drei']]],
        )])[0]['data'];
        $this->assertSame(
            ['heading', 'heading'],
            array_column($data['columns'][1], 'type'),
        );
        $this->assertSame('Drei', $data['columns'][1][1]['data']['text']);

        $data = $this->list->normalize([$this->columns('1-1-1-1')])[0]['data'];
        $this->assertCount(4, $data['columns']);
    }

    public function testNoColumnsInColumns(): void
    {
        $data = $this->list->normalize([$this->columns(
            '1-1',
            [$this->columns('1-1', [['type' => 'divider']]), ['type' => 'divider']],
        )])[0]['data'];

        $this->assertSame(['divider'], array_column($data['columns'][0], 'type'));
    }

    public function testIdsAreUniqueInTheWholeList(): void
    {
        $blocks = $this->list->normalize([
            ['id' => 'a', 'type' => 'divider'],
            $this->columns('1-1', [['id' => 'a', 'type' => 'divider'], ['id' => 'b', 'type' => 'divider']]),
            ['id' => 'b', 'type' => 'divider'],
        ]);

        $ids = [$blocks[0]['id'], $blocks[1]['id'], $blocks[2]['id']];
        foreach ($blocks[1]['data']['columns'][0] as $inner) {
            $ids[] = $inner['id'];
        }
        $this->assertCount(5, array_unique($ids));
        $this->assertSame('a', $blocks[0]['id']);
        $this->assertSame('b', $blocks[1]['data']['columns'][0][1]['id'], 'the first one keeps it');
    }

    public function testErrorsOfTheBlocksInside(): void
    {
        $blocks = $this->list->normalize([
            ['type' => 'divider'],
            $this->columns('1-1', [], [['type' => 'divider'], ['type' => 'heading', 'data' => ['text' => '']]]),
        ]);

        $errors = $this->list->validate($blocks);

        $this->assertSame(
            'This field is required.',
            $errors[1]['data']['columns'][1][1]['data']['text']['required'] ?? null,
        );
        $this->assertArrayNotHasKey(0, $errors);
    }

    public function testHtmlAndText(): void
    {
        $blocks = $this->list->normalize([$this->columns(
            '1-2',
            [['type' => 'heading', 'data' => ['text' => 'Links']]],
            [['type' => 'text', 'data' => ['html' => '<p>Rechts</p>']], ['type' => 'divider']],
        )]);

        $this->assertSame(
            '<div class="crier-columns crier-columns-1-2"><div class="crier-column"><h2 id="links">Links</h2></div>'
            . "<div class=\"crier-column\"><p>Rechts</p>\n<hr class=\"crier-divider\"></div></div>",
            $this->list->html($blocks),
        );
        $this->assertSame("Links\n\nRechts", $this->list->text($blocks));
    }

    public function testTypesInsideFollowTheRegistry(): void
    {
        $registry = new BlockRegistry([
            'heading' => HeadingBlock::class,
            'text' => TextBlock::class,
            'columns' => ColumnsBlock::class,
        ]);
        $list = new BlockList($registry);

        $blocks = $list->normalize([$this->columns('1-1', [['type' => 'divider'], ['type' => 'heading', 'data' => ['text' => 'Ja']]])]);

        $this->assertSame(
            ['type' => ['known' => 'Unknown block type "divider".']],
            $list->validate($blocks)[0]['data']['columns'][0][0],
        );
        $this->assertSame(['heading', 'text'], $registry->withoutContainers()->types());
        $this->assertSame(['divider'], (new BlockRegistry(['divider' => DividerBlock::class]))->withoutContainers()->types());
    }
}
