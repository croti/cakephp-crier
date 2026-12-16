# Crier

A blog for CakePHP 5. Posts are built from blocks (text, heading, image, quote, notice, code, button, divider) that are chained one after another, as in a block editor; columns hold blocks of their own side by side.

> **Status: in development.** This version holds the block foundation (block types, the HTML filter, a behavior that gives any table block content, a helper that renders it), the block editor with a preview, the admin for posts, comments, categories, tags, authors and a media library, the public blog with comments, RSS feed and sitemap, and the connection to Cronyx, Croute and Crowd.

Crier works on its own. With [Cronyx](https://github.com/croti/cakephp-cronyx), [Croute](https://github.com/croti/cakephp-croute) or [Crowd](https://github.com/croti/cakephp-crowd) loaded it uses them (theme, menus, users and rights), see [With Cronyx, Croute and Crowd](#with-cronyx-croute-and-crowd).

## Requirements

- PHP 8.2 or newer with `dom`, `fileinfo`, `libxml` and `mbstring`; `gd` for smaller copies of uploaded images, `exif` to turn phone photos upright
- CakePHP 5.2 or newer

## Installation

```bash
composer require croti/cakephp-crier
bin/cake plugin load Crier
bin/cake crier install
```

`bin/cake crier install` asks for the addresses of the blog and its admin pages and their routing prefix, then runs the migrations, creates the media folder and, with Crowd, the roles author and editor (`crier roles`). It is the same as `bin/cake migrations migrate -p Crier` plus those steps and writes them to `config/crier.php` of your app, which the plugin reads by itself (`config/app.php` still wins over it). Options answer the questions (`bin/cake crier install --help`); `--yes` asks nothing and keeps the current values. Run it again at any time, e.g. after an update.

With Crowd, run `bin/cake crowd install` first.

The migrations create `crier_posts` (with `user_id`, the account a post belongs to, and `comments_open`), `crier_comments`, `crier_revisions`, `crier_autosaves`, `crier_categories`, `crier_tags`, `crier_posts_tags`, `crier_authors` and `crier_media`. The block editor and the `Blocks` behavior work without them, on your own tables.

## The blog

The blog is at `/blog` (`Crier.blog.path`):

| Address | Page |
|---|---|
| `/blog` | newest posts |
| `/blog/{slug}` | a post |
| `/blog/category/{slug}` | posts of a category and its subcategories |
| `/blog/tag/{slug}`, `/blog/author/{slug}` | posts with a tag, of an author |
| `/blog/archive/2026`, `/blog/archive/2026/12` | posts of a year, a month |
| `/blog/feed` | RSS 2.0 with the newest posts, whole or teaser only |
| `/blog/sitemap.xml` | the blog's pages for search engines |

Only published posts whose date has come are shown; drafts and scheduled posts give a 404. Hidden categories (and those below them) have no page and are left out of lists and links; their posts stay visible.

A post page carries a meta description (the description for search engines, else the teaser, else the start of the text), a canonical link, Open Graph tags and the post as schema.org `BlogPosting`. Lists link the feed for autodiscovery.

```php
'Crier' => ['blog' => [
    'path' => '/blog',     // '/news', or '/' for the site root (your own routes come first); false: no routes
    'title' => null,       // name of the blog; null: "Blog" in the current language
    'description' => '',   // for the feed and the overview
    'layout' => null,      // layout of the blog pages; null: the app's default
    'limit' => 10,         // posts per page
    'sidebar' => true,     // categories, archive and tags beside the lists
    'sidebarTags' => 'cloud', // the tags there: 'cloud' or 'list' (with the number)
    'assets' => true,      // add webroot/css/crier.css to the `css` view block
    'feed' => ['limit' => 20, 'fullText' => true],
]],
```

The pages use their own `crier-*` classes and a small stylesheet that follows Bootstrap's CSS variables (light and dark) when Bootstrap is loaded. Override the templates `Blog/index`, `Blog/view` and the elements in `crier/blog/` (`teaser`, `meta`, `sidebar`, `pagination`) in `templates/plugin/Crier/`. Your layout needs `$this->fetch('meta')` and `$this->fetch('css')`.

All routes are named, so links do not depend on the path:

```php
use Crier\Routing\BlogUrl;

BlogUrl::post($post);            // '/blog/my-post'; null if the blog has no routes
BlogUrl::category($category);
BlogUrl::feed(true);             // with scheme and host
// in templates: $this->Crier->postUrl($post), ->categoryUrl(), ->tagUrl(), ->authorUrl(), ->archiveUrl(2026, 12)
// or: $this->Url->build(['_name' => 'crier.post', 'slug' => $post->slug])
```

## Admin

The admin pages are at `/admin/blog` (`Crier.manage.path`):

- **Posts**: list with tabs for drafts, scheduled and published posts, filters for category, author and tag, and a title search; visible posts have a link to their page. The form has the block editor with preview, the teaser and a sidebar for status, date, category, author, tags, cover image and the description for search engines. After saving you stay on the post.
- **Comments**: starts with the comments waiting for approval; tabs for approved ones and spam, a search in name, e-mail address and text, and the comments of one post (linked from the post form). Approve, take back, mark as spam, edit or delete them one by one or several at once; delete all spam with one click. See [Comments](#comments).
- **Categories**: a tree. Move categories up and down among their siblings, or to another parent. A category with subcategories cannot be deleted; deleting one keeps its posts, without category.
- **Tags**: with the number of posts. Tags are also created by typing them into a post; a name that differs only in case or accents is the same tag. The post form shows them as chips with suggestions (see [Tags](#tags)).
- **Authors**: name, short bio and picture. Inactive authors are no longer offered for new posts. Authors are kept apart from user accounts, so the blog runs without a user plugin; with an accounts table (Crowd's, or `Crier.users`) the form links an author to an account.
- **Media**: the uploaded images with search, several uploads at once, name and alternative text; deleting an image removes its files. See [Media](#media).

Without Crowd, Crier checks no rights of its own. The controllers extend your `App\Controller\AppController`, so protect the path with your app's authentication.

```php
'Crier' => ['manage' => [
    'path' => '/admin/blog',  // any area or none; null: /<prefix>/blog; false: connect your own routes
    'prefix' => 'Manage',     // routing prefix, e.g. 'Admin' or 'Admin/Blog'
    'layout' => null,         // e.g. 'admin'; null: the app's default layout
    'useBlocks' => null,      // true if the layout shows the `title` and `actions` blocks and the breadcrumbs; null: true with Cronyx's layout
    'limit' => 25,            // rows per page
]],
```

The pages use Bootstrap 5 classes and work with CakePHP's helpers or BootstrapUI's. Override any template in `templates/plugin/Crier/Manage/…`; the parts shared by all pages are elements in `crier/manage/`.

### Tags

**Tag input.** The post form's tag field shows the tags as chips: type and pick a suggestion from the existing tags (case and accents do not matter, the most used come first), or press Enter or a comma for a new one; × or Backspace removes one, a pasted list is split at the commas. The field still posts the names separated by commas (`tag_string`), so without JavaScript it is a plain text field. Use it in your own forms:

```php
echo $this->Crier->tagInput('tag_string');   // Bootstrap markup, label and help included
echo $this->Form->control('tag_string', $this->Crier->tagInputOptions(['label' => 'Tags']));
```

**Tag cloud.** The tags of visible posts, linked to their pages, sized by the number of posts; the blog's sidebar shows it (`Crier.blog.sidebarTags`). Put it anywhere, e.g. into a layout or a footer:

```php
echo $this->Crier->tagCloud();                                // defaults from Crier.tags.cloud
echo $this->Crier->tagCloud(['limit' => 15, 'order' => 'count', 'title' => 'Topics']);
echo $this->Crier->tagCloud(['style' => 'list', 'category' => $category]);   // a category and those below it
```

Options: `limit`, `min` (posts per tag), `order` (`name`, `count`), `style` (`cloud`, `list`), `steps` (font sizes, 1–5), `category` (id or entity), `title` (false: none), `class`, `tags` (your own list as `TagsTable::popular()` returns it). The markup is the element `crier/tags/cloud`; override it like the other elements. The helper needs Crier's stylesheet (`Crier.blog.assets`), the input its own CSS and JS (`Crier.tags.assets`), both added to the `css` and `script` view blocks.

```php
'Crier' => ['tags' => [
    'suggest' => 1000,   // suggestions sent with the form; 0: none
    'assets' => true,
    'cloud' => ['limit' => 30, 'min' => 1, 'order' => 'name', 'style' => 'cloud', 'steps' => 5],
]],
```

### Routing prefix

The admin pages use the routing prefix `Manage` unless you set `Crier.manage.prefix`. With `'prefix' => 'Admin'` the requests carry `prefix: Admin`, so your app's checks for the admin area apply to the blog as well. Each segment is camelized (`admin` becomes `Admin`; nested: `Admin/Blog`). The controllers exist only once, in `Crier\Controller\Manage`: the plugin's bootstrap registers an autoloader that answers `Crier\Controller\Admin\PostsController` with an alias of the real class. The templates stay in `Manage/` (also for overrides in your app).

Link to the admin pages from outside them with `CrierPlugin::url()`, which adds plugin and prefix:

```php
use Crier\CrierPlugin;

$this->Html->link(__('Blog'), CrierPlugin::url(['controller' => 'Posts', 'action' => 'index']));
```

With Crowd the permissions carry the prefix (`Crier.Admin/Posts::edit`); `bin/cake crier roles` grants those of the configured prefix. Crier tells the permission matrix of Crowd and the automatic menus of Croute about the prefix (`discovery.prefixes`), so they list the pages under it. Choose the prefix before you hand out rights: permissions given under another prefix stay in the database but no longer apply.

### Status and date

A post is a draft or published (`Crier\Model\Enum\PostStatus`). A published post whose date lies ahead is *scheduled*: it appears by itself when the date is reached, without a cron job. Publishing without a date takes the current time.

```php
$posts = $this->fetchTable('Crier.Posts');
$posts->find('published');                    // visible now
$posts->find('inState', state: 'scheduled');  // draft, scheduled or published
$post->state();                               // the same for one post
$post->isVisible();
```

Addresses (slugs) are made from the title or name when left empty, with a number added while they are taken (`news-2`). An address typed in is cleaned up (`Mein Beitrag!` becomes `mein-beitrag`) and must be free.

### Comments

Visitors comment below a post; the post form switches comments off for that post (*Allow comments*). Comments are plain text: line breaks are kept, HTML is shown as typed, links are not made clickable. A comment can be answered (one level of replies). Guests give their name and e-mail address, which is never shown; signed-in users write under their account's name.

New comments wait for approval until the writer (the account, or else the e-mail address) has one approved comment; after that they appear at once, as in WordPress. Against spam, without cookies or outside services:

- a hidden field people leave empty, and a signed time stamp: forms sent within three seconds or after a day are refused;
- at most five comments in ten minutes from one IP address. The address is not stored, only a keyed hash of it (with your app's security salt).

```php
'Crier' => ['comments' => [
    'enabled' => true,       // false: no comments anywhere (stored ones are kept, hidden)
    'guests' => true,        // false: only signed-in users write
    'moderation' => 'first', // 'all': every comment waits; 'none': none waits
    'replies' => true,
    'closeAfter' => null,    // days after publishing, e.g. 30; null: never
    'maxLength' => 5000,
    'rate' => ['count' => 5, 'minutes' => 10],  // count 0: no limit
    'minSeconds' => 3,
]],
```

The list and the form are the element `crier/blog/comments`; override it in `templates/plugin/Crier/element/crier/blog/comments.php`. In code:

```php
$comments = $this->fetchTable('Crier.Comments');
$comments->thread($post);       // approved comments, oldest first, each with its approved `replies`
$comments->countFor($post);     // number of approved comments
$comments->pendingCount();      // waiting for approval, e.g. for a dashboard
```

Deleting a post deletes its comments; deleting a comment deletes its replies.

### Versions

Every save of a post keeps a version: title, address, teaser, blocks, status, date, category, author, tags, cover image, description and whether comments are allowed, with who saved it. Saves of the same person within ten minutes go into one version, so a writing session does not fill the list. The post form shows the latest versions; *All versions* lists them with what changed.

*Compare* shows a version next to the one before it, another version or the post as it is now: changed fields with the old and new value, texts line by line, and the blocks as new, removed, changed or moved. *Restore* brings back title, teaser, content, category, tags, cover image and description; address, status, date and author stay as they are, so a restore never takes a post offline or breaks its links. The restore is a version of its own and can be undone the same way.

```php
'Crier' => ['revisions' => [
    'enabled' => true,
    'keep' => 25,          // versions per post; older ones are deleted; null: all
    'mergeMinutes' => 10,  // 0: every save is a version
]],
```

`bin/cake crier revisions prune` applies `keep` to all posts, for example after lowering it; `--days 90` also deletes versions older than 90 days, keeping the newest of each post. In code, `$posts->save($post, ['revision' => false])` saves without a version, and `['revisionUser' => ['id' => 1, 'name' => 'Ann']]` names who saved.

### Automatic saves

While someone writes, the post form keeps itself in the background: every 30 seconds, if anything changed since the last time, and when the page is hidden (another tab, closing the window). This does not save the post and makes no version; the form shows when it was last kept. Opened again, the form offers the automatic save: *Restore* puts it into the form to check and save, *Discard* removes it. Saving the post removes it too. Each person has their own, also for a new post that was never saved. Leaving the page with changes asks first.

The automatic saves are sent to the form's own address (with the header `X-Crier-Autosave`), so they need the same rights as saving and pass the form protection of the form. They are kept in `crier_autosaves`, one per post and person, and removed after 30 days without a change.

```php
'Crier' => ['autosave' => [
    'enabled' => true,
    'interval' => 30,   // seconds between the checks for changes
    'warn' => true,     // ask before leaving the page with changes
    'keepDays' => 30,   // 0: keep them
    'assets' => true,   // add crier-autosave.js to the `script` block
]],
```

Your own post form gets it with `$this->Form->create($post, $this->Crier->autosaveOptions([...]))` and `$this->Crier->autosaveStatus()` where the time should show.

### Fixtures

Crier's fixtures are part of the Composer package, for your own tests. Create the tables with the plugin's migrations in `tests/bootstrap.php` (`(new Migrator())->runMany([['plugin' => 'Crier'], …])`), then list the fixtures you need:

```php
protected array $fixtures = ['plugin.Crier.Posts', 'plugin.Crier.Categories', 'plugin.Crier.Tags', 'plugin.Crier.PostsTags', 'plugin.Crier.Authors', 'plugin.Crier.Comments', 'plugin.Crier.Revisions', 'plugin.Crier.Autosaves'];
```

They use the plugin's table classes, so they also work in apps that turn off fallback table classes (the CakePHP 5 default).

## Blocks for any table

Give a table a JSON column for the blocks and, if you like, columns for the rendered HTML and the plain text:

```php
// migration
$table->addColumn('blocks', 'json', ['null' => true])
    ->addColumn('body_html', 'text', ['null' => true])
    ->addColumn('body_text', 'text', ['null' => true]);

// src/Model/Table/PagesTable.php
$this->addBehavior('Crier.Blocks', [
    'field' => 'blocks',      // JSON column with the blocks
    'html' => 'body_html',    // rendered HTML (feeds, search), or null
    'text' => 'body_text',    // plain text (search, teasers), or null
    'blocks' => null,         // null: all types; or a list such as ['text', 'heading']
]);
```

Blocks are stored as a list:

```php
[
    ['id' => 'b1f3a9c2', 'type' => 'heading', 'data' => ['text' => 'Welcome', 'level' => '2', 'anchor' => 'welcome']],
    ['id' => 'b77e01d4', 'type' => 'text', 'data' => ['html' => '<p>First paragraph.</p>']],
]
```

- `newEntity()` and `patchEntity()` clean the blocks: unknown fields are dropped, defaults filled in, HTML filtered, ids given to new blocks. Errors are put on the field the way the editor's form fields are named, e.g. `blocks.1.data.html`.
- Saving cleans and checks blocks that were set directly as well, then writes the HTML and text columns.
- Whether a post needs any blocks at all is up to your own validation.

## Rendering

```php
// src/View/AppView.php
$this->addHelper('Crier.Crier');

// template
echo $this->Crier->blocks($page->blocks);
```

Each block uses the element `crier/blocks/<type>` when one exists, so your app or theme can shape any type, e.g. `templates/plugin/Crier/element/crier/blocks/notice.php`:

```php
<div class="alert alert-<?= $data['tone'] === 'warning' ? 'warning' : 'info' ?>"><?= $data['html'] ?></div>
```

The element gets `$data` (the cleaned block data), `$id`, `$type` and `$block` (the block type object). Without an element the block's own, theme-neutral HTML is used; it carries `crier-*` classes. Blocks are rendered as stored: their HTML was filtered when they were saved.

## Block editor

```php
// src/View/AppView.php
$this->addHelper('Crier.BlockEditor');

// template of an add or edit form
echo $this->Form->create($page);
echo $this->Form->control('title');
echo $this->BlockEditor->control('blocks');
echo $this->Form->button(__('Save'));
echo $this->Form->end();
```

Each block is a card with its fields. The cards are rendered by the server as normal form controls (`blocks[0][data][html]`), so validation errors show at the block and the existing blocks stay editable without script. The script adds blocks (at the end or below a card), moves them with the arrows or by dragging, duplicates, collapses and removes them; text fields get the [Quill](https://quilljs.com) editor with only the formats the HTML filter keeps. The order of the cards is the order that is saved.

Options of `control()`:

- `label`: heading above the editor (default “Content”), false for none
- `blocks`: the block types offered: null for all of `Crier.blocks`, or a list such as `['text', 'heading', 'image']`
- `preview`: URL of the preview, null for Crier's own, false for no preview button

The editor adds its CSS and JS to the `css` and `script` view blocks, so your layout needs `$this->fetch('css')` and `$this->fetch('script')`. Quill 2 and SortableJS are bundled. The styles follow Bootstrap 5's CSS variables when Bootstrap is loaded, light or dark, and look tidy without it. Settings in `Crier.editor`:

```php
'Crier' => ['editor' => [
    'assets' => true,     // false: add crier-editor.css/.js yourself
    'quill' => true,      // false: your layout loads Quill already
    'sortable' => true,   // false: your layout loads SortableJS already
]],
```

The editor's parts are elements under `crier/editor/` (`editor`, `card`, `icon`); override them like any plugin element. Cards added by the script are copied from a `<template>` per block type; `window.CrierEditor.init(element)` starts an editor that was put into the page later.

With FormProtection the editor unlocks its field, because the script adds and removes inputs; the blocks are checked by the behavior instead.

## Preview

The Preview button sends the form, unsaved, to `POST /admin/blog/preview` and opens the result in a new tab. The blocks are cleaned and rendered with `$this->Crier->blocks()` exactly as they would be after saving; blocks with errors are counted in a note. The page sends `X-Robots-Tag: noindex`.

```php
'Crier' => [
    // URL prefix of Crier's admin pages (see Admin)
    'manage' => ['path' => '/admin/blog'],
    // layout of the preview, e.g. your site's layout to see the post as visitors will
    'preview' => ['layout' => null],
],
```

The preview belongs to the admin: protect its path with the rest. It only shows what is sent to it and reads nothing from the database.

## Media

Images are uploaded in the media library or right from an image block (*Upload*, *Choose from the library*); the cover image of a post has the same buttons. They are stored below `webroot/files/crier/YYYY/MM/` under a random name:

- Only JPEG, PNG, GIF and WebP are accepted. The type is read from the content, not from the name, so a script named `.jpg` or an SVG is refused. Uploads are checked in the temporary folder and reach the web folder only when accepted.
- With PHP's GD extension each image gets smaller copies (by default 480, 1024 and 1920 pixels wide, only those narrower than the original). An image block with a library image gives them to the browser as `srcset`, with `width` and `height` against layout shifts. Without GD only the original is kept. Animated GIFs stay untouched.
- The image block stores the image's id and takes its address, size and copies when the post is saved; the library's alternative text fills an empty one. An image block may still point to any address instead.
- Copies are left out for an image GD could not open within PHP's `memory_limit` (about 10 bytes a pixel); the original is kept.
- On the first upload Crier writes a `.htaccess` into the media folder that keeps Apache from running scripts there; an existing one is left alone. On nginx, give the folder a rule of its own, for example `location ^~ /files/crier/ { location ~ \.php$ { return 403; } }`.

```php
'Crier' => ['media' => [
    'path' => null,          // folder of the files; null: webroot/files/crier (must be writable)
    'url' => null,           // its address; null: /files/crier (a CDN address works too)
    'maxSize' => 10_000_000,
    'maxPixels' => 25_000_000,
    'sizes' => ['small' => 480, 'medium' => 1024, 'large' => 1920],
    'quality' => 82,         // JPEG and WebP copies
    'limit' => 24,           // images per page in the library
]],
```

PHP's `upload_max_filesize` and `post_max_size` must allow the size as well. The editor's dialog talks to `/admin/blog/media/browse` and `/admin/blog/media/upload` (JSON); with the admin routes off the buttons are not shown.

## Block types

| Type | Fields |
|---|---|
| `text` | `html` (paragraphs, lists, links, emphasis) |
| `heading` | `text`, `level` (2–4), `anchor` (from the text when empty) |
| `image` | `media` (library image), `url`, `alt`, `caption`, `size` (normal, wide, full) |
| `quote` | `text`, `source` |
| `notice` | `tone` (info, tip, warning), `title`, `html` |
| `code` | `code`, `language` (from `Crier.code.languages`) |
| `button` | `label`, `url`, `style` (primary, secondary), `newTab` |
| `divider` | none |
| `columns` | `layout` (`1-1`, `2-1`, `1-2`, `3-1`, `1-3`, `1-1-1`, `1-1-1-1`), `columns`: a list of blocks per column |

Add your own by implementing `Crier\Block\BlockInterface`, usually by extending `Crier\Block\AbstractBlock`, which cleans and checks the data from the field list:

```php
class VideoBlock extends AbstractBlock
{
    public function label(): string { return __('Video'); }
    public function icon(): string { return 'play-btn'; }
    public function fields(): array
    {
        return ['url' => ['type' => 'url', 'label' => __('Address'), 'required' => true]];
    }
    public function html(array $data): string
    {
        return '<p class="video"><a href="' . h($data['url']) . '">' . __('Watch the video') . '</a></p>';
    }
}

// config/app.php
'Crier' => ['blocks' => ['video' => \App\Block\VideoBlock::class, 'code' => false]],
```

### Columns

A `columns` block puts two to four columns side by side; each column holds any other blocks, but no columns. On screens narrower than 768px the columns stand one below the other. In the editor every column has its own *Add block* button; blocks move between columns and in and out of them by drag and drop. Fewer columns in the layout move the blocks of the dropped columns into the last one, so nothing is lost.

```php
['type' => 'columns', 'data' => [
    'layout' => '2-1',
    'columns' => [
        [['type' => 'text', 'data' => ['html' => '<p>Wide column</p>']]],
        [['type' => 'image', 'data' => ['media' => 12, 'alt' => 'Logo']]],
    ],
]]
```

Ids are unique across the whole post, the blocks in columns included. `$this->Crier->blocks()` renders the blocks inside through their elements too; an element `crier/blocks/columns` replaces the columns with their blocks (get them with `$block->slots($data)`). A block type that holds blocks implements `Crier\Block\ContainerBlockInterface`. The editor's field must not be called `columns` (form protection unlocks it by name).

Field types: `text`, `textarea`, `richtext`, `inline`, `url`, `select` (with `options`), `checkbox`, `media` (an image of the library, with the editor's buttons) and `hidden` (set by the block itself in `normalize()`, not shown). Field options: `label`, `required`, `default`, `maxLength`, and for the editor `help`, `placeholder` and `rows`. In `inline` fields paragraphs become line breaks.

## HTML filter

Text from the editor is reduced to an allow list (`Crier.html`):

- `rich` (text and notice blocks): `p br strong b em i u s sub sup code a ul ol li`
- `inline` (captions, quotes): the same without paragraphs and lists
- links keep only `http`, `https`, `mailto`, `tel` or relative addresses (`Crier.html.schemes`); `target="_blank"` gets `rel="noopener noreferrer"`

Unknown tags are unwrapped (their text stays); `script`, `style`, `iframe`, `form`, `svg` and the like are removed with their content; all other attributes go. Change the lists in your config:

```php
'Crier' => ['html' => ['rich' => ['h5' => [], 'u' => false]]],
```

`Crier\Html\HtmlFilter` works on its own, too: `HtmlFilter::rich()->filter($html)`.

## With Cronyx, Croute and Crowd

Crier uses the other plugins of the family when they are loaded; none of them is needed. Switch one off with `false`:

```php
'Crier' => ['cronyx' => false, 'croute' => false, 'crowd' => false],
```

**Cronyx.** The admin pages take Cronyx's `admin` layout, with the title, the actions and the breadcrumbs in its toolbar, unless `Crier.manage.layout` names one or your app has chosen a layout already. The preview keeps the blog's look.

**Croute.**

- The admin pages carry `#[Nav]` attributes: the automatic menu `admin` gets a group *Blog* with Posts, New post, Comments, Categories, Tags, Authors and Media (`Croute.groups.Blog` sets its icon and position).
- Three data sources can be placed anywhere in a menu: `crier_categories` (active categories as a tree), `crier_posts` (published posts, newest first; filter by category or author) and `crier_tags`. Their links follow the blog's named routes. Configure a source of the same name under `Croute.sources` to replace it, or set it to `false` to remove it.

**Crowd.** The admin pages are closed until the permission matrix opens them. A post belongs to the account that wrote it (`user_id`, `#[OwnRecords]`):

- A role with `Crier.Manage/Posts::index` (with another [routing prefix](#routing-prefix) e.g. `Crier.Admin/Posts`), `edit` and `delete` sees and changes only its own posts; with `revisions`, `compare` and `restore` it also sees and restores their versions. It always writes as its own author: the author linked to the account, made from the account's name on the first post.
- `Posts::edit@all` (or the whole controller) opens all posts and the choice of any author. A new post with the author left empty gets the user's own author.
- `bin/cake crier roles` creates two roles:
  - **author**: own posts and their versions, the preview, the media library and uploads;
  - **editor**: all posts, comments, categories, tags, authors and media.

  Existing roles keep their other permissions; missing ones are added. Then assign them: `bin/cake crowd role assign author ann@example.com`.
- The tabs of the admin pages show only what the user may open.
- Comments are moderated with `Crier.Manage/Comments` (part of the role editor). The blog itself (`Crier.Blog`) must be open to read and write comments: add `'Crier.Blog::*'` to `Crowd.access.public` for guests and to `Crowd.access.signedIn` for everybody signed in, or open it in the matrix.
- With `'crowd' => false`, or Crowd's `authorization` switched off, posts are not limited to their owners: every role allowed `Posts::edit` edits all posts.
- Crowd's profile page (`/profile`) gets a section *Author in the blog* for users linked to an author: there they change the author's name, text and picture, saved together with the profile. The address, the account link and *active* stay with the admin pages. `'users' => ['profile' => false]` removes the section; with another accounts table in `Crier.users` it is not shown.
- An author without a picture of their own shows the profile picture of the linked account (in the box below a post; `$this->Crier->authorPicture($author)` in your templates), but only while the account is active and its profile page is public: the person decides whether the picture is shown. `'users' => ['picture' => false]` turns this off. With another accounts table, entities with an `avatarUrl()` method work the same; if that table has a `Profiles` association, its `public` column counts as with Crowd.
- Crowd's public profile pages (`/people/{id}`, for users who switched theirs on) get a section *In the blog* with the latest posts of the person's author and a link to the author page, when there are posts. `'users' => ['posts' => 5]` sets how many; 0 removes the section.

Another user system works too: Crier reads the signed-in user from the request's `identity` attribute (cakephp/authentication), stores its id on new posts and links authors to the accounts in `Crier.users`:

```php
'Crier' => ['users' => ['table' => 'Users', 'title' => 'name']],
```

Rights for own posts then come from your app. A signed-in user comments under the name of the account (`display_name`, `name`, `username` or `email`). Account ids must be whole numbers; each account has at most one author.

## Configuration

Defaults are in `config/crier.php`; override any key under `Crier` in your app's config. Lists are replaced as a whole, keyed arrays merged.

## Development

```bash
composer install
composer check   # phpcs, phpstan, phpunit
```

## License

MIT
