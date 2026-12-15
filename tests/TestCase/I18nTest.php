<?php
declare(strict_types=1);

namespace Crier\Test\TestCase;

use Cake\I18n\I18n;
use Cake\TestSuite\TestCase;
use Crier\Block\BlockList;
use Crier\Block\HeadingBlock;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use function Cake\I18n\__dn;

/**
 * The German translation is used for labels and messages.
 */
class I18nTest extends TestCase
{
    /**
     * @return void
     */
    protected function tearDown(): void
    {
        I18n::setLocale('en_US');
        parent::tearDown();
    }

    /**
     * @return void
     */
    public function testGerman(): void
    {
        I18n::setLocale('de_DE');
        $block = new HeadingBlock();

        $this->assertSame('Überschrift', $block->label());
        $this->assertSame('Sprungmarke', $block->fields()['anchor']['label']);
        $errors = $block->validate($block->normalize(['text' => str_repeat('x', 201)]));
        $this->assertSame('Höchstens 200 Zeichen.', $errors['text']['maxLength']);
        $list = new BlockList();
        $this->assertSame(
            'Unbekannter Blocktyp „video“.',
            $list->validate($list->normalize([['type' => 'video']]))[0]['type']['known'],
        );
        $this->assertSame(
            '2 Blöcke haben Fehler und wirken eventuell unvollständig.',
            __dn('crier', '{0} block has errors; it may look incomplete.', '{0} blocks have errors; they may look incomplete.', 2, 2),
        );
    }

    /**
     * Every string the plugin translates is in the template and translated into German.
     *
     * @return void
     */
    public function testCatalogsAreComplete(): void
    {
        $root = dirname(__DIR__, 2);
        $used = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/src'));
        $files = [
            ...iterator_to_array($files, false),
            ...iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/templates')), false),
        ];
        foreach ($files as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            preg_match_all("/__dn?\(\s*'crier',\s*'((?:[^'\\\\]|\\\\.)*)'/", (string)file_get_contents($file->getPathname()), $matches);
            foreach ($matches[1] as $id) {
                $used[] = stripslashes($id);
            }
        }
        $pot = $this->messages($root . '/resources/locales/crier.pot');
        $german = $this->messages($root . '/resources/locales/de_DE/crier.po');

        $this->assertSame([], array_values(array_diff(array_unique($used), array_keys($pot))), 'Missing in crier.pot');
        $this->assertSame([], array_values(array_diff(array_keys($pot), $used)), 'Unused in crier.pot');
        $this->assertSame(array_keys($pot), array_keys($german), 'de_DE differs from crier.pot');
        $this->assertNotContains('', $german, 'Untranslated in de_DE');
    }

    /**
     * @param string $file A .po or .pot file.
     * @return array<string, string> msgid ⇒ first msgstr
     */
    protected function messages(string $file): array
    {
        $pattern = '/^msgid "((?:[^"\\\\]|\\\\.)*)"\n(?:msgid_plural "(?:[^"\\\\]|\\\\.)*"\n)?msgstr(?:\[0\])? "((?:[^"\\\\]|\\\\.)*)"/m';
        preg_match_all($pattern, (string)file_get_contents($file), $matches, PREG_SET_ORDER);
        $messages = [];
        foreach ($matches as $match) {
            if ($match[1] !== '') {
                $messages[stripcslashes($match[1])] = stripcslashes($match[2]);
            }
        }

        return $messages;
    }
}
