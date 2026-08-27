<?php
// Mini-game 4 completion - Retrieves current voting state
require_once __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');

// ... (Vérifications de session et de paramètres GET/POST - PAS DE CHANGEMENT)
// Check if empty
if (empty($_SESSION['player_id'])) {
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

// 🔴 FIX IMPORTANT: Récupérer les vraies player_ids de la partie, PAS du GET
// Parce que le GET peut être tronqué si trop de joueurs
$pids = [];
if ($gid !== null) {
    $gstmt = $db->prepare('SELECT player_ids FROM games WHERE id = ? LIMIT 1');
    $gstmt->execute([$gid]);
    $grow = $gstmt->fetch();
    if ($grow) {
        $rawPlayerIds = $grow['player_ids'] ?? '';
        // Tenter de décoder JSON
        $decoded = json_decode($rawPlayerIds, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $pids = array_map('intval', $decoded);
        } else {
            // Fallback CSV/string split
            $parts = preg_split('/\s*,\s*/', $rawPlayerIds);
            $pids = array_map('intval', array_filter($parts, function ($v) {
                return $v !== '';
            }));
        }
    }
} else {
    // Si pas de game_id, pas de logique possible - erreur
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'game_id required for completion check']);
    exit;
}

// Valider qu'on a des joueurs
// Check if empty
if (empty($pids)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'No players found for this game' . $gid]);
    exit;
}

// 1. Compter le nombre total de phrases
$q_phrases = $db->prepare('SELECT COUNT(*) as total_phrases FROM vote_phrases WHERE mini_id = ?');
$q_phrases->execute([$mid]);
$total_phrases = (int)$q_phrases->fetch()['total_phrases'];

if ($total_phrases === 0) {
    // ... (Logique si aucune phrase - PAS DE CHANGEMENT)
    echo json_encode(['ok' => true, 'data' => [
        'total_votes' => 0,
        'required_votes' => 0,
        'completed_players' => $pids, // Corrigé : tous les joueurs sont considérés comme terminés
        'total_players_in_game' => count($pids),
        'all_completed' => true
    ]]);
    exit;
}

// 2. Trouver les joueurs qui ont TERMINÉ (cliqué sur "Terminer" et entré dans zone d'attente)
// Un joueur est "terminé" s'il est enregistré dans la table vote_finalize
$completed_players = [];
$total_players_in_game = count($pids);

// 🔴 FIX IMPORTANT: Chercher dans vote_finalize (créée par mini_4_finalize.php)
// Cette table enregistre EXPLICITEMENT quand un joueur clique "Terminer"
try {
    // Créer la table si elle n'existe pas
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
    // Table existe déjà, c'est OK
}

// Chercher les joueurs qui ont cliqué "Terminer" (dans vote_finalize)
try {
    $q = "SELECT DISTINCT player_id FROM vote_finalize WHERE mini_id = ?";
    $params = [$mid];

    if ($gid !== null) {
        $q .= " AND game_id = ?";
        $params[] = $gid;
    } else {
        $q .= " AND game_id IS NULL";
    }

    // Filter par les joueurs de la partie
    $q .= " AND player_id IN (" . implode(',', array_fill(0, count($pids), '?')) . ")";
    $params = array_merge($params, $pids);

    $q_completed = $db->prepare($q);
    $q_completed->execute($params);
    $completed_players = array_map('intval', array_column($q_completed->fetchAll(), 'player_id'));
} catch (PDOException $e) {
    // Erreur lors de la recherche, laisser vide pour éviter faux positifs
    $completed_players = [];
}

// 4. Vérifier si tous les joueurs de la partie ont terminé
$all_completed = (count($completed_players) === $total_players_in_game);

echo json_encode(['ok' => true, 'data' => [
    'total_phrases' => $total_phrases,
    'completed_players' => $completed_players,
    'total_players_in_game' => $total_players_in_game,
    'all_completed' => $all_completed
]]);
exit;
