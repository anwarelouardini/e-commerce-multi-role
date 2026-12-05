<?php
require_once __DIR__ . '/../../includes/functions.php';

// Si déjà connecté, rediriger vers l'espace correspondant au rôle
if (is_logged_in()) {
    redirect(home_for_role(current_role()));
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $email    = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (($wait = login_lockout_remaining()) > 0) {
        $error = 'Trop de tentatives. Réessayez dans ' . ceil($wait / 60) . ' minute(s).';
    } elseif ($email === '' || $password === '') {
        $error = 'Email et mot de passe requis.';
    } else {
        $stmt = $pdo->prepare("
            SELECT u.*, r.role_name
            FROM users u
            JOIN roles r ON u.id_role = r.id_role
            WHERE u.email = ?
            LIMIT 1
        ");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        // Uniquement password_verify : un mot de passe n'est jamais comparé en clair
        if (!$user || !password_verify($password, $user['password'])) {
            login_record_failure();
            $error = 'Email ou mot de passe incorrect.';
        } elseif ($user['status'] === 'pending') {
            $error = 'Votre compte est en attente d\'approbation par l\'administrateur.';
        } elseif ($user['status'] !== 'active') {
            $error = 'Compte inactif. Contactez l\'administrateur.';
        } else {
            login_clear_failures();

            // Mettre à jour le hash si l'algorithme par défaut de PHP a évolué
            if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                $pdo->prepare('UPDATE users SET password = ? WHERE id_user = ?')
                    ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id_user']]);
            }

            // Nouvel identifiant de session après connexion (anti fixation de session)
            regenerate_session();

            $_SESSION['user_id']       = (int) $user['id_user'];
            $_SESSION['username']      = $user['username'];
            $_SESSION['lastname']      = $user['lastname'];
            $_SESSION['email']         = $user['email'];
            $_SESSION['role']          = (int) $user['id_role'];
            $_SESSION['role_name']     = $user['role_name'];
            $_SESSION['profile_image'] = $user['profile_image'];

            if ((int) $user['id_role'] === ROLE_SELLER) {
                $stmt2 = $pdo->prepare("SELECT id_seller, store_name FROM sellers WHERE id_user = ?");
                $stmt2->execute([$user['id_user']]);
                if ($seller = $stmt2->fetch()) {
                    $_SESSION['id_seller']  = (int) $seller['id_seller'];
                    $_SESSION['store_name'] = $seller['store_name'];
                }
            } elseif ((int) $user['id_role'] === ROLE_CUSTOMER) {
                $stmt3 = $pdo->prepare("SELECT id_customer FROM customers WHERE id_user = ?");
                $stmt3->execute([$user['id_user']]);
                if ($customer = $stmt3->fetch()) {
                    $_SESSION['id_customer'] = (int) $customer['id_customer'];
                }
            }

            redirect(home_for_role((int) $user['id_role']));
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — GAAM</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/main.css">
</head>
<body class="login">
    <header class="gaam">
        <h1 class="head">GAAM</h1>
    </header>
    <main>
        <section class="main-box container">
            <div class="icon">
                <svg class="icon-svg" xmlns="http://www.w3.org/2000/svg" width="40" height="40" fill="currentColor" viewBox="0 0 16 16">
                    <path fill-rule="evenodd" d="M8 0a4 4 0 0 1 4 4v2.05a2.5 2.5 0 0 1 2 2.45v5a2.5 2.5 0 0 1-2.5 2.5h-7A2.5 2.5 0 0 1 2 13.5v-5a2.5 2.5 0 0 1 2-2.45V4a4 4 0 0 1 4-4m0 1a3 3 0 0 0-3 3v2h6V4a3 3 0 0 0-3-3"/>
                </svg>
            </div>
            <div>
                <h1 class="head">Welcome Back</h1>
                <p class="comment">Please enter your credentials to access your account.</p>
            </div>

            <?php if (isset($_GET['msg']) && $_GET['msg'] === 'pending'): ?>
            <div class="msg msg--success">
                Compte créé ! En attente d'approbation par l'administrateur.
            </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="msg msg--error"><?= e($error) ?></div>
            <?php endif; ?>

            <form action="login.php" method="POST" class="formel" id="loginForm" novalidate>
                <?= csrf_field() ?>
                <label class="labela" for="email">EMAIL ADDRESS</label>
                <input class="entrer" type="email" name="email" id="email"
                       placeholder="name@company.com" required
                       value="<?= e($_POST['email'] ?? '') ?>">
                <span class="field-error" id="emailError"></span>

                <div class="password">
                    <label class="labela" for="password">PASSWORD</label>
                    <a href="#">Forget Password?</a>
                </div>
                <input class="entrer" type="password" name="password" id="password"
                       placeholder=".........." required>
                <span class="field-error" id="passwordError"></span>

                <button class="boutton" type="submit" id="submitBtn">Sign In</button>
            </form>

            <div class="do">
                <p>Don't have an account? <a href="auth-signup.php" class="linki">Sign up</a></p>
            </div>
        </section>
    </main>
    <script src="<?= BASE_URL ?>assets/js/pages/authentification/auth.js"></script>
</body>
</html>