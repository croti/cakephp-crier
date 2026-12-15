<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * The media library: uploaded images and their smaller copies.
 */
class CreateCrierMedia extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('crier_media')
            // Name of the uploaded file, for the library.
            ->addColumn('name', 'string', ['limit' => 255, 'null' => false])
            // Below the media folder (Crier.media.path), e.g. 2026/12/3f9a….jpg.
            ->addColumn('path', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('mime', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('filesize', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('width', 'integer', ['null' => true, 'default' => null])
            ->addColumn('height', 'integer', ['null' => true, 'default' => null])
            // Default alternative text where the image is used.
            ->addColumn('alt', 'string', ['limit' => 250, 'null' => true, 'default' => null])
            // Smaller copies: name => {path, width, height}.
            ->addColumn('variants', 'json', ['null' => true, 'default' => null])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('modified', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['path'], ['unique' => true])
            ->addIndex(['created'])
            ->create();
    }
}
