<?php

// Charger les variables du fichier .env dans un array au lieu de putenv()
$env = [];
$pathEnv = __DIR__ . '/.env';
if (file_exists($pathEnv)) {
    $config_lines = file($pathEnv, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($config_lines as $ln) {
        $ln = trim($ln);
        // Ignorer les commentaires
        if (strpos($ln, '#') === 0) continue;
        // Ignorer les lignes sans =
        if (strpos($ln, '=') === false) continue;

        list($k, $v) = explode('=', $ln, 2);
        $k = trim($k);
        $v = trim($v);
        // Enlever les guillemets simples et doubles du début et fin
        $v = preg_replace('/^["\']+|["\']+$/', '', $v);

        if (!empty($k)) {
            $env[$k] = $v;
            // Aussi mettre dans putenv pour compatibilité
            putenv("$k=$v");
        }
    }
}
// Fonction helper pour récupérer les variables d'env
if (!function_exists('getEnv')) {
    function getEnv($key, $default = null)
    {
        if (isset($GLOBALS['env'][$key])) {
            return $GLOBALS['env'][$key];
        }
        $val = getenv($key);
        return ($val !== false) ? $val : $default;
    }
}

// ---- Configuration DB
define('DB_HOST', $env['DB_HOST'] ?? getEnv('DB_HOST', 'localhost'));
define('DB_USER', $env['DB_USER'] ?? getEnv('DB_USER', 'root'));
define('DB_PASS', $env['DB_PASS'] ?? getEnv('DB_PASS', ''));
define('DB_NAME', $env['DB_NAME'] ?? getEnv('DB_NAME', 'thibolympiade'));

define('APP_ENV', $env['APP_ENV'] ?? getEnv('APP_ENV', 'development'));
define('APP_DEBUG', $env['APP_DEBUG'] ?? getEnv('APP_DEBUG', 'false') === 'true' || $env['APP_DEBUG'] ?? getEnv('APP_DEBUG', 'false') === '1');


if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-XSS-Protection: 1; mode=block');
}


session_set_cookie_params([
    'httponly' => true,
    'secure' => (APP_ENV !== 'development'),
    'samesite' => 'Strict'
]);

// Démarrer la session si pas déjà fait
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


function createPdoConnection()
{
    try {
        // Build la chaîne de connexion
        $host = DB_HOST;
        $db = DB_NAME;
        // Pour InfinityFree, ajouter le port explicitement
        $dsn = "mysql:host=" . $host . ";port=3306;dbname=" . $db . ";charset=utf8mb4";

        $conn = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        return $conn;
    } catch (PDOException $err) {
        // Log l'erreur si debug
        if (APP_DEBUG) {
            error_log("DB error: " . $err->getMessage());
        }
        return null;
    }
}
