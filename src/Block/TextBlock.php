<?php
declare(strict_types=1);

namespace Crier\Block;

use function Cake\I18n\__d;

/**
 * Formatted text: paragraphs, lists, links, emphasis.
 */
class TextBlock extends AbstractBlock
{
    /**
     * @inheritDoc
     */
    public function label(): string
    {
        return __d('crier', 'Text');
    }

    /**
     * @inheritDoc
     */
    public function icon(): string
    {
        return 'text-paragraph';
    }

    /**
     * @inheritDoc
     */
    public function fields(): array
    {
        return [
            'html' => ['type' => 'richtext', 'label' => __d('crier', 'Text'), 'required' => true],
        ];
    }

    /**
     * @inheritDoc
     */
    public function normalize(array $data): array
    {
        $data = parent::normalize($data);
        // Text without any paragraph or list becomes one paragraph.
        if ($data['html'] !== '' && !preg_match('/<(p|ul|ol)\b/i', $data['html'])) {
            $data['html'] = '<p>' . $data['html'] . '</p>';
        }

        return $data;
    }

    /**
     * @inheritDoc
     */
    public function html(array $data): string
    {
        return $this->string($data, 'html');
    }
}
