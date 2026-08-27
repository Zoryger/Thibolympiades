<?php
// mini_games/mini_10.php — 🚢 Bataille Navale Géante par Équipes (2 joueurs = Amiral + Artilleur)
session_start();

$m10action = $_GET['m10action'] ?? null;

// ══════════════════════════════════════════════════════════════════════
// CRÉER LES TABLES SI NÉCESSAIRE
// ══════════════════════════════════════════════════════════════════════
if (isset($pdo)) {
  try {
    $pdo->exec('CREATE TABLE IF NOT EXISTS mini10_teams (
            id INT AUTO_INCREMENT PRIMARY KEY,
            game_id INT NOT NULL,
            team_num INT NOT NULL,
            phase VARCHAR(50) DEFAULT "setup",
            repairs_bonus INT DEFAULT 0,
            last_action TIMESTAMP,
            UNIQUE KEY (game_id, team_num)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

    $pdo->exec('CREATE TABLE IF NOT EXISTS mini10_players (
            id INT AUTO_INCREMENT PRIMARY KEY,
            game_id INT NOT NULL,
            team_num INT NOT NULL,
            player_id INT NOT NULL,
            role VARCHAR(20),
            UNIQUE KEY (game_id, team_num, player_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

    $pdo->exec('CREATE TABLE IF NOT EXISTS mini10_grids (
            id INT AUTO_INCREMENT PRIMARY KEY,
            game_id INT NOT NULL,
            team_num INT NOT NULL,
            cell_x INT NOT NULL,
            cell_y INT NOT NULL,
            status VARCHAR(20),
            ship_id INT,
            UNIQUE KEY (game_id, team_num, cell_x, cell_y)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

    $pdo->exec('CREATE TABLE IF NOT EXISTS mini10_ships (
            id INT AUTO_INCREMENT PRIMARY KEY,
            game_id INT NOT NULL,
            team_num INT NOT NULL,
            ship_id INT NOT NULL,
            length INT,
            start_x INT,
            start_y INT,
            direction VARCHAR(1),
            hp INT,
            status VARCHAR(20) DEFAULT "alive",
            last_move_round INT DEFAULT NULL,
            UNIQUE KEY (game_id, team_num, ship_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

    try {
      $pdo->exec('ALTER TABLE mini10_ships ADD COLUMN last_move_round INT DEFAULT NULL');
    } catch (Exception $e) {
      // ignore if already exists
    }

    $pdo->exec('CREATE TABLE IF NOT EXISTS mini10_shots (
            id INT AUTO_INCREMENT PRIMARY KEY,
            game_id INT NOT NULL,
            round INT NOT NULL,
            team_num INT NOT NULL,
            target_team INT NOT NULL,
            target_x INT,
            target_y INT,
            result VARCHAR(20)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    try {
      $pdo->exec('ALTER TABLE mini10_shots ADD COLUMN target_team INT NOT NULL DEFAULT 0');
    } catch (Exception $e) {
      // ignore if already exists
    }

    $pdo->exec('CREATE TABLE IF NOT EXISTS mini10_repairs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            game_id INT NOT NULL,
            team_num INT NOT NULL,
            ship_id INT,
            UNIQUE KEY (game_id, team_num, ship_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

    $pdo->exec('CREATE TABLE IF NOT EXISTS mini10_sunk (
            id INT AUTO_INCREMENT PRIMARY KEY,
            game_id INT NOT NULL,
            ship_id INT,
            team_num INT NOT NULL,
            round INT,
            teams_hit_together VARCHAR(255)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

    $pdo->exec('CREATE TABLE IF NOT EXISTS mini10_state (
            game_id INT PRIMARY KEY,
            phase VARCHAR(20) DEFAULT "setup",
            current_round INT DEFAULT 0,
            last_update TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
  } catch (Exception $e) {
    // Silently ignore
  }
}

function m10_get_state(PDO $pdo, int $gid): array
{
  $st = $pdo->prepare('SELECT phase, current_round FROM mini10_state WHERE game_id=? LIMIT 1');
  $st->execute([$gid]);
  $row = $st->fetch();
  if (!$row) {
    $st = $pdo->prepare('INSERT IGNORE INTO mini10_state (game_id, phase, current_round) VALUES (?, "setup", 0)');
    $st->execute([$gid]);
    return ['phase' => 'setup', 'current_round' => 0];
  }
  return ['phase' => $row['phase'] ?: 'setup', 'current_round' => (int)$row['current_round']];
}

function m10_set_state(PDO $pdo, int $gid, string $phase, int $round = null): void
{
  if ($round === null) {
    $st = $pdo->prepare('UPDATE mini10_state SET phase=? WHERE game_id=?');
    $st->execute([$phase, $gid]);
  } else {
    $st = $pdo->prepare('INSERT INTO mini10_state (game_id, phase, current_round) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE phase=VALUES(phase), current_round=VALUES(current_round)');
    $st->execute([$gid, $phase, $round]);
  }
}

function m10_set_all_teams_phase(PDO $pdo, int $gid, string $phase): void
{
  $st = $pdo->prepare('UPDATE mini10_teams SET phase=?, last_action=NOW() WHERE game_id=?');
  $st->execute([$phase, $gid]);
}

function m10_get_player_team(PDO $pdo, int $gid, int $pid): array
{
  $st = $pdo->prepare('SELECT team_num, role FROM mini10_players WHERE game_id=? AND player_id=? LIMIT 1');
  $st->execute([$gid, $pid]);
  $row = $st->fetch();
  return $row ? ['team' => (int)$row['team_num'], 'role' => $row['role']] : ['team' => 0, 'role' => null];
}

// ══════════════════════════════════════════════════════════════════════
// AJAX HANDLERS
// ══════════════════════════════════════════════════════════════════════
if ($m10action !== null && isset($pdo)) {
  while (ob_get_level()) ob_end_clean();
  header('Content-Type: application/json; charset=utf-8');
  header('Cache-Control: no-store');

  $pid  = (int)($_SESSION['player_id'] ?? 0);
  $gid  = (int)($game_id ?? $_GET['game_id'] ?? 0);

  if ($pid <= 0) {
    echo json_encode(['ok' => false, 'error' => 'Non authentifié']);
    exit;
  }

  // ── GET state pour sync phases ──
  if ($m10action === 'state' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
      $playerInfo = m10_get_player_team($pdo, $gid, $pid);
      if ($playerInfo['team'] <= 0) {
        echo json_encode(['ok' => false, 'error' => 'Joueur non assigné']);
        exit;
      }

      $state = m10_get_state($pdo, $gid);
      $st = $pdo->prepare('SELECT team_num, phase, repairs_bonus FROM mini10_teams WHERE game_id=? ORDER BY team_num ASC');
      $st->execute([$gid]);
      $teams = [];
      $myTeamPhase = 'setup';
      foreach ($st->fetchAll() as $t) {
        $teamNum = (int)$t['team_num'];
        $teams[$teamNum] = ['phase' => $t['phase'], 'repairs_bonus' => (int)$t['repairs_bonus']];
        if ($teamNum === $playerInfo['team']) {
          $myTeamPhase = $t['phase'];
        }
      }

      $st2 = $pdo->prepare(
        'SELECT cell_x, cell_y, status, ship_id FROM mini10_grids WHERE game_id=? AND team_num=? ORDER BY cell_y ASC, cell_x ASC'
      );
      $st2->execute([$gid, $playerInfo['team']]);
      $grid = [];
      foreach ($st2->fetchAll() as $g) {
        $grid[((int)$g['cell_x'] . ',' . (int)$g['cell_y'])] = [
          'status' => $g['status'],
          'ship_id' => (int)$g['ship_id']
        ];
      }

      $st3 = $pdo->prepare('SELECT ship_id, length, hp, status, start_x, start_y, direction FROM mini10_ships WHERE game_id=? AND team_num=? ORDER BY ship_id ASC');
      $st3->execute([$gid, $playerInfo['team']]);
      $ships = [];
      foreach ($st3->fetchAll() as $s) {
        $ships[(int)$s['ship_id']] = [
          'length'    => (int)$s['length'],
          'hp'        => (int)$s['hp'],
          'status'    => $s['status'],
          'start_x'   => (int)$s['start_x'],
          'start_y'   => (int)$s['start_y'],
          'direction' => $s['direction']
        ];
      }

      echo json_encode([
        'ok' => true,
        'meta' => ['phase' => $state['phase'], 'round' => $state['current_round']],
        'teams' => $teams,
        'team' => ['num' => $playerInfo['team'], 'phase' => $myTeamPhase, 'role' => $playerInfo['role'], 'repairs_bonus' => $teams[$playerInfo['team']]['repairs_bonus']],
        'grid' => $grid,
        'ships' => $ships
      ]);
    } catch (PDOException $e) {
      echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
  }

  // ── POST place_ship ──
  if ($m10action === 'place_ship' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true) ?: [];

    if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), (string)($input['csrf'] ?? ''))) {
      echo json_encode(['ok' => false, 'error' => 'CSRF invalide']);
      exit;
    }

    $playerInfo = m10_get_player_team($pdo, $gid, $pid);
    if ($playerInfo['team'] <= 0) {
      echo json_encode(['ok' => false, 'error' => 'Joueur non assigné']);
      exit;
    }

    $team = isset($input['team']) ? (int)$input['team'] : -1;
    $shipId = isset($input['ship_id']) ? (int)$input['ship_id'] : -1;
    $x = isset($input['x']) ? (int)$input['x'] : -1;
    $y = isset($input['y']) ? (int)$input['y'] : -1;
    $dir = isset($input['direction']) ? $input['direction'] : '';

    if ($team < 1 || $shipId < 1 || $shipId > 3 || $x < 0 || $x >= 12 || $y < 0 || $y >= 12 || !in_array($dir, ['h', 'v'])) {
      echo json_encode(['ok' => false, 'error' => 'Params invalides']);
      exit;
    }

    $state = m10_get_state($pdo, $gid);
    if ($state['phase'] !== 'setup') {
      echo json_encode(['ok' => false, 'error' => 'Placement fermé']);
      exit;
    }

    if ($playerInfo['team'] !== $team) {
      echo json_encode(['ok' => false, 'error' => 'Team mismatch']);
      exit;
    }
    if ($playerInfo['role'] !== 'amiral') {
      echo json_encode(['ok' => false, 'error' => 'Seul l\'Amiral peut placer']);
      exit;
    }

    try {
      $lengths = [1 => 2, 2 => 3, 3 => 4];
      $length = $lengths[$shipId] ?? 2;

      if ($dir === 'h') {
        if ($x + $length > 12) {
          echo json_encode(['ok' => false, 'error' => 'Navire dépasse la grille']);
          exit;
        }
      } else {
        if ($y + $length > 12) {
          echo json_encode(['ok' => false, 'error' => 'Navire dépasse la grille']);
          exit;
        }
      }

      $collisionQuery = 'SELECT COUNT(*) FROM mini10_grids WHERE game_id = ? AND team_num = ? AND ship_id != ? AND status IN ("ship", "hit") AND (';
      $collisionParts = [];
      if ($dir === 'h') {
        for ($i = $x; $i < $x + $length; $i++) {
          $collisionParts[] = "(cell_x = $i AND cell_y = $y)";
        }
      } else {
        for ($i = $y; $i < $y + $length; $i++) {
          $collisionParts[] = "(cell_x = $x AND cell_y = $i)";
        }
      }
      $collisionQuery .= implode(' OR ', $collisionParts) . ')';
      $st = $pdo->prepare($collisionQuery);
      $st->execute([$gid, $team, $shipId]);
      if ($st->fetchColumn() > 0) {
        echo json_encode(['ok' => false, 'error' => 'Position occupée']);
        exit;
      }

      $st = $pdo->prepare(
        'INSERT INTO mini10_ships (game_id, team_num, ship_id, length, start_x, start_y, direction, hp, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, "alive")
                 ON DUPLICATE KEY UPDATE length=VALUES(length), start_x=VALUES(start_x), start_y=VALUES(start_y), direction=VALUES(direction), hp=VALUES(hp), status="alive"'
      );
      $st->execute([$gid, $team, $shipId, $length, $x, $y, $dir, $length]);

      $del = $pdo->prepare('DELETE FROM mini10_grids WHERE game_id=? AND team_num=? AND ship_id=?');
      $del->execute([$gid, $team, $shipId]);

      if ($dir === 'h') {
        for ($i = $x; $i < $x + $length; $i++) {
          $st2 = $pdo->prepare(
            'INSERT INTO mini10_grids (game_id, team_num, cell_x, cell_y, status, ship_id)
                         VALUES (?, ?, ?, ?, ?, ?)'
          );
          $st2->execute([$gid, $team, $i, $y, 'ship', $shipId]);
        }
      } else {
        for ($i = $y; $i < $y + $length; $i++) {
          $st2 = $pdo->prepare(
            'INSERT INTO mini10_grids (game_id, team_num, cell_x, cell_y, status, ship_id)
                         VALUES (?, ?, ?, ?, ?, ?)'
          );
          $st2->execute([$gid, $team, $x, $i, 'ship', $shipId]);
        }
      }

      echo json_encode(['ok' => true]);
    } catch (PDOException $e) {
      echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
  }

  // ── POST shoot ──
  if ($m10action === 'shoot' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true) ?: [];

    if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), (string)($input['csrf'] ?? ''))) {
      echo json_encode(['ok' => false, 'error' => 'CSRF invalide']);
      exit;
    }

    $playerInfo = m10_get_player_team($pdo, $gid, $pid);
    if ($playerInfo['team'] <= 0) {
      echo json_encode(['ok' => false, 'error' => 'Joueur non assigné']);
      exit;
    }

    $team = isset($input['team']) ? (int)$input['team'] : -1;
    $targetTeam = isset($input['target_team']) ? (int)$input['target_team'] : -1;
    $shots = isset($input['shots']) && is_array($input['shots']) ? $input['shots'] : [];

    if ($team < 1 || $targetTeam < 1 || $team !== $playerInfo['team'] || empty($shots)) {
      echo json_encode(['ok' => false, 'error' => 'Params invalides']);
      exit;
    }

    $state = m10_get_state($pdo, $gid);
    if ($state['phase'] !== 'attack') {
      echo json_encode(['ok' => false, 'error' => 'Pas en phase d\'attaque']);
      exit;
    }

    try {
      $round = $state['current_round'];
      if ($round < 1) {
        $round = 1;
        m10_set_state($pdo, $gid, 'attack', $round);
      }

      $results = [];
      foreach ($shots as $shot) {
        $x = isset($shot['x']) ? (int)$shot['x'] : -1;
        $y = isset($shot['y']) ? (int)$shot['y'] : -1;
        if ($x < 0 || $x >= 12 || $y < 0 || $y >= 12) {
          $results[] = ['x' => $x, 'y' => $y, 'result' => 'invalid'];
          continue;
        }

        // Friendly fire: on vérifie sur la grille de la team cible ET sur la sienne
        $result = 'miss';
        $shipId = null;

        // D'abord, tir sur la cible (équipe visée)
        $st2 = $pdo->prepare('SELECT status, ship_id FROM mini10_grids WHERE game_id=? AND team_num=? AND cell_x=? AND cell_y=? LIMIT 1');
        $st2->execute([$gid, $targetTeam, $x, $y]);
        $cell = $st2->fetch();
        if ($cell && $cell['status'] === 'ship') {
          $result = 'hit';
          $shipId = (int)$cell['ship_id'];
          $upd = $pdo->prepare('UPDATE mini10_grids SET status=? WHERE game_id=? AND team_num=? AND cell_x=? AND cell_y=?');
          $upd->execute(['hit', $gid, $targetTeam, $x, $y]);
          $sh = $pdo->prepare('UPDATE mini10_ships SET hp = hp - 1 WHERE game_id=? AND team_num=? AND ship_id=?');
          $sh->execute([$gid, $targetTeam, $shipId]);
          $chk = $pdo->prepare('SELECT hp FROM mini10_ships WHERE game_id=? AND team_num=? AND ship_id=?');
          $chk->execute([$gid, $targetTeam, $shipId]);
          $hp = (int)$chk->fetchColumn();
          if ($hp <= 0) {
            $result = 'sunk';
            $upd2 = $pdo->prepare('UPDATE mini10_ships SET status=? WHERE game_id=? AND team_num=? AND ship_id=?');
            $upd2->execute(['sunk', $gid, $targetTeam, $shipId]);
            $upd3 = $pdo->prepare('UPDATE mini10_grids SET status=? WHERE game_id=? AND team_num=? AND ship_id=?');
            $upd3->execute(['sunk', $gid, $targetTeam, $shipId]);

            $teams = $pdo->prepare(
              'SELECT DISTINCT s.team_num FROM mini10_shots s
                             JOIN mini10_grids g ON g.game_id = s.game_id AND g.team_num = s.target_team
                               AND g.cell_x = s.target_x AND g.cell_y = s.target_y
                             WHERE s.game_id=? AND s.round=? AND s.target_team=? AND g.ship_id=?'
            );
            $teams->execute([$gid, $round, $targetTeam, $shipId]);
            $winners = [$team];
            foreach ($teams->fetchAll() as $row) {
              $winners[] = (int)$row['team_num'];
            }
            $winners = array_unique($winners);
            foreach ($winners as $winningTeam) {
              $upb = $pdo->prepare('UPDATE mini10_teams SET repairs_bonus = repairs_bonus + 1 WHERE game_id=? AND team_num=?');
              $upb->execute([$gid, $winningTeam]);
            }

            $insSunk = $pdo->prepare(
              'INSERT INTO mini10_sunk (game_id, ship_id, team_num, round, teams_hit_together) VALUES (?, ?, ?, ?, ?)' .
                ' ON DUPLICATE KEY UPDATE teams_hit_together = VALUES(teams_hit_together)'
            );
            $insSunk->execute([$gid, $shipId, $targetTeam, $round, implode(',', $winners)]);
          }
        }

        // Ensuite, friendly fire : si on tire sur sa propre grille et qu'il y a un navire, il prend aussi un dégât
        if ($targetTeam !== $team) {
          $stFF = $pdo->prepare('SELECT status, ship_id FROM mini10_grids WHERE game_id=? AND team_num=? AND cell_x=? AND cell_y=? LIMIT 1');
          $stFF->execute([$gid, $team, $x, $y]);
          $cellFF = $stFF->fetch();
          if ($cellFF && $cellFF['status'] === 'ship') {
            // On applique les dégâts sur le navire allié
            $shipIdFF = (int)$cellFF['ship_id'];
            $updFF = $pdo->prepare('UPDATE mini10_grids SET status=? WHERE game_id=? AND team_num=? AND cell_x=? AND cell_y=?');
            $updFF->execute(['hit', $gid, $team, $x, $y]);
            $shFF = $pdo->prepare('UPDATE mini10_ships SET hp = hp - 1 WHERE game_id=? AND team_num=? AND ship_id=?');
            $shFF->execute([$gid, $team, $shipIdFF]);
            $chkFF = $pdo->prepare('SELECT hp FROM mini10_ships WHERE game_id=? AND team_num=? AND ship_id=?');
            $chkFF->execute([$gid, $team, $shipIdFF]);
            $hpFF = (int)$chkFF->fetchColumn();
            if ($hpFF <= 0) {
              $upd2FF = $pdo->prepare('UPDATE mini10_ships SET status=? WHERE game_id=? AND team_num=? AND ship_id=?');
              $upd2FF->execute(['sunk', $gid, $team, $shipIdFF]);
              $upd3FF = $pdo->prepare('UPDATE mini10_grids SET status=? WHERE game_id=? AND team_num=? AND ship_id=?');
              $upd3FF->execute(['sunk', $gid, $team, $shipIdFF]);
            }
            // On peut ajouter un résultat spécial pour le friendly fire si besoin
            $results[] = ['x' => $x, 'y' => $y, 'result' => 'friendlyfire', 'ship_id' => $shipIdFF];
          }
        }

        $st3 = $pdo->prepare(
          'INSERT INTO mini10_shots (game_id, round, team_num, target_team, target_x, target_y, result) VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $st3->execute([$gid, $round, $team, $targetTeam, $x, $y, $result]);
        $results[] = ['x' => $x, 'y' => $y, 'result' => $result, 'ship_id' => $shipId];
      }

      echo json_encode(['ok' => true, 'results' => $results, 'round' => $round]);
    } catch (PDOException $e) {
      echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
  }

  // ── POST move_ship ──
  if ($m10action === 'move_ship' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true) ?: [];

    if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), (string)($input['csrf'] ?? ''))) {
      echo json_encode(['ok' => false, 'error' => 'CSRF invalide']);
      exit;
    }

    $playerInfo = m10_get_player_team($pdo, $gid, $pid);
    if ($playerInfo['team'] <= 0) {
      echo json_encode(['ok' => false, 'error' => 'Joueur non assigné']);
      exit;
    }

    $team = isset($input['team']) ? (int)$input['team'] : -1;
    $shipId = isset($input['ship_id']) ? (int)$input['ship_id'] : -1;
    $newX = isset($input['x']) ? (int)$input['x'] : -1;
    $newY = isset($input['y']) ? (int)$input['y'] : -1;

    if ($team < 1 || $shipId < 1 || $shipId > 3 || $newX < 0 || $newX >= 12 || $newY < 0 || $newY >= 12 || $team !== $playerInfo['team']) {
      echo json_encode(['ok' => false, 'error' => 'Params invalides']);
      exit;
    }

    $state = m10_get_state($pdo, $gid);
    if ($state['phase'] !== 'defense') {
      echo json_encode(['ok' => false, 'error' => 'Pas en phase de défense']);
      exit;
    }

    try {
      $st = $pdo->prepare('SELECT start_x, start_y, direction, length, hp FROM mini10_ships WHERE game_id=? AND team_num=? AND ship_id=? LIMIT 1');
      $st->execute([$gid, $team, $shipId]);
      $ship = $st->fetch();

      if (!$ship) {
        echo json_encode(['ok' => false, 'error' => 'Navire non trouvé']);
        exit;
      }

      // ── Vérifier: un seul navire bougé par tour ──
      $round = $state['current_round'] ?? 1;
      $chkMoved = $pdo->prepare('SELECT COUNT(*) FROM mini10_ships WHERE game_id=? AND team_num=? AND (start_x != ? OR start_y != ?) AND last_move_round=?');
      $chkMoved->execute([$gid, $team, (int)$ship['start_x'], (int)$ship['start_y'], $round]);
      if ($chkMoved->fetchColumn() > 0) {
        echo json_encode(['ok' => false, 'error' => 'Un seul navire par tour (vous avez déjà bougé un navire ce round)']);
        exit;
      }

      // ── Vérifier: déplacement max d'une case ──
      $currentX = (int)$ship['start_x'];
      $currentY = (int)$ship['start_y'];
      $distMax = max(abs($newX - $currentX), abs($newY - $currentY));
      if ($distMax > 1) {
        echo json_encode(['ok' => false, 'error' => 'Déplacement limité à 1 case adjacente (distance actuelle: ' . $distMax . ')']);
        exit;
      }
      // Vérifier que le navire bouge vraiment (pas sur place)
      if ($distMax === 0) {
        echo json_encode(['ok' => false, 'error' => 'Navire inchangé - déplace-le d\'au moins une case']);
        exit;
      }

      $length = (int)$ship['length'];
      if ((string)$ship['direction'] === 'h') {
        if ($newX + $length > 12) {
          echo json_encode(['ok' => false, 'error' => 'Placement hors grille']);
          exit;
        }
      } else {
        if ($newY + $length > 12) {
          echo json_encode(['ok' => false, 'error' => 'Placement hors grille']);
          exit;
        }
      }

      $positions = [];
      if ((string)$ship['direction'] === 'h') {
        for ($i = $newX; $i < $newX + $length; $i++) {
          $positions[] = [$i, $newY];
        }
      } else {
        for ($i = $newY; $i < $newY + $length; $i++) {
          $positions[] = [$newX, $i];
        }
      }

      $placeholders = implode(' OR ', array_map(fn($p) => '(cell_x = ' . $p[0] . ' AND cell_y = ' . $p[1] . ')', $positions));
      $check = $pdo->prepare('SELECT COUNT(*) FROM mini10_grids WHERE game_id=? AND team_num=? AND ship_id != ? AND (' . $placeholders . ')');
      $check->execute([$gid, $team, $shipId]);
      if ($check->fetchColumn() > 0) {
        echo json_encode(['ok' => false, 'error' => 'Emplacement occupé']);
        exit;
      }

      $del = $pdo->prepare('DELETE FROM mini10_grids WHERE game_id=? AND team_num=? AND ship_id=?');
      $del->execute([$gid, $team, $shipId]);

      $hits = max(0, $length - (int)$ship['hp']);
      foreach ($positions as $index => [$px, $py]) {
        $status = $index < $hits ? 'hit' : 'ship';
        $ins = $pdo->prepare('INSERT INTO mini10_grids (game_id, team_num, cell_x, cell_y, status, ship_id) VALUES (?, ?, ?, ?, ?, ?)');
        $ins->execute([$gid, $team, $px, $py, $status, $shipId]);
      }

      $upd = $pdo->prepare('UPDATE mini10_ships SET start_x=?, start_y=?, last_move_round=? WHERE game_id=? AND team_num=? AND ship_id=?');
      $upd->execute([$newX, $newY, $round, $gid, $team, $shipId]);

      echo json_encode(['ok' => true]);
    } catch (PDOException $e) {
      echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
  }

  // ── POST repair_ship ──
  if ($m10action === 'repair_ship' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true) ?: [];

    if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), (string)($input['csrf'] ?? ''))) {
      echo json_encode(['ok' => false, 'error' => 'CSRF invalide']);
      exit;
    }

    $playerInfo = m10_get_player_team($pdo, $gid, $pid);
    if ($playerInfo['team'] <= 0) {
      echo json_encode(['ok' => false, 'error' => 'Joueur non assigné']);
      exit;
    }

    $team = isset($input['team']) ? (int)$input['team'] : -1;
    $shipId = isset($input['ship_id']) ? (int)$input['ship_id'] : -1;

    if ($team < 1 || $shipId < 1 || $shipId > 3 || $team !== $playerInfo['team']) {
      echo json_encode(['ok' => false, 'error' => 'Params invalides']);
      exit;
    }

    $state = m10_get_state($pdo, $gid);
    if ($state['phase'] !== 'defense') {
      echo json_encode(['ok' => false, 'error' => 'Pas en phase de défense']);
      exit;
    }

    try {
      $st = $pdo->prepare('SELECT repairs_bonus FROM mini10_teams WHERE game_id=? AND team_num=? LIMIT 1');
      $st->execute([$gid, $team]);
      $bonus = (int)($st->fetchColumn() ?? 0);

      if ($bonus <= 0) {
        echo json_encode(['ok' => false, 'error' => 'Pas de bonus de réparation']);
        exit;
      }

      $st2 = $pdo->prepare('SELECT status, hp, length FROM mini10_ships WHERE game_id=? AND team_num=? AND ship_id=? LIMIT 1');
      $st2->execute([$gid, $team, $shipId]);
      $ship = $st2->fetch();

      if (!$ship || $ship['status'] === 'sunk') {
        echo json_encode(['ok' => false, 'error' => 'Navire coulé ou introuvable']);
        exit;
      }

      $st3 = $pdo->prepare(
        'SELECT cell_x, cell_y FROM mini10_grids WHERE game_id=? AND team_num=? AND ship_id=? AND status=? LIMIT 1'
      );
      $st3->execute([$gid, $team, $shipId, 'hit']);
      $cell = $st3->fetch();

      if (!$cell) {
        echo json_encode(['ok' => false, 'error' => 'Aucune cellule à réparer']);
        exit;
      }

      $upd = $pdo->prepare('UPDATE mini10_grids SET status=? WHERE game_id=? AND team_num=? AND cell_x=? AND cell_y=?');
      $upd->execute(['ship', $gid, $team, (int)$cell['cell_x'], (int)$cell['cell_y']]);

      $upd2 = $pdo->prepare('UPDATE mini10_ships SET hp = hp + 1 WHERE game_id=? AND team_num=? AND ship_id=?');
      $upd2->execute([$gid, $team, $shipId]);

      $upd3 = $pdo->prepare('UPDATE mini10_teams SET repairs_bonus = repairs_bonus - 1 WHERE game_id=? AND team_num=?');
      $upd3->execute([$gid, $team]);

      echo json_encode(['ok' => true]);
    } catch (PDOException $e) {
      echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
  }

  // ── POST advance_phase (passage à la phase suivante) ──
  if ($m10action === 'advance_phase' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true) ?: [];

    if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), (string)($input['csrf'] ?? ''))) {
      echo json_encode(['ok' => false, 'error' => 'CSRF invalide']);
      exit;
    }

    $team = isset($input['team']) ? (int)$input['team'] : -1;
    if ($team < 1) {
      echo json_encode(['ok' => false, 'error' => 'Team invalide']);
      exit;
    }

    $playerInfo = m10_get_player_team($pdo, $gid, $pid);
    if ($playerInfo['team'] !== $team) {
      echo json_encode(['ok' => false, 'error' => 'Team mismatch']);
      exit;
    }

    try {
      $state = m10_get_state($pdo, $gid);
      $currentPhase = $state['phase'];
      $teamPhase = 'setup';
      $st = $pdo->prepare('SELECT phase FROM mini10_teams WHERE game_id=? AND team_num=? LIMIT 1');
      $st->execute([$gid, $team]);
      $teamPhase = $st->fetchColumn() ?: 'setup';

      if ($currentPhase === 'setup') {
        $shipCount = 0;
        $st2 = $pdo->prepare('SELECT COUNT(DISTINCT ship_id) FROM mini10_ships WHERE game_id=? AND team_num=?');
        $st2->execute([$gid, $team]);
        $shipCount = (int)$st2->fetchColumn();
        if ($shipCount !== 3) {
          echo json_encode(['ok' => false, 'error' => 'Place tes 3 navires avant de valider']);
          exit;
        }
        $upd = $pdo->prepare('UPDATE mini10_teams SET phase=? WHERE game_id=? AND team_num=?');
        $upd->execute(['setup_done', $gid, $team]);

        $allDone = true;
        $st3 = $pdo->prepare('SELECT phase FROM mini10_teams WHERE game_id=?');
        $st3->execute([$gid]);
        foreach ($st3->fetchAll() as $row) {
          if ($row['phase'] !== 'setup_done') {
            $allDone = false;
            break;
          }
        }
        if ($allDone) {
          m10_set_state($pdo, $gid, 'attack', 1);
          m10_set_all_teams_phase($pdo, $gid, 'attack_ready');
          echo json_encode(['ok' => true, 'next_phase' => 'attack', 'round' => 1]);
          exit;
        }
        echo json_encode(['ok' => true, 'next_phase' => 'setup_done']);
        exit;
      }

      if ($currentPhase === 'attack') {
        if ($teamPhase !== 'attack_ready') {
          echo json_encode(['ok' => false, 'error' => 'Déjà validé ou non prêt']);
          exit;
        }
        $upd = $pdo->prepare('UPDATE mini10_teams SET phase=? WHERE game_id=? AND team_num=?');
        $upd->execute(['attack_done', $gid, $team]);

        $allDone = true;
        $st3 = $pdo->prepare('SELECT phase FROM mini10_teams WHERE game_id=?');
        $st3->execute([$gid]);
        foreach ($st3->fetchAll() as $row) {
          if ($row['phase'] !== 'attack_done') {
            $allDone = false;
            break;
          }
        }
        if ($allDone) {
          m10_set_state($pdo, $gid, 'defense', $state['current_round']);
          m10_set_all_teams_phase($pdo, $gid, 'defense_ready');
          echo json_encode(['ok' => true, 'next_phase' => 'defense']);
          exit;
        }
        echo json_encode(['ok' => true, 'next_phase' => 'attack_done']);
        exit;
      }

      if ($currentPhase === 'defense') {
        if ($teamPhase !== 'defense_ready') {
          echo json_encode(['ok' => false, 'error' => 'Déjà validé ou non prêt']);
          exit;
        }
        $upd = $pdo->prepare('UPDATE mini10_teams SET phase=? WHERE game_id=? AND team_num=?');
        $upd->execute(['defense_done', $gid, $team]);

        $allDone = true;
        $st3 = $pdo->prepare('SELECT phase FROM mini10_teams WHERE game_id=?');
        $st3->execute([$gid]);
        foreach ($st3->fetchAll() as $row) {
          if ($row['phase'] !== 'defense_done') {
            $allDone = false;
            break;
          }
        }
        if ($allDone) {
          $victory = false;
          $st4 = $pdo->prepare('SELECT COUNT(DISTINCT team_num) as alive_teams FROM mini10_ships WHERE game_id=? AND status="alive"');
          $st4->execute([$gid]);
          if ((int)$st4->fetchColumn() <= 1) {
            $victory = true;
          }
          if ($victory) {
            m10_set_state($pdo, $gid, 'finished', $state['current_round']);
            m10_set_all_teams_phase($pdo, $gid, 'finished');
            echo json_encode(['ok' => true, 'next_phase' => 'finished']);
            exit;
          }
          $nextRound = $state['current_round'] + 1;
          m10_set_state($pdo, $gid, 'attack', $nextRound);
          m10_set_all_teams_phase($pdo, $gid, 'attack_ready');
          echo json_encode(['ok' => true, 'next_phase' => 'attack', 'round' => $nextRound]);
          exit;
        }
        echo json_encode(['ok' => true, 'next_phase' => 'defense_done']);
        exit;
      }

      echo json_encode(['ok' => false, 'error' => 'Phase inconnue']);
    } catch (PDOException $e) {
      echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
  }

  // ── GET check_victory (vérifier si un gagnant) ──
  if ($m10action === 'check_victory' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
      $st = $pdo->prepare(
        'SELECT COUNT(DISTINCT team_num) as alive_teams FROM mini10_ships WHERE game_id=? AND status="alive"'
      );
      $st->execute([$gid]);
      $alive = (int)$st->fetchColumn();

      if ($alive <= 1) {
        $st2 = $pdo->prepare(
          'SELECT DISTINCT team_num FROM mini10_ships WHERE game_id=? AND status="alive"'
        );
        $st2->execute([$gid]);
        $winner = $st2->fetchColumn() ?: null;
        echo json_encode(['ok' => true, 'finished' => true, 'winner' => $winner]);
      } else {
        echo json_encode(['ok' => true, 'finished' => false]);
      }
    } catch (PDOException $e) {
      echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
  }

  // ── POST add_bonus ──
  if ($m10action === 'add_bonus' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true) ?: [];

    if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), (string)($input['csrf'] ?? ''))) {
      echo json_encode(['ok' => false, 'error' => 'CSRF invalide']);
      exit;
    }

    $team = isset($input['team']) ? (int)$input['team'] : -1;
    if ($team < 1) {
      echo json_encode(['ok' => false, 'error' => 'Team invalide']);
      exit;
    }

    try {
      $upd = $pdo->prepare('UPDATE mini10_teams SET repairs_bonus = repairs_bonus + 1 WHERE game_id=? AND team_num=?');
      $upd->execute([$gid, $team]);
      echo json_encode(['ok' => true]);
    } catch (PDOException $e) {
      echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
  }

  // ── GET get_shots_summary ──
  if ($m10action === 'get_shots_summary' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
      $team = isset($_GET['team']) ? (int)$_GET['team'] : -1;
      $targetTeam = isset($_GET['target_team']) ? (int)$_GET['target_team'] : -1;

      if ($team < 1 || $targetTeam < 1) {
        echo json_encode(['ok' => false]);
        exit;
      }

      $st = $pdo->prepare(
        'SELECT COUNT(*) as total, SUM(CASE WHEN result != "miss" THEN 1 ELSE 0 END) as hits, SUM(CASE WHEN result = "sunk" THEN 1 ELSE 0 END) as sunk
                 FROM mini10_shots WHERE game_id=? AND team_num=?'
      );
      $st->execute([$gid, $team]);
      $summary = $st->fetch() ?: ['total' => 0, 'hits' => 0, 'sunk' => 0];

      echo json_encode(['ok' => true, 'summary' => $summary]);
    } catch (PDOException $e) {
      echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
  }

  // ── POST finish_game ──
  if ($m10action === 'finish_game' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true) ?: [];

    if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), (string)($input['csrf'] ?? ''))) {
      echo json_encode(['ok' => false, 'error' => 'CSRF invalide']);
      exit;
    }

    try {
      echo json_encode(['ok' => true, 'redirect' => 'mini_10_submit.php?game_id=' . $gid]);
    } catch (Exception $e) {
      echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
  }

  echo json_encode(['ok' => false, 'error' => 'Action inconnue']);
  exit;
}

// ══════════════════════════════════════════════════════════════════════
// AFFICHAGE NORMAL
// ══════════════════════════════════════════════════════════════════════
if (empty($_SESSION['player_id'])) {
  echo "<p>Session invalide.</p>";
  return;
}
if (!isset($pdo)) {
  echo "<p>Erreur interne (DB).</p>";
  return;
}

$playerId = (int)$_SESSION['player_id'];
$playerName = $_SESSION['player_name'] ?? 'Joueur';
$gameId = isset($game_id) ? (int)$game_id : 0;
$csrf = $_SESSION['csrf_token'] ?? '';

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

function m10_shuffle(array $arr, string $seed): array
{
  $tmp = [];
  foreach ($arr as $v) {
    $h = sha1($seed . '-BNG-' . $v);
    $tmp[] = ['k' => hexdec(substr($h, 0, 12)), 'v' => $v];
  }
  usort($tmp, fn($a, $b) => $a['k'] <=> $b['k']);
  return array_column($tmp, 'v');
}

$shuffled = m10_shuffle($playerIds, (string)$gameId);
$total = count($shuffled);

$teams = [];
$idx = 0;
for ($i = 0; $i < ceil($total / 2); $i++) {
  $t = $i + 1;
  $teams[$t] = [];
  $teams[$t][] = $shuffled[$idx++];
  if ($idx < count($shuffled)) {
    $teams[$t][] = $shuffled[$idx++];
  }
}

$myTeam = 0;
$myRole = null;
foreach ($teams as $tn => $members) {
  if (in_array($playerId, $members, true)) {
    $myTeam = $tn;
    if (count($members) === 1) {
      $myRole = 'amiral';
    } else {
      $myRole = (array_search($playerId, $members) === 0) ? 'amiral' : 'artilleur';
    }
    break;
  }
}

if ($myTeam === 0) {
  echo "<p>Erreur: tu n'es pas assigné à une équipe.</p>";
  return;
}

try {
  foreach ($teams as $tn => $members) {
    $st = $pdo->prepare('INSERT IGNORE INTO mini10_teams (game_id, team_num, phase) VALUES (?, ?, ?)');
    $st->execute([$gameId, $tn, 'setup']);

    foreach ($members as $idx => $mid) {
      if (count($members) === 1) {
        $role = 'amiral';
      } else {
        $role = ($idx === 0) ? 'amiral' : 'artilleur';
      }
      $st2 = $pdo->prepare('INSERT IGNORE INTO mini10_players (game_id, team_num, player_id, role) VALUES (?,?,?,?)');
      $st2->execute([$gameId, $tn, $mid, $role]);
    }
  }
} catch (Exception $e) {
}

$teamMembers = $teams[$myTeam];
?>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Righteous&family=Quicksand:wght@400;600;700&display=swap" rel="stylesheet">

<style>
  :root {
    --bg: #0f0e17;
    --ink: #fffffe;
    --pop: #ff8906;
    --teal: #3da9fc;
    --surface: #1a1926;
    --border: rgba(255, 255, 255, 0.07);
    --muted: rgba(255, 255, 255, 0.4);
    --r: 14px;
    --fh: 'Righteous', cursive;
    --fb: 'Quicksand', sans-serif;
  }

  #m10 * {
    box-sizing: border-box;
    font-family: var(--fb);
  }

  #m10 {
    display: flex;
    flex-direction: column;
    gap: 16px;
    color: var(--ink);
  }

  .m10-title {
    font-family: var(--fh);
    font-size: 28px;
    color: var(--pop);
    letter-spacing: 1px;
    margin: 0 0 4px;
  }

  .m10-sub {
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

  .m10-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--r);
    padding: 16px;
    display: flex;
    flex-direction: column;
    gap: 14px;
  }

  .m10-grid-wrapper {
    display: inline-flex;
    flex-direction: column;
    gap: 0;
    align-items: flex-start;
  }

  .m10-grid-header {
    display: inline-flex;
    gap: 1px;
    margin-left: 20px;
    margin-bottom: 1px;
  }

  .m10-coord-top {
    width: 32px;
    height: 32px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 8px;
    color: var(--muted);
    font-weight: 600;
    flex-shrink: 0;
  }

  .m10-grid-rows {
    display: inline-flex;
    gap: 0;
  }

  .m10-grid-coords-left {
    display: inline-flex;
    flex-direction: column;
    gap: 1px;
    margin-right: 1px;
  }

  .m10-coord-label {
    width: 20px;
    height: 32px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 8px;
    color: var(--muted);
    font-weight: 600;
    flex-shrink: 0;
  }

  .m10-grid {
    display: inline-grid;
    grid-template-columns: repeat(12, 32px);
    gap: 1px;
    background: rgba(0, 0, 0, .3);
    padding: 4px;
    border-radius: 8px;
    align-items: center;
  }

  .m10-cell {
    width: 32px;
    height: 32px;
    border: 1px solid rgba(255, 255, 255, .1);
    background: rgba(255, 255, 255, .02);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 11px;
    cursor: pointer;
    transition: all 0.1s;
    border-radius: 4px;
    flex-shrink: 0;
  }

  .m10-cell:hover {
    background: rgba(255, 255, 255, .08);
    border-color: var(--teal);
  }

  .m10-cell.ship {
    border-color: rgba(255, 255, 255, .3);
  }

  /* base commune */
  .m10-cell.ship-1 {
    background: rgba(61, 169, 252, .35);
    border-color: rgba(61, 169, 252, .8);
  }

  /* Corvette  — bleu   */
  .m10-cell.ship-2 {
    background: rgba(76, 175, 80, .35);
    border-color: rgba(76, 175, 80, .8);
  }

  /* Frégate   — vert   */
  .m10-cell.ship-3 {
    background: rgba(255, 137, 6, .35);
    border-color: rgba(255, 137, 6, .8);
  }

  /* Cuirassé  — orange */

  .m10-cell.hit {
    background: rgba(255, 50, 50, .4);
    border-color: rgba(255, 50, 50, .7);
  }

  .m10-cell.miss {
    background: rgba(150, 150, 150, .2);
    border-color: rgba(150, 150, 150, .5);
  }

  .m10-cell.selected {
    background: var(--pop);
    color: #000;
    font-weight: 700;
  }

  /* Highlight preview hover lors du placement */
  .m10-cell.preview {
    background: rgba(255, 137, 6, .25);
    border-color: var(--pop);
  }

  .m10-btn {
    padding: 10px 16px;
    border: 0;
    border-radius: 8px;
    font-family: var(--fh);
    font-size: 14px;
    cursor: pointer;
    transition: all 0.15s;
    background: linear-gradient(135deg, var(--pop), #e07000);
    color: #0f0e17;
    font-weight: 700;
    border: none;
  }

  .m10-btn:hover:not(:disabled) {
    filter: brightness(1.08);
  }

  .m10-btn:disabled {
    opacity: 0.4;
    cursor: not-allowed;
  }

  .ship-panel {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(100px, 1fr));
    gap: 8px;
  }

  .ship-card {
    background: rgba(255, 255, 255, .05);
    border: 2px solid var(--border);
    border-radius: 8px;
    padding: 10px;
    text-align: center;
    font-size: 12px;
    cursor: pointer;
    transition: all 0.15s;
    user-select: none;
  }

  .ship-card:hover {
    border-color: rgba(255, 137, 6, .5);
    background: rgba(255, 137, 6, .1);
  }

  .ship-card.selected {
    background: rgba(255, 137, 6, .25);
    border-color: var(--pop);
    box-shadow: 0 0 0 2px rgba(255, 137, 6, .3);
  }

  .ship-card.placed {
    opacity: 0.55;
  }

  .chat-box {
    background: rgba(0, 0, 0, .4);
    border: 1px solid var(--border);
    border-radius: 8px;
    padding: 12px;
    max-height: 200px;
    overflow-y: auto;
    font-size: 12px;
    color: var(--muted);
  }

  .chat-box .msg {
    margin: 4px 0;
    padding: 4px 0;
    border-bottom: 1px dotted rgba(255, 255, 255, .1);
  }

  .chat-box .msg:last-child {
    border: none;
  }

  .chat-msg-time {
    color: var(--teal);
    font-weight: 700;
  }

  .chat-msg-text {
    color: var(--ink);
    margin-top: 2px;
  }

  .m10-modal {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, .8);
    display: none;
    align-items: center;
    justify-content: center;
    z-index: 1000;
  }

  .m10-modal.active {
    display: flex;
  }

  .m10-modal-content {
    background: var(--surface);
    border: 2px solid var(--pop);
    border-radius: 12px;
    padding: 24px;
    max-width: 400px;
    width: 90%;
  }

  .m10-modal-title {
    font-family: var(--fh);
    font-size: 20px;
    color: var(--pop);
    margin: 0 0 16px;
  }

  .m10-modal-options {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 8px;
    margin-bottom: 12px;
  }

  .m10-modal-option {
    padding: 10px;
    background: rgba(255, 255, 255, .08);
    border: 1px solid var(--border);
    border-radius: 8px;
    cursor: pointer;
    text-align: center;
    font-weight: 600;
    transition: all 0.1s;
  }

  .m10-modal-option:hover {
    background: rgba(255, 137, 6, .2);
    border-color: var(--pop);
  }

  .m10-modal-close {
    float: right;
    font-size: 24px;
    cursor: pointer;
    color: var(--pop);
  }

  .stats-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 8px;
    background: rgba(255, 255, 255, .05);
    border-radius: 6px;
    margin: 4px 0;
    font-size: 13px;
  }

  .stats-row strong {
    color: var(--teal);
  }

  /* Responsive card grid: 2-column on desktop, 1-column on mobile */
  .m10-card-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
  }

  @media (max-width: 720px) {
    .m10-card-grid {
      grid-template-columns: 1fr;
    }

    #m10 {
      gap: 12px;
    }

    .m10-title {
      font-size: 20px;
    }

    .m10-btn {
      padding: 12px 8px;
      font-size: 13px;
    }

    .m10-cell {
      width: 18px;
      height: 18px;
      font-size: 7px;
      border: 1px solid rgba(255, 255, 255, .1);
    }

    .m10-grid {
      grid-template-columns: repeat(12, 18px);
      gap: 1px;
      padding: 2px;
    }

    .m10-grid-header {
      margin-left: 10px;
      margin-bottom: 1px;
    }

    .m10-coord-top {
      width: 18px;
      height: 18px;
      font-size: 7px;
    }

    .m10-coord-label {
      width: 7px;
      height: 18px;
      font-size: 7px;
    }

    .m10-card {
      padding: 12px;
      gap: 10px;
    }

    .m10-sub {
      font-size: 11px;
    }

    .team-badge {
      font-size: 10px;
      padding: 3px 8px;
    }

    .stats-row {
      padding: 6px;
      margin: 2px 0;
      font-size: 12px;
    }

    .chat-box {
      max-height: 150px;
      font-size: 11px;
    }
  }
</style>

<div id="m10"></div>

<div id="m10-modal" class="m10-modal">
  <div class="m10-modal-content">
    <span class="m10-modal-close" id="m10-modal-close">&times;</span>
    <h3 class="m10-modal-title" id="m10-modal-title">Action</h3>
    <div id="m10-modal-body"></div>
  </div>
</div>

<script>
  (function() {
    const GAME_ID = <?php echo intval($gameId); ?>;
    const PLAYER_ID = <?php echo intval($playerId); ?>;
    const MY_TEAM = <?php echo intval($myTeam); ?>;
    const MY_ROLE = <?php echo json_encode($myRole); ?>;
    const ALL_TEAMS = <?php echo json_encode($teams); ?>;
    const TEAM_SIZE = ALL_TEAMS[<?php echo intval($myTeam); ?>].length;
    const IS_SOLO = TEAM_SIZE === 1;
    const MY_NAME = <?php echo json_encode($playersMap[$playerId] ?? $playerName); ?>;
    const PLAYERS_MAP = <?php echo json_encode($playersMap); ?>;
    const CSRF = <?php echo json_encode($csrf); ?>;

    const root = document.getElementById('m10');

    // ── État global du jeu ──
    let gameState = {
      meta: {
        phase: 'setup',
        round: 0
      },
      teams: {},
      team: {
        phase: 'setup',
        repairs_bonus: 0
      },
      grid: {},
      ships: {}
    };

    // ── Variables de module (survivent aux re-renders) ──
    let selectedRole = IS_SOLO ? 'amiral' : MY_ROLE;
    let selectedShip = null; // FIX: hors de renderPlacement()
    let direction = 'h'; // FIX: hors de renderPlacement()
    let placed = {}; // FIX: hors de renderPlacement()
    let currentSelection = {};
    let chatMessages = [];
    let movedThisRound = false;
    let movedInRound = -1;

    const API = 'play_minigame.php?mini_id=10&game_id=' + GAME_ID;
    const SHIP_NAMES = ['Corvette', 'Frégate', 'Cuirassé'];
    const SHIP_LENGTHS = [2, 3, 4];

    // ────────────────────────────────────────────────────────────────
    // Utilitaires
    // ────────────────────────────────────────────────────────────────
    function esc(s) {
      return String(s)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
    }

    function createGridWithCoordinates(containerId, onCellClick, initialGrid = null) {
      const container = document.getElementById(containerId);
      if (!container) return null;

      container.className = 'm10-grid-wrapper';
      container.innerHTML = '';

      // Header avec les coordonnées X
      const headerDiv = document.createElement('div');
      headerDiv.className = 'm10-grid-header';
      for (let x = 0; x < 12; x++) {
        const coord = document.createElement('div');
        coord.className = 'm10-coord-top';
        coord.textContent = x;
        headerDiv.appendChild(coord);
      }
      container.appendChild(headerDiv);

      // Rows container
      const rowsDiv = document.createElement('div');
      rowsDiv.className = 'm10-grid-rows';

      // Coordonnées Y sur la gauche
      const coordsLeft = document.createElement('div');
      coordsLeft.className = 'm10-grid-coords-left';
      for (let y = 0; y < 12; y++) {
        const coord = document.createElement('div');
        coord.className = 'm10-coord-label';
        coord.textContent = y;
        coordsLeft.appendChild(coord);
      }
      rowsDiv.appendChild(coordsLeft);

      // Grille principale
      const grid = document.createElement('div');
      grid.className = 'm10-grid';
      const cellsMap = {}; // Pour accès rapide aux cellules

      for (let y = 0; y < 12; y++) {
        for (let x = 0; x < 12; x++) {
          const cell = document.createElement('div');
          cell.className = 'm10-cell';
          cell.dataset.x = x;
          cell.dataset.y = y;
          cell.dataset.coords = `${x},${y}`;

          // Appliquer la grille initiale si fournie
          if (initialGrid) {
            const key = `${x},${y}`;
            const tile = initialGrid[key];
            if (tile) {
              if (tile.status === 'ship' || tile.status === 'hit') {
                cell.classList.add('ship');
                if (tile.ship_id) cell.classList.add('ship-' + tile.ship_id);
              }
              if (tile.status === 'hit') cell.classList.add('hit');
              if (tile.status === 'sunk') {
                cell.classList.add('hit');
                cell.textContent = '💥';
              }
              if (tile.status === 'miss') cell.classList.add('miss');
            }
          }

          if (onCellClick) {
            cell.addEventListener('click', () => onCellClick(cell, x, y));
          }

          grid.appendChild(cell);
          cellsMap[`${x},${y}`] = cell;
        }
      }

      rowsDiv.appendChild(grid);
      container.appendChild(rowsDiv);

      return {
        grid,
        cellsMap
      };
    }

    function addChat(msg) {
      chatMessages.push({
        time: new Date(),
        text: msg
      });
      if (chatMessages.length > 20) chatMessages.shift();
      updateChatBox();
    }

    function updateChatBox() {
      const chatEl = document.getElementById('m10-chat-box');
      if (!chatEl) return;
      chatEl.innerHTML = chatMessages.map(m =>
        `<div class="msg">
          <span class="chat-msg-time">${m.time.toLocaleTimeString('fr-FR', {hour:'2-digit',minute:'2-digit',second:'2-digit'})}</span>
          <span class="chat-msg-text">${esc(m.text)}</span>
        </div>`
      ).join('');
      chatEl.scrollTop = chatEl.scrollHeight;
    }

    // ────────────────────────────────────────────────────────────────
    // Écran de démarrage
    // ────────────────────────────────────────────────────────────────
    function renderSplash() {
      const teamName = 'Équipe ' + MY_TEAM;
      const roleName = IS_SOLO ?
        '⚔️ D.G. (Amiral & Artilleur)' :
        (MY_ROLE === 'amiral' ? '⚔️ Amiral (Défense)' : '🎯 Artilleur (Attaque)');

      // Construire la liste des coéquipiers
      const teamMembers = ALL_TEAMS[MY_TEAM] || [];
      let teamInfoHtml = '<div style="font-size:12px;color:var(--muted);margin-top:8px;"><strong>👥 Ton équipe:</strong><br>';
      teamMembers.forEach(memberId => {
        const memberName = PLAYERS_MAP[memberId] || 'Joueur #' + memberId;
        const isSelf = memberId === PLAYER_ID;
        const badge = isSelf ? ' (toi)' : '';
        teamInfoHtml += `<div style="margin-top:4px;">${memberName}${badge}</div>`;
      });
      teamInfoHtml += '</div>';

      root.innerHTML = `
        <div>
          <h2 class="m10-title">🚢 Bataille Navale Géante</h2>
          <p class="m10-sub">Commande une flotte, coullez l'ennemi!</p>
        </div>
        <div class="m10-card">
          <div><span class="team-badge team-${MY_TEAM}">${teamName}</span></div>
          <div style="font-weight:700;font-size:14px;color:var(--pop);">${roleName}</div>
          ${teamInfoHtml}
          <div style="font-size:12px;color:var(--muted);margin-top:8px;border-top:1px solid var(--border);padding-top:8px;">
            ${IS_SOLO
              ? '🎮 Tu contrôles à la fois la défense et l\'attaque'
              : (MY_ROLE === 'amiral'
                  ? '🛡️ Protège ta base en plaçant 3 navires et en les déplaçant stratégiquement'
                  : '💣 Tire sur la flotte ennemie en choisissant des cases')}
          </div>
        </div>
        <div class="m10-card">
          <button class="m10-btn" style="width:100%;padding:14px;">▶️ Démarrer</button>
        </div>`;

      root.querySelector('.m10-btn').addEventListener('click', () => refreshState());
    }

    // ────────────────────────────────────────────────────────────────
    // Phase de placement
    // ────────────────────────────────────────────────────────────────
    function renderPlacement() {
      if (!IS_SOLO && MY_ROLE !== 'amiral') {
        renderWaiting('⏳ Phase de placement : ton Amiral place les navires.');
        setTimeout(refreshState, 2000);
        return;
      }

      // Synchroniser placed depuis l'état serveur
      placed = {};
      const ships = gameState.ships || {};
      [1, 2, 3].forEach(id => {
        if (ships[id]) placed[id] = true;
      });

      root.innerHTML = `
        <div>
          <h2 class="m10-title">🎨 Placement des Navires</h2>
          <p class="m10-sub">Place tes 3 navires (taille 2, 3, 4)</p>
        </div>
        <div class="m10-card m10-card-grid">
          <div>
            <div style="font-weight:700;margin-bottom:8px;">Ma grille</div>
            <div id="m10-grid-placement"></div>
          </div>
          <div style="display:flex;flex-direction:column;gap:12px;max-width:95%;">
            <div style="font-weight:700;">Navires à placer</div>
            <div id="ship-panel" style="display:grid;grid-template-columns:1fr;gap:8px;">
              ${[1,2,3].map(i => `
                <div class="ship-card${placed[i] ? ' placed' : ''}" data-ship="${i}">
                  <div style="font-weight:700;font-size:13px;">${SHIP_NAMES[i-1]}</div>
                  <div style="font-size:11px;color:var(--muted);">Taille ${SHIP_LENGTHS[i-1]}</div>
                  ${placed[i] ? '<div style="font-size:10px;color:#4caf50;margin-top:4px;">✅ Placé</div>' : ''}
                </div>`).join('')}
            </div>
            <div style="font-weight:700;margin-top:4px;">
              Direction : <span id="dir-display">${direction === 'h' ? '⬅️➡️ Horizontal' : '⬆️⬇️ Vertical'}</span>
            </div>
            <button class="m10-btn" id="toggle-dir">🔄 Tourner</button>
            <button class="m10-btn" id="placement-submit" ${(placed[1] && placed[2] && placed[3]) ? '' : 'disabled'}>✅ Confirmer le placement</button>
            <div class="chat-box" id="m10-chat-box"></div>
          </div>
        </div>`;

      updateChatBox();
      if (!placed[1] && !placed[2] && !placed[3]) {
        addChat('🎨 Sélectionne un navire puis clique sur la grille pour le placer.');
      }

      // Créer la grille avec coordonnées
      const {
        grid,
        cellsMap
      } = createGridWithCoordinates('m10-grid-placement', (cell, x, y) => {
        if (!selectedShip) {
          addChat('⚠️ Sélectionne d\'abord un navire dans le panneau de droite.');
          return;
        }
        const shipId = selectedShip;
        const length = SHIP_LENGTHS[shipId - 1];
        if (direction === 'h' && x + length > 12) {
          addChat('❌ Dépasse le bord droit !');
          return;
        }
        if (direction === 'v' && y + length > 12) {
          addChat('❌ Dépasse le bord bas !');
          return;
        }

        fetch(API + '&m10action=place_ship', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json'
            },
            body: JSON.stringify({
              csrf: CSRF,
              team: MY_TEAM,
              ship_id: shipId,
              x,
              y,
              direction
            })
          })
          .then(r => r.json())
          .then(j => {
            if (!j.ok) {
              addChat('❌ Erreur1: ' + (j.error || 'inconnue'));
              return;
            }
            placed[shipId] = true;
            addChat(`✅ ${SHIP_NAMES[shipId - 1]} placé en (${x},${y}) ${direction === 'h' ? '→' : '↓'}`);

            // Mettre à jour le badge "Placé" sur la ship-card
            const card = document.querySelector(`[data-ship="${shipId}"]`);
            if (card) {
              card.classList.add('placed');
              if (!card.querySelector('.placed-badge')) {
                const badge = document.createElement('div');
                badge.className = 'placed-badge';
                badge.style.cssText = 'font-size:10px;color:#4caf50;margin-top:4px;';
                badge.textContent = '✅ Placé';
                card.appendChild(badge);
              }
              // Désélectionner ce navire
              if (selectedShip === shipId) {
                card.classList.remove('selected');
                selectedShip = null;
              }
            }

            if (placed[1] && placed[2] && placed[3]) {
              const submitBtn = document.getElementById('placement-submit');
              if (submitBtn) submitBtn.disabled = false;
              addChat('🎉 Tous les navires placés ! Clique sur Confirmer.');
            }

            // Rafraîchir l'état depuis le serveur
            fetch(API + '&m10action=state')
              .then(r => r.json())
              .then(s => {
                if (s.ok) {
                  gameState = s;
                  // Recréer la grille avec l'état frais
                  renderPlacement();
                }
              });
          });
      }, gameState.grid);

      // Hover preview
      const allCells = grid.querySelectorAll('.m10-cell');
      allCells.forEach(cell => {
        cell.addEventListener('mouseenter', () => {
          if (!selectedShip) return;
          const len = SHIP_LENGTHS[selectedShip - 1];
          const x = parseInt(cell.dataset.x, 10);
          const y = parseInt(cell.dataset.y, 10);
          allCells.forEach(c => c.classList.remove('preview'));
          for (let i = 0; i < len; i++) {
            const px = direction === 'h' ? x + i : x;
            const py = direction === 'h' ? y : y + i;
            if (px >= 12 || py >= 12) break;
            const target = grid.querySelector(`[data-x="${px}"][data-y="${py}"]`);
            if (target && !target.classList.contains('ship')) target.classList.add('preview');
          }
        });

        cell.addEventListener('mouseleave', () => {
          allCells.forEach(c => c.classList.remove('preview'));
        });
      });

      // Sélection de navire
      document.querySelectorAll('[data-ship]').forEach(card => {
        card.addEventListener('click', () => {
          const id = parseInt(card.dataset.ship, 10);
          // Déselectionner tous
          document.querySelectorAll('[data-ship]').forEach(c => c.classList.remove('selected'));
          // Sélectionner celui-ci
          selectedShip = id;
          card.classList.add('selected');
          addChat(`📍 ${SHIP_NAMES[id - 1]} sélectionné — clique sur la grille pour le placer.`);
        });
      });

      // Toggle direction
      const toggleDirBtn = document.getElementById('toggle-dir');
      if (toggleDirBtn) {
        toggleDirBtn.addEventListener('click', () => {
          direction = direction === 'h' ? 'v' : 'h';
          const dirDisplay = document.getElementById('dir-display');
          if (dirDisplay) {
            dirDisplay.textContent = direction === 'h' ? '⬅️➡️ Horizontal' : '⬆️⬇️ Vertical';
          }
          addChat(`🔄 Direction : ${direction === 'h' ? 'Horizontal' : 'Vertical'}`);
        });
      }

      // Confirmer le placement
      document.getElementById('placement-submit').addEventListener('click', () => {
        const btn = document.getElementById('placement-submit');
        btn.disabled = true;
        addChat('✅ Placement confirmé, en attente des autres équipes...');

        fetch(API + '&m10action=advance_phase', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json'
            },
            body: JSON.stringify({
              csrf: CSRF,
              team: MY_TEAM
            })
          })
          .then(res => res.json())
          .then(j => {
            if (!j.ok) {
              addChat('❌ Erreur2: ' + (j.error || 'inconnue'));
              btn.disabled = false;
              return;
            }
            if (j.next_phase === 'attack' || j.next_phase === 'attack_ready') {
              setTimeout(refreshState, 500);
            } else {
              renderWaiting('⏳ En attente que toutes les équipes finissent le placement...');
              setTimeout(refreshState, 2000);
            }
          });
      });
    }

    // ────────────────────────────────────────────────────────────────
    // Phase d'attaque
    // ────────────────────────────────────────────────────────────────
    function renderShooting() {
      if (gameState.team.phase === 'attack_done') {
        renderWaiting('⏳ Tu as déjà attaqué. En attente des autres équipes.');
        setTimeout(refreshState, 2000);
        return;
      }
      if (!IS_SOLO && MY_ROLE !== 'artilleur') {
        renderWaiting('⏳ Phase d\'attaque : ton Artilleur commande. Patiente.');
        setTimeout(refreshState, 2000);
        return;
      }
      if (IS_SOLO && selectedRole === 'amiral') {
        renderSoloSwitch('artilleur');
        return;
      }

      currentSelection = {};
      const enemyTeams = Object.keys(ALL_TEAMS).filter(t => parseInt(t, 10) !== MY_TEAM);
      const targetOptions = enemyTeams.map(t => `<option value="${t}">Équipe ${t}</option>`).join('');

      root.innerHTML = `
        <div>
          <h2 class="m10-title">💣 Phase d'Attaque — Round ${gameState.meta.round}</h2>
          <p class="m10-sub">Choisis tes cases cibles sur la grille ennemie.</p>
        </div>
        <div class="m10-card m10-card-grid">
          <div>
            <div style="font-weight:700;margin-bottom:8px;">
              Cible :
              <select id="target-team" style="margin-left:8px;padding:6px 10px;border-radius:8px;border:1px solid var(--border);background:rgba(0,0,0,.3);color:var(--ink);">
                ${targetOptions}
              </select>
            </div>
            <div id="m10-grid-shoot"></div>
          </div>
          <div style="display:flex;flex-direction:column;gap:12px;">
            <div style="font-weight:700;">Ma grille</div>
            <div id="m10-grid-own"></div>
            <button class="m10-btn" id="shooting-confirm">🔫 Valider l'attaque</button>
            <div class="chat-box" id="m10-chat-box"></div>
          </div>
        </div>`;

      updateChatBox();
      addChat('💬 Sélectionne des cases sur la grille ennemie, puis valide.');

      // Grille d'attaque
      const {
        grid: shootGrid
      } = createGridWithCoordinates('m10-grid-shoot', (cell, x, y) => {
        const coord = `${x},${y}`;
        if (cell.classList.contains('hit') || cell.classList.contains('miss') || cell.classList.contains('sunk')) return;
        if (cell.classList.contains('selected')) {
          cell.classList.remove('selected');
          delete currentSelection[coord];
        } else {
          cell.classList.add('selected');
          currentSelection[coord] = true;
        }
      });

      // Grille propre (défense)
      createGridWithCoordinates('m10-grid-own', null, gameState.grid);

      document.getElementById('shooting-confirm').addEventListener('click', () => {
        const shots = Object.keys(currentSelection).map(coord => {
          const [x, y] = coord.split(',').map(Number);
          return {
            x,
            y
          };
        });
        if (!shots.length) {
          addChat('⚠️ Sélectionne au moins une case !');
          return;
        }

        const targetTeam = parseInt(document.getElementById('target-team').value, 10);
        const btn = document.getElementById('shooting-confirm');
        btn.disabled = true;

        fetch(API + '&m10action=shoot', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json'
            },
            body: JSON.stringify({
              csrf: CSRF,
              team: MY_TEAM,
              target_team: targetTeam,
              shots
            })
          })
          .then(res => res.json())
          .then(json => {
            if (!json.ok) {
              addChat('❌ Erreur3: ' + (json.error || 'inconnue'));
              btn.disabled = false;
              return;
            }
            json.results.forEach(result => {
              const coord = `${result.x},${result.y}`;
              const cell = shootGrid.querySelector(`[data-coords="${coord}"]`);
              if (cell) {
                cell.classList.remove('selected');
                if (result.result === 'hit') cell.classList.add('hit');
                else if (result.result === 'sunk') {
                  cell.classList.add('hit');
                  cell.textContent = '💥';
                } else cell.classList.add('miss');
              }
              const emoji = result.result === 'sunk' ? '⚔️ COULÉ' : result.result === 'hit' ? '💥 Touché' : '💧 Raté';
              addChat(`🎯 (${result.x},${result.y}) → ${emoji}`);
            });
            currentSelection = {};
            addChat('✅ Tirs enregistrés !');

            setTimeout(() => {
              fetch(API + '&m10action=advance_phase', {
                  method: 'POST',
                  headers: {
                    'Content-Type': 'application/json'
                  },
                  body: JSON.stringify({
                    csrf: CSRF,
                    team: MY_TEAM
                  })
                })
                .then(res => res.json())
                .then(j => {
                  renderWaiting('⏳ En attente de fin d\'attaque des autres équipes...');
                  setTimeout(refreshState, 1500);
                });
            }, 800);
          });
      });
    }

    // ────────────────────────────────────────────────────────────────
    // Phase de défense
    // ────────────────────────────────────────────────────────────────
    function renderDefense() {
      if (gameState.team.phase === 'defense_done') {
        renderWaiting('⏳ Phase de défense terminée, en attente des autres équipes.');
        setTimeout(refreshState, 2000);
        return;
      }
      if (!IS_SOLO && MY_ROLE !== 'amiral') {
        renderWaiting('⏳ Phase de défense : ton Amiral gère. Patiente.');
        setTimeout(refreshState, 2000);
        return;
      }
      if (IS_SOLO && selectedRole === 'artilleur') {
        renderSoloSwitch('amiral');
        return;
      }

      const currentRound = gameState.meta.round;
      if (movedInRound !== currentRound) {
        movedThisRound = false;
      }

      root.innerHTML = `
        <div>
          <h2 class="m10-title">⚔️ Phase de Défense — Round ${gameState.meta.round}</h2>
          <p class="m10-sub">Déplace un navire ou répare une case touchée.</p>
        </div>
        <div class="m10-card m10-card-grid">
          <div>
            <div style="font-weight:700;margin-bottom:8px;">Ma grille</div>
            <div id="m10-grid-defense"></div>
          </div>
          <div style="display:flex;flex-direction:column;gap:12px;">
            <div class="m10-card" id="m10-team-stats" style="padding:12px;gap:6px;"></div>
            <button class="m10-btn" id="move-btn" style="width:100%;">📍 Déplacer un navire</button>
            <button class="m10-btn" id="repair-btn" style="width:100%;">🔧 Réparer un navire</button>
            <button class="m10-btn" id="defense-done" style="width:100%;">✅ Fin de Défense</button>
            <div class="chat-box" id="m10-chat-box"></div>
          </div>
        </div>`;

      updateChatBox();
      addChat('🛡️ Ta flotte est en défense. Choisis une action ou passe.');

      // Stats
      const stats = document.getElementById('m10-team-stats');
      const shipsData = gameState.ships || {};
      let statsHtml = '<div style="font-weight:700;margin-bottom:6px;">🚢 Flotte</div>';
      [1, 2, 3].forEach(id => {
        const ship = shipsData[id];
        if (!ship) return;
        const alive = ship.status !== 'sunk';
        const status = alive ? `${ship.hp}/${ship.length} PV` : '⚠️ COULÉ';
        const color = ship.hp >= ship.length ? '#4caf50' : ship.hp > 0 ? '#ff9800' : '#f44336';
        statsHtml += `<div class="stats-row">
          <span>${SHIP_NAMES[id-1]}</span>
          <strong style="color:${color};">${status}</strong>
        </div>`;
      });
      statsHtml += `<div class="stats-row" style="margin-top:8px;">
        <span>🔧 Bonus réparation</span>
        <strong>${gameState.team.repairs_bonus}</strong>
      </div>`;
      stats.innerHTML = statsHtml;
      if (movedThisRound) {
        const moveBtn = document.getElementById('move-btn');
        if (moveBtn) {
          moveBtn.disabled = true;
          moveBtn.textContent = '📍 Déplacement utilisé ce tour';
        }
      }

      // Grille défense
      createGridWithCoordinates('m10-grid-defense', null, gameState.grid);

      document.getElementById('move-btn').addEventListener('click', () => {
        if (movedThisRound) {
          addChat('❌ Tu as déjà déplacé un navire ce tour.');
          return; // ← sortie immédiate, modal ne s'ouvre pas
        }
        // ÉTAPE 1 : choisir le navire (sans auto-close)
        const modal = document.getElementById('m10-modal');
        const body = document.getElementById('m10-modal-body');
        document.getElementById('m10-modal-title').textContent = '📍 Quel navire déplacer ?';

        body.innerHTML = `
    <div class="m10-modal-options">
      ${[1,2,3].map(i => `<div class="m10-modal-option" data-value="${i}">${SHIP_NAMES[i-1]}</div>`).join('')}
    </div>`;

        body.querySelectorAll('.m10-modal-option').forEach(opt => {
          opt.addEventListener('click', () => {
            const shipId = parseInt(opt.dataset.value, 10);
            const ship = (gameState.ships || {})[shipId];
            if (!ship || ship.status === 'sunk') {
              addChat('❌ Navire coulé ou introuvable.');
              closeModal();
              return;
            }

            // ÉTAPE 2 : afficher les flèches dans la même modale
            document.getElementById('m10-modal-title').textContent =
              `📍 Déplacer : ${SHIP_NAMES[shipId - 1]}`;

            body.innerHTML = `
        <div style="display:flex;flex-direction:column;align-items:center;gap:10px;">
          <div style="font-size:12px;color:var(--muted);margin-bottom:4px;">
            Position actuelle : (${ship.start_x}, ${ship.start_y}) — 
            ${ship.direction === 'h' ? '⬅️➡️ Horizontal' : '⬆️⬇️ Vertical'}
          </div>
          <button class="m10-btn" id="move-up" style="width:56px;">⬆️</button>
          <div style="display:flex;gap:12px;align-items:center;">
            <button class="m10-btn" id="move-left" style="width:56px;">⬅️</button>
            <div style="width:56px;height:56px;background:rgba(255,255,255,.05);
              border-radius:8px;display:flex;align-items:center;justify-content:center;
              font-size:20px;">🚢</div>
            <button class="m10-btn" id="move-right" style="width:56px;">➡️</button>
          </div>
          <button class="m10-btn" id="move-down" style="width:56px;">⬇️</button>
          <button class="m10-btn" id="move-cancel"
            style="margin-top:8px;background:#555;width:100%;">Annuler</button>
        </div>`;

            body.querySelector('#move-cancel').addEventListener('click', closeModal);

            const tryMove = (dx, dy) => {
              const newX = ship.start_x + dx;
              const newY = ship.start_y + dy;
              const len = ship.length;
              const dir = ship.direction;

              // Vérification des bords
              if (dir === 'h') {
                if (newX < 0 || newX + len > 12 || newY < 0 || newY >= 12) {
                  addChat('❌ Déplacement hors de la grille.');
                  return;
                }
              } else {
                if (newX < 0 || newX >= 12 || newY < 0 || newY + len > 12) {
                  addChat('❌ Déplacement hors de la grille.');
                  return;
                }
              }

              // Vérification collision avec les autres navires
              const newCells = [];
              for (let i = 0; i < len; i++) {
                newCells.push([
                  dir === 'h' ? newX + i : newX,
                  dir === 'h' ? newY : newY + i
                ]);
              }

              const collision = Object.entries(gameState.ships || {}).some(([sid, s]) => {
                if (parseInt(sid, 10) === shipId) return false;
                if (s.status === 'sunk') return false;
                for (let i = 0; i < s.length; i++) {
                  const cx = s.direction === 'h' ? s.start_x + i : s.start_x;
                  const cy = s.direction === 'h' ? s.start_y : s.start_y + i;
                  if (newCells.some(([nx, ny]) => nx === cx && ny === cy)) return true;
                }
                return false;
              });

              if (collision) {
                addChat('❌ Collision avec un autre navire.');
                return;
              }

              // Envoi au serveur
              fetch(API + '&m10action=move_ship', {
                  method: 'POST',
                  headers: {
                    'Content-Type': 'application/json'
                  },
                  body: JSON.stringify({
                    csrf: CSRF,
                    team: MY_TEAM,
                    ship_id: shipId,
                    x: newX,
                    y: newY
                  })
                })
                .then(res => res.json())
                .then(json => {
                  if (!json.ok) {
                    addChat('❌ ' + (json.error || 'Erreur inconnue'));
                    return;
                  }
                  movedThisRound = true;
                  movedInRound = gameState.meta.round;
                  addChat(`✅ ${SHIP_NAMES[shipId - 1]} déplacé en (${newX}, ${newY}).`);
                  closeModal();
                  refreshState();
                });
            };

            body.querySelector('#move-up').addEventListener('click', () => tryMove(0, -1));
            body.querySelector('#move-down').addEventListener('click', () => tryMove(0, 1));
            body.querySelector('#move-left').addEventListener('click', () => tryMove(-1, 0));
            body.querySelector('#move-right').addEventListener('click', () => tryMove(1, 0));
          });
        });

        modal.classList.add('active');
      });

      document.getElementById('repair-btn').addEventListener('click', () => {
        if (gameState.team.repairs_bonus <= 0) {
          addChat('❌ Aucun bonus de réparation disponible.');
          return;
        }
        showModal('🔧 Quel navire réparer ?', shipId => {
          if (!shipId) return;
          fetch(API + '&m10action=repair_ship', {
              method: 'POST',
              headers: {
                'Content-Type': 'application/json'
              },
              body: JSON.stringify({
                csrf: CSRF,
                team: MY_TEAM,
                ship_id: parseInt(shipId, 10)
              })
            })
            .then(res => res.json())
            .then(json => {
              if (!json.ok) {
                addChat('❌ Erreur5: ' + (json.error || 'inconnue'));
                return;
              }
              addChat(`🔧 Réparation appliquée sur ${SHIP_NAMES[parseInt(shipId, 10) - 1]}.`);
              refreshState();
            });
        });
      });

      document.getElementById('defense-done').addEventListener('click', () => {
        const btn = document.getElementById('defense-done');
        btn.disabled = true;
        fetch(API + '&m10action=advance_phase', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json'
            },
            body: JSON.stringify({
              csrf: CSRF,
              team: MY_TEAM
            })
          })
          .then(res => res.json())
          .then(json => {
            if (!json.ok) {
              addChat('❌ Erreur6: ' + (json.error || 'inconnue'));
              btn.disabled = false;
              return;
            }
            addChat('✅ Phase de défense terminée.');
            renderWaiting('⏳ En attente des autres équipes...');
            setTimeout(refreshState, 1500);
          });
      });
    }

    // ────────────────────────────────────────────────────────────────
    // Mode solo : basculer de rôle
    // ────────────────────────────────────────────────────────────────
    function renderSoloSwitch(nextRole) {
      root.innerHTML = `
        <div class="m10-card" style="text-align:center;padding:32px 16px;gap:16px;">
          <div style="font-size:28px;">${nextRole === 'amiral' ? '⚔️' : '🎯'}</div>
          <p style="color:var(--muted);">🎮 Joueur solo : bascule en mode <strong style="color:var(--ink);">${nextRole === 'amiral' ? 'Amiral' : 'Artilleur'}</strong> pour continuer.</p>
          <button class="m10-btn" id="solo-switch-btn" style="margin-top:8px;">
            Passer en ${nextRole === 'amiral' ? '⚔️ Amiral' : '🎯 Artilleur'}
          </button>
        </div>`;
      document.getElementById('solo-switch-btn').addEventListener('click', () => {
        selectedRole = nextRole;
        refreshState();
      });
    }

    function applyShipClass(cell, tile) {
      if (!tile) return;
      if (tile.status === 'ship' || tile.status === 'hit') {
        cell.classList.add('ship');
        if (tile.ship_id) cell.classList.add('ship-' + tile.ship_id);
      }
      if (tile.status === 'hit') cell.classList.add('hit');
      if (tile.status === 'sunk') {
        cell.classList.add('hit');
        cell.textContent = '💥';
      }
    }

    // ────────────────────────────────────────────────────────────────
    // Écran d'attente
    // ────────────────────────────────────────────────────────────────
    function renderWaiting(msg) {
      root.innerHTML = `
        <div class="m10-card" style="text-align:center;padding:48px 16px;gap:16px;">
          <div style="font-size:32px;">⏳</div>
          <p style="color:var(--muted);">${esc(msg)}</p>
        </div>`;
    }

    // ────────────────────────────────────────────────────────────────
    // Écran de fin
    // ────────────────────────────────────────────────────────────────
    function renderFinished() {
      root.innerHTML = `
        <div class="m10-card" style="text-align:center;padding:48px 16px;gap:16px;">
          <div style="font-size:48px;">🏆</div>
          <h2 style="margin:0;color:var(--pop);">Partie Terminée !</h2>
          <p style="color:var(--muted);">Redirection en cours...</p>
        </div>`;

      setTimeout(() => {
        fetch('mini_10_submit.php', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json'
          },
          body: JSON.stringify({
            csrf: CSRF,
            mini_id: 10,
            game_id: GAME_ID,
            ships_destroyed: 1,
            cells_hit: 5
          })
        }).then(() => {
          window.location.href = 'home.php';
        });
      }, 2000);
    }

    // ────────────────────────────────────────────────────────────────
    // Synchronisation serveur
    // ────────────────────────────────────────────────────────────────
    function refreshState() {
      fetch(API + '&m10action=state')
        .then(res => res.json())
        .then(json => {
          if (!json.ok) {
            renderWaiting('⚠️ Erreur de synchronisation.');
            return;
          }
          gameState = json;

          const phase = gameState.meta.phase;
          const teamPhase = gameState.team.phase;
          if (phase === 'finished') {
            renderFinished();
            return;
          }
          if (phase === 'setup') {
            // Correction : si l'équipe a déjà validé son placement, on attend les autres
            if (teamPhase === 'setup_done') {
              renderWaiting('⏳ En attente que toutes les équipes finissent le placement...');
              setTimeout(refreshState, 2000);
              return;
            }
            renderPlacement();
            return;
          }
          if (phase === 'attack') {
            renderShooting();
            return;
          }
          if (phase === 'defense') {
            renderDefense();
            return;
          }
          renderWaiting('Phase inconnue...');
        })
        .catch(() => renderWaiting('⚠️ Erreur réseau.'));
    }

    // ────────────────────────────────────────────────────────────────
    // Modale
    // ────────────────────────────────────────────────────────────────
    function showModal(title, callback, placeholder = '') {
      const modal = document.getElementById('m10-modal');
      const body = document.getElementById('m10-modal-body');
      document.getElementById('m10-modal-title').textContent = title;

      if (title.includes('navire')) {
        body.innerHTML = `
          <div class="m10-modal-options">
            ${[1,2,3].map(i => `<div class="m10-modal-option" data-value="${i}">${SHIP_NAMES[i-1]}</div>`).join('')}
          </div>`;
        body.querySelectorAll('.m10-modal-option').forEach(opt => {
          opt.addEventListener('click', () => {
            callback(opt.dataset.value);
            closeModal();
          });
        });
      } else {
        body.innerHTML = `
          <input type="text" id="m10-modal-input"
            style="width:100%;padding:8px;margin-bottom:12px;border-radius:6px;border:1px solid var(--border);background:rgba(0,0,0,.3);color:var(--ink);"
            placeholder="${esc(placeholder)}">
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
            <button class="m10-btn" id="m10-modal-cancel" style="background:#555;">❌ Annuler</button>
            <button class="m10-btn" id="m10-modal-submit">✅ OK</button>
          </div>`;
        const input = document.getElementById('m10-modal-input');
        document.getElementById('m10-modal-submit').addEventListener('click', () => {
          callback(input.value);
          closeModal();
        });
        document.getElementById('m10-modal-cancel').addEventListener('click', closeModal);
        input.focus();
      }

      modal.classList.add('active');
    }

    function closeModal() {
      document.getElementById('m10-modal').classList.remove('active');
    }

    document.getElementById('m10-modal-close').addEventListener('click', closeModal);

    // ── Démarrage (un seul appel) ──
    refreshState();

  })();
</script>