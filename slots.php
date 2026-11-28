<?php
/** JSON: time slots for a date, marking the ones already taken. */
require_once __DIR__ . '/includes/bootstrap.php';
$u = current_user();
header('Content-Type: application/json');
if (!$u) { http_response_code(401); echo '{"error":"auth"}'; exit; }
$date = $_GET['date'] ?? '';
$min = $u['role'] === 'admin' ? 0 : 1;
if (!valid_appt_date($date, $min)) { echo json_encode(['error' => 'Choose a weekday within the next 60 days.', 'slots' => []]); exit; }
$taken = taken_slots($date, (int)($_GET['exclude'] ?? 0));
echo json_encode(['slots' => array_map(fn($s) => ['value' => $s, 'label' => slot_label($s), 'available' => !in_array($s, $taken, true)], SLOTS)]);
