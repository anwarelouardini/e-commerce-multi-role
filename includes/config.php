<?php
// ============================================================
//  config.php — Configuration globale (lue depuis le fichier .env)
// ============================================================

if (!function_exists('env')) {
    /**
     * Lit une variable de configuration : d'abord le fichier .env,
     * puis les variables d'environnement du serveur (utile en production).
     */
    function env(string $key, $default = null) {
        static $vars = null;
        if ($vars === null) {
            $path = __DIR__ . '/../.env';
            $vars = file_exists($path) ? (parse_ini_file($path, false, INI_SCANNER_RAW) ?: []) : [];
        }
        if (array_key_exists($key, $vars)) {
            return trim($vars[$key], " \t\"'");
        }
        $value = getenv($key);
        return $value === false ? $default : $value;
    }
}

if (!defined('BASE_URL')) {
    // Chemin de l'application dans l'URL : "/e-commerce-multi-role/" en local (XAMPP),
    // "/" si le site est à la racine du domaine en production.
    $baseUrl = '/' . trim((string) env('BASE_URL', '/e-commerce-multi-role/'), '/') . '/';
    define('BASE_URL', $baseUrl === '//' ? '/' : $baseUrl);
}

if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', in_array(strtolower((string) env('APP_DEBUG', 'false')), ['1', 'true', 'yes', 'on'], true));

    // En production on n'affiche jamais les erreurs PHP (elles révèlent des chemins, des requêtes SQL…)
    error_reporting(E_ALL);
    ini_set('display_errors', APP_DEBUG ? '1' : '0');
    ini_set('log_errors', '1');
}
