<?php
declare(strict_types=1);

namespace Crier\Test\Fixture;

use Crier\Model\Table\RevisionsTable;

/**
 * Revisions; the tests create their own records.
 */
class RevisionsFixture extends CrierFixture
{
    public string $table = 'crier_revisions';

    protected string $tableClass = RevisionsTable::class;

    /**
     * @var array<array<string, mixed>>
     */
    public array $records = [];
}
