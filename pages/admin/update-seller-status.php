<?php
// ============================================================
//  update-seller-status.php — Approuver / suspendre un vendeur (admin, JSON)
// ============================================================
require_once __DIR__ . '/../../includes/functions.php';

require_post();
require_role_json(ROLE_ADMIN);
verify_csrf();

$data   = json_decode(file_get_contents('php://input'), true) ?: [];
$id     = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$status = $data['status'] ?? '';

if (!$id || !in_array($status, ['active', 'inactive'], true)) {
    json_response(['success' => false, 'error' => 'Invalid data'], 422);
}

if (!updateSellerStatus($pdo, $id, $status)) {
    json_response(['success' => false, 'error' => 'Seller not found'], 404);
}

json_response(['success' => true]);
