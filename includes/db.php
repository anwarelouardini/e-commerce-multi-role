<?php
// ============================================================
//  db.php — Connexion PDO unique partagée par toute l'application
// ============================================================

require_once __DIR__ . '/config.php';

if (!isset($pdo)) {
    try {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            env('DB_HOST', 'localhost'),
            env('DB_PORT', '3306'),
            env('DB_NAME', 'ecommerce')
        );
        $pdo = new PDO($dsn, env('DB_USER', 'root'), env('DB_PASSWORD', ''), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // Vraies requêtes préparées côté MySQL (pas d'émulation)
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $err) {
        // On journalise le détail, mais on ne l'affiche jamais à l'utilisateur
        error_log('Database connection failed: ' . $err->getMessage());
        http_response_code(500);
        die('A problem occurred with the database connection. Please try again later.');
    }
}
