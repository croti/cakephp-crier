<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Saved versions of posts.
 */
class CreateCrierRevisions extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('crier_revisions')
            ->addColumn('post_id', 'integer', ['null' => false])
            // Who saved it: the account and its name at the time (kept when
            // the account is gone).
            ->addColumn('user_id', 'integer', ['null' => true, 'default' => null])
            ->addColumn('user_name', 'string', ['limit' => 100, 'null' => true, 'default' => null])
            // The post as saved: title, blocks, tags, …
            ->addColumn('data', 'json', ['null' => false])
            // What changed against the version before (field names, block counts).
            ->addColumn('changes', 'json', ['null' => true, 'default' => null])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('modified', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['post_id', 'id'])
            ->create();
    }
}
