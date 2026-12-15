<?php
declare(strict_types=1);

namespace Crier\Block;

use Cake\ORM\Locator\LocatorAwareTrait;
use Crier\Model\Entity\Medium;
use Crier\Routing\AppPath;
use Throwable;
use function Cake\Core\h;
use function Cake\I18n\__d;

/**
 * Image with alternative text, caption and width: from the media library
 * (with its smaller copies for the browser to choose from) or from any
 * address.
 */
class ImageBlock extends AbstractBlock
{
    use LocatorAwareTrait;

    /**
     * `sizes` of the image by width option: how wide it is shown, so the
     * browser can pick a copy. Matches Crier's stylesheet.
     *
     * @var array<string, string>
     */
    public const SIZES = [
        'normal' => '(min-width: 48rem) 44rem, 100vw',
        'wide' => '(min-width: 62rem) 52rem, 100vw',
        'full' => '(min-width: 74rem) 72rem, 100vw',
    ];

    /**
     * Images already looked up, by id.
     *
     * @var array<int, \Crier\Model\Entity\Medium|null>
     */
    protected array $media = [];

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
            'media' => ['type' => 'media', 'label' => __d('crier', 'Image from the media library')],
            'url' => [
                'type' => 'url',
                'label' => __d('crier', 'Image address'),
                'help' => __d('crier', 'Filled in when you choose an image; or the address of an image elsewhere.'),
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
            // Taken from the library image when saving.
            'width' => ['type' => 'hidden', 'label' => __d('crier', 'Width in pixels')],
            'height' => ['type' => 'hidden', 'label' => __d('crier', 'Height in pixels')],
            'srcset' => ['type' => 'hidden', 'label' => __d('crier', 'Smaller copies')],
        ];
    }

    /**
     * An image of the library gives the address, the size and the copies;
     * its alternative text fills an empty one. An image that is gone is
     * dropped and the address stays.
     *
     * @inheritDoc
     */
    public function normalize(array $data): array
    {
        $clean = parent::normalize($data);
        $clean['width'] = $clean['height'] = $clean['srcset'] = '';

        $medium = is_int($clean['media']) ? $this->medium($clean['media']) : null;
        if ($medium === null) {
            $clean['media'] = null;
            $clean['url'] = AppPath::strip($this->string($clean, 'url'));

            return $clean;
        }
        $clean['url'] = AppPath::strip($medium->displayUrl());
        if ($medium->width && $medium->height) {
            $clean['width'] = (string)$medium->width;
            $clean['height'] = (string)$medium->height;
        }
        $clean['srcset'] = AppPath::stripSrcset($medium->srcset());
        if ($clean['alt'] === '' && $medium->alt) {
            $clean['alt'] = mb_substr($medium->alt, 0, 250);
        }

        return $clean;
    }

    /**
     * An image of the library needs no address of its own.
     *
     * @inheritDoc
     */
    public function validate(array $data): array
    {
        $errors = parent::validate($data);
        if (!empty($data['media'])) {
            unset($errors['url']);
        } elseif (isset($errors['url']['required'])) {
            $errors['url']['required'] = __d('crier', 'Choose an image or enter its address.');
        }

        return $errors;
    }

    /**
     * @inheritDoc
     */
    public function html(array $data): string
    {
        $size = $this->string($data, 'size');
        $size = isset(static::SIZES[$size]) ? $size : 'normal';
        $caption = $this->string($data, 'caption');

        $attributes = sprintf(
            ' src="%s" alt="%s"',
            h(AppPath::url($this->string($data, 'url'))),
            h($this->string($data, 'alt')),
        );
        $srcset = AppPath::srcset($this->string($data, 'srcset'));
        if ($srcset !== '') {
            $attributes .= sprintf(' srcset="%s" sizes="%s"', h($srcset), h(static::SIZES[$size]));
        }
        $width = (int)$this->string($data, 'width');
        $height = (int)$this->string($data, 'height');
        if ($width > 0 && $height > 0) {
            $attributes .= sprintf(' width="%d" height="%d"', $width, $height);
        }

        return sprintf(
            '<figure class="crier-image crier-image-%s"><img%s loading="lazy">%s</figure>',
            $size,
            $attributes,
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

    /**
     * An image of the library, or null if it is gone (or the library's
     * table does not exist).
     *
     * @param int $id Image id
     * @return \Crier\Model\Entity\Medium|null
     */
    protected function medium(int $id): ?Medium
    {
        if (!array_key_exists($id, $this->media)) {
            try {
                $medium = $this->fetchTable('Crier.Media')->find()->where(['id' => $id])->first();
            } catch (Throwable) {
                $medium = null;
            }
            $this->media[$id] = $medium instanceof Medium ? $medium : null;
        }

        return $this->media[$id];
    }
}
