<?php
declare(strict_types=1);

namespace Crier\Integration;

use Cake\ORM\Locator\LocatorAwareTrait;
use Crier\CrierPlugin;
use Crowd\Model\Entity\Role;
use Crowd\Model\Table\PermissionsTable;
use RuntimeException;
use function Cake\I18n\__d;

/**
 * Crowd roles for the blog:
 *
 * - `author` writes, edits and deletes their own posts (as their own
 *   author) and uploads images;
 * - `editor` works on all posts and on categories, tags, authors and the
 *   media library.
 *
 * Roles that exist keep their name and other permissions; missing
 * permissions are added.
 */
class CrowdRoles
{
    use LocatorAwareTrait;

    /**
     * Permissions by role alias: resource (with the configured prefix,
     * e.g. `Crier.Manage/Posts`) => actions.
     *
     * @return array<string, array<string, list<string>>>
     */
    public static function permissions(): array
    {
        $p = 'Crier.' . CrierPlugin::prefix() . '/';

        return [
            'author' => [
                $p . 'Posts' => ['index', 'add', 'edit', 'delete', 'revisions', 'compare', 'restore'],
                $p . 'Preview' => ['*'],
                $p . 'Media' => ['index', 'add', 'upload', 'browse'],
            ],
            'editor' => [
                $p . 'Posts' => ['*'],
                $p . 'Comments' => ['*'],
                $p . 'Categories' => ['*'],
                $p . 'Tags' => ['*'],
                $p . 'Authors' => ['*'],
                $p . 'Media' => ['*'],
                $p . 'Preview' => ['*'],
            ],
        ];
    }

    /**
     * Names and descriptions of new roles.
     *
     * @return array<string, array{name: string, description: string}>
     */
    public static function labels(): array
    {
        return [
            'author' => [
                'name' => __d('crier', 'Author'),
                'description' => __d('crier', 'Writes blog posts and edits their own.'),
            ],
            'editor' => [
                'name' => __d('crier', 'Editor'),
                'description' => __d('crier', 'Edits all blog posts, comments, categories, tags, authors and media.'),
            ],
        ];
    }

    /**
     * Create the roles and add their permissions.
     *
     * @return array<string, array{created: bool, added: int}> By alias; `created`
     *   false: a role of that alias existed and was extended
     * @throws \RuntimeException When a role cannot be saved
     */
    public function apply(): array
    {
        /** @var \Crowd\Model\Table\PermissionsTable $permissions */
        $permissions = $this->fetchTable('Crowd.Permissions');
        $roles = $permissions->Roles;
        $labels = static::labels();
        $result = [];
        foreach (static::permissions() as $alias => $grants) {
            $role = $roles->find()->where(['alias' => $alias])->first();
            $created = false;
            if (!$role instanceof Role) {
                $role = $roles->newEntity(['alias' => $alias] + $labels[$alias]);
                if (!$roles->save($role)) {
                    throw new RuntimeException(sprintf('The role %s could not be saved.', $alias));
                }
                $created = true;
            }
            $result[$alias] = ['created' => $created, 'added' => $this->grant($permissions, $role->id, $grants)];
        }

        return $result;
    }

    /**
     * @param \Crowd\Model\Table\PermissionsTable $permissions Permissions
     * @param int $roleId Role
     * @param array<string, list<string>> $grants Resource => actions
     * @return int Permissions added
     */
    protected function grant(PermissionsTable $permissions, int $roleId, array $grants): int
    {
        $added = 0;
        foreach ($grants as $resource => $actions) {
            foreach ($actions as $action) {
                $conditions = ['role_id' => $roleId, 'resource' => $resource, 'action' => $action];
                if (!$permissions->exists($conditions)) {
                    $permissions->allow($roleId, $resource, $action);
                    $added++;
                }
            }
        }

        return $added;
    }
}
