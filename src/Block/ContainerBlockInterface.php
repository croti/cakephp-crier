<?php
declare(strict_types=1);

namespace Crier\Block;

/**
 * A block type that holds other blocks in slots, such as the columns of
 * `ColumnsBlock`. Containers do not go into containers: their slots take
 * the other block types only.
 *
 * The registry hands each container itself (`setRegistry()`), so the
 * blocks inside are cleaned and rendered with the same block types.
 */
interface ContainerBlockInterface extends BlockInterface
{
    /**
     * @param \Crier\Block\BlockRegistry $registry Block types around this one
     * @return void
     */
    public function setRegistry(BlockRegistry $registry): void;

    /**
     * Most slots the block can have, for the editor.
     *
     * @return int
     */
    public function maxSlots(): int;

    /**
     * The blocks of each slot of cleaned data.
     *
     * @param array<string, mixed> $data Cleaned data
     * @return list<list<array{id: string, type: string, data: array<string, mixed>}>>
     */
    public function slots(array $data): array;

    /**
     * Cleaned data with other blocks in its slots (as many as it has).
     *
     * @param array<string, mixed> $data Cleaned data
     * @param list<list<array{id: string, type: string, data: array<string, mixed>}>> $slots Blocks per slot
     * @return array<string, mixed>
     */
    public function withSlots(array $data, array $slots): array;

    /**
     * Path of a slot's blocks in the data, dot separated (`columns.0`).
     *
     * @param int $slot Slot
     * @return string
     */
    public function slotPath(int $slot): string;

    /**
     * HTML around the rendered slots.
     *
     * @param array<string, mixed> $data Cleaned data
     * @param list<string> $slots HTML of each slot
     * @return string
     */
    public function wrap(array $data, array $slots): string;
}
