<?php
declare(strict_types=1);

namespace Crier\Block;

/**
 * A block type: its editor fields, how its data is cleaned and checked,
 * and its HTML.
 *
 * A block in a post is stored as `['id' => ..., 'type' => ..., 'data' => [...]]`;
 * the methods here work on `data`. Register types in `Crier.blocks`.
 */
interface BlockInterface
{
    /**
     * Name in the editor, translated.
     *
     * @return string
     */
    public function label(): string;

    /**
     * Bootstrap Icons name for the editor, without the `bi-` prefix.
     *
     * @return string
     */
    public function icon(): string;

    /**
     * Editor fields by name. Each field has a `type` (text, textarea,
     * richtext, inline, url, select, checkbox) and optionally `label`,
     * `required`, `default`, `maxLength` and `options` (select); for the
     * editor `help`, `placeholder` and `rows`.
     *
     * @return array<string, array<string, mixed>>
     */
    public function fields(): array;

    /**
     * Cleans untrusted data: known fields only, defaults filled in,
     * strings trimmed, HTML filtered.
     *
     * @param array<string, mixed> $data Untrusted data
     * @return array<string, mixed>
     */
    public function normalize(array $data): array;

    /**
     * Errors of cleaned data: field => [rule => message]. Empty when valid.
     * Containers add the errors of their blocks under the slot's path.
     *
     * @param array<string, mixed> $data Cleaned data
     * @return array<string, array<array-key, mixed>>
     */
    public function validate(array $data): array;

    /**
     * Theme-neutral HTML of cleaned data, for feeds, search and as the
     * fallback when no template renders the block.
     *
     * @param array<string, mixed> $data Cleaned data
     * @return string
     */
    public function html(array $data): string;

    /**
     * Plain text of cleaned data, for search and teasers.
     *
     * @param array<string, mixed> $data Cleaned data
     * @return string
     */
    public function text(array $data): string;
}
