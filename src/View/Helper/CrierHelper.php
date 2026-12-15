<?php
declare(strict_types=1);

namespace Crier\View\Helper;

use Cake\View\Helper;
use Crier\Block\BlockList;
use Crier\Block\BlockRegistry;

/**
 * Blog output; for now: renders stored blocks.
 *
 *     echo $this->Crier->blocks($post->blocks);
 *
 * (Not called `Blocks`: a view's `$this->Blocks` holds its view blocks.)
 *
 * A block uses the element `crier/blocks/<type>` when one exists, so an
 * app or theme can shape each type (`templates/plugin/Crier/element/crier/blocks/image.php`
 * in the app). The element gets `$block` (the block type), `$data`, `$id`
 * and `$type`. Without an element the block's own HTML is used.
 *
 * Blocks are rendered as stored: they were cleaned when saved.
 *
 * @extends \Cake\View\Helper<\Cake\View\View>
 */
class CrierHelper extends Helper
{
    /**
     * @var array<string, mixed>
     */
    protected array $_defaultConfig = [
        // Block types: null for `Crier.blocks`, else name => class.
        'blocks' => null,
        // Element path prefix.
        'element' => 'Crier.crier/blocks/',
    ];

    protected ?BlockRegistry $registry = null;

    /**
     * @param mixed $blocks Stored blocks (list or JSON)
     * @return string
     */
    public function blocks(mixed $blocks): string
    {
        if (is_string($blocks)) {
            $blocks = json_decode($blocks, true);
        }
        if (!is_array($blocks)) {
            return '';
        }

        $registry = $this->registry();
        $view = $this->getView();
        $prefix = (string)$this->getConfig('element');
        $out = [];
        foreach ($blocks as $block) {
            if (!is_array($block) || !is_string($block['type'] ?? null) || !$registry->has($block['type'])) {
                continue;
            }
            $type = $block['type'];
            $data = is_array($block['data'] ?? null) ? $block['data'] : [];
            $blockType = $registry->get($type);
            if ($view->elementExists($prefix . $type)) {
                $out[] = $view->element($prefix . $type, [
                    'block' => $blockType,
                    'data' => $data,
                    'id' => is_string($block['id'] ?? null) ? $block['id'] : '',
                    'type' => $type,
                ]);
            } else {
                $out[] = $blockType->html($data);
            }
        }

        return implode("\n", array_filter($out, fn(string $html): bool => trim($html) !== ''));
    }

    /**
     * Plain text of stored blocks, e.g. for a meta description.
     *
     * @param mixed $blocks Stored blocks (list or JSON)
     * @return string
     */
    public function blocksText(mixed $blocks): string
    {
        $list = new BlockList($this->registry());

        return $list->text($list->normalize($blocks));
    }

    /**
     * @return \Crier\Block\BlockRegistry
     */
    protected function registry(): BlockRegistry
    {
        if ($this->registry === null) {
            $blocks = $this->getConfig('blocks');
            $this->registry = new BlockRegistry(is_array($blocks) ? $blocks : null);
        }

        return $this->registry;
    }
}
