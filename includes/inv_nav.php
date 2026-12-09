<?php
/**
 * Inventory Management module header: breadcrumb + internal tab navigation.
 * Set $invTab before including this file. The five inventory functions live in
 * this single module; only the "Inventory Management" sidebar entry is shown.
 *
 * $invTab: overview | chairs | broken | facilities | rooms | categories
 */
$invTab  = $invTab ?? 'overview';
$INV_TABS = [
    'overview'   => ['Overview',             'admin/inventory_management.php'],
    'chairs'     => ['Chair Inventory',      'admin/inventory.php'],
    'broken'     => ['Broken Chairs',        'admin/broken_chairs.php'],
    'facilities' => ['Facilities Inventory', 'admin/facilities.php'],
    'rooms'      => ['Room Management',      'admin/rooms.php'],
    'categories' => ['Category Management',  'admin/inventory_categories.php'],
];
if (!isset($INV_TABS[$invTab])) $invTab = 'overview';
?>
<div class="mod-head">
  <nav class="breadcrumb" aria-label="Breadcrumb">
    <a href="<?= url('admin/dashboard.php') ?>">Dashboard</a>
    <span class="sep" aria-hidden="true">›</span>
    <a href="<?= url('admin/inventory_management.php') ?>">Inventory Management</a>
    <span class="sep" aria-hidden="true">›</span>
    <span class="cur" aria-current="page"><?= e($INV_TABS[$invTab][0]) ?></span>
  </nav>
  <div class="inv-tabs" role="tablist">
    <?php foreach ($INV_TABS as $key => [$label, $href]): ?>
      <a role="tab" href="<?= url($href) ?>" class="inv-tab<?= $invTab === $key ? ' on' : '' ?>"<?= $invTab === $key ? ' aria-selected="true"' : ' aria-selected="false"' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
  </div>
</div>
