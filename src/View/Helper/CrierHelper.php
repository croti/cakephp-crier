<?php
declare(strict_types=1);

namespace Crier\View\Helper;

use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\View\Helper;
use Crier\Block\BlockList;
use Crier\Block\BlockRegistry;
use Crier\Block\ContainerBlockInterface;
use Crier\Integration\Plugins;
use Crier\Integration\UserAccounts;
use Crier\Model\Entity\Author;
use Crier\Model\Entity\Category;
use Crier\Model\Entity\Post;
use Crier\Model\Entity\Revision;
use Crier\Model\Entity\Tag;
use Crier\Model\Table\AutosavesTable;
use Crier\Revision\Snapshot;
use Crier\Routing\AppPath;
use Crier\Routing\BlogUrl;
use Crowd\View\Helper\UserHelper;
use IntlDateFormatter;
use function Cake\Core\h;
use function Cake\I18n\__d;
use function Cake\I18n\__dn;

/**
 * Blog output: stored blocks, links to the blog pages, short texts and the
 * tags for search engines.
 *
 *     echo $this->Crier->blocks($post->blocks);
 *     echo $this->Html->link($post->title, $this->Crier->postUrl($post));
 *
 * (Not called `Blocks`: a view's `$this->Blocks` holds its view blocks.)
 *
 * A block uses the element `crier/blocks/<type>` when one exists, so an
 * app or theme can shape each type (`templates/plugin/Crier/element/crier/blocks/image.php`
 * in the app). The element gets `$block` (the block type), `$data`, `$id`
 * and `$type`. Without an element the block's own HTML is used.
 *
 * The blocks in columns go through their elements as well; an element
 * `crier/blocks/columns` replaces the columns with their blocks.
 *
 * Blocks are rendered as stored: they were cleaned when saved.
 *
 * @property \Cake\View\Helper\HtmlHelper $Html
 * @extends \Cake\View\Helper<\Cake\View\View>
 */
class CrierHelper extends Helper
{
    use LocatorAwareTrait;

    /**
     * @var array<string>
     */
    protected array $helpers = ['Html'];

    /**
     * Whether the stylesheet was added.
     */
    protected bool $assetsAdded = false;

    /**
     * Whether the tag input's assets were added.
     */
    protected bool $tagAssetsAdded = false;

    /**
     * Whether the autosave script was added.
     *
     * @var bool
     */
    protected bool $autosaveAssetsAdded = false;

    /**
     * Pictures of user accounts already looked up: id => URL or null.
     *
     * @var array<int|string, string|null>
     */
    protected array $accountPictures = [];

    /**
     * @var array<string, mixed>
     */
    protected array $_defaultConfig = [
        // Block types: null for `Crier.blocks`, else name => class.
        'blocks' => null,
        // Element path prefix.
        'element' => 'Crier.crier/blocks/',
    ];

    protected ?BlockRegistry $registry = null;

    /**
     * @param mixed $blocks Stored blocks (list or JSON)
     * @return string
     */
    public function blocks(mixed $blocks): string
    {
        if (is_string($blocks)) {
            $blocks = json_decode($blocks, true);
        }
        if (!is_array($blocks)) {
            return '';
        }

        $registry = $this->registry();
        $view = $this->getView();
        $prefix = (string)$this->getConfig('element');
        $out = [];
        foreach ($blocks as $block) {
            if (!is_array($block) || !is_string($block['type'] ?? null) || !$registry->has($block['type'])) {
                continue;
            }
            $type = $block['type'];
            $data = is_array($block['data'] ?? null) ? $block['data'] : [];
            $blockType = $registry->get($type);
            if ($view->elementExists($prefix . $type)) {
                $out[] = $view->element($prefix . $type, [
                    'block' => $blockType,
                    'data' => $data,
                    'id' => is_string($block['id'] ?? null) ? $block['id'] : '',
                    'type' => $type,
                ]);
            } elseif ($blockType instanceof ContainerBlockInterface) {
                // The blocks inside through their elements, too.
                $out[] = $blockType->wrap($data, array_map(
                    fn(array $blocks): string => $this->blocks($blocks),
                    $blockType->slots($data),
                ));
            } else {
                $out[] = $blockType->html($data);
            }
        }

        return implode("\n", array_filter($out, fn(string $html): bool => trim($html) !== ''));
    }

    /**
     * Plain text of stored blocks, e.g. for a meta description.
     *
     * @param mixed $blocks Stored blocks (list or JSON)
     * @return string
     */
    public function blocksText(mixed $blocks): string
    {
        $list = new BlockList($this->registry());

        return $list->text($list->normalize($blocks));
    }

    /**
     * @param \Crier\Model\Entity\Post $post Post
     * @param bool $full With scheme and host
     * @return string|null Null when the blog has no routes
     */
    public function postUrl(Post $post, bool $full = false): ?string
    {
        return BlogUrl::post($post, $full);
    }

    /**
     * @param \Crier\Model\Entity\Category $category Category
     * @return string|null
     */
    public function categoryUrl(Category $category): ?string
    {
        return BlogUrl::category($category);
    }

    /**
     * The post's category, if it is shown on the blog. The blog pages set
     * `crierVisibleCategories`; elsewhere every category counts as shown.
     *
     * @param \Crier\Model\Entity\Post $post Post with its category
     * @return \Crier\Model\Entity\Category|null
     */
    public function visibleCategory(Post $post): ?Category
    {
        $category = $post->category;
        if ($category === null) {
            return null;
        }
        $visible = $this->getView()->get('crierVisibleCategories');

        return !is_array($visible) || in_array($category->id, $visible, true) ? $category : null;
    }

    /**
     * @param \Crier\Model\Entity\Tag $tag Tag
     * @return string|null
     */
    public function tagUrl(Tag $tag): ?string
    {
        return BlogUrl::tag($tag);
    }

    /**
     * @param \Crier\Model\Entity\Author $author Author
     * @return string|null
     */
    public function authorUrl(Author $author): ?string
    {
        return BlogUrl::author($author);
    }

    /**
     * Address of an author's picture: their own, else the picture of the
     * user account they are linked to (Crowd's profile picture; off with
     * `Crier.users.picture` false). Null without either.
     *
     * Pass the other authors of the page as `$others` to look up their
     * accounts in the same query.
     *
     * @param \Crier\Model\Entity\Author $author Author
     * @param iterable<\Crier\Model\Entity\Author|null> $others More authors of the page
     * @return string|null
     */
    public function authorPicture(Author $author, iterable $others = []): ?string
    {
        if (is_string($author->avatar) && trim($author->avatar) !== '') {
            return $this->appUrl(trim($author->avatar));
        }
        $userId = $author->user_id;
        if ($userId === null) {
            return null;
        }
        if (!array_key_exists($userId, $this->accountPictures)) {
            $ids = [$userId];
            foreach ($others as $other) {
                if ($other instanceof Author && $other->user_id !== null && !$other->avatar) {
                    $ids[] = $other->user_id;
                }
            }
            $ids = array_values(array_filter(
                array_unique($ids),
                fn(int $id): bool => !array_key_exists($id, $this->accountPictures),
            ));
            $found = (new UserAccounts())->pictures($ids);
            foreach ($ids as $id) {
                $this->accountPictures[$id] = $found[$id] ?? null;
            }
        }

        return $this->accountPictures[$userId];
    }

    /**
     * @param int $year Year
     * @param int|null $month Month, or null for the year
     * @return string|null
     */
    public function archiveUrl(int $year, ?int $month = null): ?string
    {
        return BlogUrl::archive($year, $month);
    }

    /**
     * @return string|null
     */
    public function indexUrl(): ?string
    {
        return BlogUrl::index();
    }

    /**
     * @param bool $full With scheme and host
     * @return string|null
     */
    public function feedUrl(bool $full = false): ?string
    {
        return BlogUrl::feed($full);
    }

    /**
     * A short description: the meta description, else the teaser, else the
     * start of the text.
     *
     * @param \Crier\Model\Entity\Post $post Post
     * @param int $length Longest length of the start of the text
     * @return string
     */
    public function summary(Post $post, int $length = 160): string
    {
        foreach ([$post->meta_description, $post->teaser] as $text) {
            if (is_string($text) && trim($text) !== '') {
                return trim($text);
            }
        }
        $text = trim((string)preg_replace('/\s+/u', ' ', (string)$post->body_text));

        return mb_strlen($text) > $length ? rtrim(mb_substr($text, 0, $length - 1)) . '…' : $text;
    }

    /**
     * A date as words in the current language, e.g. "15. Dezember 2026".
     *
     * @param \Cake\I18n\DateTime|null $date Date
     * @return string
     */
    public function date(?DateTime $date): string
    {
        return $date === null ? '' : (string)$date->i18nFormat([IntlDateFormatter::LONG, IntlDateFormatter::NONE]);
    }

    /**
     * Add Crier's stylesheet to the `css` view block, once, unless
     * `Crier.blog.assets` is off.
     *
     * @return void
     */
    public function assets(): void
    {
        if ($this->assetsAdded || !Configure::read('Crier.blog.assets')) {
            return;
        }
        $this->assetsAdded = true;
        $this->Html->css('Crier.crier', ['block' => true]);
    }

    /**
     * Tags for search engines and sharing, in the `meta` view block:
     * description, canonical address, Open Graph, and the post as
     * schema.org BlogPosting.
     *
     * @param \Crier\Model\Entity\Post $post Post
     * @return void
     */
    public function seo(Post $post): void
    {
        $description = $this->summary($post);
        $url = $this->postUrl($post, true);
        $image = $post->cover_image !== null && $post->cover_image !== ''
            ? $this->absolute($post->cover_image)
            : null;

        $meta = fn(array $attributes) => $this->Html->meta($attributes, null, ['block' => true]);
        if ($description !== '') {
            $meta(['name' => 'description', 'content' => $description]);
        }
        if ($url !== null) {
            $meta(['link' => $url, 'rel' => 'canonical']);
        }
        $meta(['property' => 'og:type', 'content' => 'article']);
        $meta(['property' => 'og:title', 'content' => $post->title]);
        if ($description !== '') {
            $meta(['property' => 'og:description', 'content' => $description]);
        }
        if ($url !== null) {
            $meta(['property' => 'og:url', 'content' => $url]);
        }
        if ($image !== null) {
            $meta(['property' => 'og:image', 'content' => $image]);
        }
        if ($post->published !== null) {
            $meta(['property' => 'article:published_time', 'content' => $post->published->format(DATE_ATOM)]);
        }

        $data = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'BlogPosting',
            'headline' => $post->title,
            'description' => $description !== '' ? $description : null,
            'url' => $url,
            'mainEntityOfPage' => $url,
            'image' => $image,
            'datePublished' => $post->published?->format(DATE_ATOM),
            'dateModified' => ($post->modified ?? $post->published)?->format(DATE_ATOM),
            'author' => $post->author ? ['@type' => 'Person', 'name' => $post->author->name] : null,
        ], fn($value) => $value !== null);
        $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
        $this->getView()->append('meta', '<script type="application/ld+json">' . $json . '</script>');
    }

    /**
     * A full address for a path or address.
     *
     * @param string $url Path or address
     * @return string
     */
    protected function absolute(string $url): string
    {
        return preg_match('#^[a-z][a-z0-9+.-]*:#i', $url) ? $url : AppPath::url($url, true);
    }

    /**
     * A link to an address that is already built (like those of `postUrl()`):
     * unlike `HtmlHelper::link()` it does not add the base path again.
     * Without an address only the text is returned.
     *
     * @param string $title Link text, escaped here
     * @param string|null $url Built address
     * @param array<string, mixed> $attributes Attributes; false and null are left out
     * @return string
     */
    public function link(string $title, ?string $url, array $attributes = []): string
    {
        if ($url === null) {
            return h($title);
        }
        $attributes = array_filter($attributes, fn($value): bool => $value !== false && $value !== null);

        return $this->Html->tag('a', h($title), ['href' => $url] + $attributes);
    }

    /**
     * What changed in a version, in a few words.
     *
     * @param \Crier\Model\Entity\Revision $revision Version
     * @return string
     */
    public function revisionSummary(Revision $revision): string
    {
        $changes = (array)$revision->changes;
        $parts = [];
        if (!empty($changes['restored'])) {
            $parts[] = __d('crier', 'Restored from version #{0}', (int)$changes['restored']);
        }
        if (!empty($changes['created'])) {
            return __d('crier', 'First saved version');
        }
        $labels = Snapshot::labels();
        foreach ((array)($changes['fields'] ?? []) as $field) {
            if ($field === 'blocks' && is_array($changes['blocks'] ?? null)) {
                $blocks = $changes['blocks'];
                $counts = [];
                foreach (['added', 'changed', 'removed', 'moved'] as $kind) {
                    $n = (int)$blocks[$kind];
                    if ($n > 0) {
                        $counts[] = match ($kind) {
                            'added' => __dn('crier', '{0} new', '{0} new', $n, $n),
                            'changed' => __dn('crier', '{0} changed', '{0} changed', $n, $n),
                            'removed' => __dn('crier', '{0} removed', '{0} removed', $n, $n),
                            default => __dn('crier', '{0} moved', '{0} moved', $n, $n),
                        };
                    }
                }
                $parts[] = $labels['blocks'] . ($counts !== [] ? ' (' . implode(', ', $counts) . ')' : '');
                continue;
            }
            $parts[] = $labels[$field] ?? (string)$field;
        }

        return $parts === [] ? __d('crier', 'No changes') : implode(', ', $parts);
    }

    /**
     * Whether the signed-in user may open an address of the admin area.
     * Always true without Crowd's rights (the app protects the area then).
     *
     * @param array<string, mixed> $url Route within the current prefix
     * @return bool
     */
    public function may(array $url): bool
    {
        if (!Plugins::crowdRights() || !class_exists(UserHelper::class)) {
            return true;
        }
        $view = $this->getView();
        if (!$view->helpers()->has('User')) {
            $view->loadHelper('User', ['className' => 'Crowd.User']);
        }
        $user = $view->helpers()->get('User');

        return !$user instanceof UserHelper || $user->can($url);
    }

    /**
     * A stored address (cover image, image block) for the page: paths inside
     * the app get the base path the app runs under.
     *
     * @param string $url Stored address
     * @return string
     */
    public function appUrl(string $url): string
    {
        return AppPath::url($url);
    }

    /**
     * @return \Crier\Block\BlockRegistry
     */
    protected function registry(): BlockRegistry
    {
        if ($this->registry === null) {
            $blocks = $this->getConfig('blocks');
            $this->registry = new BlockRegistry(is_array($blocks) ? $blocks : null);
        }

        return $this->registry;
    }

    /**
     * A tag cloud (or list) of the tags with visible posts, linked to their
     * pages. Options, by default from `Crier.tags.cloud`:
     *
     * - `limit`: most used tags shown; `min`: at least this many posts;
     * - `order`: 'name' or 'count'; `style`: 'cloud' or 'list';
     * - `steps`: font sizes of the cloud (1 to 5);
     * - `category`: only posts in this category (id or entity) and below it;
     * - `title`: heading; false: none. `class`: more CSS classes;
     * - `tags`: the tags to show, as `TagsTable::popular()` returns them;
     * - `element`: the element that renders it (`Crier.crier/tags/cloud`).
     *
     * Empty without tags.
     *
     *     echo $this->Crier->tagCloud(['limit' => 20, 'title' => 'Topics']);
     *
     * @param array<string, mixed> $options Options
     * @return string
     */
    public function tagCloud(array $options = []): string
    {
        $options += (array)Configure::read('Crier.tags.cloud', []) + [
            'limit' => 30, 'min' => 1, 'order' => 'name', 'style' => 'cloud', 'steps' => 5,
            'category' => null, 'title' => __d('crier', 'Tags'), 'class' => null, 'tags' => null,
            'element' => 'Crier.crier/tags/cloud',
        ];
        $tags = $options['tags'];
        if (!is_array($tags)) {
            /** @var \Crier\Model\Table\TagsTable $table */
            $table = $this->fetchTable('Crier.Tags');
            $tags = $table->popular(
                max(1, (int)$options['limit']),
                null,
                max(1, (int)$options['min']),
                $this->categoryIds($options['category']),
            );
        }
        if ($tags === []) {
            return '';
        }
        if ($options['order'] !== 'count') {
            usort($tags, fn(array $a, array $b): int => strcasecmp($a['tag']->name, $b['tag']->name));
        }
        $counts = array_column($tags, 'count');
        $low = log(max(1, min($counts)));
        $high = log(max(1, max($counts)));
        $steps = min(5, max(1, (int)$options['steps']));
        $items = [];
        foreach ($tags as ['tag' => $tag, 'count' => $count]) {
            $step = $high > $low
                ? 1 + (int)round((log(max(1, $count)) - $low) / ($high - $low) * ($steps - 1))
                : (int)ceil($steps / 2);
            $items[] = [
                'tag' => $tag,
                'count' => $count,
                'step' => $step,
                'url' => $this->tagUrl($tag),
                'label' => __dn('crier', '{0} post', '{0} posts', $count, $count),
            ];
        }
        $this->assets();

        return $this->getView()->element((string)$options['element'], [
            'items' => $items,
            'style' => $options['style'] === 'list' ? 'list' : 'cloud',
            'title' => is_string($options['title']) && $options['title'] !== '' ? $options['title'] : null,
            'class' => is_string($options['class']) ? $options['class'] : null,
        ]);
    }

    /**
     * Ids of a category and the categories below it.
     *
     * @param mixed $category Id, entity or null
     * @return list<int>|null Null: all
     */
    protected function categoryIds(mixed $category): ?array
    {
        $id = $category instanceof Category ? $category->id : (is_numeric($category) ? (int)$category : null);
        if ($id === null) {
            return null;
        }
        $categories = $this->fetchTable('Crier.Categories');
        if (!$categories->exists(['id' => $id])) {
            return [];
        }
        $ids = [$id];
        foreach ($categories->find('children', for: $id)->select(['id'])->all() as $child) {
            $ids[] = (int)$child->get('id');
        }

        return $ids;
    }

    /**
     * Options for a tag field (FormHelper::control()): with the script the
     * comma-separated names become chips, with suggestions from the
     * existing tags (`Crier.tags.suggest`). Without script the field stays
     * a plain text field.
     *
     *     echo $this->Form->control('tag_string', $this->Crier->tagInputOptions(['label' => 'Tags']));
     *
     * @param array<string, mixed> $options More options
     * @return array<string, mixed>
     */
    public function tagInputOptions(array $options = []): array
    {
        $this->tagAssets();
        $limit = (int)Configure::read('Crier.tags.suggest', 1000);
        $names = [];
        if ($limit > 0) {
            /** @var \Crier\Model\Table\TagsTable $table */
            $table = $this->fetchTable('Crier.Tags');
            $names = $table->names($limit);
        }

        return $options + [
            'type' => 'text',
            'autocomplete' => 'off',
            'data-crier-tags' => (string)json_encode([
                'tags' => $names,
                'texts' => [
                    'remove' => __d('crier', 'Remove the tag {0}'),
                    'create' => __d('crier', 'New tag: {0}'),
                    'suggestions' => __d('crier', 'Suggested tags'),
                    'placeholder' => __d('crier', 'Add a tag …'),
                ],
            ], JSON_UNESCAPED_UNICODE),
        ];
    }

    /**
     * A tag field in Bootstrap markup (the element `crier/manage/field`)
     * with the tag input.
     *
     * @param string $field Field name
     * @param array<string, mixed> $options FormHelper::control() options
     * @return string
     */
    public function tagInput(string $field = 'tag_string', array $options = []): string
    {
        $options += [
            'label' => __d('crier', 'Tags'),
            'help' => __d('crier', 'Separated by commas. New tags are created.'),
        ];

        return $this->getView()->element('Crier.crier/manage/field', [
            'field' => $field,
            'options' => $this->tagInputOptions($options),
        ]);
    }

    /**
     * Adds the tag input's CSS and JS to the `css` and `script` view blocks
     * (`Crier.tags.assets`).
     *
     * @return void
     */
    public function tagAssets(): void
    {
        if ($this->tagAssetsAdded || !Configure::read('Crier.tags.assets')) {
            return;
        }
        $this->tagAssetsAdded = true;
        $this->Html->css('Crier.crier-tags', ['block' => true]);
        $this->Html->script('Crier.crier-tags', ['block' => true, 'defer' => true]);
    }

    /**
     * Options for `Form->create()` of a post form with automatic saves
     * (`Crier.autosave`): the attribute `data-crier-autosave` and the script.
     * The form's own address must answer them (see the post form of the
     * admin pages). Unchanged options when automatic saving is off.
     *
     * @param array<string, mixed> $options Form options
     * @return array<string, mixed>
     */
    public function autosaveOptions(array $options = []): array
    {
        if (!AutosavesTable::enabled()) {
            return $options;
        }
        $this->autosaveAssets();

        return $options + ['data-crier-autosave' => (string)json_encode([
            'interval' => max(5, (int)Configure::read('Crier.autosave.interval', 30)),
            'warn' => (bool)Configure::read('Crier.autosave.warn', true),
            'texts' => [
                'saving' => __d('crier', 'Saving automatically …'),
                'failed' => __d('crier', 'The automatic save failed; your changes are not kept yet.'),
            ],
        ])];
    }

    /**
     * Where the form shows the state of the automatic saves; empty when
     * they are off.
     *
     * @return string
     */
    public function autosaveStatus(): string
    {
        if (!AutosavesTable::enabled()) {
            return '';
        }

        return '<span class="crier-autosave-status d-block small mt-2 text-body-secondary" data-crier-autosave-status'
            . ' role="status" aria-live="polite"></span>';
    }

    /**
     * Add the autosave script to the `script` view block, once, if
     * `Crier.autosave.assets`.
     *
     * @return void
     */
    public function autosaveAssets(): void
    {
        if ($this->autosaveAssetsAdded || !Configure::read('Crier.autosave.assets')) {
            return;
        }
        $this->autosaveAssetsAdded = true;
        $this->Html->script('Crier.crier-autosave', ['block' => true, 'defer' => true]);
    }
}
