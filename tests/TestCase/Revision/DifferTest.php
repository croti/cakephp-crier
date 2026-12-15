<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Revision;

use Cake\TestSuite\TestCase;
use Crier\Revision\Differ;

/**
 * Differences between two versions of a post.
 */
class DifferTest extends TestCase
{
    protected Differ $differ;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->differ = new Differ();
    }

    /**
     * @param string $id Id
     * @param string $text Text
     * @return array<string, mixed>
     */
    protected function heading(string $id, string $text, int $level = 2): array
    {
        return ['id' => $id, 'type' => 'heading', 'data' => ['text' => $text, 'level' => $level]];
    }

    public function testLines(): void
    {
        $this->assertSame([
            ['op' => '=', 'text' => 'a'],
            ['op' => '-', 'text' => 'b'],
            ['op' => '+', 'text' => 'B'],
            ['op' => '=', 'text' => 'c'],
            ['op' => '+', 'text' => 'd'],
        ], $this->differ->lines("a\nb\nc", "a\r\nB\nc\nd"));
        $this->assertSame([['op' => '+', 'text' => 'neu']], $this->differ->lines('', 'neu'));
        $this->assertSame([], $this->differ->lines('', ''));
    }

    public function testFirstVersion(): void
    {
        $this->assertSame(['created' => true], $this->differ->changes(null, ['title' => 'A']));
    }

    public function testChangedFields(): void
    {
        $before = ['title' => 'A', 'tags' => ['php'], 'category_id' => 1, 'blocks' => []];
        $after = ['title' => 'B', 'tags' => ['php'], 'category_id' => null, 'blocks' => []];

        $this->assertSame(['fields' => ['title', 'category_id']], $this->differ->changes($before, $after));
    }

    public function testBlocks(): void
    {
        $before = [$this->heading('a', 'Eins'), $this->heading('b', 'Zwei'), $this->heading('c', 'Drei'), $this->heading('d', 'Vier')];
        $after = [
            $this->heading('c', 'Drei'),
            $this->heading('a', 'Eins!'),
            $this->heading('d', 'Vier', 3),
            $this->heading('e', 'Fünf'),
        ];

        $blocks = $this->differ->blocks($before, $after);

        $this->assertSame(
            [['removed', ''], ['same', 'Drei'], ['moved', 'Eins!'], ['changed', 'Vier'], ['added', 'Fünf']],
            array_map(fn($block) => [$block['status'], $block['after']], $blocks),
        );
        $this->assertSame('Zwei', $blocks[0]['before'], 'shown where it was: before Drei');
        $this->assertFalse($blocks[2]['settings']);
        $this->assertTrue($blocks[3]['settings'], 'only the level changed');
        $this->assertSame(
            [['op' => '-', 'text' => 'Eins'], ['op' => '+', 'text' => 'Eins!']],
            $blocks[2]['lines'],
            'a moved block also shows its new text',
        );

        $changes = $this->differ->changes(['blocks' => $before], ['blocks' => $after]);
        $this->assertSame(['fields' => ['blocks'], 'blocks' => ['added' => 1, 'removed' => 1, 'changed' => 1, 'moved' => 1]], $changes);
    }

    public function testChangeInsideColumns(): void
    {
        $columns = fn(string $right): array => ['id' => 'c', 'type' => 'columns', 'data' => ['layout' => '1-1', 'columns' => [
            [$this->heading('l', 'Links')],
            [$this->heading('r', $right)],
        ]]];

        $blocks = $this->differ->blocks([$columns('Rechts')], [$columns('Rechts neu')]);

        $this->assertSame('changed', $blocks[0]['status']);
        $this->assertSame('Columns', $blocks[0]['label']);
        $this->assertSame(
            [['op' => '=', 'text' => 'Links'], ['op' => '=', 'text' => ''], ['op' => '-', 'text' => 'Rechts'], ['op' => '+', 'text' => 'Rechts neu']],
            $blocks[0]['lines'],
        );
    }

    public function testBlocksWithoutIdAndUnknownType(): void
    {
        $blocks = $this->differ->blocks(
            [['type' => 'gone', 'data' => ['x' => 1]]],
            [['type' => 'gone', 'data' => ['x' => 2]]],
        );

        $this->assertCount(1, $blocks);
        $this->assertSame('changed', $blocks[0]['status']);
        $this->assertSame('gone', $blocks[0]['label']);
        $this->assertTrue($blocks[0]['settings']);
    }
}
