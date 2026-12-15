<?php
declare(strict_types=1);

namespace Crier\Test\Fixture;

use Crier\Model\Table\MediaTable;

class MediaFixture extends CrierFixture
{
    public string $table = 'crier_media';

    protected string $tableClass = MediaTable::class;

    /**
     * @var array<array<string, mixed>>
     */
    public array $records = [];
}
