<?php
declare(strict_types=1);

namespace Crier\Block;

use function Cake\Core\h;
use function Cake\I18n\__d;

/**
 * Image with alternative text, caption and width.
 */
class ImageBlock extends AbstractBlock
{
    /**
     * @inheritDoc
     */
    public function label(): string
    {
        return __d('crier', 'Image');
    }

    /**
     * @inheritDoc
     */
    public function icon(): string
    {
        return 'image';
    }

    /**
     * @inheritDoc
     */
    public function fields(): array
    {
        return [
            'url' => [
                'type' => 'url',
                'label' => __d('crier', 'Image address'),
                'required' => true,
                'maxLength' => 2000,
            ],
            'alt' => ['type' => 'text', 'label' => __d('crier', 'Alternative text'), 'maxLength' => 250],
            'caption' => ['type' => 'inline', 'label' => __d('crier', 'Caption'), 'maxLength' => 1000],
            'size' => [
                'type' => 'select',
                'label' => __d('crier', 'Width'),
                'options' => [
                    'normal' => __d('crier', 'Text width'),
                    'wide' => __d('crier', 'Wide'),
                    'full' => __d('crier', 'Full width'),
                ],
                'default' => 'normal',
                'required' => true,
            ],
        ];
    }

    /**
     * @inheritDoc
     */
    public function html(array $data): string
    {
        $size = $this->string($data, 'size');
        $size = in_array($size, ['wide', 'full'], true) ? $size : 'normal';
        $caption = $this->string($data, 'caption');

        return sprintf(
            '<figure class="crier-image crier-image-%s"><img src="%s" alt="%s" loading="lazy">%s</figure>',
            $size,
            h($this->string($data, 'url')),
            h($this->string($data, 'alt')),
            $caption !== '' ? '<figcaption>' . $caption . '</figcaption>' : '',
        );
    }

    /**
     * @inheritDoc
     */
    public function text(array $data): string
    {
        return trim($this->string($data, 'alt') . "\n" . parent::text($data));
    }
}
