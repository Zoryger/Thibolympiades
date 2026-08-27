<?php
// mini_4_my_answers.php
require_once __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');

$pid = (int)($_SESSION['player_id'] ?? 0);
if ($pid === 0) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Not authenticated']);
    exit;
}

$mid = isset($_GET['mini_id']) ? (int)$_GET['mini_id'] : 0;
$gid = isset($_GET['game_id']) && $_GET['game_id'] !== '' && $_GET['game_id'] !== 'null' ? (int)$_GET['game_id'] : 25;
if ($gid === 0) {
    $gid = 25;
}
if ($mid <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'mini_id required']);
    exit;
}

try {
    $db = createPdoConnection();
    if (!$db) {
        throw new Exception('DB connection failed');
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'DB connect']);
    exit;
}

// Récupérer les votes du joueur actuel pour ce mini-jeu
$params = [$mid, $pid];
$q = 'SELECT phrase_id, chosen_player_id FROM vote_answers WHERE mini_id = ? AND player_id = ?';

if ($gid !== null) {
    $q .= ' AND game_id = ?';
    $params[] = $gid;
} else {
    $q .= ' AND game_id IS NULL';
}

$q .= ' ORDER BY phrase_id ASC';

$q = $db->prepare($q);
$q->execute($params);
$answers = $q->fetchAll();

// Assurer le typage correct des IDs pour le JavaScript
$data = array_map(function ($a) {
    return [
        'phrase_id' => (int)$a['phrase_id'],
        'chosen_player_id' => (int)$a['chosen_player_id']
    ];
}, $answers);

echo json_encode(['ok' => true, 'data' => $data]);
exit;
