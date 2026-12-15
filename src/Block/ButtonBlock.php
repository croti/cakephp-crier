<?php
declare(strict_types=1);

namespace Crier\Block;

use Crier\Routing\AppPath;
use function Cake\Core\h;
use function Cake\I18n\__d;

/**
 * Link styled as a button.
 */
class ButtonBlock extends AbstractBlock
{
    /**
     * @inheritDoc
     */
    public function label(): string
    {
        return __d('crier', 'Button');
    }

    /**
     * @inheritDoc
     */
    public function icon(): string
    {
        return 'link-45deg';
    }

    /**
     * @inheritDoc
     */
    public function fields(): array
    {
        return [
            'label' => ['type' => 'text', 'label' => __d('crier', 'Label'), 'required' => true, 'maxLength' => 100],
            'url' => ['type' => 'url', 'label' => __d('crier', 'Address'), 'required' => true, 'maxLength' => 2000],
            'style' => [
                'type' => 'select',
                'label' => __d('crier', 'Style'),
                'options' => [
                    'primary' => __d('crier', 'Primary'),
                    'secondary' => __d('crier', 'Secondary'),
                ],
                'default' => 'primary',
                'required' => true,
            ],
            'newTab' => ['type' => 'checkbox', 'label' => __d('crier', 'Open in a new tab'), 'default' => false],
        ];
    }

    /**
     * @inheritDoc
     */
    public function normalize(array $data): array
    {
        $clean = parent::normalize($data);
        $clean['url'] = AppPath::strip($this->string($clean, 'url'));

        return $clean;
    }

    /**
     * @inheritDoc
     */
    public function html(array $data): string
    {
        $style = $this->string($data, 'style') === 'secondary' ? 'secondary' : 'primary';
        $target = !empty($data['newTab']) ? ' target="_blank" rel="noopener noreferrer"' : '';

        return sprintf(
            '<p class="crier-button"><a class="crier-button-%s" href="%s"%s>%s</a></p>',
            $style,
            h(AppPath::url($this->string($data, 'url'))),
            $target,
            h($this->string($data, 'label')),
        );
    }
}
