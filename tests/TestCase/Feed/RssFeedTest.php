<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Feed;

use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use Crier\Feed\RssFeed;
use SimpleXMLElement;

/**
 * The RSS builder keeps any text well-formed.
 */
class RssFeedTest extends TestCase
{
    public function testEscapesEverything(): void
    {
        $feed = new RssFeed('A & B <c>', 'https://example.org/blog', 'https://example.org/blog/feed');
        $feed->add([
            'title' => "Fish & Chips \x01 <b>",
            'link' => 'https://example.org/blog/a?x=1&y=2',
            'published' => new DateTime('2026-12-15 12:00:00'),
            'content' => '<p>Ende: ]]> und weiter</p>',
        ]);

        $xml = new SimpleXMLElement($feed->toXml());

        $this->assertSame('A & B <c>', (string)$xml->channel->title);
        $this->assertSame('A & B <c>', (string)$xml->channel->description, 'the title without description');
        $this->assertSame('Fish & Chips  <b>', (string)$xml->channel->item->title);
        $this->assertSame('https://example.org/blog/a?x=1&y=2', (string)$xml->channel->item->guid);
        $this->assertSame(
            '<p>Ende: ]]> und weiter</p>',
            (string)$xml->channel->item->children('http://purl.org/rss/1.0/modules/content/')->encoded,
        );
        $this->assertSame('Tue, 15 Dec 2026 12:00:00 +0000', (string)$xml->channel->lastBuildDate);
    }
}
