<?php
declare(strict_types=1);

namespace Crier\Integration;

use ArrayAccess;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Http\ServerRequest;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Table;
use Throwable;

/**
 * The user accounts of the app (`Crier.users`, by default Crowd's users)
 * and the signed-in user of a request.
 */
class UserAccounts
{
    use LocatorAwareTrait;

    /**
     * The table of the accounts, or null without one.
     *
     * @return \Cake\ORM\Table|null
     */
    public function table(): ?Table
    {
        $name = Configure::read('Crier.users.table');
        if ($name === false) {
            return null;
        }
        if (!is_string($name) || $name === '') {
            if (!Plugins::uses(Plugins::CROWD)) {
                return null;
            }
            $name = 'Crowd.Users';
        }

        try {
            return $this->fetchTable($name);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Accounts for a select box: id => name.
     *
     * @return array<int|string, string>
     */
    public function options(): array
    {
        $table = $this->table();
        if ($table === null) {
            return [];
        }
        $title = $this->titleField($table);
        $key = $table->getPrimaryKey();
        $sort = $table->getDisplayField();
        if (!is_string($key) || !is_string($sort)) {
            return [];
        }

        try {
            /** @var array<int|string, string> */
            return $table->find('list', keyField: $key, valueField: $title)
                ->orderBy([$table->aliasField($sort) => 'ASC'])
                ->toArray();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Picture URLs of accounts by id, for authors without a picture of
     * their own: what the account entity's `avatarUrl()` gives (Crowd's
     * profile picture). Off with `Crier.users.picture` false. Accounts
     * without a picture are left out.
     *
     * With a `Profiles` association (Crowd) only active accounts whose
     * profile is public count: the picture is the person's to show, and
     * only the profile and the key are loaded. A profile table without a
     * `public` column gives none.
     *
     * @param list<int|string> $ids Account ids
     * @return array<int|string, string>
     */
    public function pictures(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(
            $ids,
            fn(int|string $id): bool => is_int($id) || ctype_digit($id),
        )));
        if ($ids === [] || Configure::read('Crier.users.picture') === false) {
            return [];
        }
        $table = $this->table();
        if ($table === null) {
            return [];
        }
        $key = $table->getPrimaryKey();
        if (!is_string($key)) {
            return [];
        }
        try {
            $query = $table->hasFinder('active') ? $table->find('active') : $table->find();
            $query->where([$table->aliasField($key) . ' IN' => $ids]);
            if ($table->hasAssociation('Profiles')) {
                $profiles = $table->getAssociation('Profiles');
                if (!$profiles->getTarget()->getSchema()->hasColumn('public')) {
                    return [];
                }
                $query->select([$table->aliasField($key)])
                    ->contain(['Profiles'])
                    ->select($profiles)
                    ->where([$profiles->aliasField('public') => true]);
            }
            $pictures = [];
            foreach ($query->all() as $account) {
                if (!method_exists($account, 'avatarUrl')) {
                    continue;
                }
                $url = $account->avatarUrl();
                if (is_string($url) && $url !== '') {
                    $pictures[$account->get($key)] = $url;
                }
            }

            return $pictures;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Id of the signed-in user, from the `identity` request attribute.
     *
     * @param \Cake\Http\ServerRequest $request Request
     * @return string|int|null
     */
    public static function id(ServerRequest $request): string|int|null
    {
        $identity = $request->getAttribute('identity');
        if (is_object($identity) && method_exists($identity, 'getIdentifier')) {
            $id = $identity->getIdentifier();

            return is_int($id) || (is_string($id) && $id !== '') ? $id : null;
        }

        return null;
    }

    /**
     * Name of the signed-in user for a new author: display name, name,
     * user name or e-mail address.
     *
     * @param \Cake\Http\ServerRequest $request Request
     * @return string|null
     */
    public static function name(ServerRequest $request): ?string
    {
        $value = static::field($request, ['display_name', 'name', 'username', 'email']);

        return $value !== null ? mb_substr($value, 0, 100) : null;
    }

    /**
     * E-mail address of the signed-in user, if the account has one.
     *
     * @param \Cake\Http\ServerRequest $request Request
     * @return string|null
     */
    public static function email(ServerRequest $request): ?string
    {
        $value = static::field($request, ['email']);

        return $value !== null && filter_var($value, FILTER_VALIDATE_EMAIL) !== false ? $value : null;
    }

    /**
     * The first non-empty of these fields of the signed-in user's account.
     *
     * @param \Cake\Http\ServerRequest $request Request
     * @param list<string> $fields Field names
     * @return string|null
     */
    protected static function field(ServerRequest $request, array $fields): ?string
    {
        $identity = $request->getAttribute('identity');
        $data = null;
        if (is_object($identity) && method_exists($identity, 'getOriginalData')) {
            $data = $identity->getOriginalData();
        }
        foreach ($fields as $field) {
            $value = null;
            if ($data instanceof EntityInterface) {
                $value = $data->get($field);
            } elseif (is_array($data) || $data instanceof ArrayAccess) {
                $value = $data[$field] ?? null;
            }
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    /**
     * @param \Cake\ORM\Table $table Accounts
     * @return string
     */
    protected function titleField(Table $table): string
    {
        $title = Configure::read('Crier.users.title');
        if (is_string($title) && $title !== '') {
            return $title;
        }
        if ($table->getRegistryAlias() === 'Crowd.Users') {
            return 'display_name';
        }
        $display = $table->getDisplayField();

        return is_string($display) ? $display : 'id';
    }
}
