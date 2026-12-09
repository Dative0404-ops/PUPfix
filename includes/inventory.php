<?php
/**
 * Classroom facilities & equipment inventory: shared queries, audit-trail logging
 * and report/export helpers. Requires bootstrap.php.
 */
require_once __DIR__ . '/bootstrap.php';

/** Condition keys => human labels (matches the four condition statuses). */
const INV_CONDITIONS = ['good' => 'Good', 'damaged' => 'Damaged', 'broken' => 'Broken', 'missing' => 'Missing'];
/** Condition columns in inventory_items / inventory_history. */
const INV_COND_COLS = ['good' => 'good_qty', 'damaged' => 'damaged_qty', 'broken' => 'broken_qty', 'missing' => 'missing_qty'];

/** Every building known to the room registry or the chair inventory. */
function inv_buildings(): array {
    $rows = q("SELECT building FROM rooms WHERE building <> '' UNION SELECT building FROM inventory_rooms WHERE building <> '' ORDER BY building")->fetchAll();
    return array_column($rows, 'building');
}

/** Room registry rows (id, building, name, notes), optionally limited to one building. */
function inv_rooms(?string $building = null): array {
    if ($building !== null && $building !== '') return q('SELECT * FROM rooms WHERE building = ? ORDER BY name', [$building])->fetchAll();
    return q('SELECT * FROM rooms ORDER BY building, name')->fetchAll();
}

/** One room registry row, or null. */
function inv_room(int $id): ?array {
    return q('SELECT * FROM rooms WHERE id = ?', [$id])->fetch() ?: null;
}

/** Categories ordered for display. */
function inv_categories(): array {
    return q('SELECT * FROM inventory_categories ORDER BY sort_order, name')->fetchAll();
}

/** Item types (with their category name), optionally limited to one category. */
function inv_item_types(?int $categoryId = null): array {
    if ($categoryId) return q('SELECT t.*, c.name AS category FROM inventory_item_types t JOIN inventory_categories c ON c.id = t.category_id WHERE t.category_id = ? ORDER BY t.name', [$categoryId])->fetchAll();
    return q('SELECT t.*, c.name AS category, c.sort_order FROM inventory_item_types t JOIN inventory_categories c ON c.id = t.category_id ORDER BY c.sort_order, t.name')->fetchAll();
}

/** A condition badge span (Good / Damaged / Broken / Missing). */
function cond_badge(string $cond): string {
    return '<span class="badge b-' . strtolower($cond) . '">' . e($cond) . '</span>';
}

/** Validates and stores an optional image field. Returns [filename|null, error|null]; null filename means no file was chosen. */
function store_optional_image(string $field): array {
    $f = $_FILES[$field] ?? null;
    if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) return [null, null];
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) return [null, 'The photo is larger than the server allows (upload_max_filesize is ' . ini_get('upload_max_filesize') . ').'];
    if ($f['error'] !== UPLOAD_ERR_OK) return [null, 'The photo could not be uploaded. Try again.'];
    if ($f['size'] > MAX_UPLOAD_BYTES) return [null, 'The photo is larger than ' . (int)(MAX_UPLOAD_BYTES / 1048576) . ' MB.'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if ($ext === null || !@getimagesize($f['tmp_name'])) return [null, 'The photo must be a JPG, PNG or WebP image.'];
    if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
    $name = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], UPLOAD_DIR . $name)) return [null, 'The photo could not be saved.'];
    return [$name, null];
}

/**
 * Append one row to the inventory audit trail.
 * $before / $after are null or ['good'=>n,'damaged'=>n,'broken'=>n,'missing'=>n].
 */
function inv_log(int $itemId, string $building, string $room, string $itemName, string $action, ?array $before, ?array $after, string $remarks, ?int $uid, string $uname): void {
    q('INSERT INTO inventory_history (item_id, building, room, item_name, action, good_before, good_after, damaged_before, damaged_after, broken_before, broken_after, missing_before, missing_after, remarks, changed_by, changed_by_name) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [$itemId, $building, $room, $itemName, $action,
         $before['good'] ?? null, $after['good'] ?? null,
         $before['damaged'] ?? null, $after['damaged'] ?? null,
         $before['broken'] ?? null, $after['broken'] ?? null,
         $before['missing'] ?? null, $after['missing'] ?? null,
         mb_substr($remarks, 0, 500), $uid, mb_substr($uname, 0, 100)]);
}

/** Human-readable "Good 40 → 38, Broken 2 → 3" summary of one history row. */
function hist_change(array $h): string {
    $parts = [];
    foreach (INV_CONDITIONS as $key => $label) {
        $b = $h[$key . '_before']; $a = $h[$key . '_after'];
        if ($b === null && $a === null) continue;
        if ((int)$b === (int)$a && $b !== null && $a !== null) continue;
        $parts[] = $label . ' ' . ($b === null ? '—' : (int)$b) . ' → ' . ($a === null ? '—' : (int)$a);
    }
    return $parts ? implode(', ', $parts) : 'No quantity change';
}

/** Headline totals used by the dashboard and reports. */
function inv_totals(): array {
    $t = q('SELECT COUNT(*) records, COALESCE(SUM(total_qty),0) total, COALESCE(SUM(good_qty),0) good, COALESCE(SUM(damaged_qty),0) damaged, COALESCE(SUM(broken_qty),0) broken, COALESCE(SUM(missing_qty),0) missing FROM inventory_items')->fetch();
    $t['rooms'] = (int)q('SELECT COUNT(*) FROM rooms')->fetchColumn();
    $t['buildings'] = (int)q("SELECT COUNT(DISTINCT building) FROM rooms WHERE building <> ''")->fetchColumn();
    return $t;
}

/** Sends rows as a UTF-8 CSV download (BOM so Excel opens it correctly) and stops. */
function inv_csv(string $filename, array $headers, array $rows): void {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $headers);
    foreach ($rows as $r) fputcsv($out, array_map(fn($v) => (string)$v, $r));
    fclose($out);
    exit;
}

/** Sends rows as an Excel-readable spreadsheet (.xls via an HTML table) and stops. */
function inv_excel(string $filename, string $title, array $headers, array $rows): void {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo "\xEF\xBB\xBF";
    echo '<html><head><meta charset="utf-8"><title>' . e($title) . '</title></head><body>';
    echo '<h3>' . e($title) . '</h3><table border="1" cellspacing="0" cellpadding="4"><thead><tr>';
    foreach ($headers as $h) echo '<th>' . e($h) . '</th>';
    echo '</tr></thead><tbody>';
    foreach ($rows as $r) { echo '<tr>'; foreach ($r as $c) echo '<td>' . e((string)$c) . '</td>'; echo '</tr>'; }
    echo '</tbody></table></body></html>';
    exit;
}
