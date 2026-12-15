<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Model\Table;

use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use Crier\CrierPlugin;
use Crier\Model\Entity\Comment;
use Crier\Model\Entity\Post;
use Crier\Model\Enum\CommentStatus;
use Crier\Model\Table\CommentsTable;
use Crier\Model\Table\PostsTable;

class CommentsTableTest extends TestCase
{
    /**
     * @var array<string>
     */
    protected array $fixtures = [
        'plugin.Crier.Authors',
        'plugin.Crier.Categories',
        'plugin.Crier.Tags',
        'plugin.Crier.Posts',
        'plugin.Crier.Revisions',
        'plugin.Crier.PostsTags',
        'plugin.Crier.Comments',
    ];

    protected CommentsTable $Comments;

    protected PostsTable $Posts;

    protected Post $post;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $comments = $this->getTableLocator()->get('Crier.Comments');
        $this->Comments = $comments;
        $posts = $this->getTableLocator()->get('Crier.Posts');
        $this->Posts = $posts;
        $this->post = $this->Posts->saveOrFail($this->Posts->newEntity(['title' => 'Eins', 'status' => 'published']));
    }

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
     * @param \Crier\Model\Enum\CommentStatus $status Status
     * @param \Crier\Model\Entity\Post|null $post Post; the one of setUp by default
     * @return \Crier\Model\Entity\Comment
     */
    protected function makeComment(array $data, CommentStatus $status = CommentStatus::Approved, ?Post $post = null): Comment
    {
        $comment = $this->Comments->newEntity($data + ['name' => 'Ann', 'email' => 'ann@example.com', 'body' => 'Hallo']);
        $comment->post_id = ($post ?? $this->post)->id;
        $comment->status = $status;
        foreach (['user_id', 'ip_hash', 'created'] as $field) {
            if (array_key_exists($field, $data)) {
                $comment->set($field, $data[$field]);
            }
        }

        return $this->Comments->saveOrFail($comment);
    }

    /**
     * @return void
     */
    public function testValidation(): void
    {
        $guest = $this->Comments->newEntity(['name' => ' Ann ', 'body' => "  Hallo\n\n\n\n\nWelt  "], ['validate' => 'guest']);
        $this->assertSame(['email'], array_keys($guest->getErrors()));
        $this->assertSame('Ann', $guest->name);
        $this->assertSame("Hallo\n\nWelt", $guest->body);

        $comment = $this->Comments->newEntity(['name' => 'Ann', 'email' => ' ANN@Example.COM ', 'body' => 'Hallo']);
        $this->assertSame([], $comment->getErrors());
        $this->assertSame('ann@example.com', $comment->email);

        $bad = $this->Comments->newEntity(['name' => '', 'email' => 'nope', 'body' => str_repeat('x', 5001)]);
        $this->assertSame(['name', 'email', 'body'], array_keys($bad->getErrors()));

        // Only these fields come from a form.
        $sneaky = $this->Comments->newEntity(['name' => 'A', 'body' => 'B', 'status' => 'approved', 'post_id' => 9, 'user_id' => 1]);
        $this->assertNull($sneaky->get('post_id'));
        $this->assertNull($sneaky->get('user_id'));
        $this->assertNull($sneaky->get('status'));
    }

    /**
     * @return void
     */
    public function testRepliesAnswerApprovedCommentsOfTheSamePost(): void
    {
        $top = $this->makeComment([]);
        $waiting = $this->makeComment([], CommentStatus::Pending);
        $other = $this->Posts->saveOrFail($this->Posts->newEntity(['title' => 'Zwei', 'status' => 'published']));
        $reply = $this->makeComment(['parent_id' => $top->id]);

        $tryReply = function (int $parentId, ?Post $post = null): array {
            $comment = $this->Comments->newEntity(['name' => 'B', 'body' => 'C', 'parent_id' => $parentId]);
            $comment->post_id = ($post ?? $this->post)->id;
            $comment->status = CommentStatus::Approved;
            $this->Comments->save($comment);

            return array_keys($comment->getErrors());
        };
        $this->assertSame(['parent_id'], $tryReply($reply->id), 'no reply to a reply');
        $this->assertSame(['parent_id'], $tryReply($waiting->id), 'no reply to a waiting comment');
        $this->assertSame(['parent_id'], $tryReply($top->id, $other), 'no reply across posts');
        $this->assertSame([], $tryReply($top->id));

        Configure::write('Crier.comments.replies', false);
        $this->assertSame(['parent_id'], $tryReply($top->id), 'replies off');
    }

    /**
     * @return void
     */
    public function testThread(): void
    {
        $first = $this->makeComment(['body' => 'Erster', 'created' => new DateTime('2026-12-01 10:00')]);
        $second = $this->makeComment(['body' => 'Zweiter', 'created' => new DateTime('2026-12-02 10:00')]);
        $this->makeComment(['body' => 'Antwort', 'parent_id' => $first->id, 'created' => new DateTime('2026-12-03 10:00')]);
        $this->makeComment(['body' => 'Wartet', 'parent_id' => $first->id], CommentStatus::Pending);
        $this->makeComment(['body' => 'Spam'], CommentStatus::Spam);

        $thread = $this->Comments->thread($this->post);

        $this->assertSame(['Erster', 'Zweiter'], array_map(fn(Comment $comment) => $comment->body, $thread));
        $this->assertSame(['Antwort'], array_map(fn(Comment $comment) => $comment->body, $thread[0]->replies));
        $this->assertSame([], $thread[1]->replies);
        $this->assertSame($second->id, $thread[1]->id);
        $this->assertSame(3, $this->Comments->countFor($this->post));
        $this->assertSame(1, $this->Comments->pendingCount());
    }

    /**
     * @return void
     */
    public function testModeration(): void
    {
        $new = function (?int $userId, ?string $email): Comment {
            $comment = $this->Comments->newEntity(['name' => 'X', 'body' => 'Y', 'email' => $email]);
            $comment->user_id = $userId;

            return $comment;
        };
        $this->makeComment(['email' => 'known@example.com']);
        $this->makeComment(['email' => 'spam@example.com'], CommentStatus::Spam);
        $this->makeComment(['email' => null, 'user_id' => 7]);

        // First: known writers skip the waiting.
        $this->assertSame(CommentStatus::Approved, $this->Comments->statusFor($new(null, 'KNOWN@example.com')));
        $this->assertSame(CommentStatus::Approved, $this->Comments->statusFor($new(7, null)));
        $this->assertSame(CommentStatus::Pending, $this->Comments->statusFor($new(null, 'new@example.com')));
        $this->assertSame(CommentStatus::Pending, $this->Comments->statusFor($new(null, 'spam@example.com')));
        $this->assertSame(CommentStatus::Pending, $this->Comments->statusFor($new(8, null)));

        Configure::write('Crier.comments.moderation', 'all');
        $this->assertSame(CommentStatus::Pending, $this->Comments->statusFor($new(null, 'known@example.com')));
        Configure::write('Crier.comments.moderation', 'none');
        $this->assertSame(CommentStatus::Approved, $this->Comments->statusFor($new(null, 'new@example.com')));
    }

    /**
     * @return void
     */
    public function testTooMany(): void
    {
        Configure::write('Crier.comments.rate', ['count' => 2, 'minutes' => 10]);
        $now = new DateTime('2026-12-10 12:00:00');
        $this->makeComment(['ip_hash' => 'abc', 'created' => new DateTime('2026-12-10 11:40:00')]);
        $this->makeComment(['ip_hash' => 'abc', 'created' => new DateTime('2026-12-10 11:55:00')]);

        $this->assertFalse($this->Comments->tooMany('abc', $now), 'one in the last ten minutes');
        $this->makeComment(['ip_hash' => 'abc', 'created' => new DateTime('2026-12-10 11:58:00')]);
        $this->assertTrue($this->Comments->tooMany('abc', $now));
        $this->assertFalse($this->Comments->tooMany('other', $now));

        Configure::write('Crier.comments.rate.count', 0);
        $this->assertFalse($this->Comments->tooMany('abc', $now), 'no limit');
    }

    /**
     * @return void
     */
    public function testDeletingCascades(): void
    {
        $top = $this->makeComment([]);
        $this->makeComment(['parent_id' => $top->id]);
        $lone = $this->makeComment([]);

        $this->Comments->deleteOrFail($top);
        $this->assertSame([$lone->id], $this->Comments->find()->all()->extract('id')->toList(), 'replies go with their comment');

        $this->Posts->deleteOrFail($this->post);
        $this->assertSame(0, $this->Comments->find()->count(), 'comments go with their post');
    }

    /**
     * @return void
     */
    public function testEmailIsHidden(): void
    {
        $comment = $this->makeComment(['ip_hash' => 'abc']);

        $this->assertArrayNotHasKey('email', $comment->toArray());
        $this->assertArrayNotHasKey('ip_hash', $comment->toArray());
    }
}
