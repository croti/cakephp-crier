<?php
declare(strict_types=1);

namespace Crier\Feed;

use DateTimeInterface;
use DOMDocument;

/**
 * An XML sitemap (sitemaps.org).
 */
class Sitemap
{
    protected const NS = 'http://www.sitemaps.org/schemas/sitemap/0.9';

    /**
     * @var list<array{0: string, 1: \DateTimeInterface|null}>
     */
    protected array $urls = [];

    /**
     * Add a page.
     *
     * @param string $url Full address
     * @param \DateTimeInterface|null $modified Last change
     * @return $this
     */
    public function add(string $url, ?DateTimeInterface $modified = null)
    {
        $this->urls[] = [$url, $modified];

        return $this;
    }

    /**
     * @return string
     */
    public function toXml(): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;
        $set = $doc->createElementNS(self::NS, 'urlset');
        $doc->appendChild($set);
        foreach ($this->urls as [$url, $modified]) {
            $node = $doc->createElementNS(self::NS, 'url');
            $node->appendChild($doc->createElementNS(self::NS, 'loc'))->appendChild($doc->createTextNode($url));
            if ($modified !== null) {
                $node->appendChild($doc->createElementNS(self::NS, 'lastmod'))
                    ->appendChild($doc->createTextNode($modified->format(DateTimeInterface::ATOM)));
            }
            $set->appendChild($node);
        }

        return (string)$doc->saveXML();
    }
}
