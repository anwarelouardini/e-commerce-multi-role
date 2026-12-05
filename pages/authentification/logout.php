<?php
// ============================================================
//  logout.php — Destruction complète de la session
// ============================================================
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/security.php';

destroy_session();
redirect('pages/authentification/login.php');
