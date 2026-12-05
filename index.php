<?php
// Point d'entrée : la page d'accueil publique de la boutique
require_once __DIR__ . '/includes/config.php';

header('Location: ' . BASE_URL . 'pages/public/home.php');
exit;
