<?php
declare(strict_types=1);

namespace Crier\View\Helper;

use Cake\Core\Configure;
use Cake\Routing\Exception\MissingRouteException;
use Cake\View\Helper;
use Crier\Block\BlockInterface;
use Crier\Block\BlockRegistry;
use Crier\Block\ContainerBlockInterface;
use function Cake\Core\h;
use function Cake\I18n\__d;

/**
 * Block editor for a form field.
 *
 *     echo $this->Form->create($post);
 *     echo $this->BlockEditor->control('blocks');
 *
 * Each block is a card with its fields, rendered by the server as normal
 * form controls (`blocks[0][data][html]`), so validation errors show at the
 * block. The script adds, sorts, duplicates and removes cards; text fields
 * get the Quill editor. Without script the existing blocks stay editable.
 *
 * Elements under `crier/editor/` shape the editor and can be overridden
 * like any plugin element.
 *
 * @property \Cake\View\Helper\FormHelper $Form
 * @property \Cake\View\Helper\HtmlHelper $Html
 * @property \Cake\View\Helper\UrlHelper $Url
 * @extends \Cake\View\Helper<\Cake\View\View>
 */
class BlockEditorHelper extends Helper
{
    /**
     * Stands for the block index in the card templates; the script puts in
     * a free number. Letters only, so it survives in names and DOM ids.
     *
     * @var string
     */
    public const PLACEHOLDER = 'crierindex';

    /**
     * @var array<string>
     */
    protected array $helpers = ['Form', 'Html', 'Url'];

    /**
     * @var array<string, mixed>
     */
    protected array $_defaultConfig = [
        'element' => 'Crier.crier/editor/',
    ];

    /**
     * Whether the assets were added.
     */
    protected bool $assetsAdded = false;

    /**
     * Block types of the editor being rendered, for the blocks inside
     * containers.
     */
    protected ?BlockRegistry $registry = null;

    /**
     * Whether the media dialog was rendered.
     */
    protected bool $dialogAdded = false;

    /**
     * The editor for a field holding blocks.
     *
     * Options:
     *
     * - `label`: heading above the editor, false for none
     * - `blocks`: block types offered: null for `Crier.blocks`, a list of
     *   names, or name => class
     * - `preview`: URL of the preview (POST); null for Crier's route,
     *   false for no preview button
     *
     * @param string $field Field name
     * @param array<string, mixed> $options Options
     * @return string
     */
    public function control(string $field = 'blocks', array $options = []): string
    {
        $options += ['label' => __d('crier', 'Content'), 'blocks' => null, 'preview' => null];
        $registry = new BlockRegistry($this->types($options['blocks']));
        $this->registry = $registry;

        // Before any of its controls: cards come and go in the browser.
        $this->Form->unlockField($field);
        $this->assets();

        return $this->getView()->element($this->getConfig('element') . 'editor', [
            'field' => $field,
            'blocks' => $this->stored($this->Form->context()->val($field)),
            'registry' => $registry,
            'label' => $options['label'],
            'previewUrl' => $this->previewUrl($options['preview']),
            'placeholder' => static::PLACEHOLDER,
        ]);
    }

    /**
     * One block card.
     *
     * @param string $field Field name
     * @param string|int $index Position, or the placeholder for templates
     * @param string $type Block type
     * @param \Crier\Block\BlockInterface $block Block type object
     * @param array<string, mixed> $data Block data
     * @param string $id Block id; empty for new blocks
     * @return string
     */
    public function card(
        string $field,
        string|int $index,
        string $type,
        BlockInterface $block,
        array $data = [],
        string $id = '',
    ): string {
        return $this->getView()->element($this->getConfig('element') . 'card', [
            'field' => $field,
            'index' => (string)$index,
            'type' => $type,
            'block' => $block,
            'data' => $data,
            'id' => $id,
        ]);
    }

    /**
     * The slots of a container block (the columns), with their cards.
     *
     * @param string $field Field name
     * @param string $index Position of the container (or the placeholder)
     * @param \Crier\Block\ContainerBlockInterface $block Container type
     * @param array<string, mixed> $data Its data
     * @return string
     */
    public function slots(string $field, string $index, ContainerBlockInterface $block, array $data): string
    {
        $registry = ($this->registry ?? new BlockRegistry())->withoutContainers();
        $slots = $block->slots($data);
        $max = $block->maxSlots();
        $paths = [];
        foreach (range(0, $max - 1) as $slot) {
            $paths[$slot] = $field . '.' . $index . '.data.' . $block->slotPath($slot);
        }

        return $this->getView()->element($this->getConfig('element') . 'slots', [
            'block' => $block,
            'data' => $data,
            'slots' => $slots,
            'paths' => $paths,
            'registry' => $registry,
        ]);
    }

    /**
     * The form control of one block field.
     *
     * @param string $field Field name
     * @param string $index Position
     * @param string $name Block field name
     * @param array<string, mixed> $definition Field definition
     * @param mixed $value Current value
     * @return string
     */
    public function fieldControl(string $field, string $index, string $name, array $definition, mixed $value): string
    {
        $type = (string)($definition['type'] ?? 'text');
        $value ??= $definition['default'] ?? null;
        $path = $field . '.' . $index . '.data.' . $name;
        if ($type === 'hidden') {
            return '';
        }
        if ($type === 'media') {
            return $this->mediaPicker([
                'label' => (string)($definition['label'] ?? ''),
                'input' => $this->Form->hidden($path, [
                    'value' => is_scalar($value) ? (string)$value : '',
                    'id' => false,
                    'data-crier-media-id' => true,
                ]),
            ]);
        }
        $options = [
            'label' => (string)($definition['label'] ?? $name),
            'required' => false,
        ];
        if (isset($definition['placeholder'])) {
            $options['placeholder'] = (string)$definition['placeholder'];
        }
        if (isset($definition['maxLength']) && in_array($type, ['text', 'url', 'textarea'], true)) {
            $options['maxlength'] = (int)$definition['maxLength'];
        }

        $options += match ($type) {
            'checkbox' => ['type' => 'checkbox', 'checked' => (bool)$value],
            'select' => [
                'type' => 'select',
                'options' => (array)($definition['options'] ?? []),
                'value' => is_scalar($value) ? (string)$value : '',
            ],
            'textarea' => [
                'type' => 'textarea',
                'rows' => (int)($definition['rows'] ?? 6),
                'value' => is_scalar($value) ? (string)$value : '',
                'spellcheck' => 'false',
                'class' => 'crier-code-input',
            ],
            'richtext', 'inline' => [
                'type' => 'textarea',
                'rows' => (int)($definition['rows'] ?? ($type === 'inline' ? 2 : 6)),
                'value' => is_scalar($value) ? (string)$value : '',
                'class' => 'crier-richtext-source',
                'data-crier-richtext' => $type === 'richtext' ? 'rich' : 'inline',
            ],
            default => [
                'type' => 'text',
                'value' => is_scalar($value) ? (string)$value : '',
            ],
        };
        if ($type === 'url') {
            $options['inputmode'] = 'url';
            $options['placeholder'] ??= __d('crier', 'https://… or /…');
        }

        $control = $this->Form->control($path, $options);
        if (isset($definition['help'])) {
            // Rendered here: plain FormHelper has no `help` option.
            $control .= '<div class="crier-help form-text">' . h((string)$definition['help']) . '</div>';
        }

        return $control;
    }

    /**
     * Buttons to upload an image or choose one from the media library.
     *
     * In a block card the choice fills the card's `url` and an empty `alt`
     * field; elsewhere it fills the text field whose id is `target`:
     *
     *     echo $this->Form->control('cover_image', ['id' => 'cover-image']);
     *     echo $this->BlockEditor->mediaPicker(['target' => 'cover-image']);
     *
     * Options: `target` (id of a text field for the address), `label`,
     * `input` (HTML of a hidden field for the image id). Empty when the
     * media routes are off.
     *
     * @param array<string, mixed> $options Options
     * @return string
     */
    public function mediaPicker(array $options = []): string
    {
        $urls = $this->mediaUrls();
        $options += ['target' => null, 'label' => '', 'input' => ''];
        if ($urls === null) {
            return (string)$options['input'];
        }
        $this->assets();

        return $this->getView()->element($this->getConfig('element') . 'media', [
            'target' => is_string($options['target']) ? $options['target'] : null,
            'label' => (string)$options['label'],
            'input' => (string)$options['input'],
        ]) . $this->mediaDialog();
    }

    /**
     * The dialog of the media library, once per page (`mediaPicker()` and
     * the editor add it). Empty when the media routes are off.
     *
     * @return string
     */
    public function mediaDialog(): string
    {
        $urls = $this->mediaUrls();
        if ($this->dialogAdded || $urls === null) {
            return '';
        }
        $this->dialogAdded = true;
        $types = (array)Configure::read('Crier.media.types', []);

        return $this->getView()->element($this->getConfig('element') . 'media-dialog', [
            'urls' => $urls,
            'accept' => implode(',', array_filter(array_keys($types), 'is_string')),
            'csrfToken' => $this->getView()->getRequest()->getAttribute('csrfToken'),
        ]);
    }

    /**
     * Adds the editor's CSS and JS to the `css` and `script` view blocks,
     * once per page.
     *
     * @return void
     */
    public function assets(): void
    {
        if ($this->assetsAdded || !Configure::read('Crier.editor.assets')) {
            return;
        }
        $this->assetsAdded = true;

        $css = ['Crier.crier-editor'];
        $scripts = [];
        if (Configure::read('Crier.editor.quill')) {
            array_unshift($css, 'Crier./vendor/quill/quill.snow.css');
            $scripts[] = 'Crier./vendor/quill/quill.js';
        }
        if (Configure::read('Crier.editor.sortable')) {
            $scripts[] = 'Crier./vendor/sortable/sortable.min.js';
        }
        $scripts[] = 'Crier.crier-editor';

        $this->Html->css($css, ['block' => true]);
        $this->Html->script($scripts, ['block' => true, 'defer' => true]);
    }

    /**
     * Stored blocks as a list of `type`, `id`, `data`, without cleaning:
     * they come from the entity, after validation if there was a post.
     *
     * @param mixed $value Field value
     * @return list<array{id: string, type: string, data: array<string, mixed>}>
     */
    protected function stored(mixed $value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }
        if (!is_iterable($value)) {
            return [];
        }
        $blocks = [];
        foreach ($value as $block) {
            if (!is_array($block) || !is_string($block['type'] ?? null)) {
                continue;
            }
            $blocks[] = [
                'id' => is_string($block['id'] ?? null) ? $block['id'] : '',
                'type' => $block['type'],
                'data' => is_array($block['data'] ?? null) ? $block['data'] : [],
            ];
        }

        return $blocks;
    }

    /**
     * @param mixed $types Option `blocks`
     * @return array<string, mixed>|null
     */
    protected function types(mixed $types): ?array
    {
        if (!is_array($types)) {
            return null;
        }
        if (array_is_list($types)) {
            $all = (array)Configure::read('Crier.blocks', []);

            return array_intersect_key($all, array_flip(array_filter($types, 'is_string')));
        }

        return $types;
    }

    /**
     * Addresses of the library's list and upload, or null without routes.
     *
     * @return array{browse: string, upload: string, library: string}|null
     */
    protected function mediaUrls(): ?array
    {
        $route = ['plugin' => 'Crier', 'prefix' => 'Manage', 'controller' => 'Media'];
        try {
            return [
                'browse' => $this->Url->build($route + ['action' => 'browse']),
                'upload' => $this->Url->build($route + ['action' => 'upload']),
                'library' => $this->Url->build($route + ['action' => 'index']),
            ];
        } catch (MissingRouteException) {
            return null;
        }
    }

    /**
     * @param mixed $preview Option `preview`
     * @return string|null
     */
    protected function previewUrl(mixed $preview): ?string
    {
        if ($preview === false) {
            return null;
        }
        if (is_string($preview) || is_array($preview)) {
            return $this->Url->build($preview);
        }
        try {
            return $this->Url->build([
                'plugin' => 'Crier',
                'prefix' => 'Manage',
                'controller' => 'Preview',
                'action' => 'blocks',
            ]);
        } catch (MissingRouteException) {
            return null;
        }
    }
}
