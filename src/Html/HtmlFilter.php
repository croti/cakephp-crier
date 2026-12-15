<?php
declare(strict_types=1);

namespace Crier\Html;

use Cake\Core\Configure;
use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Reduces HTML from the editor to an allow list of tags and attributes.
 *
 * - Allowed tags keep only their allowed attributes.
 * - Unknown tags are unwrapped: the tag goes, its content stays.
 * - Dangerous tags (script, style, iframe, form, ...) go with their content.
 * - Comments and processing instructions go.
 * - Links only keep http(s), mailto and tel addresses or relative paths;
 *   `target="_blank"` gets `rel="noopener noreferrer"`.
 *
 *     $html = HtmlFilter::rich()->filter($input);
 *
 * The presets `rich` (text blocks) and `inline` (captions, quotes) come
 * from `Crier.html`, so an app can allow more or fewer tags.
 *
 * @phpstan-consistent-constructor
 */
class HtmlFilter
{
    /**
     * Removed together with their content.
     *
     * @var array<string>
     */
    public const DROP = [
        'applet', 'audio', 'base', 'button', 'canvas', 'embed', 'form', 'frame', 'frameset', 'head',
        'iframe', 'img', 'input', 'link', 'math', 'meta', 'noembed', 'noframes', 'noscript', 'object',
        'option', 'picture', 'script', 'select', 'source', 'style', 'svg', 'template', 'textarea',
        'title', 'track', 'video', 'xml',
    ];

    /**
     * Attributes holding an address.
     *
     * @var array<string>
     */
    public const URL_ATTRIBUTES = ['href', 'src', 'cite'];

    /**
     * Allowed address schemes when none are configured.
     *
     * @var array<string>
     */
    public const SCHEMES = ['http', 'https', 'mailto', 'tel'];

    /**
     * @var array<string, array<string>>
     */
    protected array $tags = [];

    /**
     * @var array<string>
     */
    protected array $schemes;

    /**
     * @param array<string, mixed> $tags Allowed tags => allowed attributes; a falsy value removes a tag
     * @param array<string>|null $schemes Allowed address schemes, null for the default
     */
    public function __construct(array $tags, ?array $schemes = null)
    {
        foreach ($tags as $tag => $attributes) {
            if ($attributes === false || $attributes === null) {
                continue;
            }
            $this->tags[strtolower((string)$tag)] = array_map(
                'strtolower',
                array_values(array_filter((array)$attributes, 'is_string')),
            );
        }
        $this->schemes = array_map('strtolower', $schemes ?? static::SCHEMES);
    }

    /**
     * Filter for text blocks: paragraphs, lists, links, emphasis.
     *
     * @return static
     */
    public static function rich(): static
    {
        return static::preset('rich');
    }

    /**
     * Filter for short texts inside a block: links and emphasis, no paragraphs.
     *
     * @return static
     */
    public static function inline(): static
    {
        return static::preset('inline');
    }

    /**
     * A preset from `Crier.html.<name>`.
     *
     * @param string $name Preset name
     * @return static
     */
    public static function preset(string $name): static
    {
        $tags = Configure::read('Crier.html.' . $name);
        $schemes = Configure::read('Crier.html.schemes');

        return new static(
            is_array($tags) ? $tags : [],
            is_array($schemes) ? array_values(array_filter($schemes, 'is_string')) : null,
        );
    }

    /**
     * @param string $html Untrusted HTML
     * @return string Filtered HTML
     */
    public function filter(string $html): string
    {
        $html = str_replace("\0", '', $html);
        if (trim($html) === '') {
            return '';
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        // The XML declaration makes libxml read the input as UTF-8.
        $document->loadHTML(
            '<?xml encoding="UTF-8"><html><body><div>' . $html . '</div></body></html>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $document->getElementsByTagName('body')->item(0);
        $root = $body?->firstChild;
        if (!$root instanceof DOMElement) {
            return '';
        }
        $this->clean($root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= (string)$document->saveHTML($child);
        }

        return trim($out);
    }

    /**
     * Whether an address may be used in a link or image.
     *
     * Allowed: relative addresses (`/path`, `#anchor`, `?query`, `page`)
     * and absolute ones with an allowed scheme.
     *
     * @param string $url Address
     * @param array<string>|null $schemes Allowed schemes, null for the default
     * @return bool
     */
    public static function isSafeUrl(string $url, ?array $schemes = null): bool
    {
        // Browsers ignore whitespace and control characters in the scheme
        // ("java\tscript:"), so the check does too.
        $check = (string)preg_replace('/[\x00-\x20\x7F]+/u', '', $url);
        if ($check === '') {
            return false;
        }
        if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $check, $match) !== 1) {
            // Relative, unless a colon comes before the first / ? or #:
            // browsers may still read that as some scheme.
            return !preg_match('/^[^\/?#]*:/', $check);
        }

        return in_array(strtolower($match[1]), array_map('strtolower', $schemes ?? static::SCHEMES), true);
    }

    /**
     * @param \DOMNode $node Node whose children are cleaned
     * @return void
     */
    protected function clean(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->nodeName);
                if (in_array($tag, static::DROP, true)) {
                    $node->removeChild($child);
                    continue;
                }
                $this->clean($child);
                if (!isset($this->tags[$tag])) {
                    $this->unwrap($child);
                    continue;
                }
                $this->attributes($child, $this->tags[$tag]);
                continue;
            }
            if ($child->nodeType !== XML_TEXT_NODE) {
                // Comments, CDATA, processing instructions.
                $node->removeChild($child);
            }
        }
    }

    /**
     * @param \DOMElement $element Element
     * @param array<string> $allowed Allowed attributes
     * @return void
     */
    protected function attributes(DOMElement $element, array $allowed): void
    {
        foreach (iterator_to_array($element->attributes ?? []) as $attribute) {
            $name = strtolower($attribute->nodeName);
            $value = (string)$attribute->nodeValue;
            $keep = in_array($name, $allowed, true);
            if ($keep && in_array($name, static::URL_ATTRIBUTES, true)) {
                $keep = static::isSafeUrl($value, $this->schemes);
            }
            if ($keep && $name === 'target') {
                $keep = $value === '_blank';
            }
            if (!$keep) {
                $element->removeAttribute($attribute->nodeName);
            }
        }

        if ($element->getAttribute('target') === '_blank') {
            $rel = preg_split('/\s+/', strtolower($element->getAttribute('rel')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $rel = array_unique(array_merge($rel, ['noopener', 'noreferrer']));
            $element->setAttribute('rel', implode(' ', $rel));
        }
    }

    /**
     * Replaces an element by its children.
     *
     * @param \DOMElement $element Element
     * @return void
     */
    protected function unwrap(DOMElement $element): void
    {
        $parent = $element->parentNode;
        if ($parent === null) {
            return;
        }
        while ($element->firstChild !== null) {
            $parent->insertBefore($element->firstChild, $element);
        }
        $parent->removeChild($element);
    }
}
