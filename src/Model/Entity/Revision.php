<?php
declare(strict_types=1);

namespace Crier\Model\Entity;

use Cake\ORM\Entity;

/**
 * A saved version of a post.
 *
 * @property int $id
 * @property int $post_id
 * @property int|null $user_id
 * @property string|null $user_name
 * @property array<string, mixed> $data The post as saved, see `Crier\Revision\Snapshot`
 * @property array{created?: bool, fields?: list<string>, blocks?: array{added: int, removed: int, changed: int, moved: int}, restored?: int}|null $changes
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified Later when saves were merged into it
 * @property \Crier\Model\Entity\Post|null $post
 */
class Revision extends Entity
{
    /**
     * Versions are written by the application only.
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [];
}
