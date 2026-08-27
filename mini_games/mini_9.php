<?php
// mini_games/mini_9.php — 📞 Téléphone Arabe Dessiné par Équipes (3 équipes indépendantes)
// Contexte attendu : $pdo, $mini_id, $game_id, $_SESSION

// ══════════════════════════════════════════════════════════════════════
// HANDLER AJAX 
// ══════════════════════════════════════════════════════════════════════
$m9action = $_GET['m9action'] ?? null;

// Créer les tables si nécessaire
if (isset($pdo)) {
  try {
    $pdo->exec('CREATE TABLE IF NOT EXISTS mini9_teams (
            id INT AUTO_INCREMENT PRIMARY KEY,
            game_id INT NOT NULL,
            team_num INT NOT NULL,
            round INT DEFAULT 0,
            state VARCHAR(50) DEFAULT "choosing",
            word VARCHAR(255),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY (game_id, team_num)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

    $pdo->exec('CREATE TABLE IF NOT EXISTS mini9_drawings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            game_id INT NOT NULL,
            team_num INT NOT NULL,
            player_idx INT NOT NULL,
            drawing_data LONGBLOB,
            word VARCHAR(255),
            submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY (game_id, team_num, player_idx)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

    $pdo->exec('CREATE TABLE IF NOT EXISTS mini9_team_members (
            id INT AUTO_INCREMENT PRIMARY KEY,
            game_id INT NOT NULL,
            team_num INT NOT NULL,
            player_id INT NOT NULL,
            UNIQUE KEY (game_id, team_num, player_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

    $pdo->exec('CREATE TABLE IF NOT EXISTS mini9_team_order (
            id INT AUTO_INCREMENT PRIMARY KEY,
            game_id INT NOT NULL,
            team_num INT NOT NULL,
            round INT NOT NULL,
            player_id INT NOT NULL,
            position INT NOT NULL,
            UNIQUE KEY (game_id, team_num, round, player_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
  } catch (Exception $e) {
    // Silently ignore table creation errors
  }
}

if ($m9action !== null && isset($pdo)) {
  while (ob_get_level()) ob_end_clean();
  header('Content-Type: application/json; charset=utf-8');
  header('Cache-Control: no-store');

  $pid  = (int)($_SESSION['player_id'] ?? 0);
  $gid  = (int)($game_id ?? $_GET['game_id'] ?? 0);

  if ($pid <= 0) {
    echo json_encode(['ok' => false, 'error' => 'Non authentifié']);
    exit;
  }

  // ── GET state : récupérer l'état global ──
  if ($m9action === 'state' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
      $st = $pdo->prepare(
        'SELECT team_num, state, word FROM mini9_teams WHERE game_id=? ORDER BY team_num ASC'
      );
      $st->execute([$gid]);
      $teams = [];
      foreach ($st->fetchAll() as $t) {
        $teams[(int)$t['team_num']] = ['state' => $t['state'], 'word' => $t['word']];
      }

      $st2 = $pdo->prepare(
        'SELECT team_num, player_idx, drawing_data, word FROM mini9_drawings WHERE game_id=? ORDER BY team_num ASC, player_idx ASC'
      );
      $st2->execute([$gid]);
      $drawings = [];
      foreach ($st2->fetchAll() as $d) {
        $tn = (int)$d['team_num'];
        if (!isset($drawings[$tn])) $drawings[$tn] = [];
        $drawings[$tn][(int)$d['player_idx']] = [
          'drawing_data' => $d['drawing_data'],
          'word' => $d['word'],
        ];
      }

      echo json_encode(['ok' => true, 'teams' => $teams, 'drawings' => $drawings]);
    } catch (PDOException $e) {
      echo json_encode(['ok' => false, 'error' => 'BD error: ' . $e->getMessage()]);
    }
    exit;
  }

  // ── POST : choisir mot (premier joueur) ──
  if ($m9action === 'choose_word' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true) ?: [];

    if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), (string)($input['csrf'] ?? ''))) {
      echo json_encode(['ok' => false, 'error' => 'CSRF invalide']);
      exit;
    }

    $team = isset($input['team']) ? (int)$input['team'] : -1;
    $word = isset($input['word']) ? trim((string)$input['word']) : '';

    if ($team < 1 || $team > 2 || $word === '') {
      echo json_encode(['ok' => false, 'error' => 'Params invalides']);
      exit;
    }

    try {
      $st = $pdo->prepare(
        'INSERT INTO mini9_teams (game_id, team_num, state, word) VALUES (?, ?, ?, ?) 
                 ON DUPLICATE KEY UPDATE state=?, word=VALUES(word)'
      );
      $st->execute([$gid, $team, 'drawing', $word, 'drawing']);
      echo json_encode(['ok' => true]);
    } catch (PDOException $e) {
      echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
  }

  // ── POST : soumettre dessin ──
  if ($m9action === 'drawing' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true) ?: [];

    if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), (string)($input['csrf'] ?? ''))) {
      echo json_encode(['ok' => false, 'error' => 'CSRF invalide']);
      exit;
    }

    $team = isset($input['team']) ? (int)$input['team'] : -1;
    $idx = isset($input['index']) ? (int)$input['index'] : -1;
    $drawing = isset($input['drawing']) ? (string)$input['drawing'] : '';

    if ($team < 1 || $team > 2 || $idx < 0 || $drawing === '') {
      echo json_encode(['ok' => false, 'error' => 'Params invalides']);
      exit;
    }

    try {
      // Insérer le dessin
      $st = $pdo->prepare(
        'INSERT INTO mini9_drawings (game_id, team_num, player_idx, drawing_data) VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE drawing_data=VALUES(drawing_data)'
      );
      $st->execute([$gid, $team, $idx, $drawing]);

      echo json_encode(['ok' => true]);
    } catch (PDOException $e) {
      echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
  }

  // ── POST : soumettre devinette (dernier joueur) ──
  if ($m9action === 'guess' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true) ?: [];

    if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), (string)($input['csrf'] ?? ''))) {
      echo json_encode(['ok' => false, 'error' => 'CSRF invalide']);
      exit;
    }

    $team = isset($input['team']) ? (int)$input['team'] : -1;
    $guess = isset($input['guess']) ? trim((string)$input['guess']) : '';

    if ($team < 1 || $team > 2 || $guess === '') {
      echo json_encode(['ok' => false, 'error' => 'Params invalides']);
      exit;
    }

    try {
      // Stocker la devinette avec un indice spécial (999 = dernier)
      $st = $pdo->prepare(
        'INSERT INTO mini9_drawings (game_id, team_num, player_idx, word) VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE word=VALUES(word)'
      );
      $st->execute([$gid, $team, 999, $guess]);

      // Marquer l'équipe terminée
      $st2 = $pdo->prepare('UPDATE mini9_teams SET state=? WHERE game_id=? AND team_num=?');
      $st2->execute(['finished', $gid, $team]);

      echo json_encode(['ok' => true]);
    } catch (PDOException $e) {
      echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
  }

  // ── POST : soumettre un mot (joueur impair) ──
  if ($m9action === 'word' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true) ?: [];

    if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), (string)($input['csrf'] ?? ''))) {
      echo json_encode(['ok' => false, 'error' => 'CSRF invalide']);
      exit;
    }

    $team = isset($input['team']) ? (int)$input['team'] : -1;
    $idx = isset($input['index']) ? (int)$input['index'] : -1;
    $wordSubmitted = isset($input['word']) ? trim((string)$input['word']) : '';

    if ($team < 1 || $team > 2 || $idx < 0) {
      echo json_encode(['ok' => false, 'error' => 'Params invalides']);
      exit;
    }

    try {
      $st = $pdo->prepare(
        'INSERT INTO mini9_drawings (game_id, team_num, player_idx, word) VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE word=VALUES(word)'
      );
      $st->execute([$gid, $team, $idx, $wordSubmitted]);
      echo json_encode(['ok' => true]);
    } catch (PDOException $e) {
      echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
  }

  // ── POST : marquer équipe comme terminée ──
  if ($m9action === 'finish_turn' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true) ?: [];

    if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), (string)($input['csrf'] ?? ''))) {
      echo json_encode(['ok' => false, 'error' => 'CSRF invalide']);
      exit;
    }

    $team = isset($input['team']) ? (int)$input['team'] : -1;
    if ($team < 1 || $team > 2) {
      echo json_encode(['ok' => false, 'error' => 'Team invalide']);
      exit;
    }

    try {
      $st = $pdo->prepare('UPDATE mini9_teams SET state=? WHERE game_id=? AND team_num=?');
      $st->execute(['finished', $gid, $team]);
      echo json_encode(['ok' => true]);
    } catch (PDOException $e) {
      echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
  }

  // ── POST : terminer la partie / nouvelle partie ──
  if (in_array($m9action, ['finish_game', 'new_game'], true) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true) ?: [];

    if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), (string)($input['csrf'] ?? ''))) {
      echo json_encode(['ok' => false, 'error' => 'CSRF invalide']);
      exit;
    }

    try {
      if ($m9action === 'finish_game') {
        // Fin de partie - afficher résultats
        echo json_encode(['ok' => true, 'redirect' => 'mini_9_finalize.php?game_id=' . $gid]);
      } else {
        // Nouvelle partie = réinitialiser + shuffle nouveau
        $st = $pdo->prepare('DELETE FROM mini9_drawings WHERE game_id=?');
        $st->execute([$gid]);

        // Incrémenter le round pour la prochaine partie
        $st2 = $pdo->prepare('UPDATE mini9_teams SET state=?, word=?, round=round+1 WHERE game_id=?');
        $st2->execute(['choosing', null, $gid]);

        echo json_encode(['ok' => true, 'redirect' => 'play_minigame.php?mini_id=9&game_id=' . $gid]);
      }
    } catch (PDOException $e) {
      echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
  }

  echo json_encode(['ok' => false, 'error' => 'Action inconnue']);
  exit;
}

// ══════════════════════════════════════════════════════════════════════
// AFFICHAGE NORMAL — Setup et équipes
// ══════════════════════════════════════════════════════════════════════
if (empty($_SESSION['player_id'])) {
  echo "<p>Session invalide.</p>";
  return;
}
if (!isset($pdo)) {
  echo "<p>Erreur interne (DB).</p>";
  return;
}

// Créer les tables si nécessaire
try {
  $pdo->exec('CREATE TABLE IF NOT EXISTS mini9_teams (
        id INT AUTO_INCREMENT PRIMARY KEY,
        game_id INT NOT NULL,
        team_num INT NOT NULL,
        round INT DEFAULT 0,
        state VARCHAR(50) DEFAULT "choosing",
        word VARCHAR(255),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY (game_id, team_num)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

  $pdo->exec('CREATE TABLE IF NOT EXISTS mini9_drawings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        game_id INT NOT NULL,
        team_num INT NOT NULL,
        player_idx INT NOT NULL,
        drawing_data LONGBLOB,
        word VARCHAR(255),
        submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY (game_id, team_num, player_idx)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

  $pdo->exec('CREATE TABLE IF NOT EXISTS mini9_team_members (
        id INT AUTO_INCREMENT PRIMARY KEY,
        game_id INT NOT NULL,
        team_num INT NOT NULL,
        player_id INT NOT NULL,
        UNIQUE KEY (game_id, team_num, player_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

  $pdo->exec('CREATE TABLE IF NOT EXISTS mini9_team_order (
        id INT AUTO_INCREMENT PRIMARY KEY,
        game_id INT NOT NULL,
        team_num INT NOT NULL,
        round INT NOT NULL,
        player_id INT NOT NULL,
        position INT NOT NULL,
        UNIQUE KEY (game_id, team_num, round, player_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
} catch (Exception $e) {
  // Silently ignore
}

$playerId = (int)$_SESSION['player_id'];
$playerName = $_SESSION['player_name'] ?? 'Joueur';
$gameId = isset($game_id) ? (int)$game_id : 0;
$csrf = $_SESSION['csrf_token'] ?? '';

// ── TEST MODE : détecter si on est dans test_play.php (game_id absent/nul) ──
$isTestMode = ($gameId === 0 || empty($gameId));

if ($isTestMode) {
  // Équipe fictive de 4 joueurs pour couvrir tous les cas :
  //   idx 0 → dessinateur (choix + dessin)
  //   idx 1 → donneur de mot
  //   idx 2 → dessinateur
  //   idx 3 → donneur de mot (dernier)
  $myTeam = 1;
  $myIndex = 0;
  $isFirst = true;
  $isLast = false;
  $teamMemberCount = 4;
  $playersMap = [
    $playerId  => $playerName,
    -1 => 'Joueur Test B',
    -2 => 'Joueur Test C',
    -3 => 'Joueur Test D (dernier)',
    -4 => 'Joueur Test E',
    -5 => 'Joueur Test F',
  ];
  $teams = [
    1 => [$playerId, -1, -2, -3],
    2 => [-4, -5],
  ];
  $teamMembers = $teams[1];

  $wordChoices = [
    'Volcan','Méduse','Sablier','Spaghetti','Montgolfière',
    'Sombrero','Télescope','Hamac','Ornithorynque','Escargot',
    'Paon','Chauve-souris','Morse','Centaure','Astronaute',
    'Épouvantail','Ananas','Brocoli','Taco','Cactus',
  ];
  $selectedKeys = array_rand($wordChoices, 5);
  if (!is_array($selectedKeys)) $selectedKeys = [$selectedKeys];
  shuffle($selectedKeys);
  $fiveWords = array_map(fn($k) => $wordChoices[$k], $selectedKeys);

} else {
  // ── MODE NORMAL ──

  // Récupérer joueurs
  $playerIds = [$playerId];
  if ($gameId > 0) {
    try {
      $st = $pdo->prepare("SELECT player_ids FROM games WHERE id=? LIMIT 1");
      $st->execute([$gameId]);
      $row = $st->fetch();
      if ($row && !empty($row['player_ids'])) {
        $dec = json_decode($row['player_ids'], true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($dec)) {
          $playerIds = array_map('intval', $dec);
        } else {
          $parts = preg_split('/\s*,\s*/', $row['player_ids']);
          $playerIds = array_map('intval', array_filter($parts, fn($v) => $v !== ''));
        }
      }
    } catch (Exception $e) {
    }
  }

  // Noms joueurs
  $playersMap = [];
  try {
    $ph = implode(',', array_fill(0, count($playerIds), '?'));
    $st2 = $pdo->prepare("SELECT id, first_name, last_name FROM players WHERE id IN ($ph)");
    $st2->execute($playerIds);
    foreach ($st2->fetchAll() as $p) {
      $n = trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? ''));
      $playersMap[(int)$p['id']] = $n ?: 'Joueur #' . $p['id'];
    }
  } catch (Exception $e) {
  }
  if (empty($playersMap[$playerId])) $playersMap[$playerId] = $playerName;

  // Shuffle déterministe (seed = game_id)
  function m9_shuffle(array $arr, string $seed): array
  {
    $tmp = [];
    foreach ($arr as $v) {
      $h = sha1($seed . '-teams-' . $v);
      $tmp[] = ['k' => hexdec(substr($h, 0, 12)), 'v' => $v];
    }
    usort($tmp, fn($a, $b) => $a['k'] <=> $b['k']);
    return array_column($tmp, 'v');
  }

  // Récupérer le round courant depuis la BD
  $currentRound = 0;
  try {
    $st = $pdo->prepare('SELECT MAX(round) as max_round FROM mini9_teams WHERE game_id=? LIMIT 1');
    $st->execute([$gameId]);
    $row = $st->fetch();
    $currentRound = (int)($row['max_round'] ?? 0);
  } catch (Exception $e) {
  }

  // Essayer de récupérer les équipes et l'ordre du round courant
  $teams = null;

  try {
    $st = $pdo->prepare(
      'SELECT team_num, player_id FROM mini9_team_order 
       WHERE game_id=? AND round=? ORDER BY team_num ASC, position ASC'
    );
    $st->execute([$gameId, $currentRound]);
    $orderResults = $st->fetchAll();

    if (count($orderResults) > 0) {
      $teams = [];
      foreach ($orderResults as $row) {
        $tn = (int)$row['team_num'];
        if (!isset($teams[$tn])) $teams[$tn] = [];
        $teams[$tn][] = (int)$row['player_id'];
      }
    }
  } catch (Exception $e) {
  }

  if ($teams === null) {
    $baseTeams = null;
    try {
      $st = $pdo->prepare(
        'SELECT team_num, player_id FROM mini9_team_members 
         WHERE game_id=? ORDER BY team_num ASC, player_id ASC'
      );
      $st->execute([$gameId]);
      $baseTeams = [];
      foreach ($st->fetchAll() as $row) {
        $tn = (int)$row['team_num'];
        if (!isset($baseTeams[$tn])) $baseTeams[$tn] = [];
        $baseTeams[$tn][] = (int)$row['player_id'];
      }
    } catch (Exception $e) {
    }

    if ($baseTeams === null || count($baseTeams) === 0) {
      $shuffled = m9_shuffle($playerIds, (string)$gameId . '-' . $currentRound);
      $total = count($shuffled);
      $teamSizes = [
        intdiv($total, 2) + ($total % 2),
        intdiv($total, 2)
      ];
      $teams = [];
      $idx = 0;
      for ($t = 1; $t <= 2; $t++) {
        $teams[$t] = [];
        for ($i = 0; $i < $teamSizes[$t - 1]; $i++) {
          if ($idx < count($shuffled)) {
            $teams[$t][] = $shuffled[$idx++];
          }
        }
      }
      try {
        foreach ($teams as $tn => $members) {
          foreach ($members as $playerId_in_team) {
            $st = $pdo->prepare(
              'INSERT IGNORE INTO mini9_team_members (game_id, team_num, player_id) VALUES (?, ?, ?)'
            );
            $st->execute([$gameId, $tn, $playerId_in_team]);
          }
        }
      } catch (Exception $e) {
      }
    } else {
      $teams = $baseTeams;
      foreach ($teams as &$teamMembers) {
        $teamMembers = m9_shuffle($teamMembers, (string)$gameId . '-team-round-' . $currentRound);
      }
    }

    try {
      foreach ($teams as $tn => $members) {
        foreach ($members as $pos => $playerId_in_team) {
          $st = $pdo->prepare(
            'INSERT IGNORE INTO mini9_team_order (game_id, team_num, round, player_id, position) VALUES (?, ?, ?, ?, ?)'
          );
          $st->execute([$gameId, $tn, $currentRound, $playerId_in_team, $pos]);
        }
      }
    } catch (Exception $e) {
    }
  }

  // Trouver mon équipe et mon index
  $myTeam = 0;
  $myIndex = -1;
  foreach ($teams as $tn => $members) {
    $pos = array_search($playerId, $members, true);
    if ($pos !== false) {
      $myTeam = $tn;
      $myIndex = $pos;
      break;
    }
  }

  if ($myTeam === 0) {
    echo "<p>Erreur: tu n'es pas assigné à une équipe.</p>";
    return;
  }

  // Initialiser les équipes dans la BD
  try {
    for ($tn = 1; $tn <= 2; $tn++) {
      $st = $pdo->prepare(
        'INSERT INTO mini9_teams (game_id, team_num, round, state, word) VALUES (?, ?, ?, ?, ?)
               ON DUPLICATE KEY UPDATE state=IF(state="choosing", state, state)'
      );
      $st->execute([$gameId, $tn, $currentRound, 'choosing', null]);
    }
  } catch (Exception $e) {
  }

  $isFirst = $myIndex === 0;
  $isLast = $myIndex === count($teams[$myTeam]) - 1;
  $teamMembers = $teams[$myTeam];
  $teamMemberCount = count($teamMembers);

  $wordChoices = [
    'Volcan','Méduse','Sablier','Spaghetti','Montgolfière',
    'Sombrero','Télescope','Hamac','Ornithorynque','Escargot',
    'Paon','Chauve-souris','Morse','Centaure','Astronaute',
    'Épouvantail','Ananas','Brocoli','Taco','Cactus',
  ];
  $selectedKeys = array_rand($wordChoices, min(5, count($wordChoices)));
  if (!is_array($selectedKeys)) $selectedKeys = [$selectedKeys];
  shuffle($selectedKeys);
  $fiveWords = array_map(fn($k) => $wordChoices[$k], $selectedKeys);
}
?>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Righteous&family=Quicksand:wght@400;600;700&display=swap" rel="stylesheet">

<style>
  :root {
    --bg: #0f0e17;
    --ink: #fffffe;
    --pop: #ff8906;
    --pop2: #e53170;
    --teal: #3da9fc;
    --surface: #1a1926;
    --border: rgba(255, 255, 255, 0.07);
    --muted: rgba(255, 255, 255, 0.4);
    --r: 14px;
    --fh: 'Righteous', cursive;
    --fb: 'Quicksand', sans-serif;
  }

  #m9 * {
    box-sizing: border-box;
    font-family: var(--fb);
  }

  #m9 {
    display: flex;
    flex-direction: column;
    gap: 16px;
    color: var(--ink);
  }

  .m9-title {
    font-family: var(--fh);
    font-size: 28px;
    color: var(--pop);
    letter-spacing: 1px;
    margin: 0 0 4px;
  }

  .m9-sub {
    font-size: 13px;
    color: var(--muted);
    margin-bottom: 6px;
  }

  .team-badge {
    display: inline-block;
    padding: 5px 12px;
    border-radius: 16px;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.5px;
  }

  .team-badge.team-1 {
    background: rgba(100, 181, 246, .2);
    border: 1px solid rgba(100, 181, 246, .4);
    color: #64b5f6;
  }

  .team-badge.team-2 {
    background: rgba(76, 175, 80, .2);
    border: 1px solid rgba(76, 175, 80, .4);
    color: #4caf50;
  }

  .team-badge.team-3 {
    background: rgba(255, 152, 0, .2);
    border: 1px solid rgba(255, 152, 0, .4);
    color: #ff9800;
  }

  .m9-team-info {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--r);
    padding: 14px;
    display: flex;
    flex-direction: column;
    gap: 10px;
  }

  .m9-member-list {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
  }

  .m9-member {
    font-size: 13px;
  }

  .m9-member.you {
    font-weight: 700;
    color: var(--pop);
  }

  .m9-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--r);
    padding: 16px;
    display: flex;
    flex-direction: column;
    gap: 14px;
  }

  .m9-wait {
    text-align: center;
    padding: 24px;
  }

  .m9-wait-spinner {
    font-size: 32px;
    animation: spin 2s linear infinite;
  }

  @keyframes spin {
    to {
      transform: rotate(360deg);
    }
  }

  .m9-word-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 8px;
  }

  .m9-word-btn {
    padding: 12px 10px;
    border: 1.5px solid var(--border);
    border-radius: 8px;
    background: rgba(255, 255, 255, .02);
    font-size: 14px;
    font-weight: 700;
    text-align: center;
    cursor: pointer;
    transition: all 0.15s;
    color: #ffffffaa
  }

  .m9-word-btn:hover {
    border-color: var(--pop);
    color: var(--pop);
  }

  .m9-word-btn.selected {
    border-color: var(--pop);
    background: rgba(255, 137, 6, .12);
    color: var(--pop);
  }

  .canvas-wrap {
    border: 2px solid var(--border);
    border-radius: 10px;
    overflow: hidden;
    background: #fff;
    touch-action: none;
  }

  #m9-canvas {
    width: 100%;
    height: auto;
    cursor: crosshair;
    display: block;
  }

  .toolbar {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    align-items: center;
  }

  .toolbar-group {
    display: flex;
    gap: 4px;
    align-items: center;
  }

  .color-swatch {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    border: 2px solid transparent;
    cursor: pointer;
    transition: transform 0.1s;
  }

  .color-swatch.active {
    border-color: #fff;
    transform: scale(1.15);
  }

  .tool-btn {
    padding: 6px 10px;
    border: 1.5px solid var(--border);
    border-radius: 6px;
    background: var(--surface);
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.1s;
  }

  .tool-btn:hover {
    border-color: var(--pop);
  }

  .tool-btn.active {
    border-color: var(--pop);
    background: rgba(255, 137, 6, .12);
  }

  .m9-btn {
    padding: 12px 20px;
    border: 0;
    border-radius: 8px;
    font-family: var(--fh);
    font-size: 16px;
    letter-spacing: 0.5px;
    cursor: pointer;
    transition: all 0.15s;
    width: 100%;
    text-align: center;
    font-weight: 700;
  }

  .m9-btn.primary {
    background: linear-gradient(135deg, var(--pop), #e07000);
    color: #0f0e17;
  }

  .m9-btn.primary:hover {
    filter: brightness(1.08);
  }

  .m9-btn.primary:disabled {
    opacity: 0.4;
    cursor: not-allowed;
  }

  .m9-btn-group {
    display: flex;
    gap: 10px;
    margin-top: 20px;
  }

  .m9-btn-group .m9-btn {
    flex: 1;
  }

  .guess-input {
    width: 100%;
    padding: 12px 16px;
    border: 2px solid var(--border);
    border-radius: 8px;
    background: rgba(0, 0, 0, .3);
    color: var(--ink);
    font-family: var(--fb);
    font-size: 16px;
    font-weight: 700;
    text-align: center;
  }

  .guess-input:focus {
    outline: none;
    border-color: var(--pop2);
  }

  .m9-results {
    display: flex;
    flex-direction: column;
    gap: 16px;
  }

  .team-results {
    border: 1px solid var(--border);
    border-radius: var(--r);
    overflow: hidden;
  }

  .team-results-header {
    padding: 12px 16px;
    background: rgba(255, 255, 255, .02);
    font-weight: 700;
    display: flex;
    gap: 8px;
    align-items: center;
  }

  .result-step {
    padding: 12px;
    border-bottom: 1px solid var(--border);
  }

  .result-step:last-child {
    border-bottom: none;
  }

  .result-step.you {
    background: rgba(255, 137, 6, .05);
  }

  .result-label {
    font-size: 11px;
    color: var(--muted);
    text-transform: uppercase;
  }

  .result-drawing {
    max-width: 100%;
    border-radius: 6px;
    border: 1px solid var(--border);
    background: #fff;
  }

  .result-word {
    font-family: var(--fh);
    font-size: 20px;
    color: var(--pop);
    letter-spacing: 1px;
    margin-top: 4px;
  }

  .original-word {
    text-align: center;
    padding: 12px;
    background: rgba(255, 137, 6, .08);
    border: 1px solid rgba(255, 137, 6, .2);
    border-radius: 8px;
    margin-bottom: 12px;
  }

  .original-word .lbl {
    font-size: 10px;
    color: var(--muted);
    text-transform: uppercase;
  }

  .original-word .val {
    font-family: var(--fh);
    font-size: 24px;
    color: var(--pop);
    margin-top: 4px;
    letter-spacing: 1px;
  }

  .guessed-word {
    text-align: center;
    padding: 10px;
    border-radius: 8px;
    margin-top: 10px;
  }

  .guessed-word.match {
    background: rgba(100, 181, 246, .1);
    border: 1px solid rgba(100, 181, 246, .3);
  }

  .guessed-word.no-match {
    background: rgba(229, 49, 112, .1);
    border: 1px solid rgba(229, 49, 112, .3);
  }

  /* ── TEST MODE PANEL ── */
  #m9-test-panel {
    position: fixed;
    top: 12px;
    right: 12px;
    z-index: 9999;
    background: #1a1926;
    border: 2px solid #ff8906;
    border-radius: 14px;
    width: 230px;
    box-shadow: 0 8px 32px rgba(0,0,0,0.6);
    font-family: 'Quicksand', sans-serif;
    overflow: hidden;
    transition: width 0.2s ease;
  }

  /* En-tête toujours visible, sert de handle de toggle */
  #m9-test-panel .tp-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 10px 12px;
    cursor: pointer;
    user-select: none;
    gap: 8px;
  }

  #m9-test-panel .tp-header:hover {
    background: rgba(255,137,6,0.08);
  }

  #m9-test-panel .tp-title {
    font-size: 11px;
    font-weight: 700;
    color: #ff8906;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    display: flex;
    align-items: center;
    gap: 5px;
    margin: 0;
  }

  #m9-test-panel .tp-toggle-icon {
    font-size: 14px;
    color: #ff8906;
    transition: transform 0.2s ease;
    flex-shrink: 0;
    line-height: 1;
  }

  /* Corps repliable */
  #m9-test-panel .tp-body {
    padding: 0 12px 12px;
    border-top: 1px solid rgba(255,137,6,0.2);
    overflow: hidden;
    max-height: 600px;
    transition: max-height 0.25s ease, padding 0.25s ease, opacity 0.2s ease;
    opacity: 1;
  }

  #m9-test-panel.collapsed .tp-body {
    max-height: 0;
    padding-top: 0;
    padding-bottom: 0;
    opacity: 0;
    border-top-color: transparent;
  }

  #m9-test-panel.collapsed .tp-toggle-icon {
    transform: rotate(180deg);
  }

  #m9-test-panel .tp-label {
    font-size: 11px;
    color: rgba(255,255,255,0.5);
    margin: 10px 0 5px;
    text-transform: uppercase;
    letter-spacing: 0.3px;
    display: block;
  }

  #m9-test-panel .tp-state {
    font-size: 12px;
    color: #fff;
    background: rgba(255,255,255,0.05);
    border-radius: 6px;
    padding: 6px 8px;
    margin-bottom: 8px;
    font-weight: 600;
    line-height: 1.4;
  }

  #m9-test-panel .tp-btn {
    display: block;
    width: 100%;
    padding: 7px 10px;
    border: 1.5px solid rgba(255,255,255,0.12);
    border-radius: 7px;
    background: rgba(255,255,255,0.04);
    color: #fff;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    margin-bottom: 5px;
    text-align: left;
    transition: all 0.12s;
    font-family: 'Quicksand', sans-serif;
  }

  #m9-test-panel .tp-btn:hover {
    border-color: #ff8906;
    background: rgba(255,137,6,0.1);
    color: #ff8906;
  }

  #m9-test-panel .tp-btn:last-child {
    margin-bottom: 0;
  }

  #m9-test-panel .tp-sep {
    border: none;
    border-top: 1px solid rgba(255,255,255,0.08);
    margin: 8px 0;
  }
</style>

<div id="m9"></div>

<script>
  (function() {
    const GAME_ID    = <?php echo intval($gameId); ?>;
    const PLAYER_ID  = <?php echo intval($playerId); ?>;
    const MY_TEAM    = <?php echo intval($myTeam); ?>;
    const MY_IDX     = <?php echo intval($myIndex); ?>;
    const IS_FIRST   = <?php echo $isFirst ? 'true' : 'false'; ?>;
    const IS_LAST    = <?php echo $isLast ? 'true' : 'false'; ?>;
    const TEAM_SIZE  = <?php echo intval($teamMemberCount); ?>;
    const MY_NAME    = <?php echo json_encode($playersMap[$playerId] ?? $playerName); ?>;
    const ALL_TEAMS  = <?php echo json_encode($teams); ?>;
    const PLAYERS_MAP = <?php echo json_encode($playersMap); ?>;
    const FIVE_WORDS = <?php echo json_encode($fiveWords); ?>;
    const CSRF       = <?php echo json_encode($csrf); ?>;

    // ── TEST MODE ──────────────────────────────────────────
    const IS_TEST_MODE = <?php echo $isTestMode ? 'true' : 'false'; ?>;

    // État local du mode test (simule ce que la BD contiendrait)
    const testState = {
      currentIdx: 0,           // Index du joueur simulé actuellement
      word: null,              // Mot choisi par idx=0
      drawings: {},            // { idx: dataURL }
      words: {},               // { idx: string }
      teams: {
        1: { state: 'choosing', word: null },
        2: { state: 'finished', word: 'Mock' }
      }
    };

    // ── FIN TEST MODE CONFIG ───────────────────────────────

    const root = document.getElementById('m9');
    let phase = 'splash';
    let selectedWord = null;
    let mySubmitted = false;
    let pollInt = null;

    const API = 'play_minigame.php?mini_id=9&game_id=' + GAME_ID;

    function esc(s) {
      return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    // ────────────────────────────────────────
    // TEST MODE : panel de contrôle
    // ────────────────────────────────────────
    function initTestPanel() {
      if (!IS_TEST_MODE) return;

      const panel = document.createElement('div');
      panel.id = 'm9-test-panel';
      document.body.appendChild(panel);

      // Ouvert par défaut
      panel._collapsed = false;

      renderTestPanel();
    }

    function renderTestPanel() {
      const panel = document.getElementById('m9-test-panel');
      if (!panel) return;

      const idx = testState.currentIdx;
      const isDrawer = idx % 2 === 0;
      const isLastPlayer = idx === TEAM_SIZE - 1;
      const roleLabel = idx === 0
        ? '🖊️ Dessinateur (choix + dessin)'
        : isDrawer
          ? '🎨 Dessinateur (mot → dessin)'
          : isLastPlayer
            ? '💬 Dernier joueur (mot final)'
            : '💬 Donneur de mot';

      const steps = [];
      for (let i = 0; i < TEAM_SIZE; i++) {
        const r = i === 0 ? '🖊️' : (i % 2 === 0 ? '🎨' : '💬');
        const isActive = i === idx;
        steps.push(`<button class="tp-btn" data-jump="${i}" style="${isActive ? 'border-color:#ff8906;color:#ff8906;background:rgba(255,137,6,0.1);' : ''}">${r} Joueur ${i+1}${isActive ? ' ◀' : ''}</button>`);
      }

      // Mémoriser l'état avant réécriture
      const wasCollapsed = panel._collapsed;

      panel.innerHTML = `
        <div class="tp-header" id="tp-header">
          <span class="tp-title">🧪 Mode Test</span>
          <span class="tp-toggle-icon">▲</span>
        </div>
        <div class="tp-body">
          <span class="tp-label">Rôle actuel</span>
          <div class="tp-state">${roleLabel}</div>
          <span class="tp-label">Simuler un joueur</span>
          ${steps.join('')}
          <hr class="tp-sep">
          <button class="tp-btn" id="tp-reset">🔄 Recommencer</button>
          <button class="tp-btn" id="tp-results">📊 Voir résultats</button>
        </div>
      `;

      // Rétablir l'état collapsed
      if (wasCollapsed) panel.classList.add('collapsed');

      // Toggle au clic sur l'en-tête
      panel.querySelector('#tp-header').addEventListener('click', () => {
        panel._collapsed = !panel._collapsed;
        panel.classList.toggle('collapsed', panel._collapsed);
      });

      // Boutons joueurs — stopPropagation pour ne pas déclencher le toggle
      panel.querySelectorAll('[data-jump]').forEach(btn => {
        btn.addEventListener('click', (e) => {
          e.stopPropagation();
          jumpToIdx(parseInt(btn.dataset.jump));
        });
      });

      panel.querySelector('#tp-reset')?.addEventListener('click', (e) => {
        e.stopPropagation();
        testState.currentIdx = 0;
        testState.word = null;
        testState.drawings = {};
        testState.words = {};
        testState.teams[1] = { state: 'choosing', word: null };
        mySubmitted = false;
        phase = 'splash';
        renderSplash();
        renderTestPanel();
      });

      panel.querySelector('#tp-results')?.addEventListener('click', (e) => {
        e.stopPropagation();
        renderResults(buildTestData());
      });
    }

    // Sauter directement à un idx donné (en mode test)
    function jumpToIdx(idx) {
      testState.currentIdx = idx;
      mySubmitted = false;
      phase = 'waiting';
      renderTestPanel();

      const isDrawer = idx % 2 === 0;

      if (idx === 0) {
        // Premier joueur : choisir un mot
        renderChooseWord();
      } else if (isDrawer) {
        // Dessinateur pair : a besoin du mot précédent
        const prevWord = testState.words[idx - 1] || '[Mot simulé]';
        renderDrawing(prevWord);
      } else {
        // Donneur de mot impair : a besoin du dessin précédent
        const prevDrawing = testState.drawings[idx - 1] || makeBlankCanvas();
        renderWord(prevDrawing);
      }
    }

    // Créer un canvas vierge (dataURL) pour les simulations sans dessin précédent
    function makeBlankCanvas() {
      const c = document.createElement('canvas');
      c.width = 700; c.height = 400;
      const ctx = c.getContext('2d');
      ctx.fillStyle = '#fff';
      ctx.fillRect(0, 0, 700, 400);
      ctx.fillStyle = '#ccc';
      ctx.font = '20px sans-serif';
      ctx.textAlign = 'center';
      ctx.fillText('[Aucun dessin précédent — simulation]', 350, 200);
      return c.toDataURL('image/png');
    }

    // Construire les données de résultats depuis l'état local test
    function buildTestData() {
      const drawings = { 1: {}, 2: {} };
      // Ajouter les dessins enregistrés
      for (const [idx, dataUrl] of Object.entries(testState.drawings)) {
        drawings[1][idx] = { drawing_data: dataUrl, word: null };
      }
      // Ajouter les mots enregistrés
      for (const [idx, w] of Object.entries(testState.words)) {
        if (!drawings[1][idx]) drawings[1][idx] = {};
        drawings[1][idx].word = w;
      }
      // Mot original (idx=0)
      const teams = {
        1: { state: 'finished', word: testState.word || FIVE_WORDS[0] },
        2: { state: 'finished', word: 'Test Équipe 2' }
      };
      return { teams, drawings };
    }

    // Avance automatiquement au prochain joueur en mode test après soumission
    function testAdvance(submittedIdx) {
      const nextIdx = submittedIdx + 1;
      if (nextIdx >= TEAM_SIZE) {
        // Terminé — afficher résultats
        setTimeout(() => renderResults(buildTestData()), 600);
        return;
      }
      testState.currentIdx = nextIdx;
      renderTestPanel();

      const isDrawer = nextIdx % 2 === 0;
      setTimeout(() => {
        if (isDrawer) {
          const prevWord = testState.words[nextIdx - 1] || '[Mot simulé]';
          renderDrawing(prevWord);
        } else {
          const prevDrawing = testState.drawings[nextIdx - 1] || makeBlankCanvas();
          renderWord(prevDrawing);
        }
      }, 500);
    }

    // ────────────────────────────────────────
    // RENDER FUNCTIONS
    // ────────────────────────────────────────

    function renderSplash() {
      const teamName = 'Équipe ' + MY_TEAM;
      const members = ALL_TEAMS[MY_TEAM].map(pid => ({
        id: pid,
        name: PLAYERS_MAP[pid] || 'Joueur #' + pid,
        isMe: pid === PLAYER_ID
      }));

      let myRole = '';
      if (IS_FIRST) {
        myRole = '✍️ Tu choisis et dessines le mot';
      } else if (MY_IDX % 2 === 1) {
        myRole = '💬 Tu vois un dessin, tu donnes un mot';
      } else {
        myRole = '🎨 Tu vois un mot, tu le dessines';
      }

      let html = `
      <div><h2 class="m9-title">📞 Téléphone Arabe</h2>
      <p class="m9-sub">Alternez dessins et mots!</p></div>
      
      <div class="m9-card">
        <div><span class="team-badge team-${MY_TEAM}">🏆 ${teamName}</span></div>
        <div class="m9-team-info">
          <div style="font-weight: 700; font-size: 13px;">Membres de ton équipe :</div>
          <div class="m9-member-list">
            ${members.map(m => `<div class="m9-member ${m.isMe ? 'you' : ''}">${m.isMe ? '✓ ' : ''}${esc(m.name)}</div>`).join('')}
          </div>
        </div>
      </div>
      
      <div class="m9-card">
        <div style="font-size: 15px; font-weight: 700;">Ton rôle :</div>
        <div style="font-size: 24px; font-weight: 700; color: var(--pop);">${myRole}</div>
        <div style="font-size: 13px; color: var(--muted); margin-top: 8px;">
          ${IS_FIRST ? '✍️ Choisis un mot et dessine le pour ta team' 
          : (MY_IDX % 2 === 1 ? '💬 Tu verras un dessin, propose un mot que tu crois qu\'il représente' 
          : '🎨 Tu verras un mot, dessine le plus fidèlement possible')}
        </div>
        <button class="m9-btn primary" style="margin-top: 16px;">▶️ Commencer</button>
      </div>
    `;

      root.innerHTML = html;
      root.querySelector('.m9-btn').addEventListener('click', () => {
        if (IS_FIRST || IS_TEST_MODE) renderChooseWord();
        else {
          renderWaiting('En attente de ton tour...');
          if (!IS_TEST_MODE) startPolling();
        }
      });
    }

    function renderChooseWord() {
      phase = 'choosing';
      const html = `
      <div><h2 class="m9-title">✍️ Choisis et dessine ton mot</h2>
      <p class="m9-sub">L'équipe devra le retrouver à travers tes dessins et mots!</p></div>
      
      <div class="m9-card">
        <div style="font-weight: 700;">Sélectionne un mot :</div>
        <div class="m9-word-grid">${FIVE_WORDS.map(w => 
          `<button class="m9-word-btn" data-word="${esc(w)}">${esc(w)}</button>`
        ).join('')}</div>
        <button class="m9-btn primary" id="confirm-btn" disabled style="margin-top: 12px;">✅ Confirmer</button>
      </div>
    `;

      root.innerHTML = html;

      root.querySelectorAll('.m9-word-btn').forEach(btn => {
        btn.addEventListener('click', () => {
          root.querySelectorAll('.m9-word-btn').forEach(b => b.classList.remove('selected'));
          btn.classList.add('selected');
          selectedWord = btn.dataset.word;
          document.getElementById('confirm-btn').disabled = false;
        });
      });

      document.getElementById('confirm-btn').addEventListener('click', () => {
        if (!selectedWord) return;

        if (IS_TEST_MODE) {
          // En mode test : stocker localement et passer directement au dessin
          testState.word = selectedWord;
          testState.teams[1].word = selectedWord;
          testState.teams[1].state = 'drawing';
          renderDrawing(selectedWord);
          renderTestPanel();
        } else {
          fetch(API + '&m9action=choose_word', {
              method: 'POST',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify({ csrf: CSRF, team: MY_TEAM, word: selectedWord })
            })
            .then(r => r.json())
            .then(j => {
              if (j.ok) renderDrawing(selectedWord);
              else alert('Erreur: ' + (j.error || 'unknown'));
            });
        }
      });
    }

    function renderDrawing(prevDrawing) {
      phase = 'drawing';
      let timeLeft = 100;
      const currentIdx = IS_TEST_MODE ? testState.currentIdx : MY_IDX;
      const label = currentIdx === 0
        ? 'Dessine le mot que tu as choisi'
        : (prevDrawing ? 'Redessine ce mot aussi fidèlement que possible' : 'En attente...');

      let html = `
      <div><h2 class="m9-title">🎨 À toi de dessiner!</h2>
      <p class="m9-sub">${label}</p></div>
      <div class="m9-card" style="background: rgba(255,152,0,.08); border: 1.5px solid rgba(255,152,0,.3);">
        <div style="font-size: 13px; color: var(--muted); text-transform: uppercase; letter-spacing: 0.5px;">Temps restant</div>
        <div style="font-size: 48px; font-family: var(--fh); font-weight: 700; color: var(--pop); text-align: center;" id="timer">01:40</div>
      </div>
    `;

      if (prevDrawing) {
        html += `
        <div class="m9-card">
          <div style="font-size: 11px; color: var(--muted); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px;">Le mot à dessiner</div>
          <div style="font-size: 20px; font-weight: 700; color: var(--pop); text-align: center; padding: 16px; background: rgba(255,255,255,.05); border-radius: 8px;">${esc(prevDrawing)}</div>
        </div>
      `;
      }

      html += `
      <div class="m9-card">
        <div class="toolbar" id="toolbar">
          <div class="toolbar-group">
            ${['#111111', '#e74c3c', '#3498db', '#2ecc71', '#f39c12', '#9b59b6', '#ffffff']
              .map(c => `<div class="color-swatch ${c === '#111111' ? 'active' : ''}" data-color="${c}" style="background: ${c};"></div>`)
              .join('')}
          </div>
          <div class="toolbar-group">
            <button class="tool-btn active" id="pen-btn">✏️ Stylo</button>
            <button class="tool-btn" id="erase-btn">🧹 Gomme</button>
            <button class="tool-btn" id="clear-btn">🗑️ Tout</button>
          </div>
        </div>
        <div class="canvas-wrap">
          <canvas id="m9-canvas" width="700" height="400"></canvas>
        </div>
        <button class="m9-btn primary" id="submit-btn">✅ Soumettre</button>
      </div>
    `;

      root.innerHTML = html;
      initCanvas();

      const timerEl = document.getElementById('timer');
      const timerInt = setInterval(() => {
        timeLeft--;
        const mins = Math.floor(timeLeft / 60);
        const secs = timeLeft % 60;
        timerEl.textContent = `${mins.toString().padStart(2, '0')}:${secs.toString().padStart(2, '0')}`;
        if (timeLeft <= 0) {
          clearInterval(timerInt);
          document.getElementById('submit-btn').click();
        }
      }, 1000);

      document.getElementById('submit-btn').addEventListener('click', () => {
        const canvas = document.getElementById('m9-canvas');
        const data = canvas.toDataURL('image/png');
        document.getElementById('submit-btn').disabled = true;
        document.getElementById('submit-btn').textContent = '⏳ Envoi...';
        clearInterval(timerInt);

        if (IS_TEST_MODE) {
          // Stocker localement
          const idx = testState.currentIdx;
          testState.drawings[idx] = data;
          mySubmitted = true;
          renderWaiting('Dessin enregistré localement...');
          testAdvance(idx);
        } else {
          fetch(API + '&m9action=drawing', {
              method: 'POST',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify({ csrf: CSRF, team: MY_TEAM, index: MY_IDX, drawing: data })
            })
            .then(r => r.json())
            .then(j => {
              if (j.ok) {
                mySubmitted = true;
                if (IS_LAST) {
                  fetch(API + '&m9action=finish_turn', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ csrf: CSRF, team: MY_TEAM })
                  }).catch(() => {});
                  renderWaiting('Dessin envoyé! Affichage des résultats...');
                } else {
                  renderWaiting('Dessin envoyé! En attente du prochain joueur...');
                }
                startPolling();
              } else {
                alert('Erreur: ' + (j.error || 'unknown'));
                document.getElementById('submit-btn').disabled = false;
                document.getElementById('submit-btn').textContent = '✅ Soumettre';
              }
            });
        }
      });
    }

    function renderWord(prevDrawing) {
      phase = 'word';
      let timeLeft = 30;
      let isAutoSubmit = false;
      const html = `
      <div><h2 class="m9-title">💬 Quel mot représente ce dessin?</h2>
      <p class="m9-sub">Donne le mot qui te vient à l'esprit!</p></div>
      <div class="m9-card" style="background: rgba(255,152,0,.08); border: 1.5px solid rgba(255,152,0,.3);">
        <div style="font-size: 13px; color: var(--muted); text-transform: uppercase; letter-spacing: 0.5px;">Temps restant</div>
        <div style="font-size: 36px; font-family: var(--fh); font-weight: 700; color: var(--pop); text-align: center;" id="timer">00:30</div>
      </div>
      
      <div class="m9-card">
        <div style="font-size: 11px; color: var(--muted); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px;">Dessin à interpréter :</div>
        <img src="${prevDrawing}" style="width: 100%; max-height: 300px; object-fit: contain; border-radius: 8px; border: 1px solid var(--border);">
        <input type="text" class="guess-input" id="word-input" placeholder="Ton mot..." maxlength="80" style="margin-top: 16px;">
        <button class="m9-btn primary" id="word-btn" style="margin-top: 12px;">✅ Valider</button>
      </div>
    `;

      root.innerHTML = html;

      const timerEl = document.getElementById('timer');
      const timerInt = setInterval(() => {
        timeLeft--;
        const mins = Math.floor(timeLeft / 60);
        const secs = timeLeft % 60;
        timerEl.textContent = `${mins.toString().padStart(2, '0')}:${secs.toString().padStart(2, '0')}`;
        if (timeLeft <= 0) {
          clearInterval(timerInt);
          isAutoSubmit = true;
          document.getElementById('word-btn').click();
        }
      }, 1000);

      document.getElementById('word-btn').addEventListener('click', () => {
        const wordToSubmit = document.getElementById('word-input').value.trim();
        if (!wordToSubmit && !isAutoSubmit) return;
        document.getElementById('word-btn').disabled = true;
        clearInterval(timerInt);

        if (IS_TEST_MODE) {
          const idx = testState.currentIdx;
          testState.words[idx] = wordToSubmit || '[vide]';
          mySubmitted = true;
          renderWaiting('Mot enregistré localement...');
          testAdvance(idx);
        } else {
          fetch(API + '&m9action=word', {
              method: 'POST',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify({ csrf: CSRF, team: MY_TEAM, index: MY_IDX, word: wordToSubmit })
            })
            .then(r => r.json())
            .then(j => {
              if (j.ok) {
                mySubmitted = true;
                if (IS_LAST) {
                  fetch(API + '&m9action=finish_turn', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ csrf: CSRF, team: MY_TEAM })
                  }).catch(() => {});
                  renderWaiting('Mot envoyé! Affichage des résultats...');
                } else {
                  renderWaiting('Mot envoyé! En attente du prochain joueur...');
                }
                startPolling();
              } else {
                alert('Erreur: ' + (j.error || 'unknown'));
                document.getElementById('word-btn').disabled = false;
              }
            });
        }
      });
    }

    function renderGuessing(lastDrawing) {
      phase = 'guessing';
      stopPolling();

      const html = `
      <div><h2 class="m9-title">🔍 Devine le mot!</h2>
      <p class="m9-sub">Quel était le mot original de ton équipe?</p></div>
      
      <div class="m9-card">
        <div style="font-size: 11px; color: var(--muted); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px;">Dernier dessin :</div>
        <img src="${lastDrawing}" style="width: 100%; max-height: 250px; object-fit: contain; border-radius: 8px; border: 1px solid var(--border);">
        <input type="text" class="guess-input" id="guess-input" placeholder="Ta réponse..." maxlength="80" style="margin-top: 16px;">
        <button class="m9-btn primary" id="guess-btn" style="margin-top: 12px;">✅ Soumettre</button>
      </div>
    `;

      root.innerHTML = html;

      document.getElementById('guess-btn').addEventListener('click', () => {
        const guess = document.getElementById('guess-input').value.trim();
        if (!guess) return;
        document.getElementById('guess-btn').disabled = true;

        fetch(API + '&m9action=guess', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ csrf: CSRF, team: MY_TEAM, guess })
          })
          .then(r => r.json())
          .then(j => {
            if (j.ok) {
              mySubmitted = true;
              renderWaiting('Réponse envoyée! Affichage des résultats...');
              startPolling();
            } else {
              alert('Erreur: ' + (j.error || 'unknown'));
              document.getElementById('guess-btn').disabled = false;
            }
          });
      });
    }

    function renderWaiting(msg) {
      phase = 'waiting';
      root.innerHTML = `
      <div class="m9-card">
        <div class="m9-wait">
          <div class="m9-wait-spinner">⏳</div>
          <div style="font-weight: 700; font-size: 15px;">${esc(msg)}</div>
          <div style="font-size: 12px; color: var(--muted); margin-top: 8px;">
            ${IS_TEST_MODE ? '🧪 Mode test : utilise le panneau en bas à droite pour naviguer' : 'Synchronisation en cours...'}
          </div>
        </div>
      </div>
    `;
    }

    function renderResults(data) {
      stopPolling();
      phase = 'results';

      let html = `
      <div><h2 class="m9-title">🎉 Résultats!</h2></div>
      <div class="m9-results">
    `;

      for (let tn = 1; tn <= 2; tn++) {
        const teamDrawings = data.drawings[tn] || data.drawings[String(tn)] || {};
        const teamMeta = data.teams[tn] || data.teams[String(tn)] || {};
        const originalWord = teamMeta.word || '?';
        const teamPlayersCount = ALL_TEAMS[tn]?.length || 0;

        let finalWord = null;
        let finalWordIdx = -1;

        for (let idx = TEAM_SIZE - 1; idx >= 0; idx--) {
          if (idx % 2 === 1) {
            const item = teamDrawings[idx] || teamDrawings[String(idx)];
            if (item && item.word) {
              finalWord = item.word;
              finalWordIdx = idx;
              break;
            }
          }
        }

        if (!finalWord) {
          for (let idx of Object.keys(teamDrawings).sort((a, b) => b - a)) {
            const item = teamDrawings[idx];
            if (item && item.word) {
              finalWord = item.word;
              finalWordIdx = parseInt(idx);
              break;
            }
          }
        }

        if (!finalWord && TEAM_SIZE === 1) {
          finalWord = originalWord;
        }

        const match = finalWord && originalWord.toLowerCase().trim() === finalWord.toLowerCase().trim();

        html += `
        <div class="team-results">
          <div class="team-results-header">
            <span class="team-badge team-${tn}">Équipe ${tn}</span>
            <span style="font-size: 13px;">Mot original: <strong style="color: var(--pop);">${esc(originalWord)}</strong></span>
            ${IS_TEST_MODE && tn === 1 ? '<span style="font-size:11px;color:#ff8906;margin-left:auto;">🧪 Test local</span>' : ''}
          </div>
      `;

        for (let idx = 0; idx < teamPlayersCount; idx++) {
          const drawingAtIdx = teamDrawings[idx] || teamDrawings[String(idx)];
          const playersInTeam = ALL_TEAMS[tn] || ALL_TEAMS[String(tn)] || [];
          const playerId = playersInTeam[idx];
          const playerName = PLAYERS_MAP[playerId] || 'Joueur #' + playerId;
          const isMe = playerId === PLAYER_ID;
          const isDrawer = idx % 2 === 0;
          const roleDescr = idx === 0 ? '(choix + dessin)' : (isDrawer ? '(dessin)' : '(mot)');

          html += `
          <div class="result-step ${isMe ? 'you' : ''}">
            <div class="result-label">Joueur ${idx + 1}: ${esc(playerName)} ${roleDescr}${isMe ? ' (toi)' : ''}</div>
        `;

          if (drawingAtIdx) {
            if (drawingAtIdx.drawing_data) {
              html += `<img src="${drawingAtIdx.drawing_data}" class="result-drawing">`;
            }
            if (drawingAtIdx.word) {
              html += `<div class="result-word">📝 ${esc(drawingAtIdx.word)}</div>`;
            }
          }

          html += `</div>`;
        }

        html += `
        <div class="result-step">
          <div class="result-label">Résultat</div>
          <div style="text-align: center; padding: 12px;">
            <div style="font-family: var(--fh); font-size: 18px; margin-bottom: 6px;">Mot original: <span style="color: var(--pop);">${esc(originalWord)}</span></div>
            ${finalWord ? `<div style="font-family: var(--fh); font-size: 18px; margin-bottom: 12px;">Mot final: <span style="color: var(--pop2);">${esc(finalWord)}</span></div>
            <div style="font-size: 16px; font-weight: 700;">${match ? '✅ Exact match!' : '❌ Différent'}</div>` : '<div style="font-size: 14px; color: var(--muted); padding: 12px; background: rgba(255,255,255,.05); border-radius: 6px;">Pas de mot final enregistré (dernier joueur a dessiné)</div>'}
          </div>
        </div>
      </div>
      `;
      }

      html += `
      <div class="m9-btn-group" style="gap: 10px; margin-top: 20px;">
        <button class="m9-btn primary" id="finish-btn">🏁 Terminer</button>
        <button class="m9-btn primary" id="new-game-btn" style="background: var(--surface); color: var(--ink); border: 1px solid var(--border);">🔄 Nouvelle partie</button>
      </div>
      </div>
    `;

      root.innerHTML = html;

      document.getElementById('finish-btn').addEventListener('click', () => {
        if (IS_TEST_MODE) {
          window.history.back();
          return;
        }
        fetch(API + '&m9action=finish_game', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ csrf: CSRF })
          })
          .then(r => r.json())
          .then(j => {
            if (j.ok && j.redirect) window.location.href = j.redirect;
          });
      });

      document.getElementById('new-game-btn').addEventListener('click', () => {
        if (IS_TEST_MODE) {
          // Réinitialiser le test en rechargeant
          location.reload();
          return;
        }
        fetch(API + '&m9action=new_game', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ csrf: CSRF })
          })
          .then(r => r.json())
          .then(j => {
            if (j.ok && j.redirect) window.location.href = j.redirect;
          });
      });
    }

    // ────────────────────────────────────────
    // CANVAS
    // ────────────────────────────────────────
    function initCanvas() {
      const canvas = document.getElementById('m9-canvas');
      const ctx = canvas.getContext('2d');
      ctx.fillStyle = '#fff';
      ctx.fillRect(0, 0, canvas.width, canvas.height);

      let drawing = false, color = '#111111', size = 4, erasing = false;

      function getPos(e) {
        const r = canvas.getBoundingClientRect();
        const sx = canvas.width / r.width, sy = canvas.height / r.height;
        const src = e.touches ? e.touches[0] : e;
        return [(src.clientX - r.left) * sx, (src.clientY - r.top) * sy];
      }

      function draw(e) {
        if (!drawing) return;
        e.preventDefault();
        const [x, y] = getPos(e);
        ctx.lineWidth = erasing ? size * 4 : size;
        ctx.lineCap = 'round';
        ctx.strokeStyle = erasing ? '#fff' : color;
        ctx.lineTo(x, y);
        ctx.stroke();
        ctx.beginPath();
        ctx.moveTo(x, y);
      }

      canvas.addEventListener('mousedown', e => {
        drawing = true;
        ctx.beginPath();
        const [x, y] = getPos(e);
        ctx.moveTo(x, y);
      });
      canvas.addEventListener('mousemove', draw);
      canvas.addEventListener('mouseup', () => { drawing = false; ctx.beginPath(); });
      canvas.addEventListener('mouseleave', () => { drawing = false; ctx.beginPath(); });
      canvas.addEventListener('touchstart', e => {
        drawing = true;
        e.preventDefault();
        ctx.beginPath();
        const [x, y] = getPos(e);
        ctx.moveTo(x, y);
      }, { passive: false });
      canvas.addEventListener('touchmove', draw, { passive: false });
      canvas.addEventListener('touchend', () => { drawing = false; ctx.beginPath(); });

      document.querySelectorAll('.color-swatch').forEach(sw => {
        sw.addEventListener('click', () => {
          document.querySelectorAll('.color-swatch').forEach(s => s.classList.remove('active'));
          sw.classList.add('active');
          color = sw.dataset.color;
          erasing = false;
          document.getElementById('pen-btn').classList.add('active');
          document.getElementById('erase-btn').classList.remove('active');
        });
      });

      document.getElementById('pen-btn').addEventListener('click', () => {
        erasing = false;
        document.getElementById('pen-btn').classList.add('active');
        document.getElementById('erase-btn').classList.remove('active');
      });

      document.getElementById('erase-btn').addEventListener('click', () => {
        erasing = true;
        document.getElementById('erase-btn').classList.add('active');
        document.getElementById('pen-btn').classList.remove('active');
      });

      document.getElementById('clear-btn').addEventListener('click', () => {
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
      });
    }

    // ────────────────────────────────────────
    // POLLING & STATE (mode normal uniquement)
    // ────────────────────────────────────────
    function startPolling() {
      if (IS_TEST_MODE) return; // pas de polling en test
      poll();
      pollInt = setInterval(poll, 2000);
    }

    function stopPolling() {
      if (pollInt) clearInterval(pollInt);
      pollInt = null;
    }

    function poll() {
      fetch(API + '&m9action=state', { credentials: 'same-origin' })
        .then(r => r.json())
        .then(json => {
          if (!json.ok) return;
          handleState(json);
        })
        .catch(() => {});
    }

    function handleState(data) {
      if (IS_TEST_MODE || phase === 'results') return;

      const myTeamState = data.teams[MY_TEAM] || data.teams[String(MY_TEAM)];
      if (!myTeamState) return;

      if (myTeamState.state === 'finished') {
        const allFinished = [1, 2].every(tn => {
          const ts = data.teams[tn] || data.teams[String(tn)];
          return ts && ts.state === 'finished';
        });
        if (allFinished) {
          renderResults(data);
          return;
        }
      }

      const drawings = data.drawings[MY_TEAM] || data.drawings[String(MY_TEAM)] || {};

      if (!mySubmitted) {
        if (MY_IDX === 0 && myTeamState.word && phase !== 'drawing') {
          renderDrawing(null);
          return;
        }
        if (MY_IDX > 0 && MY_IDX % 2 === 0) {
          const prevIdx = MY_IDX - 1;
          const prevItem = drawings[prevIdx] || drawings[String(prevIdx)];
          if (prevItem && prevItem.word !== undefined && phase !== 'drawing') {
            renderDrawing(prevItem.word);
            return;
          }
        }
        if (MY_IDX % 2 === 1) {
          const prevIdx = MY_IDX - 1;
          const prevItem = drawings[prevIdx] || drawings[String(prevIdx)];
          if (prevItem && prevItem.drawing_data && phase !== 'word') {
            renderWord(prevItem.drawing_data);
            return;
          }
        }
      }
    }

    // ────────────────────────────────────────
    // INIT
    // ────────────────────────────────────────
    renderSplash();
    initTestPanel();
  })();
</script>