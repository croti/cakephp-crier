<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Html;

use Cake\Core\Configure;
use Cake\TestSuite\TestCase;
use Crier\CrierPlugin;
use Crier\Html\HtmlFilter;
use PHPUnit\Framework\Attributes\DataProvider;

class HtmlFilterTest extends TestCase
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
     * @return array<string, array{0: string, 1: string}>
     */
    public static function richCases(): array
    {
        return [
            'empty' => ['', ''],
            'whitespace' => ["  \n ", ''],
            'paragraphs' => ['<p>Eins</p><p>Zwei</p>', '<p>Eins</p><p>Zwei</p>'],
            'umlauts stay UTF-8' => ['<p>Grüße, äöü ß € – “Zitat”</p>', '<p>Grüße, äöü ß € – “Zitat”</p>'],
            'entities stay escaped' => ['<p>a &lt; b &amp; c</p>', '<p>a &lt; b &amp; c</p>'],
            'emphasis' => ['<p><strong>fett</strong> <em>kursiv</em> <u>u</u> <s>s</s></p>', '<p><strong>fett</strong> <em>kursiv</em> <u>u</u> <s>s</s></p>'],
            'lists' => ['<ol start="3"><li>a</li></ol><ul><li>b</li></ul>', '<ol start="3"><li>a</li></ol><ul><li>b</li></ul>'],
            'link' => ['<a href="https://example.com" title="T">x</a>', '<a href="https://example.com" title="T">x</a>'],
            'relative link' => ['<a href="/blog#top">x</a>', '<a href="/blog#top">x</a>'],
            'mailto' => ['<a href="mailto:a@example.com">x</a>', '<a href="mailto:a@example.com">x</a>'],
            'unknown tag unwrapped' => ['<div><span class="x">Hallo</span> <h1>Welt</h1></div>', 'Hallo Welt'],
            'unknown attributes dropped' => ['<p class="ql-align-center" style="color:red" onclick="x()">a</p>', '<p>a</p>'],
            'comment removed' => ['<p>a<!-- geheim -->b</p>', '<p>ab</p>'],
            'unclosed tags fixed' => ['<p><strong>a</p>', '<p><strong>a</strong></p>'],
            'disallowed start attribute' => ['<ul start="2"><li>a</li></ul>', '<ul><li>a</li></ul>'],
        ];
    }

    /**
     * @param string $input Input
     * @param string $expected Expected
     * @return void
     */
    #[DataProvider('richCases')]
    public function testRich(string $input, string $expected): void
    {
        $this->assertSame($expected, HtmlFilter::rich()->filter($input));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function attacks(): array
    {
        return [
            'script' => ['<p>a</p><script>alert(1)</script>'],
            'script in paragraph' => ['<p>a<script>alert(1)</script></p>'],
            'style' => ['<style>body{display:none}</style><p>a</p>'],
            'event handler' => ['<p onmouseover="alert(1)">a</p>'],
            'img onerror' => ['<p>a<img src=x onerror=alert(1)></p>'],
            'svg onload' => ['<p>a</p><svg onload=alert(1)><circle/></svg>'],
            'iframe' => ['<p>a</p><iframe src="https://evil.example"></iframe>'],
            'javascript link' => ['<p><a href="javascript:alert(1)">a</a></p>'],
            'javascript upper case' => ['<p><a href="JaVaScRiPt:alert(1)">a</a></p>'],
            'javascript with tab' => ["<p><a href=\"java\tscript:alert(1)\">a</a></p>"],
            'javascript with entity' => ['<p><a href="javascript&#58;alert(1)">a</a></p>'],
            'javascript with leading space' => ['<p><a href=" javascript:alert(1)">a</a></p>'],
            'data link' => ['<p><a href="data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==">a</a></p>'],
            'vbscript link' => ['<p><a href="vbscript:msgbox(1)">a</a></p>'],
            'form' => ['<p>a</p><form action="https://evil.example"><input name="pw"></form>'],
            'object' => ['<p>a</p><object data="x.swf"></object>'],
            'template' => ['<p>a</p><template><script>alert(1)</script></template>'],
            'math' => ['<p>a</p><math><mtext><script>alert(1)</script></mtext></math>'],
            'meta refresh' => ['<meta http-equiv="refresh" content="0;url=https://evil.example"><p>a</p>'],
            'nested unwrap' => ['<p>a<div><script>alert(1)</script></div></p>'],
            'noscript' => ['<p>a</p><noscript><p title="</noscript><img src=x onerror=alert(1)>"></p></noscript>'],
        ];
    }

    /**
     * @param string $input Hostile input
     * @return void
     */
    #[DataProvider('attacks')]
    public function testAttacksAreNeutralized(string $input): void
    {
        $out = HtmlFilter::rich()->filter($input);

        $this->assertStringNotContainsStringIgnoringCase('<script', $out);
        $this->assertStringNotContainsStringIgnoringCase('javascript', $out);
        $this->assertStringNotContainsStringIgnoringCase('vbscript', $out);
        $this->assertStringNotContainsStringIgnoringCase('data:', $out);
        $this->assertStringNotContainsStringIgnoringCase('onerror', $out);
        $this->assertStringNotContainsStringIgnoringCase('onload', $out);
        $this->assertStringNotContainsStringIgnoringCase('onmouseover', $out);
        $this->assertStringNotContainsStringIgnoringCase('<iframe', $out);
        $this->assertStringNotContainsStringIgnoringCase('<img', $out);
        $this->assertStringNotContainsStringIgnoringCase('<svg', $out);
        $this->assertStringNotContainsStringIgnoringCase('<form', $out);
        $this->assertStringNotContainsStringIgnoringCase('<meta', $out);
        $this->assertStringContainsString('a', $out);
    }

    /**
     * @return void
     */
    public function testUnsafeLinkKeepsItsText(): void
    {
        $this->assertSame('<p><a>klick</a></p>', HtmlFilter::rich()->filter('<p><a href="javascript:alert(1)">klick</a></p>'));
    }

    /**
     * @return void
     */
    public function testNewTabLinksGetNoopener(): void
    {
        $this->assertSame(
            '<a href="https://example.com" target="_blank" rel="nofollow noopener noreferrer">x</a>',
            HtmlFilter::rich()->filter('<a href="https://example.com" target="_blank" rel="nofollow">x</a>'),
        );
        $this->assertSame(
            '<a href="/x">x</a>',
            HtmlFilter::rich()->filter('<a href="/x" target="_top">x</a>'),
            'Only _blank is allowed as target.',
        );
    }

    /**
     * @return void
     */
    public function testInlineUnwrapsParagraphs(): void
    {
        $this->assertSame(
            'Eins<br>Zwei <em>drei</em>',
            HtmlFilter::inline()->filter('<p>Eins<br>Zwei <em>drei</em></p>'),
        );
    }

    /**
     * @return void
     */
    public function testPresetsComeFromConfig(): void
    {
        Configure::write('Crier.html.rich.h2', []);
        Configure::write('Crier.html.rich.u', false);
        Configure::write('Crier.html.schemes', ['https']);

        $filter = HtmlFilter::rich();
        $this->assertSame('<h2>T</h2><p>a</p>', $filter->filter('<h2>T</h2><p><u>a</u></p>'));
        $this->assertSame('<a>x</a>', $filter->filter('<a href="http://example.com">x</a>'));
        $this->assertSame('<a href="https://example.com">x</a>', $filter->filter('<a href="https://example.com">x</a>'));
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function urls(): array
    {
        return [
            'https' => ['https://example.com/a?b=c#d', true],
            'http' => ['http://example.com', true],
            'mailto' => ['mailto:a@example.com', true],
            'tel' => ['tel:+491234', true],
            'path' => ['/blog/eins', true],
            'relative' => ['eins/zwei', true],
            'anchor' => ['#oben', true],
            'query' => ['?seite=2', true],
            'protocol relative' => ['//cdn.example.com/x.png', true],
            'empty' => ['', false],
            'blank' => ['   ', false],
            'javascript' => ['javascript:alert(1)', false],
            'javascript newline' => ["java\nscript:alert(1)", false],
            'data' => ['data:image/png;base64,AAAA', false],
            'file' => ['file:///etc/passwd', false],
            'odd scheme' => ['1http:x', false],
        ];
    }

    /**
     * @param string $url Address
     * @param bool $safe Expected
     * @return void
     */
    #[DataProvider('urls')]
    public function testIsSafeUrl(string $url, bool $safe): void
    {
        $this->assertSame($safe, HtmlFilter::isSafeUrl($url));
    }
}
