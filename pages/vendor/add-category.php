<?php
// ============================================================
//  add-category.php — Créer une catégorie depuis le formulaire produit (vendeur, JSON)
// ============================================================
require_once __DIR__ . '/../../includes/functions.php';

require_post();
require_role_json(ROLE_SELLER);
verify_csrf();

$body = json_decode(file_get_contents('php://input'), true) ?: [];
$name = ucfirst(mb_strtolower(trim((string) ($body['name'] ?? ''))));

if ($name === '' || mb_strlen($name) > 50 || !preg_match('/^[\p{L}\p{N} &\'-]+$/u', $name)) {
    json_response(['error' => 'Category name must be 1-50 letters, numbers or spaces'], 422);
}

// Éviter les doublons
$check = $pdo->prepare('SELECT id_categorie, name_categorie FROM categories WHERE name_categorie = ? LIMIT 1');
$check->execute([$name]);
if ($existing = $check->fetch(PDO::FETCH_ASSOC)) {
    json_response(['id' => (int) $existing['id_categorie'], 'name' => $existing['name_categorie']]);
}

$stmt = $pdo->prepare('INSERT INTO categories (name_categorie) VALUES (?)');
$stmt->execute([$name]);

json_response(['id' => (int) $pdo->lastInsertId(), 'name' => $name]);
