<?php
/**
 * Manage inventory categories (Furniture, Electrical Equipment, ...) and the
 * item types inside them (Student Chairs, Electric Fans, ...). Admins can add
 * their own categories and items at any time.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/widgets.php';
require_once __DIR__ . '/../includes/inventory.php';
$me = require_login('admin');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $act = $_POST['action'] ?? ''; $id = (int)($_POST['id'] ?? 0);

    if ($act === 'cat_add' || $act === 'cat_edit') {
        $name = trim($_POST['name'] ?? ''); $desc = trim($_POST['description'] ?? '');
        $order = (int)($_POST['sort_order'] ?? 0);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 80) $errors[] = 'Category name must be 2 to 80 characters.';
        if (mb_strlen($desc) > 255) $errors[] = 'Description can be up to 255 characters.';
        if (!$errors && q('SELECT id FROM inventory_categories WHERE name = ? AND id <> ?', [$name, $id])->fetch()) $errors[] = 'A category with that name already exists.';
        if (!$errors) {
            if ($act === 'cat_add') q('INSERT INTO inventory_categories (name, description, sort_order) VALUES (?,?,?)', [$name, $desc, $order]);
            else q('UPDATE inventory_categories SET name = ?, description = ?, sort_order = ? WHERE id = ?', [$name, $desc, $order, $id]);
            flash('success', $act === 'cat_add' ? 'Category added.' : 'Category updated.');
            redirect('admin/inventory_categories.php');
        }
    } elseif ($act === 'cat_delete') {
        if ((int)q('SELECT COUNT(*) FROM inventory_items WHERE category_id = ?', [$id])->fetchColumn() > 0) {
            flash('error', 'This category is used by inventory records, so it cannot be deleted.');
        } else {
            q('DELETE FROM inventory_categories WHERE id = ?', [$id]); // item types cascade
            flash('success', 'Category and its item types were deleted.');
        }
        redirect('admin/inventory_categories.php');
    } elseif ($act === 'type_add' || $act === 'type_edit') {
        $catId = (int)($_POST['category_id'] ?? 0); $name = trim($_POST['name'] ?? '');
        if (!q('SELECT id FROM inventory_categories WHERE id = ?', [$catId])->fetch()) $errors[] = 'Choose a category for this item.';
        if ($name === '' || mb_strlen($name) > 100) $errors[] = 'Item type name is required (up to 100 characters).';
        if (!$errors && q('SELECT id FROM inventory_item_types WHERE category_id = ? AND name = ? AND id <> ?', [$catId, $name, $id])->fetch()) $errors[] = 'That item type already exists in this category.';
        if (!$errors) {
            if ($act === 'type_add') q('INSERT INTO inventory_item_types (category_id, name) VALUES (?,?)', [$catId, $name]);
            else q('UPDATE inventory_item_types SET category_id = ?, name = ? WHERE id = ?', [$catId, $name, $id]);
            flash('success', $act === 'type_add' ? 'Item type added.' : 'Item type updated.');
            redirect('admin/inventory_categories.php');
        }
    } elseif ($act === 'type_delete') {
        if ((int)q('SELECT COUNT(*) FROM inventory_items WHERE item_type_id = ?', [$id])->fetchColumn() > 0) {
            flash('error', 'This item type is used by inventory records, so it cannot be deleted.');
        } else {
            q('DELETE FROM inventory_item_types WHERE id = ?', [$id]);
            flash('success', 'Item type deleted.');
        }
        redirect('admin/inventory_categories.php');
    }
}

$qs     = trim($_GET['q'] ?? '');
$catF   = (int)($_GET['category'] ?? 0);
$status = $_GET['status'] ?? '';            // used (has inventory records) | unused
$sort   = $_GET['sort'] ?? 'order';
$dir    = strtolower($_GET['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
$per    = (int)($_GET['per'] ?? 25);
if (!in_array($per, [10, 25, 50, 100], true)) $per = 25;

$where = ['1=1']; $p = [];
if ($qs !== '') { $where[] = '(c.name LIKE ? OR c.description LIKE ?)'; array_push($p, "%$qs%", "%$qs%"); }
if ($status === 'used')   $where[] = 'EXISTS (SELECT 1 FROM inventory_items i WHERE i.category_id = c.id)';
if ($status === 'unused') $where[] = 'NOT EXISTS (SELECT 1 FROM inventory_items i WHERE i.category_id = c.id)';
$cw = implode(' AND ', $where);
$orders = ['name' => 'c.name', 'types' => 'types', 'items' => 'items', 'created' => 'c.created_at'];
$orderCol = $orders[$sort] ?? 'c.sort_order';
$catTotal = (int)q("SELECT COUNT(*) FROM inventory_categories c WHERE $cw", $p)->fetchColumn();
[$cpage, $cpages, $coff, $per] = paginate($catTotal, $per, 'cpage');
$cats = q("SELECT c.*, (SELECT COUNT(*) FROM inventory_item_types t WHERE t.category_id = c.id) AS types,
        (SELECT COUNT(*) FROM inventory_items i WHERE i.category_id = c.id) AS items
    FROM inventory_categories c WHERE $cw ORDER BY $orderCol $dir, c.name LIMIT $per OFFSET $coff", $p)->fetchAll();

$tw = ['1=1']; $tp = [];
if ($qs !== '')    { $tw[] = '(t.name LIKE ? OR c.name LIKE ?)'; $like = "%$qs%"; array_push($tp, $like, $like); }
if ($catF)         { $tw[] = 't.category_id = ?'; $tp[] = $catF; }
$tw = implode(' AND ', $tw);
$typeTotal = (int)q("SELECT COUNT(*) FROM inventory_item_types t JOIN inventory_categories c ON c.id = t.category_id WHERE $tw", $tp)->fetchColumn();
[$page, $pages, $off, $per] = paginate($typeTotal, $per);
$types = q("SELECT t.*, c.name AS category, c.sort_order, (SELECT COUNT(*) FROM inventory_items i WHERE i.item_type_id = t.id) AS items
    FROM inventory_item_types t JOIN inventory_categories c ON c.id = t.category_id WHERE $tw ORDER BY c.sort_order, t.name LIMIT $per OFFSET $off", $tp)->fetchAll();
$allCats = q('SELECT id, name FROM inventory_categories ORDER BY sort_order, name')->fetchAll();
$sum = q('SELECT (SELECT COUNT(*) FROM inventory_categories) cats, (SELECT COUNT(*) FROM inventory_item_types) types, (SELECT COUNT(*) FROM inventory_items) items')->fetch();
$pageTitle = 'Category Management'; $active = 'inventory_mgmt'; $invTab = 'categories';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/inv_nav.php';
foreach ($errors as $m) echo '<div class="alert alert-error">' . e($m) . '</div>'; ?>
<div class="stats">
  <?= stat_card('Categories', $sum['cats'], 'Furniture, electrical, …', 'folder', 'admin/inventory_categories.php') ?>
  <?= stat_card('Item types', $sum['types'], 'Items available to record', 'box', 'admin/inventory_categories.php') ?>
  <?= stat_card('Inventory records', $sum['items'], 'Items counted in rooms', 'grid', 'admin/facilities.php') ?>
  <?= stat_card('Rooms', (int)q('SELECT COUNT(*) FROM rooms')->fetchColumn(), 'Registered classrooms', 'building', 'admin/rooms.php') ?>
</div>

<div class="grid-2 asym">
  <div class="stack">
    <form class="filters card" method="get">
      <input type="search" name="q" value="<?= e($qs) ?>" placeholder="Search categories and item types">
      <select name="category"><option value="">All categories</option><?php foreach ($allCats as $c): ?><option value="<?= $c['id'] ?>" <?= $catF === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
      <select name="status"><option value="">Any status</option><option value="used" <?= $status === 'used' ? 'selected' : '' ?>>In use</option><option value="unused" <?= $status === 'unused' ? 'selected' : '' ?>>Unused</option></select>
      <select name="sort"><?php foreach (['order' => 'Sort order', 'name' => 'Category name', 'types' => 'Item types', 'items' => 'Items recorded', 'created' => 'Date created'] as $k => $l): ?><option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>>Sort: <?= e($l) ?></option><?php endforeach; ?></select>
      <select name="dir"><option value="asc" <?= $dir === 'asc' ? 'selected' : '' ?>>Ascending</option><option value="desc" <?= $dir === 'desc' ? 'selected' : '' ?>>Descending</option></select>
      <?= per_page($per) ?>
      <button class="btn btn-primary">Apply</button><a class="btn btn-light" href="?">Clear</a>
    </form>

    <div class="card"><div class="card-head"><h3>Categories</h3></div><div class="table-wrap"><table>
      <thead><tr>
        <th><?= sort_link('name', 'Category', $sort, $dir) ?></th>
        <th><?= sort_link('types', 'Types', $sort, $dir) ?></th>
        <th><?= sort_link('items', 'Items', $sort, $dir) ?></th>
        <th><?= sort_link('created', 'Created', $sort, $dir) ?></th>
        <th></th>
      </tr></thead><tbody>
      <?php foreach ($cats as $c): ?>
        <tr>
          <td><strong><?= e($c['name']) ?></strong><br><small class="muted"><?= e($c['description'] ?: 'No description') ?></small></td>
          <td><?= (int)$c['types'] ?></td>
          <td><?= (int)$c['items'] ?></td>
          <td><?= e(fdate($c['created_at'])) ?></td>
          <td class="row-actions">
            <button type="button" class="btn btn-light btn-sm" data-open="dlg-cat" data-action="cat_edit" data-id="<?= $c['id'] ?>" data-name="<?= e($c['name']) ?>" data-description="<?= e($c['description']) ?>" data-sort_order="<?= (int)$c['sort_order'] ?>" data-title="Edit category">Edit</button>
            <form method="post" data-confirm="Delete category “<?= e($c['name']) ?>” and its item types?"><?= csrf_field() ?><input type="hidden" name="action" value="cat_delete"><input type="hidden" name="id" value="<?= $c['id'] ?>"><button class="btn btn-danger btn-sm">Delete</button></form>
          </td>
        </tr>
      <?php endforeach; if (!$cats) echo empty_row(5, 'No categories match your search or filters.'); ?>
    </tbody></table></div>
    <div class="tbl-foot"><span><?= showing($catTotal, $coff, count($cats), 'category') ?></span></div>
    <?= pager($cpage, $cpages, 'cpage') ?></div>

    <div class="card"><div class="card-head"><h3>Item types</h3><span class="muted"><?= $typeTotal ?> in total</span></div><div class="table-wrap"><table>
      <thead><tr><th>Item type</th><th>Category</th><th>Items recorded</th><th></th></tr></thead><tbody>
      <?php foreach ($types as $t): ?>
        <tr>
          <td><strong><?= e($t['name']) ?></strong></td>
          <td><?= e($t['category']) ?></td>
          <td><?= (int)$t['items'] ?></td>
          <td class="row-actions">
            <button type="button" class="btn btn-light btn-sm" data-open="dlg-type" data-action="type_edit" data-id="<?= $t['id'] ?>" data-category_id="<?= $t['category_id'] ?>" data-name="<?= e($t['name']) ?>" data-title="Edit item type">Edit</button>
            <form method="post" data-confirm="Delete item type “<?= e($t['name']) ?>”?"><?= csrf_field() ?><input type="hidden" name="action" value="type_delete"><input type="hidden" name="id" value="<?= $t['id'] ?>"><button class="btn btn-danger btn-sm">Delete</button></form>
          </td>
        </tr>
      <?php endforeach; if (!$types) echo empty_row(4, 'No item types match.'); ?>
    </tbody></table></div>
    <div class="tbl-foot"><span><?= showing($typeTotal, $off, count($types), 'item type') ?></span></div>
    <?= pager($page, $pages) ?></div>
  </div>

  <div class="stack">
    <form method="post" class="card" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="cat_add"><div class="card-head"><h3>Add a category</h3></div>
      <label for="c_name">Name</label><input id="c_name" name="name" maxlength="80" placeholder="e.g. Sports Equipment" required>
      <label for="c_desc">Description</label><textarea id="c_desc" name="description" rows="2" maxlength="255"></textarea>
      <label for="c_order">Sort order</label><input id="c_order" name="sort_order" type="number" value="10" step="1">
      <button class="btn btn-primary btn-block">Add category</button></form>

    <form method="post" class="card" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="type_add"><div class="card-head"><h3>Add an item type</h3></div>
      <label for="t_cat">Category</label><select id="t_cat" name="category_id" required><option value="">Choose a category…</option><?php foreach ($allCats as $c): ?><option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select>
      <label for="t_name">Item type name</label><input id="t_name" name="name" maxlength="100" placeholder="e.g. Basketballs" required>
      <button class="btn btn-primary btn-block">Add item type</button></form>
  </div>
</div>

<dialog id="dlg-cat"><form method="post" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="cat_add"><input type="hidden" name="id"><h3 data-text="title">Edit category</h3>
  <label for="ec_name">Name</label><input id="ec_name" name="name" maxlength="80" required>
  <label for="ec_desc">Description</label><textarea id="ec_desc" name="description" rows="2" maxlength="255"></textarea>
  <label for="ec_order">Sort order</label><input id="ec_order" name="sort_order" type="number" step="1" value="0">
  <div class="form-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-primary">Save changes</button></div></form></dialog>

<dialog id="dlg-type"><form method="post" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="type_add"><input type="hidden" name="id"><h3 data-text="title">Edit item type</h3>
  <label for="et_cat">Category</label><select id="et_cat" name="category_id" required><?php foreach ($allCats as $c): ?><option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select>
  <label for="et_name">Item type name</label><input id="et_name" name="name" maxlength="100" required>
  <div class="form-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-primary">Save changes</button></div></form></dialog>
<?php inv_nav_close(); include __DIR__ . '/../includes/footer.php';
