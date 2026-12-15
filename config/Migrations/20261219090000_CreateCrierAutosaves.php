<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Automatic saves of the post form: what someone typed and has not saved
 * yet, one per post and person (new posts: no post yet).
 */
class CreateCrierAutosaves extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('crier_autosaves')
            // Null for a post that was never saved.
            ->addColumn('post_id', 'integer', ['null' => true, 'default' => null])
            // The account; null without user accounts.
            ->addColumn('user_id', 'integer', ['null' => true, 'default' => null])
            // The form as typed, in the format of the versions.
            ->addColumn('data', 'json', ['null' => false])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('modified', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['post_id', 'user_id'])
            ->addIndex(['modified'])
            ->create();
    }
}
