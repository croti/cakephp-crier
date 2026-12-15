<?php
declare(strict_types=1);

namespace Crier\Test\TestCase;

use Cake\TestSuite\Fixture\TestFixture;
use Cake\TestSuite\TestCase;
use Crier\Test\Fixture\AuthorsFixture;
use Crier\Test\Fixture\AutosavesFixture;
use Crier\Test\Fixture\CategoriesFixture;
use Crier\Test\Fixture\CommentsFixture;
use Crier\Test\Fixture\MediaFixture;
use Crier\Test\Fixture\PostsFixture;
use Crier\Test\Fixture\PostsTagsFixture;
use Crier\Test\Fixture\RevisionsFixture;
use Crier\Test\Fixture\TagsFixture;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Apps use the fixtures of Crier in their own tests. A CakePHP 5 app turns
 * off fallback table classes when it boots, so every fixture must find a
 * real table class of the plugin.
 */
class FixturesTest extends TestCase
{
    /**
     * @return array<string, array{0: class-string<\Cake\TestSuite\Fixture\TestFixture>, 1: string}>
     */
    public static function fixtures(): array
    {
        return [
            'Authors' => [AuthorsFixture::class, 'crier_authors'],
            'Categories' => [CategoriesFixture::class, 'crier_categories'],
            'Comments' => [CommentsFixture::class, 'crier_comments'],
            'Media' => [MediaFixture::class, 'crier_media'],
            'Posts' => [PostsFixture::class, 'crier_posts'],
            'PostsTags' => [PostsTagsFixture::class, 'crier_posts_tags'],
            'Revisions' => [RevisionsFixture::class, 'crier_revisions'],
            'Autosaves' => [AutosavesFixture::class, 'crier_autosaves'],
            'Tags' => [TagsFixture::class, 'crier_tags'],
        ];
    }

    /**
     * @param class-string<\Cake\TestSuite\Fixture\TestFixture> $class Fixture class
     * @param string $table Table name
     * @return void
     */
    #[DataProvider('fixtures')]
    public function testLoadsWithoutFallbackTableClasses(string $class, string $table): void
    {
        $this->getTableLocator()->allowFallbackClass(false);
        try {
            $fixture = new $class();
        } finally {
            $this->getTableLocator()->allowFallbackClass(true);
        }

        $this->assertInstanceOf(TestFixture::class, $fixture);
        $this->assertSame($table, $fixture->sourceName());
    }
}
