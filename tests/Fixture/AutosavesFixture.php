<?php
declare(strict_types=1);

namespace Crier\Test\Fixture;

use Crier\Model\Table\AutosavesTable;

/**
 * Automatic saves; the tests create their own records.
 */
class AutosavesFixture extends CrierFixture
{
    public string $table = 'crier_autosaves';

    protected string $tableClass = AutosavesTable::class;

    /**
     * @var array<array<string, mixed>>
     */
    public array $records = [];
}
