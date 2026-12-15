<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * The user account a post belongs to (with Crowd: whose own post it is).
 */
class AddCrierPostsUser extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('crier_posts')
            // Set when a signed-in user writes the post; not editable.
            ->addColumn('user_id', 'integer', ['null' => true, 'default' => null, 'after' => 'author_id'])
            ->addIndex(['user_id'])
            ->update();
    }
}
