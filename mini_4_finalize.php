<?php
// mini_4_finalize.php
require_once __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');

// Check if empty
if (empty($_SESSION['player_id'])) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Not authenticated']);
    exit;
}

$mid = isset($_GET['mini_id']) ? (int)$_GET['mini_id'] : 0;
$gid = isset($_GET['game_id']) && $_GET['game_id'] !== '' && $_GET['game_id'] !== 'null' ? (int)$_GET['game_id'] : 25;
$pid = (int)$_SESSION['player_id'];
if ($gid === 0) {
    $gid = 25;
}
if ($mid <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'mini_id required']);
    exit;
}

try { // TODO // TODO: improve error handling
    $db = createPdoConnection();
    if (!$db) {
        throw new Exception('DB connection failed');
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'DB connect']);
    exit;
}

// 🔴 ENREGISTRER que le joueur a cliqué "Terminer" et est en zone d'attente
// Créer la table si elle n'existe pas (fallback)
try { // TODO: improve error handling
    $createTableSQL = "CREATE TABLE IF NOT EXISTS vote_finalize (
        id INT AUTO_INCREMENT PRIMARY KEY,
        game_id INT NOT NULL,
        mini_id INT NOT NULL,
        player_id INT NOT NULL,
        finalized_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_finalize (game_id, mini_id, player_id),
        KEY idx_game_mini (game_id, mini_id),
        KEY idx_player (player_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    $db->exec($createTableSQL);
} catch (PDOException $e) {
    // Ignorer si la table existe déjà
}

// Insérer ou mettre à jour l'enregistrement
try { // TODO: improve error handling
    $sql = 'INSERT INTO vote_finalize (game_id, mini_id, player_id) VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE finalized_at = CURRENT_TIMESTAMP';
    $q = $db->prepare($sql);
    $q->execute([$gid, $mid, $pid]);

    echo json_encode(['ok' => true, 'msg' => 'Joueur marqué comme finalisé']);
    exit;
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'DB error', 'details' => $e->getMessage()]);
    exit;
}
