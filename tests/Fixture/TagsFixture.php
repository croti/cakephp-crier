<?php
declare(strict_types=1);

namespace Crier\Test\Fixture;

use Crier\Model\Table\TagsTable;

class TagsFixture extends CrierFixture
{
    public string $table = 'crier_tags';

    protected string $tableClass = TagsTable::class;

    /**
     * @var array<array<string, mixed>>
     */
    public array $records = [];
}
