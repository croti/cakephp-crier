<?php
declare(strict_types=1);

namespace Crier\Model\Entity;

use Cake\ORM\Entity;

/**
 * An author. Authors are kept apart from user accounts, so the blog works
 * without a user plugin; `user_id` links one to an account when there is
 * one.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $bio
 * @property string|null $avatar
 * @property int|null $user_id
 * @property bool $active
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property array<\Crier\Model\Entity\Post> $posts
 */
class Author extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'name' => true,
        'slug' => true,
        'bio' => true,
        'avatar' => true,
        'active' => true,
    ];
}
