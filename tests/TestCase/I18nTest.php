<?php
declare(strict_types=1);

namespace Crier\Test\TestCase;

use Cake\I18n\I18n;
use Cake\TestSuite\TestCase;
use Crier\Block\BlockList;
use Crier\Block\HeadingBlock;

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
    }
}
