<?php
// ============================================================
//  update-order-status.php — Changer le statut d'une commande (vendeur, JSON)
// ============================================================
require_once __DIR__ . '/../../includes/functions.php';

require_post();
require_role_json(ROLE_SELLER);
verify_csrf();

$data   = json_decode(file_get_contents('php://input'), true) ?: [];
$id     = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$status = $data['status'] ?? '';

if (!$id || !in_array($status, ['pending', 'processing', 'shipped', 'delivered', 'cancelled'], true)) {
    json_response(['success' => false, 'error' => 'Invalid data'], 422);
}

// Le vendeur ne peut modifier que les commandes qui contiennent un de ses produits
if (!updateOrderStatus($pdo, $id, $status, current_seller_id($pdo))) {
    json_response(['success' => false, 'error' => 'Order not found'], 404);
}

json_response(['success' => true]);
