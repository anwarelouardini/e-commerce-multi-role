<?php
// ============================================================
//  security.php — Sessions, contrôle d'accès, CSRF, uploads
// ============================================================

require_once __DIR__ . '/config.php';

if (!defined('ROLE_ADMIN'))    define('ROLE_ADMIN',    1);
if (!defined('ROLE_SELLER'))   define('ROLE_SELLER',   2);
if (!defined('ROLE_CUSTOMER')) define('ROLE_CUSTOMER', 3);

// ─── Session ────────────────────────────────────────────────

function is_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (($_SERVER['SERVER_PORT'] ?? null) == 443);
}

/** Démarre la session avec des cookies sécurisés (HttpOnly, SameSite, Secure en HTTPS). */
function start_secure_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('GAAMSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => BASE_URL,
        'secure'   => is_https(),
        'httponly' => true,   // inaccessible depuis JavaScript
        'samesite' => 'Lax',  // non envoyé par les formulaires POST d'autres sites
    ]);
    session_start();
}

/** À appeler juste après une connexion réussie : empêche la fixation de session. */
function regenerate_session(): void {
    session_regenerate_id(true);
    unset($_SESSION['csrf_token']);
}

function destroy_session(): void {
    start_secure_session();
    $_SESSION = [];
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires'  => time() - 42000,
        'path'     => $params['path'],
        'secure'   => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'],
    ]);
    session_destroy();
}

// ─── En-têtes HTTP de sécurité ──────────────────────────────

function send_security_headers(): void {
    if (headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');           // pas de "devinette" du type de fichier
    header('X-Frame-Options: DENY');                      // anti-clickjacking
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'");
    if (is_https()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
    header_remove('X-Powered-By');
}

// ─── Contrôle d'accès ───────────────────────────────────────

function is_logged_in(): bool {
    return isset($_SESSION['user_id']);
}

function current_role(): ?int {
    return isset($_SESSION['role']) ? (int) $_SESSION['role'] : null;
}

function redirect(string $path): never {
    header('Location: ' . BASE_URL . ltrim($path, '/'));
    exit;
}

/** Page d'accueil correspondant au rôle de l'utilisateur connecté. */
function home_for_role(?int $role): string {
    return match ($role) {
        ROLE_ADMIN  => 'pages/admin/dashboard.php',
        ROLE_SELLER => 'pages/vendor/seller-profile.php',
        default     => 'pages/customer/user-profil.php',
    };
}

/** Pour les pages HTML : redirige vers le login si l'utilisateur n'a pas l'un des rôles demandés. */
function require_role(int ...$roles): void {
    if (!is_logged_in()) {
        redirect('pages/authentification/login.php');
    }
    if ($roles && !in_array(current_role(), $roles, true)) {
        redirect(home_for_role(current_role()));
    }
}

function require_login(): void {
    require_role();
}

/** Pour les endpoints JSON appelés en fetch() : répond 401/403 au lieu de rediriger. */
function require_role_json(int ...$roles): void {
    if (!is_logged_in()) {
        json_response(['success' => false, 'error' => 'Unauthorized'], 401);
    }
    if ($roles && !in_array(current_role(), $roles, true)) {
        json_response(['success' => false, 'error' => 'Forbidden'], 403);
    }
}

function json_response(array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

function require_post(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: POST');
        json_response(['success' => false, 'error' => 'Method not allowed'], 405);
    }
}

/** ID du vendeur connecté (récupéré en base si absent de la session). */
function current_seller_id(PDO $pdo): int {
    if (empty($_SESSION['id_seller'])) {
        $stmt = $pdo->prepare('SELECT id_seller FROM sellers WHERE id_user = ?');
        $stmt->execute([(int) $_SESSION['user_id']]);
        $_SESSION['id_seller'] = (int) $stmt->fetchColumn();
    }
    return (int) $_SESSION['id_seller'];
}

/** ID client du client connecté (récupéré en base si absent de la session). */
function current_customer_id(PDO $pdo): int {
    if (empty($_SESSION['id_customer'])) {
        $stmt = $pdo->prepare('SELECT id_customer FROM customers WHERE id_user = ?');
        $stmt->execute([(int) $_SESSION['user_id']]);
        $_SESSION['id_customer'] = (int) $stmt->fetchColumn();
    }
    return (int) $_SESSION['id_customer'];
}

// ─── CSRF ───────────────────────────────────────────────────

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** Champ caché à placer dans chaque <form method="POST">. */
function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Vérifie le jeton CSRF d'une requête POST (champ "csrf_token" d'un formulaire
 * ou en-tête "X-CSRF-Token" d'un fetch()). Arrête la requête s'il est invalide.
 */
function verify_csrf(): void {
    $sent = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';
    if (!is_string($sent) || $expected === '' || !hash_equals($expected, $sent)) {
        $isJson = str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')
               || isset($_SERVER['HTTP_X_CSRF_TOKEN']);
        if ($isJson) {
            json_response(['success' => false, 'error' => 'Invalid CSRF token'], 419);
        }
        http_response_code(419);
        die('Your session has expired or the form is invalid. Please go back, reload the page and try again.');
    }
}

// ─── Limitation des tentatives de connexion ─────────────────

function login_throttle_file(): string {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    return sys_get_temp_dir() . '/gaam_login_' . hash('sha256', $ip);
}

/** Nombre de secondes à attendre avant un nouvel essai (0 = autorisé). */
function login_lockout_remaining(): int {
    $file = login_throttle_file();
    if (!is_file($file)) return 0;
    $data = json_decode((string) file_get_contents($file), true) ?: [];
    if (($data['count'] ?? 0) >= 5 && time() - ($data['last'] ?? 0) < 900) {
        return 900 - (time() - $data['last']);
    }
    return 0;
}

function login_record_failure(): void {
    $file = login_throttle_file();
    $data = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
    if (time() - ($data['last'] ?? 0) >= 900) {
        $data['count'] = 0;
    }
    $data['count'] = ($data['count'] ?? 0) + 1;
    $data['last']  = time();
    @file_put_contents($file, json_encode($data), LOCK_EX);
}

function login_clear_failures(): void {
    @unlink(login_throttle_file());
}

// ─── Upload d'images ────────────────────────────────────────

/**
 * Valide et enregistre une image envoyée par formulaire.
 * - vérifie le vrai type du fichier (contenu, pas l'extension envoyée par le client)
 * - n'accepte que JPG / PNG / WEBP / GIF, 3 Mo max
 * - choisit elle-même l'extension et un nom aléatoire
 *
 * @return array{ok: bool, filename: ?string, error: ?string}
 *         ok=true et filename=null si aucun fichier n'a été envoyé.
 */
function handle_image_upload(?array $file, string $destDir, string $prefix = 'img'): array {
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'filename' => null, 'error' => null];
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return ['ok' => false, 'filename' => null, 'error' => 'Image upload failed.'];
    }
    if ($file['size'] <= 0 || $file['size'] > 3 * 1024 * 1024) {
        return ['ok' => false, 'filename' => null, 'error' => 'Image must be smaller than 3 MB.'];
    }

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset($allowed[$mime]) || @getimagesize($file['tmp_name']) === false) {
        return ['ok' => false, 'filename' => null, 'error' => 'Only JPG, PNG, WEBP or GIF images are allowed.'];
    }

    $prefix   = preg_replace('/[^a-zA-Z0-9_-]/', '', $prefix) ?: 'img';
    $filename = $prefix . '-' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
    $destDir  = rtrim($destDir, '/');

    if (!is_dir($destDir) && !mkdir($destDir, 0755, true)) {
        return ['ok' => false, 'filename' => null, 'error' => 'Upload directory is not writable.'];
    }
    if (!move_uploaded_file($file['tmp_name'], $destDir . '/' . $filename)) {
        return ['ok' => false, 'filename' => null, 'error' => 'Could not save the image.'];
    }
    return ['ok' => true, 'filename' => $filename, 'error' => null];
}

/** Supprime une ancienne image uploadée (uniquement un simple nom de fichier, dans le dossier donné). */
function delete_uploaded_image(?string $filename, string $dir): void {
    if (!$filename || $filename !== basename($filename) || str_starts_with($filename, 'http')) {
        return;
    }
    $path = rtrim($dir, '/') . '/' . $filename;
    if (is_file($path)) {
        @unlink($path);
    }
}
