<?php
declare(strict_types=1);

namespace Crier\Model\Entity;

use Cake\ORM\Entity;
use Cake\Routing\Router;
use Crier\Media\MediaStorage;

/**
 * An image of the media library.
 *
 * @property int $id
 * @property string $name
 * @property string $path
 * @property string $mime
 * @property int $filesize
 * @property int|null $width
 * @property int|null $height
 * @property string|null $alt
 * @property array<string, mixed>|null $variants Copies: name => {path, width, height}
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 */
class Medium extends Entity
{
    /**
     * File, type and size come from the upload, never from a form.
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'name' => true,
        'alt' => true,
    ];

    /**
     * Address of the original or of a smaller copy, with the app's base
     * path. A copy that does not exist gives the original.
     *
     * @param string|null $size Name of a copy (`small`, `medium`, …)
     * @param bool $full With scheme and host
     * @return string
     */
    public function url(?string $size = null, bool $full = false): string
    {
        $path = $size !== null ? ($this->copies()[$size]['path'] ?? $this->path) : $this->path;

        return Router::url(MediaStorage::fromConfig()->url($path), $full);
    }

    /**
     * Address for showing the image in a page: the widest copy, or the
     * original if there are no copies.
     *
     * @return string
     */
    public function displayUrl(): string
    {
        $copies = $this->copies();

        return $copies === [] ? $this->url() : $this->url((string)array_key_last($copies));
    }

    /**
     * Address of the smallest copy, for lists.
     *
     * @return string
     */
    public function thumbUrl(): string
    {
        $copies = $this->copies();

        return $copies === [] ? $this->url() : $this->url((string)array_key_first($copies));
    }

    /**
     * The copies and the original for `srcset`: `url 480w, url 1024w, …`.
     * Empty if the width is unknown or there are no copies.
     *
     * @return string
     */
    public function srcset(): string
    {
        $copies = $this->copies();
        if ($copies === [] || !$this->width) {
            return '';
        }
        $set = [];
        foreach (array_keys($copies) as $name) {
            $set[] = $this->url($name) . ' ' . $copies[$name]['width'] . 'w';
        }
        $set[] = $this->url() . ' ' . $this->width . 'w';

        return implode(', ', $set);
    }

    /**
     * Stored paths of the original and the copies.
     *
     * @return array<string>
     */
    public function paths(): array
    {
        return array_merge([$this->path], array_column($this->copies(), 'path'));
    }

    /**
     * Valid copies, narrowest first.
     *
     * @return array<string, array{path: string, width: int, height: int}>
     */
    public function copies(): array
    {
        $copies = [];
        foreach ((array)$this->variants as $name => $copy) {
            if (
                is_array($copy)
                && is_string($copy['path'] ?? null)
                && is_int($copy['width'] ?? null)
                && is_int($copy['height'] ?? null)
            ) {
                $copies[$name] = ['path' => $copy['path'], 'width' => $copy['width'], 'height' => $copy['height']];
            }
        }
        uasort($copies, fn(array $a, array $b): int => $a['width'] <=> $b['width']);

        return $copies;
    }
}
