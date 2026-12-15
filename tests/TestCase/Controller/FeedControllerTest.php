<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Controller;

use Cake\Core\Configure;
use SimpleXMLElement;

/**
 * RSS feed and sitemap (Crier\Controller\FeedController).
 */
class FeedControllerTest extends BlogTestCase
{
    public function testRss(): void
    {
        $this->get('/blog/feed');

        $this->assertResponseOk();
        $this->assertContentType('application/rss+xml');
        $xml = new SimpleXMLElement((string)$this->_response->getBody());
        $channel = $xml->channel;
        $this->assertSame('Blog', (string)$channel->title);
        $this->assertSame('http://localhost/blog', (string)$channel->link);
        $this->assertSame('en-US', (string)$channel->language);
        $titles = [];
        foreach ($channel->item as $item) {
            $titles[] = (string)$item->title;
        }
        $this->assertSame(['Verborgen', 'Zweiter', 'Erster'], $titles);

        $first = $channel->item[2];
        $this->assertSame('http://localhost/blog/erster', (string)$first->link);
        $this->assertSame('Tue, 03 Nov 2026 10:00:00 +0000', (string)$first->pubDate);
        $this->assertSame('Der erste Beitrag.', (string)$first->description);
        $this->assertSame(['Releases', 'Blog', 'PHP'], array_map('strval', iterator_to_array($first->category, false)));
        $this->assertSame('Erika', (string)$first->children('http://purl.org/dc/elements/1.1/')->creator);
        $this->assertSame(
            '<p>Inhalt <b>eins</b> &amp; mehr</p>',
            (string)$first->children('http://purl.org/rss/1.0/modules/content/')->encoded,
        );
        $this->assertSame('Ohne Anriss, aber mit Text.', (string)$channel->item[1]->description, 'text when there is no teaser');
    }

    public function testRssTeaserOnlyAndLimit(): void
    {
        Configure::write('Crier.blog.feed', ['limit' => 1, 'fullText' => false]);
        Configure::write('Crier.blog.title', 'Neues & Altes');

        $this->get('/blog/feed');

        $xml = new SimpleXMLElement((string)$this->_response->getBody());
        $this->assertSame('Neues & Altes', (string)$xml->channel->title);
        $this->assertCount(1, $xml->channel->item);
        $this->assertSame('', (string)$xml->channel->item[0]->children('http://purl.org/rss/1.0/modules/content/')->encoded);
    }

    public function testSitemap(): void
    {
        $this->get('/blog/sitemap.xml');

        $this->assertResponseOk();
        $this->assertContentType('application/xml');
        $xml = new SimpleXMLElement((string)$this->_response->getBody());
        $urls = [];
        foreach ($xml->url as $url) {
            $urls[] = (string)$url->loc;
        }
        $this->assertSame([
            'http://localhost/blog',
            'http://localhost/blog/verborgen',
            'http://localhost/blog/zweiter',
            'http://localhost/blog/erster',
            'http://localhost/blog/category/news',
            'http://localhost/blog/category/releases',
            'http://localhost/blog/category/events',
            'http://localhost/blog/tag/php',
            'http://localhost/blog/tag/blog',
            'http://localhost/blog/author/erika',
            'http://localhost/blog/author/max',
        ], $urls);
        $this->assertNotSame('', (string)$xml->url[1]->lastmod);
    }
}
