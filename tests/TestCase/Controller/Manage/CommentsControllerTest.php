<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Controller\Manage;

use Crier\Model\Entity\Comment;
use Crier\Model\Entity\Post;
use Crier\Model\Enum\CommentStatus;
use Crier\Model\Table\CommentsTable;

class CommentsControllerTest extends ManageTestCase
{
    protected CommentsTable $Comments;

    protected Post $first;

    protected Post $second;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $comments = $this->getTableLocator()->get('Crier.Comments');
        $this->Comments = $comments;
        $this->first = $this->makePost(['title' => 'Erster', 'status' => 'published']);
        $this->second = $this->makePost(['title' => 'Zweiter', 'status' => 'published']);
        $this->enableRetainFlashMessages();
    }

    /**
     * @param string $body Text
     * @param \Crier\Model\Enum\CommentStatus $status Status
     * @param \Crier\Model\Entity\Post|null $post Post; the first by default
     * @param array<string, mixed> $data More fields
     * @return \Crier\Model\Entity\Comment
     */
    protected function makeComment(string $body, CommentStatus $status, ?Post $post = null, array $data = []): Comment
    {
        $comment = $this->Comments->newEntity($data + ['name' => 'Ann', 'email' => 'ann@example.com', 'body' => $body]);
        $comment->post_id = ($post ?? $this->first)->id;
        $comment->status = $status;

        return $this->Comments->saveOrFail($comment);
    }

    /**
     * @param int $id Comment
     * @return \Crier\Model\Enum\CommentStatus
     */
    protected function statusOf(int $id): CommentStatus
    {
        return $this->Comments->get($id)->status;
    }

    /**
     * @return void
     */
    public function testIndexStartsWithWaiting(): void
    {
        $this->makeComment('Wartet hier', CommentStatus::Pending);
        $this->makeComment('Schon frei', CommentStatus::Approved);
        $this->makeComment('Werbung', CommentStatus::Spam, $this->second);

        $this->get('/admin/blog/comments');

        $this->assertResponseOk();
        $this->assertResponseContains('Wartet hier');
        $this->assertResponseNotContains('Schon frei');
        $this->assertResponseNotContains('Werbung');
        $this->assertResponseContains('ann@example.com');
        $this->assertResponseContains('Waiting <span class="badge text-bg-light">1</span>');
        $this->assertResponseContains('All <span class="badge text-bg-light">3</span>');

        $this->get('/admin/blog/comments?status=all');
        $this->assertResponseContains('Schon frei');
        $this->assertResponseContains('Werbung');

        $this->get('/admin/blog/comments?status=all&post=' . $this->second->id);
        $this->assertResponseContains('Werbung');
        $this->assertResponseNotContains('Schon frei');
        $this->assertResponseContains('<strong>Zweiter</strong>');

        $this->get('/admin/blog/comments?status=all&q=frei');
        $this->assertResponseContains('Schon frei');
        $this->assertResponseNotContains('Wartet hier');
    }

    /**
     * @return void
     */
    public function testChangeStatus(): void
    {
        $comment = $this->makeComment('Hallo', CommentStatus::Pending);

        $this->post('/admin/blog/comments/approve/' . $comment->id, ['back' => 'status=pending&post=' . $this->first->id . '&evil=1']);
        $this->assertSame(CommentStatus::Approved, $this->statusOf($comment->id));
        $this->assertRedirect('/admin/blog/comments?status=pending&post=' . $this->first->id);
        $this->assertFlashMessage('The comment is approved.');

        $this->post('/admin/blog/comments/unapprove/' . $comment->id);
        $this->assertSame(CommentStatus::Pending, $this->statusOf($comment->id));

        $this->post('/admin/blog/comments/spam/' . $comment->id);
        $this->assertSame(CommentStatus::Spam, $this->statusOf($comment->id));
        $this->assertRedirect('/admin/blog/comments');

        $this->get('/admin/blog/comments/approve/' . $comment->id);
        $this->assertResponseCode(405);
    }

    /**
     * @return void
     */
    public function testDelete(): void
    {
        $top = $this->makeComment('Oben', CommentStatus::Approved);
        $this->makeComment('Antwort', CommentStatus::Approved, null, ['parent_id' => $top->id]);

        $this->post('/admin/blog/comments/delete/' . $top->id);

        $this->assertRedirect('/admin/blog/comments');
        $this->assertSame(0, $this->Comments->find()->count());
    }

    /**
     * @return void
     */
    public function testBulk(): void
    {
        $a = $this->makeComment('A', CommentStatus::Pending);
        $b = $this->makeComment('B', CommentStatus::Pending);
        $c = $this->makeComment('C', CommentStatus::Pending);

        $this->post('/admin/blog/comments/bulk', ['ids' => [$a->id, (string)$b->id, 'x'], 'do' => 'approve']);
        $this->assertFlashMessage('2 comments changed.');
        $this->assertSame(CommentStatus::Approved, $this->statusOf($a->id));
        $this->assertSame(CommentStatus::Approved, $this->statusOf($b->id));
        $this->assertSame(CommentStatus::Pending, $this->statusOf($c->id));

        $this->post('/admin/blog/comments/bulk', ['ids' => [$c->id], 'do' => 'delete']);
        $this->assertSame(2, $this->Comments->find()->count());

        $this->post('/admin/blog/comments/bulk', ['ids' => [$a->id], 'do' => 'nonsense']);
        $this->assertFlashMessage('Choose comments and an action.');
        $this->post('/admin/blog/comments/bulk', ['do' => 'spam']);
        $this->assertFlashMessage('Choose comments and an action.');
    }

    /**
     * @return void
     */
    public function testEmptySpam(): void
    {
        $this->makeComment('Spam 1', CommentStatus::Spam);
        $this->makeComment('Spam 2', CommentStatus::Spam);
        $this->makeComment('Gut', CommentStatus::Approved);

        $this->get('/admin/blog/comments?status=spam');
        $this->assertResponseContains('Delete all spam');

        $this->post('/admin/blog/comments/empty-spam');
        $this->assertFlashMessage('2 spam comments deleted.');
        $this->assertSame(['Gut'], $this->Comments->find()->all()->extract('body')->toList());
    }

    /**
     * @return void
     */
    public function testEdit(): void
    {
        $comment = $this->makeComment('Tippfeler', CommentStatus::Pending);

        $this->get('/admin/blog/comments/edit/' . $comment->id);
        $this->assertResponseOk();
        $this->assertResponseContains('Tippfeler');
        $this->assertResponseContains('<strong>Erster</strong>');

        $this->post('/admin/blog/comments/edit/' . $comment->id, [
            'name' => 'Ann B.',
            'email' => 'ann@example.com',
            'body' => 'Tippfehler',
            'status' => 'approved',
            'post_id' => $this->second->id,
        ]);
        $this->assertRedirect('/admin/blog/comments');
        $saved = $this->Comments->get($comment->id);
        $this->assertSame('Tippfehler', $saved->body);
        $this->assertSame('Ann B.', $saved->name);
        $this->assertSame(CommentStatus::Approved, $saved->status);
        $this->assertSame($this->first->id, $saved->post_id, 'the post stays');

        $this->post('/admin/blog/comments/edit/' . $comment->id, ['name' => '', 'body' => '']);
        $this->assertResponseOk();
        $this->assertResponseContains('Please check your entries.');
    }

    /**
     * The post form links to its comments and has the switch.
     *
     * @return void
     */
    public function testPostForm(): void
    {
        $this->makeComment('Eins', CommentStatus::Approved);
        $this->makeComment('Zwei', CommentStatus::Pending);

        $this->get('/admin/blog/posts/edit/' . $this->first->id);
        $this->assertResponseContains('name="comments_open"');
        $this->assertResponseContains('2 comments');
        $this->assertResponseContains('/admin/blog/comments?post=' . $this->first->id . '&amp;status=all');

        $this->get('/admin/blog/posts/add');
        $this->assertMatchesRegularExpression('/<input type="checkbox" name="comments_open" value="1"[^>]*checked/', (string)$this->_response->getBody());

        $this->post('/admin/blog/posts/edit/' . $this->first->id, ['title' => 'Erster', 'comments_open' => '0']);
        $this->assertFalse($this->Posts->get($this->first->id)->comments_open);
    }
}
