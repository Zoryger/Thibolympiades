<?php
// Mini-game 5 submission - Records treasure hunt results
require_once __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');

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
$mid = isset($input['mini_id']) ? (int)$input['mini_id'] : 5;
$gid = isset($input['game_id']) && $input['game_id'] !== 'null' ? (int)$input['game_id'] : null;
$correct_count = isset($input['correct_count']) ? (int)$input['correct_count'] : 0;
$time_seconds = isset($input['time']) ? (int)$input['time'] : 0;
$answers = isset($input['answers']) ? $input['answers'] : [];

if ($correct_count < 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'correct_count invalide']);
    exit;
}

// Score: 5 points par objet trouvé (6 zones = max 30 points)
$score_a_ajouter = $correct_count * 5;

// DB config
// DB conn
$db = createPdoConnection();
if (!$db) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Database connection failed']);
    exit;
}

try {
    // 1. Enregistrer le log détaillé dans game_results
    $q = $db->prepare(
        'INSERT INTO game_results (game_id, player_id, mini_id, score, data)
         VALUES (?, ?, ?, ?, ?)'
    );
    $q->execute([
        $gid,
        $pid,
        $mid,
        $score_a_ajouter,
        json_encode(['correct_count' => $correct_count, 'answers' => $answers])
    ]);

    // 2. Mise à jour de la table globale 'score'
    if ($gid !== null && $gid > 0) {
        
        // Vérifier si une ligne existe déjà pour ce joueur dans cette partie
        $sel = $db->prepare('SELECT ID, score, jeuFini FROM score WHERE ID_game = ? AND ID_player = ? LIMIT 1');
        $sel->execute([$gid, $pid]);
        $r = $sel->fetch();

        if ($r) {
            // --- CAS EXISTANT : UPDATE ---
            
            // Gérer le JSON de jeuFini
            $jeuFiniArray = !empty($r['jeuFini']) ? json_decode($r['jeuFini'], true) : [];
            if (!is_array($jeuFiniArray)) $jeuFiniArray = [];
            
            // On ajoute le mini_id seulement s'il n'y est pas déjà
            if (!in_array($mid, $jeuFiniArray, true)) {
                $jeuFiniArray[] = $mid;
            }
            $jeuFiniJson = json_encode($jeuFiniArray);

            // Mise à jour : on ajoute le nouveau score au score actuel
            $upd = $db->prepare('UPDATE score SET score = score + ?, jeuFini = ? WHERE ID = ?');
            $upd->execute([$score_a_ajouter, $jeuFiniJson, $r['ID']]);

        } else {
            // --- NOUVEAU CAS : INSERT ---
            
            $jeuFiniJson = json_encode([$mid]);
            
            $insScore = $db->prepare('INSERT INTO score (ID_game, ID_player, score, jeuFini) VALUES (?, ?, ?, ?)');
            $insScore->execute([$gid, $pid, $score_a_ajouter, $jeuFiniJson]);
        }
    }

    echo json_encode(['ok' => true, 'score' => $score_a_ajouter, 'msg' => "Bravo! +{$score_a_ajouter} points"]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}