<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * One author per user account, also when two requests create it at once.
 */
class UniqueCrierAuthorsUser extends BaseMigration
{
    /**
     * @return void
     */
    public function up(): void
    {
        $this->table('crier_authors')
            ->removeIndex(['user_id'])
            ->addIndex(['user_id'], ['unique' => true])
            ->update();
    }

    /**
     * @return void
     */
    public function down(): void
    {
        $this->table('crier_authors')
            ->removeIndex(['user_id'])
            ->addIndex(['user_id'])
            ->update();
    }
}
