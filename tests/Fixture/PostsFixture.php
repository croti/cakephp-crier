<?php
declare(strict_types=1);

namespace Crier\Test\Fixture;

use Crier\Model\Table\PostsTable;

class PostsFixture extends CrierFixture
{
    public string $table = 'crier_posts';

    protected string $tableClass = PostsTable::class;

    /**
     * @var array<array<string, mixed>>
     */
    public array $records = [];
}
