<?php
declare(strict_types=1);

namespace Crier\Model\Table;

use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Cake\ORM\Table;
use Crier\Model\Entity\Autosave;

/**
 * Automatic saves of the post form (`Crier.autosave`): one per post and
 * person, replaced by each new automatic save and removed when the post
 * is saved or the save is discarded.
 *
 * @method \Crier\Model\Entity\Autosave saveOrFail(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @extends \Cake\ORM\Table<array{Timestamp: \Cake\ORM\Behavior\TimestampBehavior}, \Crier\Model\Entity\Autosave>
 */
class AutosavesTable extends Table
{
    /**
     * @param array<string, mixed> $config Config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('crier_autosaves');
        $this->setEntityClass(Autosave::class);
        $this->getSchema()->setColumnType('data', 'json');
        $this->addBehavior('Timestamp');
    }

    /**
     * Automatic saving is on (`Crier.autosave.enabled`).
     *
     * @return bool
     */
    public static function enabled(): bool
    {
        return (bool)Configure::read('Crier.autosave.enabled', true);
    }

    /**
     * The automatic save of a post by a person.
     *
     * @param int|null $postId Post; null for a new one
     * @param int|null $userId Account; null without accounts
     * @return \Crier\Model\Entity\Autosave|null
     */
    public function findFor(?int $postId, ?int $userId): ?Autosave
    {
        $autosave = $this->find()
            ->where($this->key($postId, $userId))
            ->orderByDesc('id')
            ->first();

        return $autosave instanceof Autosave ? $autosave : null;
    }

    /**
     * Keep the form as typed, replacing the earlier automatic save.
     *
     * @param int|null $postId Post; null for a new one
     * @param int|null $userId Account
     * @param array<string, mixed> $data Snapshot of the form
     * @return \Crier\Model\Entity\Autosave
     */
    public function store(?int $postId, ?int $userId, array $data): Autosave
    {
        $autosave = $this->findFor($postId, $userId);
        if ($autosave === null) {
            $autosave = $this->newEmptyEntity();
            $autosave->post_id = $postId;
            $autosave->user_id = $userId;
        }
        $autosave->data = $data;
        // Also when the data did not change: the time shows it was kept.
        $autosave->setDirty('modified');
        $autosave->modified = DateTime::now();
        $this->saveOrFail($autosave);
        $this->pruneOld();

        return $autosave;
    }

    /**
     * Remove the automatic save of a post by a person.
     *
     * @param int|null $postId Post; null for a new one
     * @param int|null $userId Account
     * @return int Rows removed
     */
    public function discard(?int $postId, ?int $userId): int
    {
        return $this->deleteAll($this->key($postId, $userId));
    }

    /**
     * Remove automatic saves older than `Crier.autosave.keepDays`.
     *
     * @return int Rows removed
     */
    public function pruneOld(): int
    {
        $days = (int)Configure::read('Crier.autosave.keepDays', 30);
        if ($days < 1) {
            return 0;
        }

        return $this->deleteAll(['modified <' => DateTime::now()->subDays($days)]);
    }

    /**
     * Conditions for a post and person; null matches IS NULL.
     *
     * @param int|null $postId Post
     * @param int|null $userId Account
     * @return array<string, mixed>
     */
    protected function key(?int $postId, ?int $userId): array
    {
        return [
            $postId === null ? 'post_id IS' : 'post_id' => $postId,
            $userId === null ? 'user_id IS' : 'user_id' => $userId,
        ];
    }
}
