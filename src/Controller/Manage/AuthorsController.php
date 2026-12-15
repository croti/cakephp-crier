<?php
declare(strict_types=1);

namespace Crier\Controller\Manage;

use Cake\Http\Response;
use Crier\Integration\UserAccounts;
use Crier\Model\Entity\Author;
use Crier\Model\Table\AuthorsTable;
use Croute\Attribute\Nav;
use function Cake\I18n\__d;

/**
 * Authors: list, create, edit, delete. An author can be linked to a user
 * account (`Crier.users`), who then writes as this author.
 */
#[Nav(label: 'Authors', icon: 'person-badge', group: 'Blog', menu: 'admin', order: 40, domain: 'crier')]
class AuthorsController extends AppController
{
    protected AuthorsTable $Authors;

    /**
     * @var array<string, mixed>
     */
    protected array $paginate = [
        'sortableFields' => ['Authors.name', 'Authors.active'],
        'order' => ['Authors.name' => 'asc'],
    ];

    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        /** @var \Crier\Model\Table\AuthorsTable $authors */
        $authors = $this->fetchTable('Crier.Authors');
        $this->Authors = $authors;
    }

    /**
     * @return void
     */
    public function index(): void
    {
        $query = $this->Authors->find();
        $search = $this->searchText();
        if ($search !== '') {
            $query->where(['Authors.name LIKE' => '%' . $search . '%']);
        }
        /** @var \Crier\Model\Table\PostsTable $posts */
        $posts = $this->fetchTable('Crier.Posts');

        $this->set('authors', $this->paginate($query));
        $this->set('search', $search);
        $this->set('postCounts', $posts->countsBy('author_id'));
    }

    /**
     * @return \Cake\Http\Response|null
     */
    public function add(): ?Response
    {
        $author = $this->Authors->newEmptyEntity();
        $author->active = true;

        return $this->form($author);
    }

    /**
     * @param string $id Author id
     * @return \Cake\Http\Response|null
     */
    public function edit(string $id): ?Response
    {
        return $this->form($this->Authors->get($id));
    }

    /**
     * The author goes; the posts stay, without author.
     *
     * @param string $id Author id
     * @return \Cake\Http\Response|null
     */
    public function delete(string $id): ?Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $author = $this->Authors->get($id);
        $this->Authors->deleteOrFail($author);
        $this->Flash->success(__d('crier', 'The author "{0}" is deleted.', $author->name));

        return $this->redirect(['action' => 'index']);
    }

    /**
     * @param \Crier\Model\Entity\Author $author Author
     * @return \Cake\Http\Response|null
     */
    protected function form(Author $author): ?Response
    {
        $accounts = (new UserAccounts())->options();
        if ($this->request->is(['post', 'put', 'patch'])) {
            $data = (array)$this->request->getData();
            $author = $this->Authors->patchEntity($author, $data);
            if ($accounts !== [] && array_key_exists('user_id', $data)) {
                $userId = $data['user_id'];
                if ($userId === '' || $userId === null) {
                    $author->user_id = null;
                } elseif (is_scalar($userId) && array_key_exists((string)$userId, $accounts)) {
                    $author->user_id = (int)$userId;
                } else {
                    $author->setError('user_id', __d('crier', 'Choose one of the options.'));
                }
            }
            if ($this->Authors->save($author)) {
                $this->Flash->success(__d('crier', 'The author "{0}" is saved.', $author->name));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__d('crier', 'Please check your entries.'));
        }

        $this->set('author', $author);
        $this->set('accounts', $accounts);
        $this->render('form');

        return null;
    }
}
