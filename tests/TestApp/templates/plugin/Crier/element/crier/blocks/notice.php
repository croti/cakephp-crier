<?php
/**
 * App override of the notice block, as a theme would do it.
 *
 * @var \Cake\View\View $this
 * @var array<string, mixed> $data
 * @var string $id
 */
?>
<div class="alert alert-<?= $data['tone'] === 'warning' ? 'warning' : 'info' ?>" id="<?= h($id) ?>"><?= $data['html'] ?></div>
