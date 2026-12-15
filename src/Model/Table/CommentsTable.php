<?php
declare(strict_types=1);

namespace Crier\Model\Table;

use ArrayObject;
use Cake\Database\Type\EnumType;
use Cake\Event\EventInterface;
use Cake\I18n\DateTime;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use Crier\Comment\CommentConfig;
use Crier\Model\Entity\Comment;
use Crier\Model\Entity\Post;
use Crier\Model\Enum\CommentStatus;
use function Cake\I18n\__d;

/**
 * Comments on posts. Visitors see only approved ones; a reply answers a
 * comment of the same post and gets no replies itself.
 *
 * @method \Crier\Model\Entity\Comment newEmptyEntity()
 * @method \Crier\Model\Entity\Comment newEntity(array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \Crier\Model\Entity\Comment get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \Crier\Model\Entity\Comment patchEntity(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \Crier\Model\Entity\Comment saveOrFail(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @property \Cake\ORM\Association\BelongsTo<\Crier\Model\Table\PostsTable> $Posts
 * @property \Cake\ORM\Association\BelongsTo<\Crier\Model\Table\CommentsTable> $ParentComments
 * @property \Cake\ORM\Association\HasMany<\Crier\Model\Table\CommentsTable> $Replies
 * @extends \Cake\ORM\Table<array{Timestamp: \Cake\ORM\Behavior\TimestampBehavior}, \Crier\Model\Entity\Comment>
 */
class CommentsTable extends Table
{
    /**
     * @param array<string, mixed> $config Config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('crier_comments');
        $this->setDisplayField('name');
        $this->setEntityClass(Comment::class);
        $this->getSchema()->setColumnType('status', EnumType::from(CommentStatus::class));

        $this->addBehavior('Timestamp');

        $this->belongsTo('Posts', [
            'className' => 'Crier.Posts',
            'foreignKey' => 'post_id',
            'joinType' => 'INNER',
        ]);
        $this->belongsTo('ParentComments', [
            'className' => 'Crier.Comments',
            'foreignKey' => 'parent_id',
        ]);
        $this->hasMany('Replies', [
            'className' => 'Crier.Comments',
            'foreignKey' => 'parent_id',
            'dependent' => true,
        ]);
    }

    /**
     * Name and text are required, the e-mail address is checked if given.
     *
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        $max = CommentConfig::maxLength();

        return $validator
            ->requirePresence('name', 'create', __d('crier', 'This field is required.'))
            ->notBlank('name', __d('crier', 'This field is required.'))
            ->maxLength('name', 100, __d('crier', 'At most {0} characters.', 100))
            ->allowEmptyString('email')
            ->email('email', false, __d('crier', 'Enter an e-mail address.'))
            ->maxLength('email', 254, __d('crier', 'At most {0} characters.', 254))
            ->requirePresence('body', 'create', __d('crier', 'This field is required.'))
            ->notBlank('body', __d('crier', 'This field is required.'))
            ->maxLength('body', $max, __d('crier', 'At most {0} characters.', $max))
            ->allowEmptyString('parent_id')
            ->integer('parent_id');
    }

    /**
     * Guests also give their e-mail address (it is not shown).
     *
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationGuest(Validator $validator): Validator
    {
        return $this->validationDefault($validator)
            ->requirePresence('email', 'create', __d('crier', 'This field is required.'))
            ->notEmptyString('email', __d('crier', 'This field is required.'));
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->existsIn('post_id', 'Posts'));
        $rules->add(function (Comment $comment): bool {
            if ($comment->parent_id === null) {
                return true;
            }
            if (!CommentConfig::replies()) {
                return false;
            }

            return $this->exists([
                'id' => $comment->parent_id,
                'post_id' => $comment->post_id,
                'parent_id IS' => null,
                'status' => CommentStatus::Approved->value,
            ]);
        }, 'parent', [
            'errorField' => 'parent_id',
            'message' => __d('crier', 'This comment cannot be answered.'),
        ]);

        return $rules;
    }

    /**
     * Trim what was entered; e-mail addresses in lower case.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \ArrayObject<string, mixed> $data Request data
     * @param \ArrayObject<string, mixed> $options Options
     * @return void
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $data, ArrayObject $options): void
    {
        foreach (['name', 'email', 'body'] as $field) {
            if (isset($data[$field]) && is_string($data[$field])) {
                $data[$field] = trim($data[$field]);
            }
        }
        if (isset($data['email']) && is_string($data['email'])) {
            $data['email'] = mb_strtolower($data['email']);
        }
        if (isset($data['body']) && is_string($data['body'])) {
            // At most two empty lines in a row.
            $data['body'] = (string)preg_replace("/(\r?\n){3,}/", "\n\n", $data['body']);
        }
    }

    /**
     * @param \Cake\ORM\Query\SelectQuery<\Crier\Model\Entity\Comment> $query Query
     * @return \Cake\ORM\Query\SelectQuery<\Crier\Model\Entity\Comment>
     */
    public function findApproved(SelectQuery $query): SelectQuery
    {
        return $query->where([$this->aliasField('status') => CommentStatus::Approved->value]);
    }

    /**
     * The approved comments of a post, oldest first, each with its approved
     * replies (`replies`).
     *
     * @param \Crier\Model\Entity\Post $post Post
     * @return list<\Crier\Model\Entity\Comment>
     */
    public function thread(Post $post): array
    {
        $comments = $this->find('approved')
            ->where(['Comments.post_id' => $post->id])
            ->orderBy(['Comments.created' => 'ASC', 'Comments.id' => 'ASC'])
            ->all()
            ->toList();

        $top = [];
        $replies = [];
        foreach ($comments as $comment) {
            if ($comment->parent_id === null) {
                $comment->replies = [];
                $top[$comment->id] = $comment;
            } else {
                $replies[] = $comment;
            }
        }
        foreach ($replies as $reply) {
            if (isset($top[$reply->parent_id])) {
                $top[$reply->parent_id]->replies[] = $reply;
            }
        }
        foreach ($top as $comment) {
            $comment->clean();
        }

        return array_values($top);
    }

    /**
     * @param \Crier\Model\Entity\Post $post Post
     * @return int Approved comments of the post
     */
    public function countFor(Post $post): int
    {
        return $this->find('approved')->where(['Comments.post_id' => $post->id])->count();
    }

    /**
     * The status a new comment gets, by `Crier.comments.moderation`:
     * with `first`, writers who had a comment approved before (same account
     * or e-mail address) skip the waiting.
     *
     * @param \Crier\Model\Entity\Comment $comment New comment
     * @return \Crier\Model\Enum\CommentStatus
     */
    public function statusFor(Comment $comment): CommentStatus
    {
        $moderation = CommentConfig::moderation();
        if ($moderation === CommentConfig::MODERATE_NONE) {
            return CommentStatus::Approved;
        }
        if ($moderation === CommentConfig::MODERATE_ALL) {
            return CommentStatus::Pending;
        }

        return $this->isKnown($comment->user_id, $comment->email) ? CommentStatus::Approved : CommentStatus::Pending;
    }

    /**
     * Whether the account or e-mail address has an approved comment.
     *
     * @param int|null $userId Account
     * @param string|null $email E-mail address
     * @return bool
     */
    public function isKnown(?int $userId, ?string $email): bool
    {
        $or = [];
        if ($userId !== null) {
            $or['user_id'] = $userId;
        }
        if ($email !== null && $email !== '') {
            $or['email'] = mb_strtolower($email);
        }
        if ($or === []) {
            return false;
        }

        return $this->exists(['status' => CommentStatus::Approved->value, 'OR' => $or]);
    }

    /**
     * Whether an address wrote too often lately (`Crier.comments.rate`).
     *
     * @param string $ipHash Hash of the address
     * @param \Cake\I18n\DateTime|null $now Now, for tests
     * @return bool
     */
    public function tooMany(string $ipHash, ?DateTime $now = null): bool
    {
        $rate = CommentConfig::rate();
        if ($rate['count'] === 0) {
            return false;
        }
        $since = ($now ?? DateTime::now())->subMinutes($rate['minutes']);

        return $this->find()->where(['ip_hash' => $ipHash, 'created >=' => $since])->count() >= $rate['count'];
    }

    /**
     * @return int Comments waiting for approval
     */
    public function pendingCount(): int
    {
        return $this->find()->where(['status' => CommentStatus::Pending->value])->count();
    }

    /**
     * Set the status of a comment.
     *
     * @param \Crier\Model\Entity\Comment $comment Comment
     * @param \Crier\Model\Enum\CommentStatus $status New status
     * @return \Crier\Model\Entity\Comment
     */
    public function setStatus(Comment $comment, CommentStatus $status): Comment
    {
        $comment->status = $status;

        return $this->saveOrFail($comment, ['checkRules' => false]);
    }
}
