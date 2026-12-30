<?php
$__nav_page   = basename($_SERVER['SCRIPT_NAME']);
$__nav_active = $nav_active ?? $__nav_page;

$__nav_items = [
  'index.php' => ['label' => 'Accounts', 'href' => 'index.php'],
  'log'       => ['label' => 'Audit log', 'href' => 'index.php?log=1'],
];
?>
<div class="nav">
  <h1>Dropmap admin</h1>
  <div>
    <?php foreach ($__nav_items as $__key => $__item): ?>
      <a href="<?= h($__item['href']) ?>" class="<?= $__nav_active === $__key ? 'active' : '' ?>"><?= h($__item['label']) ?></a>
    <?php endforeach; ?>
    <a href="<?= h($site) ?>/" target="_blank">Site</a>
  </div>
</div>
