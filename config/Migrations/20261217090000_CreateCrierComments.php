<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Comments on posts (with one level of replies), and a switch per post.
 */
class CreateCrierComments extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('crier_comments')
            ->addColumn('post_id', 'integer', ['null' => false])
            // A reply names the comment it answers; replies get no replies.
            ->addColumn('parent_id', 'integer', ['null' => true, 'default' => null])
            // Signed-in writer's account; null for guests.
            ->addColumn('user_id', 'integer', ['null' => true, 'default' => null])
            ->addColumn('name', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('email', 'string', ['limit' => 254, 'null' => true, 'default' => null])
            ->addColumn('body', 'text', ['null' => false])
            // pending, approved or spam.
            ->addColumn('status', 'string', ['limit' => 20, 'null' => false, 'default' => 'pending'])
            // Keyed hash of the writer's IP address, only to limit how often
            // one may write; the address itself is not stored.
            ->addColumn('ip_hash', 'string', ['limit' => 64, 'null' => true, 'default' => null])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('modified', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['post_id', 'status'])
            ->addIndex(['parent_id'])
            ->addIndex(['status', 'created'])
            ->addIndex(['email'])
            ->addIndex(['user_id'])
            ->addIndex(['ip_hash', 'created'])
            ->create();

        $this->table('crier_posts')
            // Comments allowed on this post (when they are on at all).
            ->addColumn('comments_open', 'boolean', ['null' => false, 'default' => true, 'after' => 'meta_description'])
            ->update();
    }
}
