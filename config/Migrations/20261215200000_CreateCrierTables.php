<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Crier tables: authors, categories (a tree), tags, posts and the tags of
 * the posts.
 */
class CreateCrierTables extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('crier_authors')
            ->addColumn('name', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('slug', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('bio', 'text', ['null' => true, 'default' => null])
            ->addColumn('avatar', 'string', ['limit' => 2048, 'null' => true, 'default' => null])
            // A user of the app (or of a user plugin) who writes as this author.
            ->addColumn('user_id', 'integer', ['null' => true, 'default' => null])
            ->addColumn('active', 'boolean', ['null' => false, 'default' => true])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('modified', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['slug'], ['unique' => true])
            ->addIndex(['user_id'])
            ->create();

        $this->table('crier_categories')
            ->addColumn('parent_id', 'integer', ['null' => true, 'default' => null])
            ->addColumn('lft', 'integer', ['null' => true, 'default' => null])
            ->addColumn('rght', 'integer', ['null' => true, 'default' => null])
            ->addColumn('name', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('slug', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('description', 'text', ['null' => true, 'default' => null])
            ->addColumn('active', 'boolean', ['null' => false, 'default' => true])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('modified', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['slug'], ['unique' => true])
            ->addIndex(['lft'])
            ->addIndex(['parent_id'])
            ->create();

        $this->table('crier_tags')
            ->addColumn('name', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('slug', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('modified', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['slug'], ['unique' => true])
            ->create();

        $this->table('crier_posts')
            ->addColumn('title', 'string', ['limit' => 200, 'null' => false])
            ->addColumn('slug', 'string', ['limit' => 200, 'null' => false])
            ->addColumn('teaser', 'text', ['null' => true, 'default' => null])
            ->addColumn('blocks', 'json', ['null' => true, 'default' => null])
            // Rendered from the blocks when saved: for feeds, search, teasers.
            ->addColumn('body_html', 'text', ['null' => true, 'default' => null])
            ->addColumn('body_text', 'text', ['null' => true, 'default' => null])
            // draft or published; a published post with a date in the future
            // is scheduled and appears by itself when the date is reached.
            ->addColumn('status', 'string', ['limit' => 20, 'null' => false, 'default' => 'draft'])
            ->addColumn('published', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('category_id', 'integer', ['null' => true, 'default' => null])
            ->addColumn('author_id', 'integer', ['null' => true, 'default' => null])
            ->addColumn('cover_image', 'string', ['limit' => 2048, 'null' => true, 'default' => null])
            ->addColumn('meta_description', 'string', ['limit' => 300, 'null' => true, 'default' => null])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('modified', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['slug'], ['unique' => true])
            ->addIndex(['status', 'published'])
            ->addIndex(['category_id'])
            ->addIndex(['author_id'])
            ->addForeignKey('category_id', 'crier_categories', 'id', ['delete' => 'SET_NULL', 'update' => 'NO_ACTION'])
            ->addForeignKey('author_id', 'crier_authors', 'id', ['delete' => 'SET_NULL', 'update' => 'NO_ACTION'])
            ->create();

        $this->table('crier_posts_tags', ['id' => false, 'primary_key' => ['post_id', 'tag_id']])
            ->addColumn('post_id', 'integer', ['null' => false])
            ->addColumn('tag_id', 'integer', ['null' => false])
            ->addIndex(['tag_id'])
            ->addForeignKey('post_id', 'crier_posts', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
            ->addForeignKey('tag_id', 'crier_tags', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
            ->create();
    }
}
