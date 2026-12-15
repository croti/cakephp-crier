<?php
declare(strict_types=1);

namespace Crier\Block;

use Cake\Utility\Text;
use function Cake\Core\h;
use function Cake\I18n\__d;

/**
 * Section heading (h2 to h4) with an anchor for links to it.
 */
class HeadingBlock extends AbstractBlock
{
    /**
     * @inheritDoc
     */
    public function label(): string
    {
        return __d('crier', 'Heading');
    }

    /**
     * @inheritDoc
     */
    public function icon(): string
    {
        return 'type-h2';
    }

    /**
     * @inheritDoc
     */
    public function fields(): array
    {
        return [
            'text' => ['type' => 'text', 'label' => __d('crier', 'Heading'), 'required' => true, 'maxLength' => 200],
            'level' => [
                'type' => 'select',
                'label' => __d('crier', 'Level'),
                'options' => ['2' => 'H2', '3' => 'H3', '4' => 'H4'],
                'default' => '2',
                'required' => true,
            ],
            'anchor' => ['type' => 'text', 'label' => __d('crier', 'Anchor'), 'maxLength' => 100],
        ];
    }

    /**
     * @inheritDoc
     */
    public function normalize(array $data): array
    {
        $data = parent::normalize($data);
        $anchor = $data['anchor'] !== '' ? $data['anchor'] : $data['text'];
        $data['anchor'] = strtolower(Text::slug($anchor));

        return $data;
    }

    /**
     * @inheritDoc
     */
    public function html(array $data): string
    {
        $level = $this->string($data, 'level');
        $level = in_array($level, ['2', '3', '4'], true) ? $level : '2';
        $anchor = $this->string($data, 'anchor');
        $id = $anchor !== '' ? ' id="' . h($anchor) . '"' : '';

        return sprintf('<h%s%s>%s</h%1$s>', $level, $id, h($this->string($data, 'text')));
    }
}
