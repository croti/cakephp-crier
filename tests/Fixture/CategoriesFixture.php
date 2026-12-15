<?php
declare(strict_types=1);

namespace Crier\Test\Fixture;

use Crier\Model\Table\CategoriesTable;

class CategoriesFixture extends CrierFixture
{
    public string $table = 'crier_categories';

    protected string $tableClass = CategoriesTable::class;

    /**
     * @var array<array<string, mixed>>
     */
    public array $records = [];
}
