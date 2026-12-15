<?php
declare(strict_types=1);

namespace Crier\Routing;

use Cake\Routing\Exception\MissingRouteException;
use Cake\Routing\Router;
use Crier\Model\Entity\Author;
use Crier\Model\Entity\Category;
use Crier\Model\Entity\Post;
use Crier\Model\Entity\Tag;

/**
 * Addresses of the blog pages, from the named routes. Each method returns
 * null when the route is missing (`Crier.blog.path` set to false and no
 * routes of your own with these names).
 */
final class BlogUrl
{
    /**
     * @param bool $full With scheme and host
     * @return string|null
     */
    public static function index(bool $full = false): ?string
    {
        return self::build(['_name' => 'crier.blog'], $full);
    }

    /**
     * @param \Crier\Model\Entity\Post $post Post
     * @param bool $full With scheme and host
     * @return string|null
     */
    public static function post(Post $post, bool $full = false): ?string
    {
        return self::build(['_name' => 'crier.post', 'slug' => $post->slug], $full);
    }

    /**
     * @param \Crier\Model\Entity\Category $category Category
     * @param bool $full With scheme and host
     * @return string|null
     */
    public static function category(Category $category, bool $full = false): ?string
    {
        return self::build(['_name' => 'crier.category', 'slug' => $category->slug], $full);
    }

    /**
     * @param \Crier\Model\Entity\Tag $tag Tag
     * @param bool $full With scheme and host
     * @return string|null
     */
    public static function tag(Tag $tag, bool $full = false): ?string
    {
        return self::build(['_name' => 'crier.tag', 'slug' => $tag->slug], $full);
    }

    /**
     * @param \Crier\Model\Entity\Author $author Author
     * @param bool $full With scheme and host
     * @return string|null
     */
    public static function author(Author $author, bool $full = false): ?string
    {
        return self::build(['_name' => 'crier.author', 'slug' => $author->slug], $full);
    }

    /**
     * @param int $year Year
     * @param int|null $month Month 1–12, or null for the whole year
     * @param bool $full With scheme and host
     * @return string|null
     */
    public static function archive(int $year, ?int $month = null, bool $full = false): ?string
    {
        if ($month === null) {
            return self::build(['_name' => 'crier.year', 'year' => (string)$year], $full);
        }

        return self::build([
            '_name' => 'crier.month',
            'year' => (string)$year,
            'month' => sprintf('%02d', $month),
        ], $full);
    }

    /**
     * @param bool $full With scheme and host
     * @return string|null
     */
    public static function feed(bool $full = false): ?string
    {
        return self::build(['_name' => 'crier.feed'], $full);
    }

    /**
     * @param bool $full With scheme and host
     * @return string|null
     */
    public static function sitemap(bool $full = false): ?string
    {
        return self::build(['_name' => 'crier.sitemap'], $full);
    }

    /**
     * @param array<string, mixed> $route Route
     * @param bool $full With scheme and host
     * @return string|null
     */
    private static function build(array $route, bool $full): ?string
    {
        try {
            return Router::url($route, $full);
        } catch (MissingRouteException) {
            return null;
        }
    }
}
