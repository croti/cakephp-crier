<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Model\Table;

use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use Crier\Model\Entity\Post;
use Crier\Model\Enum\PostStatus;
use Crier\Model\Table\PostsTable;

/**
 * Posts: slugs, status and date, tags, blocks.
 */
class PostsTableTest extends TestCase
{
    /**
     * @var array<string>
     */
    protected array $fixtures = [
        'plugin.Crier.Posts',
        'plugin.Crier.Revisions',
        'plugin.Crier.Categories',
        'plugin.Crier.Tags',
        'plugin.Crier.PostsTags',
        'plugin.Crier.Authors',
    ];

    protected PostsTable $Posts;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        /** @var \Crier\Model\Table\PostsTable $posts */
        $posts = $this->getTableLocator()->get('Crier.Posts');
        $this->Posts = $posts;
    }

    /**
     * @param array<string, mixed> $data Data
     * @return \Crier\Model\Entity\Post
     */
    protected function save(array $data): Post
    {
        $post = $this->Posts->newEntity($data + ['status' => 'draft'], ['associated' => ['Tags']]);

        return $this->Posts->saveOrFail($post);
    }

    public function testSlugFromTitle(): void
    {
        $post = $this->save(['title' => 'Größer & schöner: Crier 1.0!']);

        $this->assertSame('grosser-schoner-crier-1-0', $post->slug);
    }

    public function testSlugsAreNumberedWhileTaken(): void
    {
        $this->assertSame('news', $this->save(['title' => 'News'])->slug);
        $this->assertSame('news-2', $this->save(['title' => 'News'])->slug);
        $this->assertSame('news-3', $this->save(['title' => 'news'])->slug);
        $this->assertSame('newsletter', $this->save(['title' => 'Newsletter'])->slug);
    }

    public function testOwnSlugDoesNotCount(): void
    {
        $post = $this->save(['title' => 'News']);
        $post = $this->Posts->patchEntity($post, ['slug' => '', 'title' => 'News']);

        $this->assertSame('news', $this->Posts->saveOrFail($post)->slug);
    }

    public function testLongSlugsAreCutAndNumbered(): void
    {
        $title = str_repeat('a', 200);
        $first = $this->save(['title' => $title]);
        $second = $this->save(['title' => $title]);

        $this->assertSame($title, $first->slug);
        $this->assertSame(str_repeat('a', 198) . '-2', $second->slug);
    }

    public function testEnteredSlugIsCleanedAndMustBeFree(): void
    {
        $this->assertSame('mein-beitrag', $this->save(['title' => 'A', 'slug' => 'Mein Beitrag!'])->slug);

        $post = $this->Posts->newEntity(['title' => 'B', 'slug' => 'mein-beitrag', 'status' => 'draft']);

        $this->assertFalse($this->Posts->save($post));
        $this->assertSame(['_isUnique' => 'This address is taken already.'], $post->getError('slug'));
    }

    public function testTitleIsRequired(): void
    {
        $post = $this->Posts->newEntity(['title' => ' ', 'status' => 'draft']);

        $this->assertNotEmpty($post->getError('title'));
    }

    public function testUnknownStatusIsRejected(): void
    {
        $post = $this->Posts->newEntity(['title' => 'A', 'status' => 'scheduled']);

        $this->assertNotEmpty($post->getError('status'));
    }

    public function testUnsafeCoverImageIsRejected(): void
    {
        $post = $this->Posts->newEntity(['title' => 'A', 'status' => 'draft', 'cover_image' => 'javascript:alert(1)']);
        $this->assertNotEmpty($post->getError('cover_image'));

        $post = $this->Posts->newEntity(['title' => 'A', 'status' => 'draft', 'cover_image' => '/img/a.jpg']);
        $this->assertEmpty($post->getError('cover_image'));
    }

    public function testDraftHasNoDate(): void
    {
        $post = $this->save(['title' => 'A']);

        $this->assertSame(PostStatus::Draft, $post->status);
        $this->assertNull($post->published);
        $this->assertSame(Post::STATE_DRAFT, $post->state());
    }

    public function testPublishingWithoutDateTakesNow(): void
    {
        $post = $this->save(['title' => 'A', 'status' => 'published']);

        $this->assertInstanceOf(DateTime::class, $post->published);
        $this->assertLessThanOrEqual(5, abs($post->published->diffInSeconds(DateTime::now())));
        $this->assertSame(Post::STATE_PUBLISHED, $post->state());
    }

    public function testDateAheadMeansScheduled(): void
    {
        $now = new DateTime('2026-12-15 12:00:00');
        $post = $this->save(['title' => 'A', 'status' => 'published', 'published' => '2026-12-24T18:00']);

        $this->assertSame('2026-12-24 18:00:00', $post->published?->format('Y-m-d H:i:s'));
        $this->assertSame(Post::STATE_SCHEDULED, $post->state($now));
        $this->assertFalse($post->isVisible($now));
        $this->assertTrue($post->isVisible(new DateTime('2026-12-24 18:00:00')));
    }

    public function testFinders(): void
    {
        $now = new DateTime('2026-12-15 12:00:00');
        $this->save(['title' => 'Draft']);
        $this->save(['title' => 'Old', 'status' => 'published', 'published' => '2026-12-01 08:00:00']);
        $this->save(['title' => 'Due', 'status' => 'published', 'published' => '2026-12-15 12:00:00']);
        $this->save(['title' => 'Ahead', 'status' => 'published', 'published' => '2026-12-24 18:00:00']);

        $titles = fn($query): array => $query->orderBy(['title' => 'ASC'])->all()->extract('title')->toList();

        $this->assertSame(['Due', 'Old'], $titles($this->Posts->find('published', now: $now)));
        $this->assertSame(['Draft'], $titles($this->Posts->find('inState', state: Post::STATE_DRAFT, now: $now)));
        $this->assertSame(['Ahead'], $titles($this->Posts->find('inState', state: Post::STATE_SCHEDULED, now: $now)));
        $this->assertSame(['Due', 'Old'], $titles($this->Posts->find('inState', state: Post::STATE_PUBLISHED, now: $now)));
    }

    public function testTagsFromNames(): void
    {
        $first = $this->save(['title' => 'A', 'tag_string' => 'CakePHP, Blog, cakephp ,  , Neu   Mal']);

        $this->assertSame(['CakePHP', 'Blog', 'Neu Mal'], array_map(fn($tag) => $tag->name, $first->tags));
        $this->assertSame(3, $this->Posts->Tags->find()->count());

        $second = $this->save(['title' => 'B', 'tag_string' => 'blog, PHP']);
        $this->assertSame(4, $this->Posts->Tags->find()->count(), 'Blog is reused');

        $second = $this->Posts->get($second->id, contain: ['Tags']);
        $this->assertSame('Blog, PHP', $second->tag_string);
    }

    public function testEmptyTagStringRemovesTags(): void
    {
        $post = $this->save(['title' => 'A', 'tag_string' => 'Blog, PHP']);
        $post = $this->Posts->patchEntity($this->Posts->get($post->id, contain: ['Tags']), ['tag_string' => ''], [
            'associated' => ['Tags'],
        ]);
        $this->Posts->saveOrFail($post);

        $this->assertSame([], $this->Posts->get($post->id, contain: ['Tags'])->tags);
        $this->assertSame(2, $this->Posts->Tags->find()->count(), 'the tags stay');
    }

    public function testBlocksAreRendered(): void
    {
        $post = $this->save([
            'title' => 'A',
            'blocks' => [
                ['type' => 'heading', 'data' => ['text' => 'Hallo']],
                ['type' => 'text', 'data' => ['html' => '<p>Welt<script>x</script></p>']],
            ],
        ]);

        $this->assertSame('<h2 id="hallo">Hallo</h2>' . "\n" . '<p>Welt</p>', $post->body_html);
        $this->assertStringContainsString('Welt', (string)$post->body_text);
    }

    public function testDeletingCategoryOrAuthorKeepsPosts(): void
    {
        $category = $this->Posts->Categories->saveOrFail($this->Posts->Categories->newEntity(['name' => 'News']));
        $author = $this->Posts->Authors->saveOrFail($this->Posts->Authors->newEntity(['name' => 'Erika']));
        $post = $this->save(['title' => 'A', 'category_id' => $category->id, 'author_id' => $author->id]);

        $this->Posts->Categories->deleteOrFail($category);
        $this->Posts->Authors->deleteOrFail($author);

        $post = $this->Posts->get($post->id);
        $this->assertNull($post->category_id);
        $this->assertNull($post->author_id);
    }

    public function testCategoryAndAuthorMustExist(): void
    {
        $post = $this->Posts->newEntity(['title' => 'A', 'status' => 'draft', 'category_id' => 99, 'author_id' => 98]);

        $this->assertFalse($this->Posts->save($post));
        $this->assertNotEmpty($post->getError('category_id'));
        $this->assertNotEmpty($post->getError('author_id'));
    }

    public function testCounts(): void
    {
        $category = $this->Posts->Categories->saveOrFail($this->Posts->Categories->newEntity(['name' => 'News']));
        $this->save(['title' => 'A', 'category_id' => $category->id]);
        $this->save(['title' => 'B', 'category_id' => $category->id, 'status' => 'published']);
        $this->save(['title' => 'C', 'status' => 'published', 'published' => '2999-01-01 00:00:00']);

        $this->assertSame([$category->id => 2], $this->Posts->countsBy('category_id'));
        $this->assertSame(['draft' => 1, 'scheduled' => 1, 'published' => 1], $this->Posts->stateCounts());
    }

    public function testNeighboursWithTheSameDate(): void
    {
        $now = new DateTime('2026-12-15 12:00:00');
        $a = $this->save(['title' => 'A', 'status' => 'published', 'published' => '2026-12-01 08:00:00']);
        $b = $this->save(['title' => 'B', 'status' => 'published', 'published' => '2026-12-01 08:00:00']);
        $c = $this->save(['title' => 'C', 'status' => 'published', 'published' => '2026-12-02 08:00:00']);
        $this->save(['title' => 'Ahead', 'status' => 'published', 'published' => '2026-12-24 08:00:00']);

        $this->assertNull($this->Posts->neighbour($a, false, $now));
        $this->assertSame('B', $this->Posts->neighbour($a, true, $now)?->title);
        $this->assertSame('A', $this->Posts->neighbour($b, false, $now)?->title);
        $this->assertSame('C', $this->Posts->neighbour($b, true, $now)?->title);
        $this->assertNull($this->Posts->neighbour($c, true, $now), 'not the scheduled post');
    }

    public function testArchive(): void
    {
        $now = new DateTime('2026-12-15 12:00:00');
        $this->save(['title' => 'A', 'status' => 'published', 'published' => '2025-12-31 23:00:00']);
        $this->save(['title' => 'B', 'status' => 'published', 'published' => '2026-02-01 08:00:00']);
        $this->save(['title' => 'C', 'status' => 'published', 'published' => '2026-02-28 08:00:00']);
        $this->save(['title' => 'D', 'status' => 'published', 'published' => '2026-12-24 08:00:00']);
        $this->save(['title' => 'E']);

        $this->assertSame([
            ['year' => 2026, 'month' => 2, 'count' => 2],
            ['year' => 2025, 'month' => 12, 'count' => 1],
        ], $this->Posts->archive($now));
    }
}
