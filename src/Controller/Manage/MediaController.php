<?php
declare(strict_types=1);

namespace Crier\Controller\Manage;

use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Http\Response;
use Crier\Model\Entity\Medium;
use Crier\Model\Table\MediaTable;
use Croute\Attribute\Nav;
use Psr\Http\Message\UploadedFileInterface;
use function Cake\I18n\__d;

/**
 * The media library: list, upload, edit the texts, delete. `browse` and
 * `upload` answer the editor's dialog in JSON.
 */
#[Nav(label: 'Media', icon: 'images', group: 'Blog', menu: 'admin', order: 50, domain: 'crier')]
class MediaController extends AppController
{
    protected MediaTable $Media;

    /**
     * @var array<string, mixed>
     */
    protected array $paginate = [
        'sortableFields' => [],
        'order' => ['Media.created' => 'desc', 'Media.id' => 'desc'],
    ];

    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        /** @var \Crier\Model\Table\MediaTable $media */
        $media = $this->fetchTable('Crier.Media');
        $this->Media = $media;
        $this->paginate['limit'] = (int)Configure::read('Crier.media.limit', 24);
    }

    /**
     * The JSON upload sends a file without form tokens.
     *
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event Event
     * @return void
     */
    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);
        if ($this->components()->has('FormProtection')) {
            $this->components()->get('FormProtection')->setConfig('unlockedActions', ['upload']);
        }
    }

    /**
     * @return void
     */
    public function index(): void
    {
        $search = $this->searchText();
        $this->set('media', $this->paginate($this->Media->find('search', text: $search)));
        $this->set('search', $search);
        $this->set('accept', implode(',', array_keys((array)Configure::read('Crier.media.types', []))));
    }

    /**
     * Uploads from the library page: one or more files in `files`.
     *
     * @return \Cake\Http\Response|null
     */
    public function add(): ?Response
    {
        $this->request->allowMethod(['post']);
        $files = $this->request->getUploadedFiles()['files'] ?? [];
        $files = $files instanceof UploadedFileInterface ? [$files] : (is_array($files) ? $files : []);

        $saved = 0;
        $errors = [];
        foreach ($files as $file) {
            if (!$file instanceof UploadedFileInterface || $file->getError() === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $medium = $this->Media->upload($file);
            if ($medium->isNew()) {
                $errors[] = $this->uploadError($medium, (string)$file->getClientFilename());
            } else {
                $saved++;
            }
        }
        if ($saved === 0 && $errors === []) {
            $errors[] = __d('crier', 'Choose a file.');
        }
        if ($saved > 0) {
            $this->Flash->success(__d(
                'crier',
                '{0,plural,=1{One image is uploaded.} other{# images are uploaded.}}',
                $saved,
            ));
        }
        foreach ($errors as $error) {
            $this->Flash->error($error);
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Upload from the editor: one file in `file`; answers with the image
     * or, with status 422, the reason.
     *
     * @return \Cake\Http\Response
     */
    public function upload(): Response
    {
        $this->request->allowMethod(['post']);
        $file = $this->request->getUploadedFile('file');
        if (!$file instanceof UploadedFileInterface) {
            return $this->json(['message' => __d('crier', 'Choose a file.')], 422);
        }
        $alt = $this->request->getData('alt');
        $medium = $this->Media->upload($file, is_string($alt) ? ['alt' => $alt] : []);
        if ($medium->isNew()) {
            return $this->json(['message' => $this->uploadError($medium, (string)$file->getClientFilename())], 422);
        }

        return $this->json(['item' => $this->item($medium)], 201);
    }

    /**
     * Images for the editor's dialog: `q` searches, `page` pages.
     *
     * @return \Cake\Http\Response
     */
    public function browse(): Response
    {
        $limit = (int)Configure::read('Crier.media.limit', 24);
        $page = max(1, $this->intQuery('page') ?? 1);
        $media = $this->Media->find('search', text: $this->searchText())
            ->orderBy(['Media.created' => 'DESC', 'Media.id' => 'DESC'])
            ->limit($limit + 1)
            ->offset(($page - 1) * $limit)
            ->all()
            ->toList();

        return $this->json([
            'items' => array_map($this->item(...), array_slice($media, 0, $limit)),
            'more' => count($media) > $limit,
        ]);
    }

    /**
     * Name and alternative text.
     *
     * @param string $id Image id
     * @return \Cake\Http\Response|null
     */
    public function edit(string $id): ?Response
    {
        $this->request->allowMethod(['get', 'post', 'put', 'patch']);
        $medium = $this->Media->get($id);
        if ($this->request->is(['post', 'put', 'patch'])) {
            $data = (array)$this->request->getData();
            $medium = $this->Media->patchEntity($medium, $data, ['fields' => ['name', 'alt']]);
            if ($this->Media->save($medium)) {
                $this->Flash->success(__d('crier', 'The image "{0}" is saved.', $medium->name));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__d('crier', 'Please check your entries.'));
        }
        $this->set('medium', $medium);

        return null;
    }

    /**
     * The record and its files go.
     *
     * @param string $id Image id
     * @return \Cake\Http\Response|null
     */
    public function delete(string $id): ?Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $medium = $this->Media->get($id);
        $this->Media->deleteOrFail($medium);
        $this->Flash->success(__d('crier', 'The image "{0}" is deleted.', $medium->name));

        return $this->redirect(['action' => 'index']);
    }

    /**
     * An image for the editor.
     *
     * @param \Crier\Model\Entity\Medium $medium Image
     * @return array<string, mixed>
     */
    protected function item(Medium $medium): array
    {
        return [
            'id' => $medium->id,
            'name' => $medium->name,
            'alt' => (string)$medium->alt,
            'url' => $medium->displayUrl(),
            'thumb' => $medium->thumbUrl(),
            'width' => $medium->width,
            'height' => $medium->height,
        ];
    }

    /**
     * The reason an upload was refused, with the file name.
     *
     * @param \Crier\Model\Entity\Medium $medium Unsaved image
     * @param string $name File name
     * @return string
     */
    protected function uploadError(Medium $medium, string $name): string
    {
        $errors = $medium->getErrors();
        $first = $errors['file'] ?? reset($errors);
        $message = is_array($first) ? (string)reset($first) : __d('crier', 'The upload failed. Please try again.');

        return $name !== '' ? $name . ': ' . $message : $message;
    }

    /**
     * @param array<string, mixed> $data Data
     * @param int $status HTTP status
     * @return \Cake\Http\Response
     */
    protected function json(array $data, int $status = 200): Response
    {
        return $this->response
            ->withStatus($status)
            ->withType('json')
            ->withStringBody((string)json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
