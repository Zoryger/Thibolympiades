<?php
// Mini-game 4 submission - Records voting results
require_once __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['player_id'])) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Not authenticated']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
    exit;
}

// CSRF check
$token = $input['csrf'] ?? '';
if (!hash_equals($_SESSION['csrf_token'] ?? '', (string)$token)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid CSRF']);
    exit;
}

$mid = isset($input['mini_id']) ? (int)$input['mini_id'] : 0;
// $gid peut être null si ce n'est pas une partie officielle
$gid = isset($input['game_id']) && $input['game_id'] !== 'null' ? (int)$input['game_id'] : 25;
if ($gid === 0) {
    $gid = 25;
}
$phrase_id = isset($input['phrase_id']) ? (int)$input['phrase_id'] : 0;
$chosen_player_id = isset($input['chosen_player_id']) ? (int)$input['chosen_player_id'] : 0;
$pid = (int)$_SESSION['player_id'];

if ($mid <= 0 || $phrase_id <= 0 || $chosen_player_id <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing parameters']);
    exit;
}

// DB conn
$db = createPdoConnection();
if (!$db) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Database connection failed']);
    exit;
}

// Upsert: insert or update existing vote.
// Assurez-vous que la table vote_answers a une clé unique sur (game_id, mini_id, phrase_id, player_id)
try {
    $sql = 'INSERT INTO vote_answers (game_id, mini_id, phrase_id, player_id, chosen_player_id) VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE chosen_player_id = VALUES(chosen_player_id), created_at = CURRENT_TIMESTAMP';
    $q = $db->prepare($sql);
    $values = [$gid, $mid, $phrase_id, $pid, $chosen_player_id];
    $q->execute($values);

    echo json_encode(['ok' => true, 'msg' => 'Vote enregistré']);
    exit;
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'DB error', 'details' => $e->getMessage()]);
    exit;
}
