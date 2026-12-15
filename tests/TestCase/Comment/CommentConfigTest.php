<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Comment;

use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use Crier\Comment\CommentConfig;
use Crier\CrierPlugin;
use Crier\Model\Entity\Post;
use Crier\Model\Enum\PostStatus;

class CommentConfigTest extends TestCase
{
    /**
     * @return void
     */
    protected function tearDown(): void
    {
        Configure::delete('Crier');
        CrierPlugin::loadConfig();
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $data Fields
     * @return \Crier\Model\Entity\Post
     */
    protected function post(array $data = []): Post
    {
        return new Post($data + [
            'status' => PostStatus::Published,
            'published' => new DateTime('2026-12-01 10:00:00'),
            'comments_open' => true,
        ], ['guard' => false]);
    }

    /**
     * @return void
     */
    public function testOpen(): void
    {
        $now = new DateTime('2026-12-10 10:00:00');

        $this->assertTrue(CommentConfig::open($this->post(), $now));
        $this->assertFalse(CommentConfig::open($this->post(['comments_open' => false]), $now), 'switched off for the post');
        $this->assertFalse(CommentConfig::open($this->post(['status' => PostStatus::Draft]), $now), 'draft');
        $this->assertFalse(CommentConfig::open($this->post(['published' => new DateTime('2026-12-20')]), $now), 'scheduled');

        Configure::write('Crier.comments.closeAfter', 7);
        $this->assertFalse(CommentConfig::open($this->post(), $now), 'older than a week');
        $this->assertTrue(CommentConfig::open($this->post(), new DateTime('2026-12-07 10:00:00')));

        Configure::write('Crier.comments.closeAfter', null);
        Configure::write('Crier.comments.enabled', false);
        $this->assertFalse(CommentConfig::open($this->post(), $now), 'comments off');
    }

    /**
     * @return void
     */
    public function testDefaults(): void
    {
        $this->assertTrue(CommentConfig::enabled());
        $this->assertTrue(CommentConfig::guests());
        $this->assertTrue(CommentConfig::replies());
        $this->assertSame(CommentConfig::MODERATE_FIRST, CommentConfig::moderation());
        $this->assertSame(5000, CommentConfig::maxLength());
        $this->assertSame(['count' => 5, 'minutes' => 10], CommentConfig::rate());

        Configure::write('Crier.comments.moderation', 'nonsense');
        $this->assertSame(CommentConfig::MODERATE_FIRST, CommentConfig::moderation());
        Configure::write('Crier.comments.moderation', 'all');
        $this->assertSame(CommentConfig::MODERATE_ALL, CommentConfig::moderation());
    }
}
