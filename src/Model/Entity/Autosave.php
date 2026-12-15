<?php
declare(strict_types=1);

namespace Crier\Model\Entity;

use Cake\ORM\Entity;

/**
 * An automatic save of the post form.
 *
 * @property int $id
 * @property int|null $post_id Null for a post that was never saved
 * @property int|null $user_id
 * @property array<string, mixed> $data The form as typed, see `Crier\Revision\Snapshot`
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified Time of the last automatic save
 */
class Autosave extends Entity
{
    /**
     * Written by the application only.
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [];
}
