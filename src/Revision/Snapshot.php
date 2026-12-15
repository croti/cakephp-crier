<?php
declare(strict_types=1);

namespace Crier\Revision;

use Cake\I18n\DateTime;
use Crier\Model\Entity\Post;
use Crier\Model\Entity\Tag;
use Crier\Model\Enum\PostStatus;
use function Cake\I18n\__d;

/**
 * The fields of a post kept in a version, as plain values.
 */
final class Snapshot
{
    /**
     * Fields in the order they are compared and shown.
     */
    public const FIELDS = [
        'title', 'slug', 'teaser', 'blocks', 'status', 'published', 'category_id', 'author_id',
        'tags', 'cover_image', 'meta_description', 'comments_open',
    ];

    /**
     * Fields a restore brings back: the content. Address, status, date,
     * author and the comment switch stay as they are.
     */
    public const RESTORED = ['title', 'teaser', 'blocks', 'category_id', 'tags', 'cover_image', 'meta_description'];

    /**
     * Names of the fields, for people.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'title' => __d('crier', 'Title'),
            'slug' => __d('crier', 'Address'),
            'teaser' => __d('crier', 'Teaser'),
            'blocks' => __d('crier', 'Content'),
            'status' => __d('crier', 'Status'),
            'published' => __d('crier', 'Publication date'),
            'category_id' => __d('crier', 'Category'),
            'author_id' => __d('crier', 'Author'),
            'tags' => __d('crier', 'Tags'),
            'cover_image' => __d('crier', 'Cover image'),
            'meta_description' => __d('crier', 'Description for search engines'),
            'comments_open' => __d('crier', 'Comments'),
        ];
    }

    /**
     * @param \Crier\Model\Entity\Post $post Post with its tags
     * @return array<string, mixed>
     */
    public static function of(Post $post): array
    {
        $published = $post->published;
        $tags = array_map(fn(Tag $tag): string => $tag->name, $post->tags ?? []);
        sort($tags, SORT_NATURAL | SORT_FLAG_CASE);

        return [
            'title' => (string)$post->title,
            'slug' => (string)$post->slug,
            'teaser' => (string)$post->teaser,
            'blocks' => $post->blocks ?? [],
            'status' => $post->status->value,
            'published' => $published instanceof DateTime ? $published->format('Y-m-d H:i:s') : null,
            'category_id' => $post->category_id,
            'author_id' => $post->author_id,
            'tags' => $tags,
            'cover_image' => (string)$post->cover_image,
            'meta_description' => (string)$post->meta_description,
            'comments_open' => $post->comments_open !== false,
        ];
    }

    /**
     * Whether two snapshots hold the same post. The publication date counts
     * to the minute: the form has no seconds.
     *
     * @param array<string, mixed> $a Snapshot
     * @param array<string, mixed> $b Snapshot
     * @return bool
     */
    public static function same(array $a, array $b): bool
    {
        $minutes = function (array $snapshot): array {
            if (is_string($snapshot['published'] ?? null)) {
                $snapshot['published'] = substr($snapshot['published'], 0, 16);
            }

            return $snapshot;
        };

        return $minutes($a) == $minutes($b);
    }

    /**
     * Form data with every field of a snapshot, to put an automatic save
     * back into the form (the person checks it and saves).
     *
     * @param array<string, mixed> $data Stored snapshot
     * @return array<string, mixed>
     */
    public static function formData(array $data): array
    {
        return static::restoreData($data) + [
            'slug' => (string)($data['slug'] ?? ''),
            'status' => is_string($data['status'] ?? null) ? $data['status'] : PostStatus::Draft->value,
            'published' => is_string($data['published'] ?? null) ? $data['published'] : null,
            'author_id' => $data['author_id'] ?? null,
            'comments_open' => ($data['comments_open'] ?? true) !== false,
        ];
    }

    /**
     * Form data to bring a version's content back into a post.
     *
     * @param array<string, mixed> $data Stored snapshot
     * @return array<string, mixed>
     */
    public static function restoreData(array $data): array
    {
        return [
            'title' => (string)($data['title'] ?? ''),
            'teaser' => (string)($data['teaser'] ?? ''),
            'blocks' => is_array($data['blocks'] ?? null) ? $data['blocks'] : [],
            'category_id' => $data['category_id'] ?? null,
            'tag_string' => implode(', ', array_map('strval', (array)($data['tags'] ?? []))),
            'cover_image' => (string)($data['cover_image'] ?? ''),
            'meta_description' => (string)($data['meta_description'] ?? ''),
        ];
    }
}
