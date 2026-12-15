<?php
/**
 * @var \Cake\View\View $this
 */
?>
<title><?= h($this->fetch('title')) ?></title>
<?= $this->fetch('css') ?>
<?= $this->Flash->render() ?>
<?= $this->fetch('content') ?>
<?= $this->fetch('script') ?>
