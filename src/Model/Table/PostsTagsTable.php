<?php
declare(strict_types=1);

namespace Crier\Model\Table;

use Cake\ORM\Table;

/**
 * Join table of posts and tags.
 */
class PostsTagsTable extends Table
{
    /**
     * @param array<string, mixed> $config Config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('crier_posts_tags');
        $this->setPrimaryKey(['post_id', 'tag_id']);
        $this->belongsTo('Posts', ['className' => 'Crier.Posts', 'foreignKey' => 'post_id']);
        $this->belongsTo('Tags', ['className' => 'Crier.Tags', 'foreignKey' => 'tag_id']);
    }
}
