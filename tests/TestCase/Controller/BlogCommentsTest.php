<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Controller;

use Cake\Core\Configure;
use Crier\Comment\SpamGuard;
use Crier\Model\Entity\Comment;
use Crier\Model\Enum\CommentStatus;
use Crier\Model\Table\CommentsTable;

/**
 * Writing and reading comments below a post.
 */
class BlogCommentsTest extends BlogTestCase
{
    protected CommentsTable $Comments;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $comments = $this->getTableLocator()->get('Crier.Comments');
        $this->Comments = $comments;
        $this->enableRetainFlashMessages();
    }

    /**
     * @param array<string, mixed> $data Fields
     * @param \Crier\Model\Enum\CommentStatus $status Status
     * @return \Crier\Model\Entity\Comment
     */
    protected function makeComment(array $data, CommentStatus $status = CommentStatus::Approved): Comment
    {
        $comment = $this->Comments->newEntity($data + ['name' => 'Ann', 'email' => 'ann@example.com', 'body' => 'Hallo']);
        $comment->post_id = $this->ids['Erster'];
        $comment->status = $status;

        return $this->Comments->saveOrFail($comment);
    }

    /**
     * Form data as a person sends it: with an old enough time stamp.
     *
     * @param array<string, mixed> $data Fields
     * @return array<string, mixed>
     */
    protected function form(array $data): array
    {
        return $data + [SpamGuard::TOKEN => SpamGuard::token(time() - 30), SpamGuard::HONEYPOT => ''];
    }

    /**
     * @return void
     */
    public function testShowsApprovedCommentsAndTheForm(): void
    {
        $top = $this->makeComment(['name' => 'Ann', 'body' => "Toller <b>Beitrag</b>\nZeile zwei"]);
        $this->makeComment(['name' => 'Bob', 'body' => 'Danke!', 'parent_id' => $top->id]);
        $this->makeComment(['name' => 'Wartend', 'body' => 'Noch nicht frei'], CommentStatus::Pending);
        $this->makeComment(['name' => 'Spammer', 'body' => 'Kauf was'], CommentStatus::Spam);

        $this->get('/blog/erster');

        $this->assertResponseOk();
        $this->assertResponseContains('<h2 class="crier-comments-title" id="comments-title">');
        $this->assertResponseContains('2 comments');
        $this->assertResponseContains('Toller &lt;b&gt;Beitrag&lt;/b&gt;<br />' . "\n" . 'Zeile zwei');
        $this->assertResponseContains('id="comment-' . $top->id . '"');
        $this->assertResponseContains('crier-comment-reply');
        $this->assertResponseContains('href="/blog/erster?reply=' . $top->id . '#comment-form"');
        $this->assertResponseNotContains('Noch nicht frei');
        $this->assertResponseNotContains('Kauf was');
        $this->assertResponseNotContains('ann@example.com', 'addresses are never shown');
        $this->assertResponseContains('<form method="post" accept-charset="utf-8" action="/blog/erster#comment-form"');
        $this->assertResponseContains('name="' . SpamGuard::HONEYPOT . '"');
        $this->assertResponseContains('name="' . SpamGuard::TOKEN . '"');
    }

    /**
     * @return void
     */
    public function testGuestCommentWaitsForApproval(): void
    {
        $this->configRequest(['environment' => ['REMOTE_ADDR' => '192.0.2.5']]);
        $this->post('/blog/erster', $this->form(['name' => 'Gast', 'email' => 'Gast@Example.com', 'body' => 'Erster!']));

        $this->assertRedirect('http://localhost/blog/erster#comments');
        $this->assertFlashMessage('Thank you! Your comment will appear once it is approved.', 'crierComment');
        $comment = $this->Comments->find()->firstOrFail();
        $this->assertSame(CommentStatus::Pending, $comment->status);
        $this->assertSame('gast@example.com', $comment->email);
        $this->assertSame($this->ids['Erster'], $comment->post_id);
        $this->assertNull($comment->user_id);
        $this->assertSame(SpamGuard::ipHash('192.0.2.5'), $comment->ip_hash);
    }

    /**
     * Once a writer has an approved comment, the next ones appear at once.
     *
     * @return void
     */
    public function testKnownWriterIsPublishedAtOnce(): void
    {
        $this->makeComment(['email' => 'ann@example.com']);

        $this->post('/blog/erster', $this->form(['name' => 'Ann', 'email' => 'ann@example.com', 'body' => 'Nochmal']));

        $comment = $this->Comments->find()->where(['body' => 'Nochmal'])->firstOrFail();
        $this->assertSame(CommentStatus::Approved, $comment->status);
        $this->assertRedirect('http://localhost/blog/erster#comment-' . $comment->id);
        $this->assertFlashMessage('Thank you for your comment.', 'crierComment');
    }

    /**
     * @return void
     */
    public function testErrorsShowTheFormAgain(): void
    {
        $this->post('/blog/erster', $this->form(['name' => 'Gast', 'email' => 'kaputt', 'body' => '']));

        $this->assertResponseOk();
        $this->assertResponseContains('Please check your entries.');
        $this->assertResponseContains('value="Gast"');
        $this->assertSame(0, $this->Comments->find()->count());
    }

    /**
     * @return void
     */
    public function testBotsAreRefused(): void
    {
        $this->post('/blog/erster', $this->form(['name' => 'Bot', 'email' => 'bot@example.com', 'body' => 'Spam', SpamGuard::HONEYPOT => 'x']));
        $this->assertResponseOk();
        $this->assertResponseContains('Your comment could not be sent. Please send it again.');

        $this->post('/blog/erster', ['name' => 'Bot', 'email' => 'bot@example.com', 'body' => 'Spam', SpamGuard::TOKEN => SpamGuard::token()]);
        $this->assertResponseContains('Your comment could not be sent.', 'sent at once');

        $this->assertSame(0, $this->Comments->find()->count());
    }

    /**
     * @return void
     */
    public function testRateLimit(): void
    {
        Configure::write('Crier.comments.rate', ['count' => 1, 'minutes' => 10]);
        $this->post('/blog/erster', $this->form(['name' => 'Gast', 'email' => 'g@example.com', 'body' => 'Eins']));
        $this->assertRedirect();

        $this->post('/blog/erster', $this->form(['name' => 'Gast', 'email' => 'g@example.com', 'body' => 'Zwei']));
        $this->assertResponseOk();
        $this->assertResponseContains('You have written many comments just now.');
        $this->assertSame(1, $this->Comments->find()->count());
    }

    /**
     * @return void
     */
    public function testReply(): void
    {
        $top = $this->makeComment(['name' => 'Ann']);

        $this->get('/blog/erster?reply=' . $top->id);
        $this->assertResponseContains('Reply to Ann');
        $this->assertResponseContains('name="parent_id"');

        $this->post('/blog/erster', $this->form(['name' => 'Bob', 'email' => 'bob@example.com', 'body' => 'Antwort', 'parent_id' => $top->id]));
        $this->assertRedirect();
        $this->assertSame($top->id, $this->Comments->find()->where(['body' => 'Antwort'])->firstOrFail()->parent_id);

        $this->get('/blog/erster?reply=999');
        $this->assertResponseNotContains('Reply to');
    }

    /**
     * @return void
     */
    public function testClosed(): void
    {
        $this->makeComment(['body' => 'Alter Kommentar']);
        $this->Posts->updateAll(['comments_open' => false], ['id' => $this->ids['Erster']]);

        $this->get('/blog/erster');
        $this->assertResponseContains('Alter Kommentar');
        $this->assertResponseContains('Comments on this post are closed.');
        $this->assertResponseNotContains('id="comment-form"');
        $this->assertResponseNotContains('?reply=');

        $this->post('/blog/erster', $this->form(['name' => 'Gast', 'email' => 'g@example.com', 'body' => 'Trotzdem']));
        $this->assertResponseCode(403);
        $this->assertSame(1, $this->Comments->find()->count());
    }

    /**
     * @return void
     */
    public function testGuestsNotAllowed(): void
    {
        Configure::write('Crier.comments.guests', false);

        $this->get('/blog/erster');
        $this->assertResponseContains('Please sign in to write a comment.');
        $this->assertResponseNotContains('id="comment-form"');

        $this->post('/blog/erster', $this->form(['name' => 'Gast', 'email' => 'g@example.com', 'body' => 'Hallo']));
        $this->assertResponseCode(403);
    }

    /**
     * @return void
     */
    public function testCommentsOff(): void
    {
        $this->makeComment(['body' => 'Versteckt']);
        Configure::write('Crier.comments.enabled', false);

        $this->get('/blog/erster');
        $this->assertResponseOk();
        $this->assertResponseNotContains('crier-comments');
        $this->assertResponseNotContains('Versteckt');
    }
}
