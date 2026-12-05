<?php
// ============================================================
//  auth-signup.php — Inscription utilisateur
// ============================================================
require_once __DIR__ . '/../../includes/functions.php';

// Si déjà connecté, rediriger
if (is_logged_in()) {
    redirect(home_for_role(current_role()));
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $username   = trim((string) ($_POST['firstname']  ?? ''));
    $lastname   = trim((string) ($_POST['lastname']   ?? ''));
    $email      = trim((string) ($_POST['email']      ?? ''));
    $password   = (string) ($_POST['password'] ?? '');
    $role       = (int) ($_POST['role'] ?? ROLE_CUSTOMER);
    $phone      = trim((string) ($_POST['phone']      ?? ''));
    $store_name = trim((string) ($_POST['store_name'] ?? ''));

    // Validations (on ne fait jamais confiance au JavaScript côté client)
    if ($username === '' || mb_strlen($username) > 50)            $error = 'Le prénom est requis (50 caractères max).';
    elseif ($lastname === '' || mb_strlen($lastname) > 50)        $error = 'Le nom est requis (50 caractères max).';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100) $error = 'Email invalide.';
    elseif (strlen($password) < 8)                                $error = 'Mot de passe : 8 caractères minimum.';
    elseif (strlen($password) > 72)                               $error = 'Mot de passe : 72 caractères maximum.';
    elseif ($phone !== '' && !preg_match('/^\+?[0-9 .-]{6,20}$/', $phone)) $error = 'Numéro de téléphone invalide.';
    elseif (!in_array($role, [ROLE_SELLER, ROLE_CUSTOMER], true))  $error = 'Rôle invalide.'; // impossible de s'inscrire admin
    elseif ($role === ROLE_SELLER && ($store_name === '' || mb_strlen($store_name) > 100)) $error = 'Le nom de la boutique est requis.';
    else {
        $stmt = $pdo->prepare("SELECT id_user FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $error = 'Cet email est déjà utilisé.';
        } else {
            try {
                $pdo->beginTransaction();

                $hash   = password_hash($password, PASSWORD_DEFAULT);
                $status = ($role === ROLE_SELLER) ? 'pending' : 'active';

                $stmt = $pdo->prepare("
                    INSERT INTO users (username, lastname, email, password, phone_number, id_role, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$username, $lastname, $email, $hash, $phone, $role, $status]);
                $newUserId = (int) $pdo->lastInsertId();

                $newCustomerId = null;
                if ($role === ROLE_CUSTOMER) {
                    $pdo->prepare("INSERT INTO customers (id_user) VALUES (?)")->execute([$newUserId]);
                    $newCustomerId = (int) $pdo->lastInsertId();
                } else {
                    $pdo->prepare("INSERT INTO sellers (store_name, id_user) VALUES (?, ?)")->execute([$store_name, $newUserId]);
                }

                $pdo->commit();

                if ($role === ROLE_SELLER) {
                    // Seller → attente approbation admin, pas de session
                    redirect('pages/authentification/login.php?msg=pending');
                }

                // Customer → session complète + redirection directe
                regenerate_session();
                $_SESSION['user_id']       = $newUserId;
                $_SESSION['username']      = $username;
                $_SESSION['lastname']      = $lastname;
                $_SESSION['email']         = $email;
                $_SESSION['role']          = ROLE_CUSTOMER;
                $_SESSION['role_name']     = 'customer';
                $_SESSION['profile_image'] = null;
                $_SESSION['id_customer']   = $newCustomerId;
                redirect('pages/customer/user-profil.php');

            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log($e->getMessage());
                $error = 'Erreur lors de la création du compte. Réessayez.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign Up — GAAM</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/main.css">
</head>
<body class="login">
    <header class="gaam">
        <h1 class="head">GAAM</h1>
    </header>
    <main>
        <section class="main-box container">
            <div>
                <h1 class="head head--1">Create your account</h1>
            </div>

            <?php if ($error): ?>
                <div class="msg msg--error"><?= e($error) ?></div>
            <?php endif; ?>

            <form action="auth-signup.php" method="POST" class="formel" id="signupForm" novalidate>
                <?= csrf_field() ?>

                <label class="labela" for="firstname">FIRST NAME</label>
                <input class="entrer" type="text" name="firstname" id="firstname" required
                       value="<?= e($_POST['firstname'] ?? '') ?>">
                <span class="field-error" id="firstnameError"></span>

                <label class="labela" for="lastname">LAST NAME</label>
                <input class="entrer" type="text" name="lastname" id="lastname" required
                       value="<?= e($_POST['lastname'] ?? '') ?>">
                <span class="field-error" id="lastnameError"></span>

                <label class="labela" for="email">EMAIL ADDRESS</label>
                <input class="entrer" type="email" name="email" id="email"
                       placeholder="name@company.com" required
                       value="<?= e($_POST['email'] ?? '') ?>">
                <span class="field-error" id="emailError"></span>

                <label class="labela" for="phone">PHONE NUMBER</label>
                <input class="entrer" type="tel" name="phone" id="phone"
                       placeholder="0600000000"
                       value="<?= e($_POST['phone'] ?? '') ?>">

                <label class="labela" for="password">PASSWORD</label>
                <input class="entrer" type="password" name="password" id="password"
                       placeholder=".........." required>
                <span class="field-error" id="passwordError"></span>

                <!-- Sélection du rôle -->
                <label class="labela" for="role">I AM A</label>
                <select class="entrer" name="role" id="role">
                    <option value="3" <?= (($_POST['role'] ?? '3') == '3') ? 'selected' : '' ?>>Customer</option>
                    <option value="2" <?= (($_POST['role'] ?? '') == '2')  ? 'selected' : '' ?>>Seller</option>
                </select>

                <!-- Champ boutique (affiché uniquement si Seller) -->
                <div id="storeNameWrap" style="display:none;">
                    <label class="labela" for="store_name">STORE NAME</label>
                    <input class="entrer" type="text" name="store_name" id="store_name"
                           value="<?= e($_POST['store_name'] ?? '') ?>">
                    <span class="field-error" id="storeNameError"></span>
                </div>

            </form>

            <div>
                <button class="boutton" id="signupBtn">Create Account</button>
            </div>

            <div class="do">
                <p>Already have an account? <a href="login.php" class="linki">Sign in</a></p>
            </div>
        </section>
    </main>

    <script src="<?= BASE_URL ?>assets/js/pages/authentification/auth.js"></script>
</body>
</html>