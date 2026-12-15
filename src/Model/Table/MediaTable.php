<?php
declare(strict_types=1);

namespace Crier\Model\Table;

use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use Crier\Media\MediaStorage;
use Crier\Media\UploadException;
use Crier\Model\Entity\Medium;
use Psr\Http\Message\UploadedFileInterface;
use function Cake\I18n\__d;

/**
 * The media library. Files are stored by `upload()` and removed with
 * their record.
 *
 * @method \Crier\Model\Entity\Medium newEmptyEntity()
 * @method \Crier\Model\Entity\Medium newEntity(array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \Crier\Model\Entity\Medium patchEntity(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \Crier\Model\Entity\Medium get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @extends \Cake\ORM\Table<array{Timestamp: \Cake\ORM\Behavior\TimestampBehavior}, \Crier\Model\Entity\Medium>
 */
class MediaTable extends Table
{
    protected ?MediaStorage $storage = null;

    /**
     * @param array<string, mixed> $config Config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('crier_media');
        $this->setDisplayField('name');
        $this->setEntityClass(Medium::class);
        $this->getSchema()->setColumnType('variants', 'json');

        $this->addBehavior('Timestamp');
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->requirePresence('name', 'create', __d('crier', 'This field is required.'))
            ->notBlank('name', __d('crier', 'This field is required.'))
            ->maxLength('name', 255, __d('crier', 'At most {0} characters.', 255))
            ->allowEmptyString('alt')
            ->maxLength('alt', 250, __d('crier', 'At most {0} characters.', 250));
    }

    /**
     * Stores an upload and saves its record. A refused upload gives an
     * unsaved entity with the reason as error of the field `file`.
     *
     * @param \Psr\Http\Message\UploadedFileInterface $file Upload
     * @param array<string, mixed> $data Further fields: `alt`
     * @return \Crier\Model\Entity\Medium
     */
    public function upload(UploadedFileInterface $file, array $data = []): Medium
    {
        try {
            $stored = $this->storage()->store($file);
        } catch (UploadException $e) {
            $medium = $this->newEmptyEntity();
            $medium->setError('file', ['upload' => $e->getMessage()]);

            return $medium;
        }

        $fields = ['name' => $stored['name']];
        if (isset($data['alt']) && is_string($data['alt'])) {
            $fields['alt'] = $data['alt'];
        }
        $medium = $this->newEntity($fields);
        $medium->patch([
            'path' => $stored['path'],
            'mime' => $stored['mime'],
            'filesize' => $stored['filesize'],
            'width' => $stored['width'],
            'height' => $stored['height'],
            'variants' => $stored['variants'],
        ], ['guard' => false]);
        if (!$this->save($medium)) {
            $this->storage()->delete($medium->paths());
        }

        return $medium;
    }

    /**
     * The files go with the record.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @param \ArrayObject<string, mixed> $options Options
     * @return void
     */
    public function afterDeleteCommit(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        if ($entity instanceof Medium && is_string($entity->get('path'))) {
            $this->storage()->delete($entity->paths());
        }
    }

    /**
     * Images whose name or alternative text contain a text.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Crier\Model\Entity\Medium> $query Query
     * @param string $text Search text
     * @return \Cake\ORM\Query\SelectQuery<\Crier\Model\Entity\Medium>
     */
    public function findSearch(SelectQuery $query, string $text = ''): SelectQuery
    {
        $text = trim($text);
        if ($text === '') {
            return $query;
        }
        $like = '%' . $text . '%';

        return $query->where(['OR' => ['Media.name LIKE' => $like, 'Media.alt LIKE' => $like]]);
    }

    /**
     * The storage of the files; by default from `Crier.media`.
     *
     * @param \Crier\Media\MediaStorage|null $storage Storage to use from now on
     * @return \Crier\Media\MediaStorage
     */
    public function storage(?MediaStorage $storage = null): MediaStorage
    {
        if ($storage !== null) {
            $this->storage = $storage;
        }

        return $this->storage ?? MediaStorage::fromConfig();
    }
}
