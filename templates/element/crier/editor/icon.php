<?php
/**
 * Small line icon of the editor, without any icon font.
 *
 * @var \Cake\View\View $this
 * @var string $name up, down, plus, copy, chevron, x or grip
 */
$paths = [
    'up' => '<path d="M8 13V3M3.5 7.5 8 3l4.5 4.5"/>',
    'down' => '<path d="M8 3v10M3.5 8.5 8 13l4.5-4.5"/>',
    'plus' => '<path d="M8 3v10M3 8h10"/>',
    'copy' => '<rect x="5.5" y="5.5" width="7.5" height="7.5" rx="1.5"/><path d="M3 10.5V4a1 1 0 0 1 1-1h6.5"/>',
    'chevron' => '<path d="m4 6 4 4 4-4"/>',
    'x' => '<path d="m4 4 8 8m0-8-8 8"/>',
    'grip' => '<g fill="currentColor" stroke="none"><circle cx="6" cy="4" r="1.2"/><circle cx="10" cy="4" r="1.2"/>'
        . '<circle cx="6" cy="8" r="1.2"/><circle cx="10" cy="8" r="1.2"/><circle cx="6" cy="12" r="1.2"/><circle cx="10" cy="12" r="1.2"/></g>',
];
?>
<svg class="crier-icon" viewBox="0 0 16 16" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.5"
    stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><?= $paths[$name] ?? '' ?></svg>
