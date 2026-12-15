<?php
declare(strict_types=1);

namespace Crier\Feed;

use DateTimeInterface;
use DOMDocument;
use DOMElement;

/**
 * An RSS 2.0 feed. Text goes through DOM, so it is always escaped; the
 * whole post (HTML) is carried in `content:encoded` (DOM splits a "]]>"
 * inside it).
 */
class RssFeed
{
    protected const CONTENT = 'http://purl.org/rss/1.0/modules/content/';
    protected const DC = 'http://purl.org/dc/elements/1.1/';
    protected const ATOM = 'http://www.w3.org/2005/Atom';

    /**
     * @var list<array<string, mixed>>
     */
    protected array $items = [];

    /**
     * @param string $title Name of the feed
     * @param string $link Address of the blog
     * @param string $self Address of the feed itself
     * @param string $description What the blog is about
     * @param string|null $language e.g. de-DE
     */
    public function __construct(
        protected string $title,
        protected string $link,
        protected string $self,
        protected string $description = '',
        protected ?string $language = null,
    ) {
    }

    /**
     * Add an item.
     *
     * @param array{title: string, link: string, published: \DateTimeInterface, description?: string, content?: string|null, author?: string|null, categories?: list<string>} $item Item
     * @return $this
     */
    public function add(array $item)
    {
        $this->items[] = $item;

        return $this;
    }

    /**
     * @return string
     */
    public function toXml(): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;
        $rss = $doc->createElement('rss');
        $rss->setAttribute('version', '2.0');
        $rss->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:content', self::CONTENT);
        $rss->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:dc', self::DC);
        $rss->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:atom', self::ATOM);
        $doc->appendChild($rss);

        $channel = $doc->createElement('channel');
        $rss->appendChild($channel);
        $this->text($channel, 'title', $this->title);
        $this->text($channel, 'link', $this->link);
        $this->text($channel, 'description', $this->description !== '' ? $this->description : $this->title);
        if ($this->language !== null && $this->language !== '') {
            $this->text($channel, 'language', $this->language);
        }
        $self = $doc->createElementNS(self::ATOM, 'atom:link');
        $self->setAttribute('href', $this->self);
        $self->setAttribute('rel', 'self');
        $self->setAttribute('type', 'application/rss+xml');
        $channel->appendChild($self);
        $latest = null;
        foreach ($this->items as $item) {
            if ($latest === null || $item['published'] > $latest) {
                $latest = $item['published'];
            }
        }
        if ($latest !== null) {
            $this->text($channel, 'lastBuildDate', $latest->format(DateTimeInterface::RSS));
        }

        foreach ($this->items as $item) {
            $node = $doc->createElement('item');
            $channel->appendChild($node);
            $this->text($node, 'title', $item['title']);
            $this->text($node, 'link', $item['link']);
            $guid = $this->text($node, 'guid', $item['link']);
            $guid->setAttribute('isPermaLink', 'true');
            $this->text($node, 'pubDate', $item['published']->format(DateTimeInterface::RSS));
            if (!empty($item['author'])) {
                $node->appendChild($doc->createElementNS(self::DC, 'dc:creator'))
                    ->appendChild($doc->createTextNode($item['author']));
            }
            foreach ($item['categories'] ?? [] as $category) {
                $this->text($node, 'category', $category);
            }
            if (($item['description'] ?? '') !== '') {
                $this->text($node, 'description', (string)$item['description']);
            }
            if (($item['content'] ?? '') !== '') {
                $node->appendChild($doc->createElementNS(self::CONTENT, 'content:encoded'))
                    ->appendChild($doc->createCDATASection((string)$item['content']));
            }
        }

        return (string)$doc->saveXML();
    }

    /**
     * @param \DOMElement $parent Parent
     * @param string $name Element
     * @param string $text Text
     * @return \DOMElement
     */
    protected function text(DOMElement $parent, string $name, string $text): DOMElement
    {
        $doc = $parent->ownerDocument;
        assert($doc instanceof DOMDocument);
        $element = $doc->createElement($name);
        $element->appendChild($doc->createTextNode($this->clean($text)));
        $parent->appendChild($element);

        return $element;
    }

    /**
     * Without characters XML does not allow.
     *
     * @param string $text Text
     * @return string
     */
    protected function clean(string $text): string
    {
        $notInXml = '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u';

        return (string)preg_replace($notInXml, '', $text);
    }
}
