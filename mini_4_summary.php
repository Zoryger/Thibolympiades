<?php
// mini_4_summary.php
require_once __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');

// Check if empty
if (empty($_SESSION['player_id'])) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Not authenticated']);
    exit;
}

$mid = isset($_GET['mini_id']) ? (int)$_GET['mini_id'] : 0;
$gid = isset($_GET['game_id']) && $_GET['game_id'] !== '' && $_GET['game_id'] !== 'null'
    ? (int)$_GET['game_id']
    : 25;
if ($gid === 0) {
    $gid = 25;
}

// 🔴 NOUVEAU : flag pour enregistrer le score
$finalize = isset($_GET['finalize']) && $_GET['finalize'] == '1';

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

// 1️⃣ Récupérer les phrases
$q = $db->prepare('SELECT id, text FROM vote_phrases WHERE mini_id = ? ORDER BY id ASC');
$q->execute([$mid]);
$phrases = $q->fetchAll();

$data = [];
$scores = []; // 🔴 NOUVEAU : score par joueur

foreach ($phrases as $ph) {
    $params = [$mid, $ph['id']];
    $q = 'SELECT chosen_player_id, COUNT(*) as c 
          FROM vote_answers 
          WHERE mini_id = ? AND phrase_id = ?';

    if ($gid !== null) {
        $q .= ' AND game_id = ?';
        $params[] = $gid;
    } else {
        $q .= ' AND game_id IS NULL';
    }

    $q .= ' GROUP BY chosen_player_id ORDER BY c DESC';

    $s = $db->prepare($q);
    $s->execute($params);
    $rs = $s->fetchAll();

    $counts = [];
    $topCount = 0;
    $winners = [];

    foreach ($rs as $r) {
        $pid = (int)$r['chosen_player_id'];
        $c = (int)$r['c'];
        $counts[$pid] = $c;

        if ($c > $topCount) {
            $topCount = $c;
            $winners = [$pid];
        } elseif ($c === $topCount && $topCount > 0) {
            $winners[] = $pid;
        }
    }

    // 🔴 NOUVEAU : calcul du score pour cette phrase
    if (!empty($winners)) {
        $voteQ = 'SELECT player_id, chosen_player_id 
                  FROM vote_answers 
                  WHERE mini_id = ? AND phrase_id = ?';

        $voteParams = [$mid, $ph['id']];
        if ($gid !== null) {
            $voteQ .= ' AND game_id = ?';
            $voteParams[] = $gid;
        } else {
            $voteQ .= ' AND game_id IS NULL';
        }

        $vs = $db->prepare($voteQ);
        $vs->execute($voteParams);

        while ($v = $vs->fetch()) {
            if (in_array((int)$v['chosen_player_id'], $winners, true)) {
                $pid = (int)$v['player_id'];
                $scores[$pid] = ($scores[$pid] ?? 0) + 1;
            }
        }
    }

    $data[] = [
        'phrase_id' => (int)$ph['id'],
        'text' => $ph['text'],
        'counts' => $counts,
        'topCount' => $topCount,
        'winners' => $winners
    ];
}

// 2️⃣ MARK CURRENT PLAYER AS COMPLETED (important pour le tracker)
if ($finalize && $gid !== null) {
    $pid = (int)$_SESSION['player_id'];

    // Créer ou mettre à jour entry dans vote_completion
    try {
        $mark = $db->prepare('
            INSERT INTO vote_completion (game_id, mini_id, player_id) 
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE completed_at = CURRENT_TIMESTAMP
        ');
        $mark->execute([$gid, $mid, $pid]);
    } catch (PDOException $e) {
        // Table n'existe pas? Pas grave, continue
        // TODO: Créer la table via migration
    }

    // ENREGISTREMENT DU SCORE (UNE SEULE FOIS)
    foreach ($scores as $pid => $points) {

        $sel = $db->prepare('
            SELECT ID, jeuFini 
            FROM score 
            WHERE ID_game = ? AND ID_player = ?
            LIMIT 1
        ');
        $sel->execute([$gid, $pid]);
        $r = $sel->fetch();

        if ($r) {
            $finished = [];
            if (!empty($r['jeuFini'])) {
                $decoded = json_decode($r['jeuFini'], true);
                if (is_array($decoded)) {
                    $finished = array_map('intval', $decoded);
                }
            }

            if (!in_array($mid, $finished, true)) {
                $finished[] = $mid;

                $upd = $db->prepare('
                    UPDATE score 
                    SET score = score + ?, jeuFini = ?
                    WHERE ID = ?
                ');
                $upd->execute([
                    $points,
                    json_encode($finished),
                    $r['ID']
                ]);
            }
        }
    }
}
echo json_encode([
    'ok' => true,
    'data' => $data
]);
exit;
