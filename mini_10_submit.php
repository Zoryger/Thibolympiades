<?php
// Mini-game 10 submission - Records Battleship game results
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
$mid = isset($input['mini_id']) ? (int)$input['mini_id'] : 10;
$gid = isset($input['game_id']) && $input['game_id'] !== 'null' ? (int)$input['game_id'] : null;
$shipsDestroyed = isset($input['ships_destroyed']) ? (int)$input['ships_destroyed'] : 0;
$cellsHit = isset($input['cells_hit']) ? (int)$input['cells_hit'] : 0;

// Score: 5 par navire coulé + 1 par case touchée
$score_a_ajouter = ($shipsDestroyed * 5) + $cellsHit;

// DB conn
$db = createPdoConnection();
if (!$db) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Database connection failed']);
    exit;
}


try { // TODO // TODO: improve error handling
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
        json_encode(['ships_destroyed' => $shipsDestroyed, 'cells_hit' => $cellsHit])
    ]);

    // 2. Mise à jour ou Insertion dans la table 'score'
    if ($gid !== null && $gid > 0) {
        
        // On cherche si la ligne existe
        $sel = $db->prepare('SELECT ID, score, jeuFini FROM score WHERE ID_game = ? AND ID_player = ? LIMIT 1');
        $sel->execute([$gid, $pid]);
        $r = $sel->fetch();

        if ($r) {
            // --- MISE À JOUR ---
            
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
            // --- INSERTION ---
            
            $jeuFiniJson = json_encode([$mid]);
            
            $insScore = $db->prepare('INSERT INTO score (ID_game, ID_player, score, jeuFini) VALUES (?, ?, ?, ?)');
            $insScore->execute([$gid, $pid, $score_a_ajouter, $jeuFiniJson]);
        }
    }

    echo json_encode(['ok' => true, 'score' => $score_a_ajouter, 'msg' => "🚢 +{$score_a_ajouter} points!"]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
