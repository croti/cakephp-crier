<?php
declare(strict_types=1);

namespace Crier\Model\Entity;

use Cake\ORM\Entity;

/**
 * A tag.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property array<\Crier\Model\Entity\Post> $posts
 */
class Tag extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'name' => true,
        'slug' => true,
    ];
}
