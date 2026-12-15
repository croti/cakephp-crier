<?php
declare(strict_types=1);

namespace Crier\Controller\Manage;

use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Utility\Hash;
use Crier\Block\BlockList;
use Croute\Attribute\Nav;

/**
 * Preview of unsaved blocks: the editor's preview button posts the whole
 * form here, into a new tab. Nothing is saved.
 */
#[Nav(hidden: true)]
class PreviewController extends AppController
{
    /**
     * The preview shows the blog's look, not the admin area.
     *
     * @var bool
     */
    protected bool $adminLayout = false;

    /**
     * The form posted here belongs to another action: its form protection
     * token cannot match.
     *
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        if ($this->components()->has('FormProtection')) {
            $component = $this->components()->get('FormProtection');
            $unlocked = (array)$component->getConfig('unlockedActions', []);
            $component->setConfig('unlockedActions', array_merge($unlocked, ['blocks']), false);
        }
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event Event
     * @return void
     */
    public function beforeRender(EventInterface $event): void
    {
        parent::beforeRender($event);

        $layout = Configure::read('Crier.preview.layout');
        if (is_string($layout) && $layout !== '') {
            $this->viewBuilder()->setLayout($layout);
        }
    }

    /**
     * The blocks of the posted form, rendered as on the page.
     *
     * The button sends the name of the blocks field as `_crier_preview`;
     * a `title` field, if posted, becomes the heading.
     *
     * @return void
     */
    public function blocks(): void
    {
        $this->request->allowMethod(['post', 'put', 'patch']);

        $field = $this->request->getData('_crier_preview');
        if (!is_string($field) || !preg_match('/^[A-Za-z0-9_]+(\.[A-Za-z0-9_]+)*$/', $field)) {
            $field = 'blocks';
        }
        $list = new BlockList();
        $blocks = $list->normalize(Hash::get((array)$this->request->getData(), $field));
        $title = $this->request->getData('title');

        $this->viewBuilder()->addHelper('Crier.Crier');
        $this->response = $this->response->withHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->set([
            'blocks' => $blocks,
            'errors' => $list->validate($blocks),
            'title' => is_string($title) ? trim($title) : '',
        ]);
    }
}
