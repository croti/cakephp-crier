<?php
declare(strict_types=1);

namespace Crier\Model\Table;

use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Cake\ORM\Table;
use Crier\Model\Entity\Post;
use Crier\Model\Entity\Revision;
use Crier\Revision\Differ;
use Crier\Revision\Snapshot;

/**
 * Saved versions of posts. `PostsTable` records one after every save
 * (see `Crier.revisions`): saves of the same person within a few minutes
 * become one version, saves without a change none.
 *
 * @method \Crier\Model\Entity\Revision get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \Crier\Model\Entity\Revision saveOrFail(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @property \Cake\ORM\Association\BelongsTo<\Crier\Model\Table\PostsTable> $Posts
 * @extends \Cake\ORM\Table<array{Timestamp: \Cake\ORM\Behavior\TimestampBehavior}, \Crier\Model\Entity\Revision>
 */
class RevisionsTable extends Table
{
    /**
     * @param array<string, mixed> $config Config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('crier_revisions');
        $this->setEntityClass(Revision::class);
        $this->getSchema()->setColumnType('data', 'json');
        $this->getSchema()->setColumnType('changes', 'json');

        $this->addBehavior('Timestamp');
        $this->belongsTo('Posts', [
            'className' => 'Crier.Posts',
            'foreignKey' => 'post_id',
            'joinType' => 'INNER',
        ]);
    }

    /**
     * Versions are on (`Crier.revisions.enabled`).
     *
     * @return bool
     */
    public static function enabled(): bool
    {
        return (bool)Configure::read('Crier.revisions.enabled', true);
    }

    /**
     * Record the post as it is now.
     *
     * @param \Crier\Model\Entity\Post $post Saved post with its tags
     * @param array{id?: int|null, name?: string|null}|null $user Who saved it
     * @param bool $merge Whether it may be merged into the newest version
     * @param int|null $restored Id of the version that was restored
     * @return \Crier\Model\Entity\Revision|null Null when nothing changed
     */
    public function record(Post $post, ?array $user = null, bool $merge = true, ?int $restored = null): ?Revision
    {
        $snapshot = Snapshot::of($post);
        $userId = $user['id'] ?? null;
        $latest = $this->latest($post->id);
        if ($latest !== null && $latest->data == $snapshot) {
            return null;
        }

        $differ = new Differ();
        if ($merge && $latest !== null && $this->mergeable($latest, $userId)) {
            $previous = $this->find()
                ->where(['post_id' => $post->id, 'id <' => $latest->id])
                ->orderByDesc('id')
                ->first();
            $previousData = $previous instanceof Revision ? $previous->data : null;
            if ($previousData !== null && $previousData == $snapshot) {
                // Back to the state before: the merged version is not needed.
                $this->delete($latest);

                return null;
            }
            $latest->data = $snapshot;
            $latest->changes = $differ->changes($previousData, $snapshot);

            return $this->saveOrFail($latest);
        }

        $changes = $differ->changes($latest?->data, $snapshot);
        if ($restored !== null) {
            $changes['restored'] = $restored;
        }
        $revision = $this->newEmptyEntity();
        $revision->post_id = $post->id;
        $revision->user_id = $userId;
        $revision->user_name = isset($user['name']) ? mb_substr((string)$user['name'], 0, 100) : null;
        $revision->data = $snapshot;
        $revision->changes = $changes;
        $this->saveOrFail($revision);
        $this->prune($post->id);

        return $revision;
    }

    /**
     * @param int $postId Post
     * @return \Crier\Model\Entity\Revision|null
     */
    public function latest(int $postId): ?Revision
    {
        $revision = $this->find()->where(['post_id' => $postId])->orderByDesc('id')->first();

        return $revision instanceof Revision ? $revision : null;
    }

    /**
     * The version before this one, if any.
     *
     * @param \Crier\Model\Entity\Revision $revision Version
     * @return \Crier\Model\Entity\Revision|null
     */
    public function previous(Revision $revision): ?Revision
    {
        $previous = $this->find()
            ->where(['post_id' => $revision->post_id, 'id <' => $revision->id])
            ->orderByDesc('id')
            ->first();

        return $previous instanceof Revision ? $previous : null;
    }

    /**
     * Delete the oldest versions of a post beyond `Crier.revisions.keep`.
     *
     * @param int $postId Post
     * @return int Deleted versions
     */
    public function prune(int $postId): int
    {
        $keep = Configure::read('Crier.revisions.keep');
        if (!is_int($keep) || $keep < 1) {
            return 0;
        }
        $kept = $this->find()
            ->select(['id'])
            ->where(['post_id' => $postId])
            ->orderByDesc('id')
            ->limit($keep)
            ->all()
            ->extract('id')
            ->toList();
        if ($kept === []) {
            return 0;
        }

        return $this->deleteAll(['post_id' => $postId, 'id NOT IN' => $kept]);
    }

    /**
     * Delete versions older than a number of days, keeping the newest of
     * each post.
     *
     * @param int $days Age in days
     * @return int Deleted versions
     */
    public function pruneOlderThan(int $days): int
    {
        $newest = $this->find()
            ->select(['newest' => $this->find()->func()->max('id')])
            ->groupBy(['post_id']);
        $ids = $this->find()
            ->select(['id'])
            ->where(['created <' => DateTime::now()->subDays(max(0, $days)), 'id NOT IN' => $newest])
            ->all()
            ->extract('id')
            ->toList();

        return $ids === [] ? 0 : $this->deleteAll(['id IN' => $ids]);
    }

    /**
     * Whether a save of this user may go into the newest version.
     *
     * @param \Crier\Model\Entity\Revision $latest Newest version
     * @param int|null $userId Who saves now
     * @return bool
     */
    protected function mergeable(Revision $latest, ?int $userId): bool
    {
        $minutes = (int)Configure::read('Crier.revisions.mergeMinutes', 10);
        if (
            $minutes < 1 || $latest->user_id !== $userId || !empty($latest->changes['restored'])
            || !empty($latest->changes['created'])
        ) {
            return false;
        }
        $last = $latest->modified ?? $latest->created;

        return $last !== null && $last->addMinutes($minutes)->greaterThan(DateTime::now());
    }
}
