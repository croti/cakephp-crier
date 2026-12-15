<?php
declare(strict_types=1);

namespace Crier\Model\Entity;

use Cake\I18n\DateTime;
use Cake\ORM\Entity;
use Crier\Model\Enum\PostStatus;

/**
 * A blog post.
 *
 * @property int $id
 * @property string $title
 * @property string $slug
 * @property string|null $teaser
 * @property list<array{id: string, type: string, data: array<string, mixed>}>|null $blocks
 * @property string|null $body_html
 * @property string|null $body_text
 * @property \Crier\Model\Enum\PostStatus $status
 * @property \Cake\I18n\DateTime|null $published
 * @property int|null $category_id
 * @property int|null $author_id
 * @property int|null $user_id Account the post belongs to
 * @property string|null $cover_image
 * @property string|null $meta_description
 * @property bool $comments_open Comments allowed on this post
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property \Crier\Model\Entity\Category|null $category
 * @property \Crier\Model\Entity\Author|null $author
 * @property array<\Crier\Model\Entity\Tag> $tags
 * @property string $tag_string Names of the tags, separated by commas
 * @property array<\Crier\Model\Entity\Comment> $comments
 */
class Post extends Entity
{
    public const STATE_DRAFT = 'draft';
    public const STATE_SCHEDULED = 'scheduled';
    public const STATE_PUBLISHED = 'published';

    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'title' => true,
        'slug' => true,
        'teaser' => true,
        'blocks' => true,
        'status' => true,
        'published' => true,
        'category_id' => true,
        'author_id' => true,
        'cover_image' => true,
        'meta_description' => true,
        'comments_open' => true,
        'tags' => true,
        'tag_string' => true,
    ];

    /**
     * Draft, scheduled (published, but its date lies ahead) or published.
     *
     * @param \Cake\I18n\DateTime|null $now Point in time; now by default
     * @return string One of the STATE_ constants
     */
    public function state(?DateTime $now = null): string
    {
        if ($this->status !== PostStatus::Published) {
            return self::STATE_DRAFT;
        }
        if ($this->published !== null && $this->published->greaterThan($now ?? DateTime::now())) {
            return self::STATE_SCHEDULED;
        }

        return self::STATE_PUBLISHED;
    }

    /**
     * Whether visitors may see the post.
     *
     * @param \Cake\I18n\DateTime|null $now Point in time; now by default
     * @return bool
     */
    public function isVisible(?DateTime $now = null): bool
    {
        return $this->state($now) === self::STATE_PUBLISHED;
    }

    /**
     * The entered tag names, or the names of the loaded tags.
     *
     * @param string|null $value Entered value
     * @return string
     */
    protected function _getTagString(?string $value): string
    {
        if ($value !== null) {
            return $value;
        }
        $tags = $this->_fields['tags'] ?? [];

        return implode(', ', array_map(fn(Tag $tag): string => $tag->name, is_array($tags) ? $tags : []));
    }
}
