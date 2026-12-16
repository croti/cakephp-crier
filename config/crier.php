<?php
declare(strict_types=1);

/**
 * Crier defaults. Override any key in your application, e.g. in
 * config/app.php:
 *
 *     'Crier' => [
 *         'blocks' => ['product' => \App\Block\ProductBlock::class],
 *     ],
 *
 * App values are merged over these defaults when the plugin boots; lists
 * are replaced as a whole.
 */

use Crier\Block\ButtonBlock;
use Crier\Block\CodeBlock;
use Crier\Block\ColumnsBlock;
use Crier\Block\DividerBlock;
use Crier\Block\HeadingBlock;
use Crier\Block\ImageBlock;
use Crier\Block\NoticeBlock;
use Crier\Block\QuoteBlock;
use Crier\Block\TextBlock;

return [
    // Block types by name, in the order the editor offers them. Add your
    // own (classes implementing Crier\Block\BlockInterface) or switch one
    // off with false.
    'blocks' => [
        'text' => TextBlock::class,
        'heading' => HeadingBlock::class,
        'image' => ImageBlock::class,
        'quote' => QuoteBlock::class,
        'notice' => NoticeBlock::class,
        'code' => CodeBlock::class,
        'button' => ButtonBlock::class,
        'divider' => DividerBlock::class,
        'columns' => ColumnsBlock::class,
    ],

    // Allowed HTML: tag => allowed attributes. Everything else is removed
    // (dangerous tags with their content) or unwrapped (other tags).
    'html' => [
        // Text blocks and notices.
        'rich' => [
            'p' => [],
            'br' => [],
            'strong' => [],
            'b' => [],
            'em' => [],
            'i' => [],
            'u' => [],
            's' => [],
            'sub' => [],
            'sup' => [],
            'code' => [],
            'a' => ['href', 'title', 'target', 'rel'],
            'ul' => [],
            'ol' => ['start'],
            'li' => [],
        ],
        // Short texts: captions, quotes.
        'inline' => [
            'br' => [],
            'strong' => [],
            'b' => [],
            'em' => [],
            'i' => [],
            'u' => [],
            's' => [],
            'sub' => [],
            'sup' => [],
            'code' => [],
            'a' => ['href', 'title', 'target', 'rel'],
        ],
        // Address schemes for links, images and buttons; relative
        // addresses (/path, #anchor) are always allowed.
        'schemes' => ['http', 'https', 'mailto', 'tel'],
    ],

    // The public blog.
    'blog' => [
        // URL path of the blog: '/blog', '/news', '/' (the site root: your
        // app's own routes come first). false: no routes, connect your own.
        'path' => '/blog',
        // Name of the blog: heading of the overview, title of the feed.
        // null: "Blog" in the current language.
        'title' => null,
        // A sentence about the blog, for the feed and search engines.
        'description' => '',
        // Layout of the blog pages; null keeps the app's default.
        'layout' => null,
        // Posts per page.
        'limit' => 10,
        // Show categories, archive and tags beside the lists.
        'sidebar' => true,
        // The tags beside the lists: 'cloud' (size by number of posts) or
        // 'list' (with the number); see `tags.cloud`.
        'sidebarTags' => 'cloud',
        // Add Crier's stylesheet for posts and blocks to the `css` view block.
        'assets' => true,
        // RSS feed: number of posts; whether items carry the whole post or
        // only the teaser.
        'feed' => [
            'limit' => 20,
            'fullText' => true,
        ],
    ],

    // Admin area: path of its routes (any area or none, e.g. '/blog-admin');
    // false: no routes. The controllers use the plugin's own `Manage`
    // prefix and extend your App\Controller\AppController: protect the path.
    'manage' => [
        // URL path of the admin pages; null: /<prefix>/blog; false: no
        // routes (connect your own).
        'path' => '/admin/blog',
        // Routing prefix of the admin pages, e.g. 'Admin' or 'Admin/Blog'.
        // The controllers and templates stay in Manage; Crowd's permissions
        // carry the prefix (`Crier.Admin/Posts`). Default: 'Manage'.
        'prefix' => 'Manage',
        // Layout of the admin pages; null keeps the app's default.
        'layout' => null,
        // true if the layout shows the `title` and `actions` view blocks and
        // the breadcrumbs (as Cronyx's admin layout does); otherwise the
        // pages render their own header. null: true with Cronyx's layout.
        'useBlocks' => null,
        // Rows per page in the lists.
        'limit' => 25,
    ],

    // Tags.
    'tags' => [
        // Tag input (`$this->Crier->tagInput()`, the post form): tags as
        // chips with suggestions from the existing tags, most used first.
        // Number of suggestions sent with the page; 0: none.
        'suggest' => 1000,
        // Add the tag input's CSS and JS to the `css` and `script` view blocks.
        'assets' => true,
        // Tag cloud (`$this->Crier->tagCloud()`, the blog's sidebar): defaults
        // of its options.
        'cloud' => [
            // Most used tags shown.
            'limit' => 30,
            // Only tags with at least this many visible posts.
            'min' => 1,
            // 'name' or 'count' (most used first).
            'order' => 'name',
            // 'cloud' or 'list'.
            'style' => 'cloud',
            // Font sizes of the cloud (1 to 5).
            'steps' => 5,
        ],
    ],

    // Block editor (`$this->BlockEditor->control('blocks')`).
    'editor' => [
        // Add the editor's CSS and JS to the `css` and `script` view blocks.
        'assets' => true,
        // Load the bundled Quill and SortableJS; false if your layout
        // already loads them (window.Quill, window.Sortable).
        'quill' => true,
        'sortable' => true,
    ],

    // Media library: uploaded images for image blocks and cover images.
    'media' => [
        // Folder of the files and its web address. null: webroot/files/crier
        // and /files/crier. The folder must be writable by the web server.
        'path' => null,
        'url' => null,
        // Largest upload in bytes (PHP's upload_max_filesize and
        // post_max_size must allow it too).
        'maxSize' => 10_000_000,
        // Largest image in pixels (width × height); larger ones would need
        // too much memory for the smaller copies.
        'maxPixels' => 25_000_000,
        // Accepted types (checked on the content): MIME type => extension.
        'types' => [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ],
        // Smaller copies by name => width in pixels, made with PHP's GD
        // extension (without GD only the original is kept). Image blocks
        // offer them to the browser (srcset). Animated GIFs stay as they are.
        'sizes' => [
            'small' => 480,
            'medium' => 1024,
            'large' => 1920,
        ],
        // JPEG and WebP quality of the copies, 1–100.
        'quality' => 82,
        // Images per page in the library.
        'limit' => 24,
    ],

    // Comments below the posts. Plain text only; links are not made
    // clickable. Signed-in users write under their account's name.
    'comments' => [
        // false: no comments anywhere (stored ones stay, hidden).
        'enabled' => true,
        // Visitors who are not signed in may write (with name and e-mail
        // address; the address is never shown). false: only signed-in users.
        'guests' => true,
        // Which new comments wait for approval in the admin area:
        // 'first': until a writer (account or e-mail address) has one
        // approved comment, then they appear at once; 'all': every one;
        // 'none': none.
        'moderation' => 'first',
        // Replies to comments (one level).
        'replies' => true,
        // Close the comments of a post this many days after publishing;
        // null: never. Per post they can be switched off in its form.
        'closeAfter' => null,
        // Longest comment in characters.
        'maxLength' => 5000,
        // At most `count` comments per `minutes` from one IP address
        // (counted with a keyed hash; the address is not stored). Count 0:
        // no limit.
        'rate' => [
            'count' => 5,
            'minutes' => 10,
        ],
        // Forms sent faster than this (seconds) count as sent by a bot.
        'minSeconds' => 3,
    ],

    // Versions of posts: every save keeps the post as it was saved; the
    // post form lists them, compares two and restores the content of one.
    'revisions' => [
        'enabled' => true,
        // Versions kept per post (the oldest go first); null: all.
        'keep' => 25,
        // Saves of the same person within this many minutes become one
        // version; 0: every save its own.
        'mergeMinutes' => 10,
    ],

    // Automatic saves of the post form: while someone writes, the form is
    // kept in the background (without saving the post) whenever it changed;
    // opened again, the form offers to restore it. Saving the post removes it.
    'autosave' => [
        'enabled' => true,
        // Seconds between the checks for changes (at least 5).
        'interval' => 30,
        // Ask before leaving the page with changes that are not saved.
        'warn' => true,
        // Automatic saves untouched for this many days are removed; 0: kept.
        'keepDays' => 30,
        // Add the JS to the `script` view block.
        'assets' => true,
    ],

    // Preview of unsaved blocks (POST to the `Preview` route of the admin pages).
    'preview' => [
        // Layout of the preview page; null: the app's default layout.
        'layout' => null,
    ],

    // Languages of the code block: CSS class suffix => label.
    'code' => [
        'languages' => [
            'plaintext' => 'Text',
            'bash' => 'Bash',
            'css' => 'CSS',
            'html' => 'HTML',
            'javascript' => 'JavaScript',
            'json' => 'JSON',
            'php' => 'PHP',
            'sql' => 'SQL',
            'yaml' => 'YAML',
        ],
    ],

    // Other plugins of the family. null: used when the plugin is loaded;
    // false: never used.
    // - Cronyx: the admin pages take its `admin` layout (with title,
    //   actions and breadcrumbs) unless `manage.layout` is set.
    // - Croute: the admin pages appear in automatic menus (#[Nav], menu
    //   `admin`, group `Blog`); categories, posts and tags become data
    //   sources for menus (`crier_categories`, `crier_posts`, `crier_tags`).
    // - Crowd: posts belong to the user who wrote them (#[OwnRecords]):
    //   roles with `Posts::edit` work on their own posts, `Posts::edit@all`
    //   on all. `bin/cake crier roles` creates the roles author and editor.
    //   With `'crowd' => false` (or Crowd's `authorization` off) posts are
    //   not limited to their owners: every role allowed `Posts::edit`
    //   edits all posts.
    'cronyx' => null,
    'croute' => null,
    'crowd' => null,

    // User accounts authors can be linked to, so that a signed-in user
    // writes as their author. Account ids must be whole numbers (the
    // `user_id` columns are integers). `table`: null takes Crowd's users when Crowd
    // is used; any table works (`'Users'`). `title`: field shown in the
    // select box; null: the table's display field. `profile`: with Crowd's
    // users, Crowd's profile page shows a section "Author in the blog" to
    // users linked to an author, who change its name, text and picture
    // there; false: not. `picture`: an author without a picture of their
    // own shows the picture of their account (Crowd's profile picture,
    // only while the account is active and its profile page public;
    // another table: its entities' avatarUrl()); false: none. `posts`:
    // Crowd's public profile pages list this many of the latest posts of
    // the person's author (section "In the blog"); 0: none.
    'users' => [
        'table' => null,
        'title' => null,
        'profile' => true,
        'picture' => true,
        'posts' => 5,
    ],
];
