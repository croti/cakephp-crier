<?php
declare(strict_types=1);

namespace Crier\Block;

use function Cake\Core\h;
use function Cake\I18n\__d;

/**
 * Quotation with an optional source.
 */
class QuoteBlock extends AbstractBlock
{
    /**
     * @inheritDoc
     */
    public function label(): string
    {
        return __d('crier', 'Quote');
    }

    /**
     * @inheritDoc
     */
    public function icon(): string
    {
        return 'quote';
    }

    /**
     * @inheritDoc
     */
    public function fields(): array
    {
        return [
            'text' => ['type' => 'inline', 'label' => __d('crier', 'Quote'), 'required' => true, 'maxLength' => 5000],
            'source' => ['type' => 'text', 'label' => __d('crier', 'Source'), 'maxLength' => 200],
        ];
    }

    /**
     * @inheritDoc
     */
    public function html(array $data): string
    {
        $source = $this->string($data, 'source');

        return sprintf(
            '<figure class="crier-quote"><blockquote><p>%s</p></blockquote>%s</figure>',
            $this->string($data, 'text'),
            $source !== '' ? '<figcaption><cite>' . h($source) . '</cite></figcaption>' : '',
        );
    }
}
