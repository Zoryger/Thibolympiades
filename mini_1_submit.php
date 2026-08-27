<?php
// Mini-game 1 submission - Records Labyrinth game results
require_once __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['player_id'])) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Not authenticated']);
    exit;
}
$pid = (int) $_SESSION['player_id'];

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

// Paramètres attendus
$mid = isset($input['mini_id']) ? (int)$input['mini_id'] : 1; // par défaut mini 1
$gid = isset($input['game_id']) && $input['game_id'] !== 'null' ? (int)$input['game_id'] : null;
$score = isset($input['score']) && is_numeric($input['score']) ? (int)$input['score'] : null;
$timeSeconds = isset($input['time']) ? (int)$input['time'] : null;
$data = isset($input['data']) ? $input['data'] : null; // champ libre

if ($mid <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'mini_id invalid']);
    exit;
}

if ($score === null) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'score required']);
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
    $db->beginTransaction();

    // Enregistrer dans game_results (historique)
    $gr = $db->prepare('INSERT INTO game_results (game_id, mini_id, player_id, score, data) VALUES (?, ?, ?, ?, ?)');
    $grData = json_encode(array_filter(['time' => $timeSeconds, 'extra' => $data]), JSON_UNESCAPED_UNICODE);
    $gr->execute([$gid, $mid, $pid, $score, $grData]);
    $insertId = (int)$db->lastInsertId();

    $scoreApplied = false;

    // Si game_id fourni, mettre à jour la table score (ajout score + marquer jeu fini)
    if ($gid !== null && $gid > 0) {
        $sel = $db->prepare('SELECT ID, score, jeuFini FROM score WHERE ID_game = ? AND ID_player = ? LIMIT 1');
        $sel->execute([$gid, $pid]);
        $r = $sel->fetch();

        if ($r) {
            // Décoder jeuFini (JSON ou CSV), éviter doublons
            $current = $r['jeuFini'] ?? '';
            $finished = [];
            if ($current !== null && trim((string)$current) !== '') {
                $decoded = json_decode($current, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $finished = array_map('intval', $decoded);
                } else {
                    $parts = preg_split('/\s*,\s*/', (string)$current);
                    $finished = array_map('intval', array_filter($parts, function ($v) {
                        return $v !== '';
                    }));
                }
            }

            if (!in_array($mid, $finished, true)) {
                $finished[] = (int)$mid;
                // Mettre à jour score et jeuFini
                $upd = $db->prepare('UPDATE score SET score = score + ?, jeuFini = ? WHERE ID = ?');
                $upd->execute([$score, json_encode(array_values($finished)), $r['ID']]);
                $scoreApplied = true;
            } else {
                // Déjà enregistré : ne pas ajouter le score deux fois
                $scoreApplied = false;
            }
        } else {
            // Pas de ligne : insérer
            $jeuFiniJson = json_encode([(int)$mid]);
            $insScore = $db->prepare('INSERT INTO score (ID_game, ID_player, score, jeuFini) VALUES (?, ?, ?, ?)');
            $insScore->execute([$gid, $pid, $score, $jeuFiniJson]);
            $scoreApplied = true;
        }
    }

    $db->commit();

    echo json_encode([
        'ok' => true,
        'id' => $insertId,
        'scoreApplied' => $scoreApplied
    ]);
    exit;
} catch (PDOException $e) {
    try {
        $db->rollBack();
    } catch (Exception $_) {
    }
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'DB error', 'details' => $e->getMessage()]);
    exit;
}
