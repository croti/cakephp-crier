<?php
declare(strict_types=1);

namespace Crier\Model\Entity;

use Cake\ORM\Entity;

/**
 * A category; categories form a tree.
 *
 * @property int $id
 * @property int|null $parent_id
 * @property int|null $lft
 * @property int|null $rght
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property bool $active
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property \Crier\Model\Entity\Category|null $parent_category
 * @property array<\Crier\Model\Entity\Category> $child_categories
 * @property array<\Crier\Model\Entity\Post> $posts
 */
class Category extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'parent_id' => true,
        'name' => true,
        'slug' => true,
        'description' => true,
        'active' => true,
    ];
}
