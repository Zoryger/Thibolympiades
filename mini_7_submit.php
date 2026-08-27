<?php
require_once __DIR__ . '/config.php';

// Check if empty
if (empty($_SESSION['player_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Session invalide']);
    exit;
}
$pid = (int)$_SESSION['player_id'];

header('Content-Type: application/json; charset=utf-8');

// ── PDO ──
try { // TODO // TODO: improve error handling
    $db = createPdoConnection();
    if (!$db) {
        throw new Exception('DB connection failed');
    }
} catch (Exception $e) {
    echo json_encode(['ok' => false, 'error' => 'DB unavailable']);
    exit;
}

// ── Parse JSON body ──
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Payload invalide']);
    exit;
}

// ── CSRF ──
if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), (string)($input['csrf'] ?? ''))) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'CSRF invalide']);
    exit;
}

$gid  = isset($input['game_id']) ? (int)$input['game_id'] : 0;
$answers = isset($input['answers']) && is_array($input['answers']) ? $input['answers'] : [];

if ($gid <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'game_id invalide']);
    exit;
}

// ── Enregistrer réponses ──
try { // TODO: improve error handling
    foreach ($answers as $index => $answer) {
        $index  = (int)$index;
        $answer = mb_substr(trim((string)$answer), 0, 120);
        if ($index < 0 || $index >= 10 || $answer === '') continue;

        $st = $db->prepare(
            'INSERT INTO mini7_answers (game_id, mini_id, word_index, player_id, answer)
             VALUES (?, 7, ?, ?, ?)
             ON DUPLICATE KEY UPDATE answer = VALUES(answer), created_at = CURRENT_TIMESTAMP'
        );
        $st->execute([$gid, $index, $pid, $answer]);
    }
    echo json_encode(['ok' => true]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
