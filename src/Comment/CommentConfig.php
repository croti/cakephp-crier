<?php
declare(strict_types=1);

namespace Crier\Comment;

use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Crier\Model\Entity\Post;

/**
 * The `Crier.comments` settings, read in one place.
 */
final class CommentConfig
{
    public const MODERATE_ALL = 'all';
    public const MODERATE_FIRST = 'first';
    public const MODERATE_NONE = 'none';

    /**
     * Comments are on at all.
     *
     * @return bool
     */
    public static function enabled(): bool
    {
        return (bool)Configure::read('Crier.comments.enabled', true);
    }

    /**
     * Visitors who are not signed in may write.
     *
     * @return bool
     */
    public static function guests(): bool
    {
        return (bool)Configure::read('Crier.comments.guests', true);
    }

    /**
     * @return string One of the MODERATE_ constants
     */
    public static function moderation(): string
    {
        $value = Configure::read('Crier.comments.moderation');

        return in_array($value, [self::MODERATE_ALL, self::MODERATE_NONE], true) ? $value : self::MODERATE_FIRST;
    }

    /**
     * Replies to comments (one level).
     *
     * @return bool
     */
    public static function replies(): bool
    {
        return (bool)Configure::read('Crier.comments.replies', true);
    }

    /**
     * @return int Longest comment in characters
     */
    public static function maxLength(): int
    {
        return max(1, (int)Configure::read('Crier.comments.maxLength', 5000));
    }

    /**
     * @return array{count: int, minutes: int} At most `count` comments per `minutes` from one address
     */
    public static function rate(): array
    {
        return [
            'count' => max(0, (int)Configure::read('Crier.comments.rate.count', 5)),
            'minutes' => max(1, (int)Configure::read('Crier.comments.rate.minutes', 10)),
        ];
    }

    /**
     * @return int Seconds a person needs at least to fill in the form
     */
    public static function minSeconds(): int
    {
        return max(0, (int)Configure::read('Crier.comments.minSeconds', 3));
    }

    /**
     * Whether a post takes new comments: comments on, allowed for the post,
     * the post visible and not older than `closeAfter` days.
     *
     * @param \Crier\Model\Entity\Post $post Post
     * @param \Cake\I18n\DateTime|null $now Point in time; now by default
     * @return bool
     */
    public static function open(Post $post, ?DateTime $now = null): bool
    {
        $now ??= DateTime::now();
        if (!self::enabled() || $post->comments_open === false || !$post->isVisible($now)) {
            return false;
        }
        $days = Configure::read('Crier.comments.closeAfter');
        if (is_int($days) && $days > 0 && $post->published !== null) {
            return $post->published->addDays($days)->greaterThan($now);
        }

        return true;
    }
}
