<?php
declare(strict_types=1);

namespace Crier\Controller\Manage;

use Cake\Http\Response;
use Cake\ORM\Query\SelectQuery;
use Crier\Model\Entity\Post;
use Crier\Model\Enum\CommentStatus;
use Crier\Model\Table\CommentsTable;
use Croute\Attribute\Nav;
use function Cake\I18n\__d;
use function Cake\I18n\__dn;

/**
 * Comments: approve, mark as spam, edit and delete; one by one or several
 * at once. The list starts with the waiting ones.
 */
#[Nav(label: 'Comments', icon: 'chat-left-text', group: 'Blog', menu: 'admin', order: 15, domain: 'crier')]
class CommentsController extends AppController
{
    /**
     * @var \Crier\Model\Table\CommentsTable
     */
    protected CommentsTable $Comments;

    /**
     * @var array<string, mixed>
     */
    protected array $paginate = [
        'sortableFields' => ['Comments.created', 'Comments.name'],
        'order' => ['Comments.created' => 'desc', 'Comments.id' => 'desc'],
    ];

    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        /** @var \Crier\Model\Table\CommentsTable $comments */
        $comments = $this->fetchTable('Crier.Comments');
        $this->Comments = $comments;
    }

    /**
     * Filters: `status` (pending by default, `all` for every status), `post`
     * and the search text `q` (name, e-mail address or text).
     *
     * @return void
     */
    public function index(): void
    {
        $status = $this->statusFilter();
        $postId = $this->intQuery('post');
        $search = $this->searchText();

        $query = $this->Comments->find()
            ->contain(['Posts' => ['fields' => ['id', 'title', 'slug', 'status', 'published']]]);
        if ($postId !== null) {
            $query->where(['Comments.post_id' => $postId]);
        }
        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(['OR' => [
                'Comments.name LIKE' => $like,
                'Comments.email LIKE' => $like,
                'Comments.body LIKE' => $like,
            ]]);
        }
        $counts = $this->statusCounts((clone $query));
        if ($status !== null) {
            $query->where(['Comments.status' => $status->value]);
        }

        $post = $postId !== null ? $this->Comments->Posts->find()->where(['Posts.id' => $postId])->first() : null;
        $this->set('comments', $this->paginate($query));
        $this->set('filters', [
            'status' => $status !== null ? $status->value : 'all',
            'post' => $postId,
            'search' => $search,
        ]);
        $this->set('counts', $counts);
        $this->set('post', $post instanceof Post ? $post : null);
    }

    /**
     * @param string $id Comment
     * @return \Cake\Http\Response|null
     */
    public function edit(string $id): ?Response
    {
        $comment = $this->Comments->get($id, contain: ['Posts']);
        if ($this->request->is(['post', 'put', 'patch'])) {
            $data = (array)$this->request->getData();
            $this->Comments->patchEntity($comment, $data, ['fields' => ['name', 'email', 'body']]);
            $status = CommentStatus::tryFrom((string)($data['status'] ?? ''));
            if ($status !== null) {
                $comment->status = $status;
            }
            if ($this->Comments->save($comment, ['checkRules' => false])) {
                $this->Flash->success(__d('crier', 'The comment is saved.'));

                return $this->redirect($this->back());
            }
            $this->Flash->error(__d('crier', 'Please check your entries.'));
        }

        $this->set('comment', $comment);
        $this->set('back', $this->back());

        return null;
    }

    /**
     * @param string $id Comment
     * @return \Cake\Http\Response|null
     */
    public function approve(string $id): ?Response
    {
        return $this->changeStatus($id, CommentStatus::Approved, __d('crier', 'The comment is approved.'));
    }

    /**
     * Back to waiting: the comment is no longer shown.
     *
     * @param string $id Comment
     * @return \Cake\Http\Response|null
     */
    public function unapprove(string $id): ?Response
    {
        return $this->changeStatus($id, CommentStatus::Pending, __d('crier', 'The comment waits again.'));
    }

    /**
     * @param string $id Comment
     * @return \Cake\Http\Response|null
     */
    public function spam(string $id): ?Response
    {
        return $this->changeStatus($id, CommentStatus::Spam, __d('crier', 'The comment is marked as spam.'));
    }

    /**
     * @param string $id Comment
     * @return \Cake\Http\Response|null
     */
    public function delete(string $id): ?Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $comment = $this->Comments->get($id);
        $this->Comments->deleteOrFail($comment);
        $this->Flash->success(__d('crier', 'The comment is deleted.'));

        return $this->redirect($this->back());
    }

    /**
     * Several comments at once: `ids` and `do` (approve, unapprove, spam,
     * delete).
     *
     * @return \Cake\Http\Response|null
     */
    public function bulk(): ?Response
    {
        $this->request->allowMethod(['post']);
        $ids = array_values(array_unique(array_map('intval', array_filter(
            (array)$this->request->getData('ids'),
            fn($id): bool => is_scalar($id) && ctype_digit((string)$id),
        ))));
        $do = (string)$this->request->getData('do');
        $status = match ($do) {
            'approve' => CommentStatus::Approved,
            'unapprove' => CommentStatus::Pending,
            'spam' => CommentStatus::Spam,
            default => null,
        };
        if ($ids === [] || ($status === null && $do !== 'delete')) {
            $this->Flash->error(__d('crier', 'Choose comments and an action.'));

            return $this->redirect($this->back());
        }

        $done = 0;
        foreach ($this->Comments->find()->where(['Comments.id IN' => $ids])->all() as $comment) {
            if ($status === null) {
                $this->Comments->deleteOrFail($comment);
            } else {
                $this->Comments->setStatus($comment, $status);
            }
            $done++;
        }
        $this->Flash->success(__dn('crier', '{0} comment changed.', '{0} comments changed.', $done, $done));

        return $this->redirect($this->back());
    }

    /**
     * Delete all comments marked as spam.
     *
     * @return \Cake\Http\Response|null
     */
    public function emptySpam(): ?Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $count = $this->Comments->deleteAll(['status' => CommentStatus::Spam->value]);
        $this->Flash->success(__dn('crier', '{0} spam comment deleted.', '{0} spam comments deleted.', $count, $count));

        return $this->redirect(['action' => 'index', '?' => ['status' => CommentStatus::Spam->value]]);
    }

    /**
     * @param string $id Comment
     * @param \Crier\Model\Enum\CommentStatus $status New status
     * @param string $message Message on success
     * @return \Cake\Http\Response|null
     */
    protected function changeStatus(string $id, CommentStatus $status, string $message): ?Response
    {
        $this->request->allowMethod(['post', 'patch']);
        $comment = $this->Comments->get($id);
        $this->Comments->setStatus($comment, $status);
        $this->Flash->success($message);

        return $this->redirect($this->back());
    }

    /**
     * Where to go after an action: the list with the filters it had (sent
     * as `back`, only addresses of this list are taken).
     *
     * @return array<string, mixed>
     */
    protected function back(): array
    {
        $back = $this->request->getData('back') ?? $this->request->getQuery('back');
        $query = [];
        if (is_string($back)) {
            parse_str($back, $query);
        }
        $allowed = array_intersect_key($query, array_flip(['status', 'post', 'q', 'page', 'sort', 'direction']));
        $allowed = array_filter($allowed, fn($value): bool => is_string($value) && $value !== '');

        return ['action' => 'index', '?' => $allowed];
    }

    /**
     * @return \Crier\Model\Enum\CommentStatus|null Null for all
     */
    protected function statusFilter(): ?CommentStatus
    {
        $value = $this->request->getQuery('status');
        if ($value === 'all') {
            return null;
        }

        return CommentStatus::tryFrom(is_string($value) ? $value : '') ?? CommentStatus::Pending;
    }

    /**
     * Number of comments by status (and all), within the other filters.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Crier\Model\Entity\Comment> $query Filtered query
     * @return array<string, int>
     */
    protected function statusCounts(SelectQuery $query): array
    {
        $counts = ['all' => 0];
        foreach (CommentStatus::cases() as $case) {
            $counts[$case->value] = 0;
        }
        $rows = $query
            ->select(['status' => 'Comments.status', 'n' => $query->func()->count('*')], true)
            ->contain([], true)
            ->groupBy(['Comments.status'])
            ->disableHydration()
            ->all();
        foreach ($rows as $row) {
            $status = $row['status'] instanceof CommentStatus ? $row['status']->value : (string)$row['status'];
            $counts[$status] = (int)$row['n'];
            $counts['all'] += (int)$row['n'];
        }

        return $counts;
    }
}
