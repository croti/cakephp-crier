<?php
declare(strict_types=1);

namespace Crier\Media;

/**
 * Runs file and image functions whose warnings are expected (a broken
 * upload, a missing folder) and answered by their return value.
 */
trait QuietTrait
{
    /**
     * @template T
     * @param callable(): T $call Call
     * @return T
     */
    protected static function quietly(callable $call): mixed
    {
        set_error_handler(fn(): bool => true);
        try {
            return $call();
        } finally {
            restore_error_handler();
        }
    }
}
