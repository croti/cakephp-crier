<?php
declare(strict_types=1);

namespace Crier\Block;

use Cake\Core\Configure;
use Crier\Html\HtmlFilter;
use function Cake\I18n\__d;

/**
 * Base of the block types: cleans and checks data from the field list.
 *
 * Field types:
 *
 * - `text`: one line of plain text
 * - `textarea`: plain text with line breaks (e.g. code)
 * - `richtext`: HTML through `HtmlFilter::rich()`
 * - `inline`: HTML through `HtmlFilter::inline()`
 * - `url`: an address (relative or with an allowed scheme)
 * - `select`: one of `options` (value => label)
 * - `checkbox`: true or false
 * - `media`: id of an image in the media library, or null
 * - `hidden`: plain text the block sets itself in `normalize()`; not
 *   shown in the editor
 *
 * Field options: `label`, `required`, `default`, `maxLength`, `options`;
 * for the editor also `help`, `placeholder` and `rows` (textarea, richtext).
 */
abstract class AbstractBlock implements BlockInterface
{
    /**
     * @var array<string, \Crier\Html\HtmlFilter>
     */
    protected array $filters = [];

    /**
     * @inheritDoc
     */
    public function normalize(array $data): array
    {
        $clean = [];
        foreach ($this->fields() as $name => $field) {
            $type = (string)($field['type'] ?? 'text');
            $value = array_key_exists($name, $data) ? $data[$name] : ($field['default'] ?? null);
            $clean[$name] = $this->normalizeValue($type, $value, $field);
        }

        return $clean;
    }

    /**
     * @inheritDoc
     */
    public function validate(array $data): array
    {
        $errors = [];
        foreach ($this->fields() as $name => $field) {
            $type = (string)($field['type'] ?? 'text');
            $value = $data[$name] ?? null;
            if (in_array($type, ['checkbox', 'media', 'hidden'], true)) {
                continue;
            }
            $value = is_scalar($value) ? (string)$value : '';
            if ($this->isBlank($type, $value)) {
                if (!empty($field['required'])) {
                    $errors[$name]['required'] = __d('crier', 'This field is required.');
                }
                continue;
            }
            $max = $field['maxLength'] ?? null;
            if (is_int($max) && mb_strlen($value) > $max) {
                $errors[$name]['maxLength'] = __d('crier', 'At most {0} characters.', $max);
            }
            if ($type === 'select' && !array_key_exists($value, (array)($field['options'] ?? []))) {
                $errors[$name]['inList'] = __d('crier', 'Choose one of the options.');
            }
            if ($type === 'url' && !HtmlFilter::isSafeUrl($value, $this->schemes())) {
                $errors[$name]['url'] = __d('crier', 'Enter a web address (https://…) or a path (/…).');
            }
        }

        return $errors;
    }

    /**
     * @inheritDoc
     */
    public function text(array $data): string
    {
        // A line break after each line or paragraph end, so words stay apart.
        $breaks = '/<(br|\/p|\/li|\/h[1-6]|\/blockquote|\/figcaption)\b[^>]*>/i';
        $html = (string)preg_replace($breaks, "$0\n", $this->html($data));
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string)preg_replace('/[ \t]+/u', ' ', $text);
        $text = (string)preg_replace('/ *\n\s*/u', "\n", $text);

        return trim($text);
    }

    /**
     * @param string $type Field type
     * @param mixed $value Untrusted value
     * @param array<string, mixed> $field Field definition
     * @return mixed
     */
    protected function normalizeValue(string $type, mixed $value, array $field): mixed
    {
        if ($type === 'checkbox') {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }
        if ($type === 'media') {
            $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            return is_int($id) ? $id : null;
        }
        $value = is_scalar($value) ? (string)$value : '';

        return match ($type) {
            'textarea' => trim(str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], $value), "\n"),
            'richtext' => $this->filter('rich')->filter($value),
            // Paragraphs become line breaks: editors write paragraphs even
            // into one-line fields.
            'inline' => (string)preg_replace(
                '/^(<br>)+|(<br>)+$/',
                '',
                $this->filter('inline')->filter((string)preg_replace('/<\/p>\s*<p(\s[^>]*)?>/i', '<br>', $value)),
            ),
            default => trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value)),
        };
    }

    /**
     * Whether a cleaned value counts as empty.
     *
     * @param string $type Field type
     * @param string $value Value
     * @return bool
     */
    protected function isBlank(string $type, string $value): bool
    {
        if ($type === 'richtext' || $type === 'inline') {
            $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');

            return preg_replace('/[\s\x{A0}]+/u', '', $value) === '';
        }

        return trim($value) === '';
    }

    /**
     * @param string $preset Filter preset
     * @return \Crier\Html\HtmlFilter
     */
    protected function filter(string $preset): HtmlFilter
    {
        return $this->filters[$preset] ??= HtmlFilter::preset($preset);
    }

    /**
     * Allowed address schemes.
     *
     * @return array<string>|null
     */
    protected function schemes(): ?array
    {
        $schemes = Configure::read('Crier.html.schemes');

        return is_array($schemes) ? array_values(array_filter($schemes, 'is_string')) : null;
    }

    /**
     * A string value of cleaned data.
     *
     * @param array<string, mixed> $data Data
     * @param string $name Field
     * @return string
     */
    protected function string(array $data, string $name): string
    {
        $value = $data[$name] ?? '';

        return is_scalar($value) ? (string)$value : '';
    }
}
