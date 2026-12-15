<?php
declare(strict_types=1);

namespace Crier\Revision;

use Crier\Block\BlockRegistry;
use Throwable;

/**
 * Compares two versions of a post: which fields changed, what happened to
 * each block, and line by line what changed in a text.
 */
final class Differ
{
    protected BlockRegistry $registry;

    /**
     * @param \Crier\Block\BlockRegistry|null $registry Block types; `Crier.blocks` by default
     */
    public function __construct(?BlockRegistry $registry = null)
    {
        $this->registry = $registry ?? new BlockRegistry();
    }

    /**
     * Short record of what changed, stored with a version.
     *
     * @param array<string, mixed>|null $before Earlier snapshot; null for the first version
     * @param array<string, mixed> $after Later snapshot
     * @return array{created?: bool, fields?: list<string>, blocks?: array{added: int, removed: int, changed: int, moved: int}}
     */
    public function changes(?array $before, array $after): array
    {
        if ($before === null) {
            return ['created' => true];
        }
        $fields = $this->changedFields($before, $after);
        $result = ['fields' => $fields];
        if (in_array('blocks', $fields, true)) {
            $counts = ['added' => 0, 'removed' => 0, 'changed' => 0, 'moved' => 0];
            foreach ($this->blocks((array)($before['blocks'] ?? []), (array)($after['blocks'] ?? [])) as $block) {
                if (isset($counts[$block['status']])) {
                    $counts[$block['status']]++;
                }
            }
            $result['blocks'] = $counts;
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $before Earlier snapshot
     * @param array<string, mixed> $after Later snapshot
     * @return list<string> Names of the fields that differ, in `Snapshot::FIELDS` order
     */
    public function changedFields(array $before, array $after): array
    {
        $changed = [];
        foreach (Snapshot::FIELDS as $field) {
            if (($before[$field] ?? null) != ($after[$field] ?? null)) {
                $changed[] = $field;
            }
        }

        return $changed;
    }

    /**
     * The blocks of both versions side by side. Blocks are matched by their
     * id (by position when they have none).
     *
     * @param array<mixed> $before Blocks before
     * @param array<mixed> $after Blocks after
     * @return list<array{status: string, type: string, label: string, before: string, after: string, lines: list<array{op: string, text: string}>, settings: bool}>
     *   status: same, changed, moved, added or removed; `settings`: data changed but not the text
     */
    public function blocks(array $before, array $after): array
    {
        $before = $this->keyed($before);
        $after = $this->keyed($after);
        $beforeOrder = array_keys($before);
        $commonBefore = array_values(array_filter($beforeOrder, fn($key): bool => isset($after[$key])));
        $commonAfter = array_values(array_filter(array_keys($after), fn($key): bool => isset($before[$key])));
        // Blocks that keep their place relative to the others count as not moved.
        $kept = array_flip($this->commonSequence($commonBefore, $commonAfter));

        $result = [];
        // Removed blocks are shown where they were: before the next kept one.
        $removed = [];
        foreach ($beforeOrder as $key) {
            if (!isset($after[$key])) {
                $removed[] = $key;
            }
        }
        $emitRemoved = function (?string $until) use (&$removed, $beforeOrder, $before, &$result): void {
            $limit = $until === null ? PHP_INT_MAX : (int)array_search($until, $beforeOrder, true);
            while ($removed !== [] && array_search($removed[0], $beforeOrder, true) < $limit) {
                $key = array_shift($removed);
                $result[] = $this->entry('removed', $before[$key], null);
            }
        };
        foreach ($after as $key => $block) {
            if (!isset($before[$key])) {
                $result[] = $this->entry('added', null, $block);
                continue;
            }
            if (isset($kept[$key])) {
                $emitRemoved($key);
            }
            $old = $before[$key];
            $status = $old == $block ? 'same' : 'changed';
            if (!isset($kept[$key])) {
                $status = 'moved';
            }
            $result[] = $this->entry($status, $old, $block);
        }
        $emitRemoved(null);

        return $result;
    }

    /**
     * Line by line difference of two texts (longest common subsequence).
     *
     * @param string $before Text before
     * @param string $after Text after
     * @return list<array{op: string, text: string}> op: `=` same, `-` removed, `+` added
     */
    public function lines(string $before, string $after): array
    {
        $a = $before === '' ? [] : (preg_split('/\R/u', $before) ?: []);
        $b = $after === '' ? [] : (preg_split('/\R/u', $after) ?: []);
        $common = $this->commonSequence($a, $b);

        $result = [];
        $i = 0;
        $j = 0;
        $n = count($a);
        $m = count($b);
        foreach ($common as $line) {
            while ($i < $n && $a[$i] !== $line) {
                $result[] = ['op' => '-', 'text' => $a[$i++]];
            }
            while ($j < $m && $b[$j] !== $line) {
                $result[] = ['op' => '+', 'text' => $b[$j++]];
            }
            $result[] = ['op' => '=', 'text' => $line];
            $i++;
            $j++;
        }
        while ($i < $n) {
            $result[] = ['op' => '-', 'text' => $a[$i++]];
        }
        while ($j < $m) {
            $result[] = ['op' => '+', 'text' => $b[$j++]];
        }

        return $result;
    }

    /**
     * Plain text of a block, for comparing.
     *
     * @param array<string, mixed> $block Block (`type`, `data`)
     * @return string
     */
    public function text(array $block): string
    {
        $type = is_string($block['type'] ?? null) ? $block['type'] : '';
        $data = is_array($block['data'] ?? null) ? $block['data'] : [];
        if (!$this->registry->has($type)) {
            return '';
        }
        try {
            return $this->registry->get($type)->text($data);
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * @param string $status Status
     * @param array<string, mixed>|null $before Block before
     * @param array<string, mixed>|null $after Block after
     * @return array{status: string, type: string, label: string, before: string, after: string, lines: list<array{op: string, text: string}>, settings: bool}
     */
    protected function entry(string $status, ?array $before, ?array $after): array
    {
        $block = $after ?? $before ?? [];
        $type = is_string($block['type'] ?? null) ? $block['type'] : '';
        $old = $before !== null ? $this->text($before) : '';
        $new = $after !== null ? $this->text($after) : '';

        return [
            'status' => $status,
            'type' => $type,
            'label' => $this->registry->has($type) ? $this->registry->get($type)->label() : $type,
            'before' => $old,
            'after' => $new,
            'lines' => $this->lines($old, $new),
            'settings' => $before !== null && $after !== null && $old === $new
                && ($before['data'] ?? null) != ($after['data'] ?? null),
        ];
    }

    /**
     * Blocks by id; blocks without one get their position.
     *
     * @param array<mixed> $blocks Blocks
     * @return array<string, array<string, mixed>>
     */
    protected function keyed(array $blocks): array
    {
        $keyed = [];
        foreach (array_values($blocks) as $index => $block) {
            if (!is_array($block)) {
                continue;
            }
            $id = is_string($block['id'] ?? null) && $block['id'] !== '' ? 'id:' . $block['id'] : 'at:' . $index;
            $keyed[$id] = $block;
        }

        return $keyed;
    }

    /**
     * Longest common subsequence of two lists of strings.
     *
     * @param list<string> $a First list
     * @param list<string> $b Second list
     * @return list<string>
     */
    protected function commonSequence(array $a, array $b): array
    {
        $n = count($a);
        $m = count($b);
        $length = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $length[$i][$j] = $a[$i] === $b[$j]
                    ? $length[$i + 1][$j + 1] + 1
                    : max($length[$i + 1][$j], $length[$i][$j + 1]);
            }
        }
        $result = [];
        $i = 0;
        $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $result[] = $a[$i];
                $i++;
                $j++;
            } elseif ($length[$i + 1][$j] >= $length[$i][$j + 1]) {
                $i++;
            } else {
                $j++;
            }
        }

        return $result;
    }
}
