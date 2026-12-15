<?php
declare(strict_types=1);

namespace Crier\Model\Entity;

use Cake\ORM\Entity;
use Crier\Model\Enum\CommentStatus;

/**
 * A comment on a post, or a reply to one.
 *
 * @property int $id
 * @property int $post_id
 * @property int|null $parent_id Comment this one answers
 * @property int|null $user_id Account of a signed-in writer
 * @property string $name
 * @property string|null $email
 * @property string $body Plain text
 * @property \Crier\Model\Enum\CommentStatus $status
 * @property string|null $ip_hash
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property \Crier\Model\Entity\Post|null $post
 * @property \Crier\Model\Entity\Comment|null $parent_comment
 * @property array<\Crier\Model\Entity\Comment> $replies Approved replies, when loaded
 */
class Comment extends Entity
{
    /**
     * What visitors may enter. Post, account, status and IP hash are set by
     * the application.
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'parent_id' => true,
        'name' => true,
        'email' => true,
        'body' => true,
    ];

    /**
     * Fields never shown in JSON or arrays.
     *
     * @var array<string>
     */
    protected array $_hidden = ['email', 'ip_hash'];

    /**
     * @return bool
     */
    public function isApproved(): bool
    {
        return $this->status === CommentStatus::Approved;
    }
}
