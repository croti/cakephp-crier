<?php
declare(strict_types=1);

namespace Crier\Block;

use function Cake\Core\h;
use function Cake\I18n\__d;

/**
 * Highlighted box: info, tip or warning.
 */
class NoticeBlock extends AbstractBlock
{
    /**
     * @inheritDoc
     */
    public function label(): string
    {
        return __d('crier', 'Notice');
    }

    /**
     * @inheritDoc
     */
    public function icon(): string
    {
        return 'info-circle';
    }

    /**
     * @inheritDoc
     */
    public function fields(): array
    {
        return [
            'tone' => [
                'type' => 'select',
                'label' => __d('crier', 'Kind'),
                'options' => [
                    'info' => __d('crier', 'Info'),
                    'tip' => __d('crier', 'Tip'),
                    'warning' => __d('crier', 'Warning'),
                ],
                'default' => 'info',
                'required' => true,
            ],
            'title' => ['type' => 'text', 'label' => __d('crier', 'Title'), 'maxLength' => 150],
            'html' => ['type' => 'richtext', 'label' => __d('crier', 'Text'), 'required' => true],
        ];
    }

    /**
     * @inheritDoc
     */
    public function html(array $data): string
    {
        $tone = $this->string($data, 'tone');
        $tone = in_array($tone, ['tip', 'warning'], true) ? $tone : 'info';
        $title = $this->string($data, 'title');

        return sprintf(
            '<aside class="crier-notice crier-notice-%s" role="note">%s%s</aside>',
            $tone,
            $title !== '' ? '<p class="crier-notice-title"><strong>' . h($title) . '</strong></p>' : '',
            $this->string($data, 'html'),
        );
    }
}
