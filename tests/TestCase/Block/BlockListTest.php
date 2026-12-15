<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Block;

use Cake\Core\Configure;
use Cake\TestSuite\TestCase;
use Crier\Block\BlockList;
use Crier\Block\BlockRegistry;
use Crier\Block\DividerBlock;
use Crier\Block\TextBlock;
use Crier\CrierPlugin;
use InvalidArgumentException;
use stdClass;

/**
 * Block lists and the registry of block types.
 */
class BlockListTest extends TestCase
{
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
     * @return void
     */
    public function testRegistryFromConfig(): void
    {
        $registry = new BlockRegistry();

        $this->assertSame(
            ['text', 'heading', 'image', 'quote', 'notice', 'code', 'button', 'divider', 'columns'],
            $registry->types(),
        );
        $this->assertInstanceOf(TextBlock::class, $registry->get('text'));
        $this->assertSame($registry->get('text'), $registry->get('text'), 'One instance per type.');
    }

    /**
     * Apps add types and switch types off.
     *
     * @return void
     */
    public function testRegistryConfigMerge(): void
    {
        Configure::write('Crier.blocks', ['line' => DividerBlock::class, 'code' => false]);
        CrierPlugin::loadConfig();
        $registry = new BlockRegistry();

        $this->assertTrue($registry->has('line'));
        $this->assertFalse($registry->has('code'));
        $this->assertTrue($registry->has('text'));
    }

    /**
     * @return void
     */
    public function testRegistryRejectsOtherClasses(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Block type `bad`');
        new BlockRegistry(['bad' => stdClass::class]);
    }

    /**
     * @return void
     */
    public function testRegistryUnknownType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new BlockRegistry())->get('video');
    }

    /**
     * @return void
     */
    public function testNormalize(): void
    {
        $list = new BlockList();
        $blocks = $list->normalize([
            '7' => ['type' => 'heading', 'data' => ['text' => 'Start'], 'id' => 'b1'],
            '3' => ['type' => 'text', 'data' => ['html' => '<p>Hallo</p><script>x</script>', 'extra' => 1]],
            'x' => 'kein Block',
            ['data' => ['html' => 'ohne Typ']],
            ['type' => 'divider'],
        ]);

        $this->assertCount(3, $blocks);
        $this->assertSame(['b1', 'heading'], [$blocks[0]['id'], $blocks[0]['type']]);
        $this->assertSame(['text' => 'Start', 'level' => '2', 'anchor' => 'start'], $blocks[0]['data']);
        $this->assertSame(['html' => '<p>Hallo</p>'], $blocks[1]['data']);
        $this->assertMatchesRegularExpression('/^b[0-9a-f]{8}$/', $blocks[1]['id']);
        $this->assertSame(['id' => $blocks[2]['id'], 'type' => 'divider', 'data' => []], $blocks[2]);
    }

    /**
     * @return void
     */
    public function testNormalizeIds(): void
    {
        $blocks = (new BlockList())->normalize([
            ['id' => 'same', 'type' => 'divider'],
            ['id' => 'same', 'type' => 'divider'],
            ['id' => '<script>', 'type' => 'divider'],
        ]);

        $this->assertSame('same', $blocks[0]['id']);
        $this->assertNotSame('same', $blocks[1]['id']);
        $this->assertMatchesRegularExpression('/^b[0-9a-f]{8}$/', $blocks[2]['id']);
    }

    /**
     * @return void
     */
    public function testNormalizeJsonAndJunk(): void
    {
        $list = new BlockList();

        $this->assertSame('divider', $list->normalize('[{"type":"divider"}]')[0]['type']);
        $this->assertSame([], $list->normalize('kein json'));
        $this->assertSame([], $list->normalize(null));
        $this->assertSame([], $list->normalize(42));
    }

    /**
     * Normalizing twice changes nothing.
     *
     * @return void
     */
    public function testNormalizeIsStable(): void
    {
        $list = new BlockList();
        $once = $list->normalize([
            ['type' => 'text', 'data' => ['html' => 'Nur <b>Text</b> & mehr']],
            ['type' => 'heading', 'data' => ['text' => 'Über uns']],
            ['type' => 'code', 'data' => ['code' => "  a\n  b", 'language' => 'php']],
        ]);

        $this->assertSame($once, $list->normalize($once));
        $this->assertSame($once, $list->normalize(json_decode((string)json_encode($once), true)));
    }

    /**
     * @return void
     */
    public function testValidate(): void
    {
        $list = new BlockList();
        $blocks = $list->normalize([
            ['type' => 'text', 'data' => ['html' => '<p>ok</p>']],
            ['type' => 'text', 'data' => ['html' => '']],
            ['type' => 'video', 'data' => ['url' => 'x']],
        ]);
        $errors = $list->validate($blocks);

        $this->assertSame([1, 2], array_keys($errors));
        $this->assertArrayHasKey('required', $errors[1]['data']['html']);
        $this->assertSame('Unknown block type "video".', $errors[2]['type']['known']);
        $this->assertSame(['url' => 'x'], $blocks[2]['data'], 'Unknown types keep their data.');
    }

    /**
     * @return void
     */
    public function testHtmlAndText(): void
    {
        $list = new BlockList();
        $blocks = $list->normalize([
            ['type' => 'heading', 'data' => ['text' => 'Einleitung']],
            ['type' => 'text', 'data' => ['html' => '<p>Erster Absatz.</p>']],
            ['type' => 'divider'],
            ['type' => 'video', 'data' => ['url' => 'x']],
        ]);

        $this->assertSame(
            "<h2 id=\"einleitung\">Einleitung</h2>\n<p>Erster Absatz.</p>\n<hr class=\"crier-divider\">",
            $list->html($blocks),
        );
        $this->assertSame("Einleitung\n\nErster Absatz.", $list->text($blocks));
    }
}
