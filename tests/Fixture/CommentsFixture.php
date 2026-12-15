<?php
declare(strict_types=1);

namespace Crier\Test\Fixture;

use Crier\Model\Table\CommentsTable;

/**
 * Comments; the tests create their own records.
 */
class CommentsFixture extends CrierFixture
{
    public string $table = 'crier_comments';

    protected string $tableClass = CommentsTable::class;

    /**
     * @var array<array<string, mixed>>
     */
    public array $records = [];
}
