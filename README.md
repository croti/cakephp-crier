# Crier

A blog for CakePHP 5. Posts are built from blocks (text, heading, image, quote, notice, code, button, divider) that are chained one after another, as in a block editor.

> **Status: in development.** This version holds the block foundation (block types, the HTML filter, a behavior that gives any table block content, a helper that renders it) and the block editor with a preview. The admin, the public blog pages and media follow.

Crier works on its own. With [Cronyx](https://github.com/croti/cakephp-cronyx), [Croute](https://github.com/croti/cakephp-croute) or [Crowd](https://github.com/croti/cakephp-crowd) loaded it will use them (theme, menus, users and rights).

## Requirements

- PHP 8.2 or newer with `dom`, `libxml` and `mbstring`
- CakePHP 5.2 or newer

## Installation

```bash
composer require croti/cakephp-crier
bin/cake plugin load Crier
```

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
    // URL prefix of Crier's admin pages
    'manage' => ['path' => '/admin/blog', 'layout' => null],
    // layout of the preview, e.g. your site's layout to see the post as visitors will
    'preview' => ['layout' => null],
],
```

The admin controllers extend your `App\Controller\AppController`, so your authentication applies to them. Protect the `/admin/blog` path there: the preview only shows what is sent to it and reads nothing from the database, but it is meant for editors.

## Block types

| Type | Fields |
|---|---|
| `text` | `html` (paragraphs, lists, links, emphasis) |
| `heading` | `text`, `level` (2–4), `anchor` (from the text when empty) |
| `image` | `url`, `alt`, `caption`, `size` (normal, wide, full) |
| `quote` | `text`, `source` |
| `notice` | `tone` (info, tip, warning), `title`, `html` |
| `code` | `code`, `language` (from `Crier.code.languages`) |
| `button` | `label`, `url`, `style` (primary, secondary), `newTab` |
| `divider` | none |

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

Field types: `text`, `textarea`, `richtext`, `inline`, `url`, `select` (with `options`), `checkbox`. Field options: `label`, `required`, `default`, `maxLength`, and for the editor `help`, `placeholder` and `rows`. In `inline` fields paragraphs become line breaks.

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

## Configuration

Defaults are in `config/crier.php`; override any key under `Crier` in your app's config. Lists are replaced as a whole, keyed arrays merged.

## Development

```bash
composer install
composer check   # phpcs, phpstan, phpunit
```

## License

MIT
