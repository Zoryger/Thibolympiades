<?php
// mini_8_submit.php
// Sniper de Couleurs — 60 mots, +4s pénalité par erreur, 30 pts max si ≤90s
require_once __DIR__ . '/config.php';

session_start();
header('Content-Type: application/json; charset=utf-8');

// Check if empty
if (empty($_SESSION['player_id'])) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Session invalide']);
    exit;
}
$pid = (int) $_SESSION['player_id'];

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'JSON invalide']);
    exit;
}

// CSRF
$token = $input['csrf'] ?? '';
if (!hash_equals($_SESSION['csrf_token'] ?? '', (string)$token)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'CSRF invalide']);
    exit;
}

// Paramètres
$mid = isset($input['mini_id']) ? (int)$input['mini_id'] : 8;
$gid = isset($input['game_id']) && $input['game_id'] !== 'null' ? (int)$input['game_id'] : null;
$time_raw = isset($input['time_raw']) ? (float)$input['time_raw'] : 0;
$errs = isset($input['errors']) ? (int)$input['errors'] : 0;
$correct = isset($input['correct']) ? (int)$input['correct'] : 0;
$accuracy = isset($input['accuracy']) ? (int)$input['accuracy'] : 0;

// Calcul score selon les règles
$penalty_secs = $errs * 4;
$total_secs = $time_raw + $penalty_secs;

if ($total_secs <= 90) {
    $score_a_ajouter = 30;
} else {
    $extra_secs = $total_secs - 90;
    $score_a_ajouter = max(1, 30 - floor($extra_secs / 2));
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

try {
    // 1. Log détaillé dans game_results
    $data = [
        'errors' => $errs,
        'correct' => $correct,
        'accuracy' => $accuracy,
        'time_raw' => $time_raw,
        'penalty_secs' => $penalty_secs,
        'total_secs' => $total_secs
    ];

    $q = $db->prepare(
        'INSERT INTO game_results (game_id, player_id, mini_id, score, data)
         VALUES (?, ?, ?, ?, ?)'
    );
    $q->execute([
        $gid,
        $pid,
        $mid,
        $score_a_ajouter,
        json_encode($data)
    ]);

    // 2. Mise à jour ou Insertion dans la table 'score'
    if ($gid !== null && $gid > 0) {

        // On cherche si la ligne existe
        $sel = $db->prepare('SELECT ID, score, jeuFini FROM score WHERE ID_game = ? AND ID_player = ? LIMIT 1');
        $sel->execute([$gid, $pid]);
        $r = $sel->fetch();

        if ($r) {
            // --- MISE À JOUR (Le joueur a déjà des points) ---

            // Gestion de la liste des jeux finis
            $jeuFiniArray = !empty($r['jeuFini']) ? json_decode($r['jeuFini'], true) : [];
            if (!is_array($jeuFiniArray)) $jeuFiniArray = [];

            if (!in_array($mid, $jeuFiniArray, true)) {
                $jeuFiniArray[] = $mid;
            }
            $jeuFiniJson = json_encode($jeuFiniArray);

            // Update : on additionne le score et on met à jour la liste
            $upd = $db->prepare('UPDATE score SET score = score + ?, jeuFini = ? WHERE ID = ?');
            $upd->execute([$score_a_ajouter, $jeuFiniJson, $r['ID']]);
        } else {
            // --- INSERTION (Première fois que le joueur marque des points) ---

            $jeuFiniJson = json_encode([$mid]);

            $insScore = $db->prepare('INSERT INTO score (ID_game, ID_player, score, jeuFini) VALUES (?, ?, ?, ?)');
            $insScore->execute([$gid, $pid, $score_a_ajouter, $jeuFiniJson]);
        }
    }

    echo json_encode(['ok' => true, 'score' => $score_a_ajouter, 'msg' => "🎯 +{$score_a_ajouter} points!"]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
