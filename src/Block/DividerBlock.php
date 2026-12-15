<?php
declare(strict_types=1);

namespace Crier\Block;

use function Cake\I18n\__d;

/**
 * Horizontal line between sections.
 */
class DividerBlock extends AbstractBlock
{
    /**
     * @inheritDoc
     */
    public function label(): string
    {
        return __d('crier', 'Divider');
    }

    /**
     * @inheritDoc
     */
    public function icon(): string
    {
        return 'hr';
    }

    /**
     * @inheritDoc
     */
    public function fields(): array
    {
        return [];
    }

    /**
     * @inheritDoc
     */
    public function html(array $data): string
    {
        return '<hr class="crier-divider">';
    }

    /**
     * @inheritDoc
     */
    public function text(array $data): string
    {
        return '';
    }
}
