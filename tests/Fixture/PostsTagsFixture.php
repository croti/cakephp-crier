<?php
declare(strict_types=1);

namespace Crier\Test\Fixture;

use Crier\Model\Table\PostsTagsTable;

class PostsTagsFixture extends CrierFixture
{
    public string $table = 'crier_posts_tags';

    protected string $tableClass = PostsTagsTable::class;

    /**
     * @var array<array<string, mixed>>
     */
    public array $records = [];
}
