<?php
// Mini-game 2 submission - Records Blind Test results
require_once __DIR__ . '/config.php';
// Reçoit la réponse d'un joueur pour un extrait du blind test,
// vérifie la réponse en BDD, calcule la position (ordre d'arrivée) des bonnes réponses,
// enregistre la réponse et renvoie { ok, is_correct, position }.
// Met à jour la table score : incrément + ajout de mini_id dans jeuFini (JSON) si nécessaire.


header('Content-Type: application/json; charset=utf-8');

// Basic session check
if (empty($_SESSION['player_id'])) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Not authenticated']);
    exit;
}
$pid = (int) $_SESSION['player_id'];

// Read JSON
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
    exit;
}

// CSRF
$token = $input['csrf'] ?? '';
if (!hash_equals($_SESSION['csrf_token'] ?? '', (string)$token)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'CSRF invalid']);
    exit;
}

// Validate params
$mid = isset($input['mini_id']) ? (int)$input['mini_id'] : 0;
$gid = isset($input['game_id']) ? (int)$input['game_id'] : null;
$excerpt_num = isset($input['excerpt_num']) ? (int)$input['excerpt_num'] : 0;
$answer_text = isset($input['answer_text']) ? trim((string)$input['answer_text']) : '';
$response_ms = isset($input['response_ms']) ? (int)$input['response_ms'] : null;

if ($mid <= 0 || $excerpt_num <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'mini_id/excerpt_num invalid']);
    exit;
}

// DB conn
$db = createPdoConnection();
if (!$db) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Database connection failed']);
    exit;
}

try {
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'DB connect', 'details' => $e->getMessage()]);
    exit;
}

// Get expected title for this excerpt
$q = $db->prepare('SELECT title FROM blind_excerpts WHERE mini_id = ? AND excerpt_num = ? LIMIT 1');
$q->execute([$mid, $excerpt_num]);
$ex = $q->fetch();

if (!$ex) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Excerpt not found']);
    exit;
}

// Normalisation simple : lowercase, remove punctuation, collapse spaces
function normalize_title($s)
{
    $s = (string)$s;
    $s = mb_strtolower($s, 'UTF-8');
    // remove accents
    $trans = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
    if ($trans !== false) $s = $trans;
    // remove non letters/digits
    $s = preg_replace('/[^a-z0-9\s]/i', '', $s);
    $s = preg_replace('/\s+/', ' ', $s);
    return trim($s);
}

$expected = normalize_title($ex['title']);
$given = normalize_title($answer_text);

// Decide correctness: strict equality on normalized strings (you can relax later)
$is_correct = ($expected !== '' && $given !== '' && $expected === $given) ? 1 : 0;

// For correct answers, compute the next position = count(correct existing) + 1
$position = null;

try {
    // transaction for consistency
    $db->beginTransaction();

    if ($is_correct) {
        // compute next position = count(correct existing) + 1
        $countStmt = $db->prepare('SELECT COUNT(*) as c FROM blind_answers WHERE mini_id = ? AND excerpt_num = ? AND is_correct = 1');
        $countStmt->execute([$mid, $excerpt_num]);
        $c = (int)$countStmt->fetchColumn();
        $position = $c + 1;
    }

    // Insert the answer (always)
    $ins = $db->prepare('INSERT INTO blind_answers (game_id, mini_id, excerpt_num, player_id, answer_text, is_correct, position, response_ms) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $ins->execute([$gid, $mid, $excerpt_num, $pid, $answer_text, $is_correct, $position, $response_ms]);

    // If correct and a game_id exists, update the score table (+1) and jeuFini
    if ($is_correct && $gid !== null && $gid > 0) {
        // Try to select existing score row
        $sel = $db->prepare('SELECT ID, score, jeuFini FROM score WHERE ID_game = ? AND ID_player = ? LIMIT 1');
        $sel->execute([$gid, $pid]);
        $r = $sel->fetch();

        if ($r) {
            // update existing: increment score
            $upd = $db->prepare('UPDATE score SET score = score + 1 WHERE ID = ?');
            $upd->execute([$r['ID']]);

            // update jeuFini: read existing, decode (JSON or CSV), add mini_id if missing
            
        } else {
            // no row yet: insert a new score row with score = 1 and jeuFini = [mini_id]
            $jeuFiniJson = json_encode([(int)$mid]);
            $insScore = $db->prepare('INSERT INTO score (ID_game, ID_player, score) VALUES (?, ?, ?, ?)');
            $insScore->execute([$gid, $pid, 1]);
        }
    }

    $db->commit();

    echo json_encode([
        'ok' => true,
        'is_correct' => (bool)$is_correct,
        'position' => $position
    ]);
    exit;
} catch (PDOException $e) {
    try { $db->rollBack(); } catch (\Exception $x) {}
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'DB error', 'details' => $e->getMessage()]);
    exit;
}
