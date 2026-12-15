<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Block;

use Cake\TestSuite\TestCase;
use Crier\Block\BlockInterface;
use Crier\Block\BlockRegistry;
use Crier\Block\ButtonBlock;
use Crier\Block\CodeBlock;
use Crier\Block\ContainerBlockInterface;
use Crier\Block\DividerBlock;
use Crier\Block\HeadingBlock;
use Crier\Block\ImageBlock;
use Crier\Block\NoticeBlock;
use Crier\Block\QuoteBlock;
use Crier\Block\TextBlock;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The block types that ship with Crier.
 */
class BlocksTest extends TestCase
{
    /**
     * @return array<string, array{0: class-string<\Crier\Block\BlockInterface>}>
     */
    public static function types(): array
    {
        $types = [];
        foreach ((new BlockRegistry())->all() as $name => $block) {
            $types[$name] = [$block::class];
        }

        return $types;
    }

    /**
     * Every type has a label, an icon and well-formed fields.
     *
     * @param class-string<\Crier\Block\BlockInterface> $class Block class
     * @return void
     */
    #[DataProvider('types')]
    public function testContract(string $class): void
    {
        $block = new $class();
        $this->assertInstanceOf(BlockInterface::class, $block);
        $this->assertNotSame('', $block->label());
        $this->assertMatchesRegularExpression('/^[a-z0-9-]+$/', $block->icon());
        $known = ['text', 'textarea', 'richtext', 'inline', 'url', 'select', 'checkbox', 'media', 'hidden'];
        foreach ($block->fields() as $name => $field) {
            $this->assertContains($field['type'], $known, $name);
            $this->assertNotSame('', (string)($field['label'] ?? ''), $name);
            if ($field['type'] === 'select') {
                $this->assertNotEmpty($field['options'], $name);
                $this->assertArrayHasKey((string)$field['default'], $field['options'], $name);
            }
        }

        // Defaults fill every field; nothing extra survives (but the
        // blocks of a container).
        $data = $block->normalize(['unknown' => 'x']);
        if ($block instanceof ContainerBlockInterface) {
            unset($data[explode('.', $block->slotPath(0))[0]]);
        }
        $this->assertSame(array_keys($block->fields()), array_keys($data));
    }

    /**
     * Empty data: the required fields complain, nothing else.
     *
     * @param class-string<\Crier\Block\BlockInterface> $class Block class
     * @return void
     */
    #[DataProvider('types')]
    public function testRequiredFields(string $class): void
    {
        $block = new $class();
        $errors = $block->validate($block->normalize([]));
        if ($block->fields() === []) {
            $this->assertSame([], $errors);
        }
        foreach ($block->fields() as $name => $field) {
            $hasDefault = isset($field['default']) && $field['default'] !== '';
            if (!empty($field['required']) && !$hasDefault && $field['type'] !== 'checkbox') {
                $this->assertArrayHasKey('required', $errors[$name] ?? [], $name);
            } else {
                $this->assertArrayNotHasKey($name, $errors, $name);
            }
        }
    }

    /**
     * @return void
     */
    public function testText(): void
    {
        $block = new TextBlock();
        $data = $block->normalize(['html' => '<p onclick="x()">Hallo <b>Welt</b></p><script>alert(1)</script>']);

        $this->assertSame(['html' => '<p>Hallo <b>Welt</b></p>'], $data);
        $this->assertSame([], $block->validate($data));
        $this->assertSame('<p>Hallo <b>Welt</b></p>', $block->html($data));
        $this->assertSame('Hallo Welt', $block->text($data));
    }

    /**
     * @return void
     */
    public function testTextWithoutParagraphGetsOne(): void
    {
        $block = new TextBlock();
        $this->assertSame('<p>Nur <em>Text</em></p>', $block->normalize(['html' => 'Nur <em>Text</em>'])['html']);
        $this->assertSame('<ul><li>a</li></ul>', $block->normalize(['html' => '<ul><li>a</li></ul>'])['html']);
    }

    /**
     * Markup without visible text counts as empty.
     *
     * @return void
     */
    public function testTextOnlyMarkupIsEmpty(): void
    {
        $block = new TextBlock();
        $errors = $block->validate($block->normalize(['html' => '<p><br></p><p>&nbsp;</p>']));
        $this->assertArrayHasKey('required', $errors['html']);
    }

    /**
     * @return void
     */
    public function testTextParagraphsBecomeLines(): void
    {
        $block = new TextBlock();
        $data = $block->normalize(['html' => '<p>Eins</p><p>Zwei<br>Drei</p><ul><li>a</li><li>b</li></ul>']);
        $this->assertSame("Eins\nZwei\nDrei\na\nb", $block->text($data));
    }

    /**
     * @return void
     */
    public function testHeading(): void
    {
        $block = new HeadingBlock();
        $data = $block->normalize(['text' => "  Größe & <Gewicht>\n", 'level' => '3']);

        $this->assertSame(['text' => 'Größe & <Gewicht>', 'level' => '3', 'anchor' => 'grosse-gewicht'], $data);
        $this->assertSame('<h3 id="grosse-gewicht">Größe &amp; &lt;Gewicht&gt;</h3>', $block->html($data));
        $this->assertSame('Größe & <Gewicht>', $block->text($data));
    }

    /**
     * @return void
     */
    public function testHeadingOwnAnchorAndLevelCheck(): void
    {
        $block = new HeadingBlock();
        $data = $block->normalize(['text' => 'Titel', 'anchor' => 'Mein Anker!', 'level' => '1']);

        $this->assertSame('mein-anker', $data['anchor']);
        $this->assertArrayHasKey('inList', $block->validate($data)['level']);
        $this->assertSame('<h2 id="mein-anker">Titel</h2>', $block->html($data), 'An invalid level never renders.');
    }

    /**
     * @return void
     */
    public function testImage(): void
    {
        $block = new ImageBlock();
        $data = $block->normalize([
            'url' => ' /img/foto.jpg ',
            'alt' => 'Ein "Foto"',
            'caption' => '<p>Foto: <a href="https://example.com" onclick="x">Anna</a></p>',
            'size' => 'wide',
        ]);

        $this->assertSame([], $block->validate($data));
        $this->assertSame(
            '<figure class="crier-image crier-image-wide"><img src="/img/foto.jpg" alt="Ein &quot;Foto&quot;" loading="lazy">'
            . '<figcaption>Foto: <a href="https://example.com">Anna</a></figcaption></figure>',
            $block->html($data),
        );
        $this->assertSame("Ein \"Foto\"\nFoto: Anna", $block->text($data));
    }

    /**
     * @return void
     */
    public function testImageRejectsUnsafeAddress(): void
    {
        $block = new ImageBlock();
        $errors = $block->validate($block->normalize(['url' => 'javascript:alert(1)']));
        $this->assertArrayHasKey('url', $errors['url']);

        $errors = $block->validate($block->normalize(['url' => 'https://example.com/a.png', 'size' => 'riesig']));
        $this->assertArrayHasKey('inList', $errors['size']);
    }

    /**
     * @return void
     */
    public function testQuote(): void
    {
        $block = new QuoteBlock();
        $data = $block->normalize(['text' => '<p>Wer <em>nichts</em> weiß</p>', 'source' => 'A & B']);

        $this->assertSame(
            '<figure class="crier-quote"><blockquote><p>Wer <em>nichts</em> weiß</p></blockquote>'
            . '<figcaption><cite>A &amp; B</cite></figcaption></figure>',
            $block->html($data),
        );
        $this->assertSame("Wer nichts weiß\nA & B", $block->text($data));
    }

    /**
     * Paragraphs from the editor become line breaks in one-line fields.
     *
     * @return void
     */
    public function testInlineParagraphsBecomeBreaks(): void
    {
        $block = new QuoteBlock();
        $data = $block->normalize(['text' => '<p>Erste Zeile</p><p class="x">Zweite <b>Zeile</b></p><p><br></p>']);

        $this->assertSame('Erste Zeile<br>Zweite <b>Zeile</b>', $data['text']);
    }

    /**
     * @return void
     */
    public function testNotice(): void
    {
        $block = new NoticeBlock();
        $data = $block->normalize(['tone' => 'warning', 'title' => 'Achtung', 'html' => '<p>Heiß!</p>']);

        $this->assertSame(
            '<aside class="crier-notice crier-notice-warning" role="note">'
            . '<p class="crier-notice-title"><strong>Achtung</strong></p><p>Heiß!</p></aside>',
            $block->html($data),
        );
    }

    /**
     * Code keeps its indentation and is shown, never run.
     *
     * @return void
     */
    public function testCode(): void
    {
        $block = new CodeBlock();
        $data = $block->normalize(['code' => "\r\n<?php\r\n    echo '<b>';\r\n\r\n", 'language' => 'php']);

        $this->assertSame("<?php\n    echo '<b>';", $data['code']);
        $this->assertSame([], $block->validate($data));
        $this->assertSame(
            "<pre class=\"crier-code\"><code class=\"language-php\">&lt;?php\n    echo &#039;&lt;b&gt;&#039;;</code></pre>",
            $block->html($data),
        );
        $this->assertSame("<?php\n    echo '<b>';", $block->text($data));
    }

    /**
     * @return void
     */
    public function testCodeLanguageMustBeConfigured(): void
    {
        $block = new CodeBlock();
        $data = $block->normalize(['code' => 'x', 'language' => 'cobol"><script>']);

        $this->assertArrayHasKey('inList', $block->validate($data)['language']);
        $this->assertStringNotContainsString('<script', $block->html($data));
    }

    /**
     * @return void
     */
    public function testButton(): void
    {
        $block = new ButtonBlock();
        $data = $block->normalize(['label' => 'Mehr <lesen>', 'url' => '/blog', 'newTab' => '1', 'style' => 'secondary']);

        $this->assertSame([], $block->validate($data));
        $this->assertTrue($data['newTab']);
        $this->assertSame(
            '<p class="crier-button"><a class="crier-button-secondary" href="/blog" target="_blank" '
            . 'rel="noopener noreferrer">Mehr &lt;lesen&gt;</a></p>',
            $block->html($data),
        );
        $this->assertFalse($block->normalize(['newTab' => '0'])['newTab']);
    }

    /**
     * @return void
     */
    public function testMaxLength(): void
    {
        $block = new ButtonBlock();
        $errors = $block->validate($block->normalize(['label' => str_repeat('ä', 101), 'url' => '/']));
        $this->assertArrayHasKey('maxLength', $errors['label']);

        $errors = $block->validate($block->normalize(['label' => str_repeat('ä', 100), 'url' => '/']));
        $this->assertSame([], $errors);
    }

    /**
     * @return void
     */
    public function testNonScalarInputIsIgnored(): void
    {
        $block = new ButtonBlock();
        $data = $block->normalize(['label' => ['x'], 'url' => ['y']]);

        $this->assertSame('', $data['label']);
        $this->assertSame('', $data['url']);
    }

    /**
     * @return void
     */
    public function testDivider(): void
    {
        $block = new DividerBlock();
        $this->assertSame([], $block->normalize(['x' => 1]));
        $this->assertSame([], $block->validate([]));
        $this->assertSame('<hr class="crier-divider">', $block->html([]));
        $this->assertSame('', $block->text([]));
    }
}
