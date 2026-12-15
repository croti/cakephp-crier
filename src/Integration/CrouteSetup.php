<?php
declare(strict_types=1);

namespace Crier\Integration;

use Cake\Core\Configure;
use function Cake\I18n\__d;

/**
 * Crier's data sources and menu group for Croute. Only adds what the app
 * has not configured itself; an app value of false removes a source.
 */
final class CrouteSetup
{
    /**
     * Data sources by handle.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function sources(): array
    {
        return [
            'crier_categories' => [
                'label' => __d('crier', 'Blog categories'),
                'table' => 'Crier.Categories',
                'title' => 'name',
                'url' => ['_name' => 'crier.category', 'slug' => '{slug}'],
                'conditions' => ['Categories.active' => true],
                'order' => ['Categories.lft' => 'ASC'],
                'tree' => true,
                'sortable' => ['name'],
                'description' => 'description',
            ],
            'crier_posts' => [
                'label' => __d('crier', 'Blog posts'),
                'table' => 'Crier.Posts',
                'finder' => 'published',
                'title' => 'title',
                'url' => ['_name' => 'crier.post', 'slug' => '{slug}'],
                'order' => ['Posts.published' => 'DESC'],
                'filterable' => ['category_id', 'author_id'],
                'sortable' => ['published', 'title'],
                'limit' => 50,
            ],
            'crier_tags' => [
                'label' => __d('crier', 'Blog tags'),
                'table' => 'Crier.Tags',
                'title' => 'name',
                'url' => ['_name' => 'crier.tag', 'slug' => '{slug}'],
                'order' => ['Tags.name' => 'ASC'],
                'sortable' => ['name'],
            ],
        ];
    }

    /**
     * Write the sources and the `Blog` group of automatic menus to
     * `Croute.sources` and `Croute.groups`.
     *
     * @return void
     */
    public static function apply(): void
    {
        $sources = (array)Configure::read('Croute.sources', []);
        foreach (self::sources() as $handle => $source) {
            if (!array_key_exists($handle, $sources)) {
                $sources[$handle] = $source;
            } elseif ($sources[$handle] === false) {
                unset($sources[$handle]);
            }
        }
        Configure::write('Croute.sources', $sources);

        if (Configure::read('Croute.groups.Blog') === null) {
            Configure::write('Croute.groups.Blog', ['label' => 'Blog', 'icon' => 'journal-text', 'order' => 20]);
        }
    }
}
