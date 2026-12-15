<?php
declare(strict_types=1);

namespace Crier\Block;

use function Cake\I18n\__d;

/**
 * Works on a list of blocks as stored: `[['id' => 'b1a2b3c4', 'type' => 'text', 'data' => [...]], ...]`.
 */
class BlockList
{
    protected BlockRegistry $registry;

    /**
     * @param \Crier\Block\BlockRegistry|null $registry Block types, null for `Crier.blocks`
     */
    public function __construct(?BlockRegistry $registry = null)
    {
        $this->registry = $registry ?? new BlockRegistry();
    }

    /**
     * @return \Crier\Block\BlockRegistry
     */
    public function registry(): BlockRegistry
    {
        return $this->registry;
    }

    /**
     * Cleans untrusted blocks, e.g. from a form or an import.
     *
     * - Accepts a list or a JSON string; anything else gives an empty list.
     * - Drops entries without a type; keeps the order, not the keys.
     * - Keeps valid ids and gives new blocks one.
     * - Cleans the data of known types; unknown types keep theirs, so
     *   `validate()` can report them.
     *
     * @param mixed $blocks Untrusted blocks
     * @return list<array{id: string, type: string, data: array<string, mixed>}>
     */
    public function normalize(mixed $blocks): array
    {
        if (is_string($blocks)) {
            $blocks = json_decode($blocks, true);
        }
        if (!is_array($blocks)) {
            return [];
        }

        $clean = [];
        $ids = [];
        foreach ($blocks as $block) {
            if (!is_array($block) || !isset($block['type']) || !is_string($block['type']) || $block['type'] === '') {
                continue;
            }
            $type = $block['type'];
            $data = isset($block['data']) && is_array($block['data']) ? $block['data'] : [];
            if ($this->registry->has($type)) {
                $data = $this->registry->get($type)->normalize($data);
            }
            $id = isset($block['id']) && is_string($block['id']) && preg_match('/^[a-z0-9_-]{1,40}$/i', $block['id'])
                ? $block['id']
                : null;
            if ($id === null || isset($ids[$id])) {
                $id = $this->newId($ids);
            }
            $ids[$id] = true;
            if ($this->registry->has($type)) {
                $blockType = $this->registry->get($type);
                if ($blockType instanceof ContainerBlockInterface) {
                    // Ids are unique in the whole list, blocks inside included.
                    $slots = [];
                    foreach ($blockType->slots($data) as $blocks) {
                        $slot = [];
                        foreach ($blocks as $inner) {
                            if (isset($ids[$inner['id']]) || $inner['id'] === '') {
                                $inner['id'] = $this->newId($ids);
                            }
                            $ids[$inner['id']] = true;
                            $slot[] = $inner;
                        }
                        $slots[] = $slot;
                    }
                    $data = $blockType->withSlots($data, $slots);
                }
            }
            $clean[] = ['id' => $id, 'type' => $type, 'data' => $data];
        }

        return $clean;
    }

    /**
     * Errors by block position, shaped like the form fields
     * (`blocks.0.data.text`): `[0 => ['data' => ['text' => ['required' => '...']]]]`.
     * An unknown type gives `[0 => ['type' => ['known' => '...']]]`.
     *
     * @param list<array{id: string, type: string, data: array<string, mixed>}> $blocks Cleaned blocks
     * @return array<int, array<string, array<string, mixed>>>
     */
    public function validate(array $blocks): array
    {
        $errors = [];
        foreach ($blocks as $index => $block) {
            if (!$this->registry->has($block['type'])) {
                $errors[$index]['type']['known'] = __d('crier', 'Unknown block type "{0}".', $block['type']);
                continue;
            }
            $blockErrors = $this->registry->get($block['type'])->validate($block['data']);
            if ($blockErrors !== []) {
                $errors[$index]['data'] = $blockErrors;
            }
        }

        return $errors;
    }

    /**
     * Theme-neutral HTML of all known blocks.
     *
     * @param list<array{id: string, type: string, data: array<string, mixed>}> $blocks Cleaned blocks
     * @return string
     */
    public function html(array $blocks): string
    {
        $html = [];
        foreach ($blocks as $block) {
            if ($this->registry->has($block['type'])) {
                $html[] = $this->registry->get($block['type'])->html($block['data']);
            }
        }

        return implode("\n", array_filter($html, fn(string $part): bool => $part !== ''));
    }

    /**
     * Plain text of all known blocks, separated by blank lines.
     *
     * @param list<array{id: string, type: string, data: array<string, mixed>}> $blocks Cleaned blocks
     * @return string
     */
    public function text(array $blocks): string
    {
        $text = [];
        foreach ($blocks as $block) {
            if ($this->registry->has($block['type'])) {
                $text[] = trim($this->registry->get($block['type'])->text($block['data']));
            }
        }

        return implode("\n\n", array_filter($text, fn(string $part): bool => $part !== ''));
    }

    /**
     * @param array<string, bool> $taken Ids in use
     * @return string
     */
    protected function newId(array $taken): string
    {
        do {
            $id = 'b' . bin2hex(random_bytes(4));
        } while (isset($taken[$id]));

        return $id;
    }
}
