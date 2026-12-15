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
];
