<?php
/**
 * Inventory Management module header: breadcrumb + internal tab navigation.
 * Set $invTab before including this file. The five inventory functions live in
 * this single module; only the "Inventory Management" sidebar entry is shown.
 *
 * $invTab: overview | chairs | broken | facilities | rooms | categories | reports | history
 * Call inv_nav_close() right before the footer on every page that includes this file.
 */
if (!function_exists('inv_nav_close')) {
    /** Closes the content shell opened by inv_nav.php (emit just before the footer). */
    function inv_nav_close(): void { echo '</div></div>'; }
}
$invTab = $invTab ?? 'overview';
$INV_NAV = [
    'Overview' => [
        ['overview', 'Overview', 'admin/inventory_management.php', 'grid'],
    ],
    'Inventory' => [
        ['chairs', 'Chair Inventory', 'admin/inventory.php', 'chair'],
        ['facilities', 'Facilities', 'admin/facilities.php', 'box'],
        ['broken', 'Broken Chairs', 'admin/broken_chairs.php', 'shield'],
    ],
    'Registry' => [
        ['rooms', 'Rooms', 'admin/rooms.php', 'building'],
        ['categories', 'Categories', 'admin/inventory_categories.php', 'folder'],
    ],
    'Insights' => [
        ['reports', 'Reports', 'admin/inventory_reports.php', 'file'],
        ['history', 'Activity Logs', 'admin/inventory_history.php', 'clock'],
    ],
];
$invCur = 'Overview';
foreach ($INV_NAV as $items) foreach ($items as [$k, $lbl]) if ($k === $invTab) $invCur = $lbl;
?>
<div class="mod-head">
  <nav class="breadcrumb" aria-label="Breadcrumb">
    <a href="<?= url('admin/dashboard.php') ?>">Dashboard</a>
    <span class="sep" aria-hidden="true">›</span>
    <a href="<?= url('admin/inventory_management.php') ?>">Inventory Management</a>
    <span class="sep" aria-hidden="true">›</span>
    <span class="cur" aria-current="page"><?= e($invCur) ?></span>
  </nav>
</div>
<div class="inv-shell" id="invShell">
  <aside class="inv-side" id="invSide" aria-label="Inventory sections">
    <div class="inv-side-head">
      <span class="inv-side-title">Inventory</span>
      <button type="button" class="inv-toggle" data-inv-toggle aria-controls="invSide" aria-expanded="true" aria-label="Collapse inventory menu"><?= icon('chevron') ?></button>
    </div>
    <nav>
      <?php foreach ($INV_NAV as $group => $items): ?>
        <span class="inv-group-lbl"><?= e($group) ?></span>
        <?php foreach ($items as [$key, $label, $href, $ico]): ?>
          <a class="inv-link<?= $invTab === $key ? ' on' : '' ?>" href="<?= url($href) ?>" data-label="<?= e($label) ?>" title="<?= e($label) ?>"<?= $invTab === $key ? ' aria-current="page"' : '' ?>>
            <span class="inv-ico"><?= icon($ico) ?></span><span class="inv-txt"><?= e($label) ?></span>
          </a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
  </aside>
  <div class="inv-body">
