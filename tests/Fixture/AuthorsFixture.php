<?php
declare(strict_types=1);

namespace Crier\Test\Fixture;

use Crier\Model\Table\AuthorsTable;

class AuthorsFixture extends CrierFixture
{
    public string $table = 'crier_authors';

    protected string $tableClass = AuthorsTable::class;

    /**
     * @var array<array<string, mixed>>
     */
    public array $records = [];
}
