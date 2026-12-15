<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Controller;

use Crier\Test\TestCase\Controller\Manage\ManageTestCase;

/**
 * A small blog for the tests of the public pages:
 *
 * - categories News > Releases, Hidden (inactive) > Inside, Events
 * - authors Erika (with bio), Max
 * - posts: "Erster" (Releases, Erika, tags PHP and Blog; 2026-11-03),
 *   "Zweiter" (News, Max, tag PHP; 2026-12-01), "Verborgen" (Hidden;
 *   2026-12-05), a draft and a post scheduled for 2999
 */
abstract class BlogTestCase extends ManageTestCase
{
    /**
     * @var array<string, int>
     */
    protected array $ids = [];

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $categories = $this->Posts->Categories;
        $tree = ['News' => null, 'Releases' => 'News', 'Hidden' => null, 'Inside' => 'Hidden', 'Events' => null];
        foreach ($tree as $name => $parent) {
            $this->ids[$name] = (int)$categories->saveOrFail($categories->newEntity([
                'name' => $name,
                'parent_id' => $parent === null ? null : $this->ids[$parent],
                'active' => $name !== 'Hidden',
                'description' => $name === 'News' ? 'Neues aus dem Projekt.' : null,
            ]))->id;
        }
        $authors = $this->Posts->Authors;
        $this->ids['Erika'] = (int)$authors->saveOrFail($authors->newEntity(['name' => 'Erika', 'bio' => 'Schreibt.']))->id;
        $this->ids['Max'] = (int)$authors->saveOrFail($authors->newEntity(['name' => 'Max']))->id;

        $this->ids['Erster'] = (int)$this->makePost([
            'title' => 'Erster', 'status' => 'published', 'published' => '2026-11-03 10:00:00',
            'category_id' => $this->ids['Releases'], 'author_id' => $this->ids['Erika'], 'tag_string' => 'PHP, Blog',
            'teaser' => 'Der erste Beitrag.', 'cover_image' => '/img/erster.jpg',
            'blocks' => [['type' => 'text', 'data' => ['html' => '<p>Inhalt <b>eins</b> & mehr</p>']]],
        ])->id;
        $this->ids['Zweiter'] = (int)$this->makePost([
            'title' => 'Zweiter', 'status' => 'published', 'published' => '2026-12-01 08:00:00',
            'category_id' => $this->ids['News'], 'author_id' => $this->ids['Max'], 'tag_string' => 'PHP',
            'blocks' => [['type' => 'text', 'data' => ['html' => '<p>Ohne Anriss, aber mit Text.</p>']]],
        ])->id;
        $this->ids['Verborgen'] = (int)$this->makePost([
            'title' => 'Verborgen', 'status' => 'published', 'published' => '2026-12-05 08:00:00',
            'category_id' => $this->ids['Inside'],
        ])->id;
        $this->makePost(['title' => 'Entwurf', 'category_id' => $this->ids['News'], 'tag_string' => 'Geheim']);
        $this->makePost(['title' => 'Zukunft', 'status' => 'published', 'published' => '2999-01-01 00:00:00']);
    }
}
