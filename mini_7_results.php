<?php
require_once __DIR__ . '/config.php';
session_start();
if (empty($_SESSION['player_id'])) {
  header('Location: index.php');
  exit;
}
$currentPlayerId = (int)$_SESSION['player_id'];

try {
  $db = createPdoConnection();
  if (!$db) {
    throw new Exception('DB connection failed');
  }
} catch (Exception $e) {
  die("Erreur DB");
}

$gid = isset($_GET['game_id']) ? (int)$_GET['game_id'] : 0;
if ($gid <= 0) {
  echo "ID de jeu invalide.";
  exit;
}

$mid = 7;
$words = [
  'Policier',
  'Jack Sparrow',
  'Pigeon',
  'Plombier',
  'Étoile de mer',
  'Zinedine Zidane',
  'Valise',
  'Girafe',
  'Donald Trump',
  'Béquille'
];

// ── Normalisation sans dépendance à intl ──
function m7_normalize(string $str): string
{
  $str = mb_strtolower(trim($str), 'UTF-8');
  // Translitération manuelle des accents courants
  $from = ['à', 'â', 'ä', 'é', 'è', 'ê', 'ë', 'î', 'ï', 'ô', 'ö', 'ù', 'û', 'ü', 'ç', 'œ', 'æ'];
  $to   = ['a', 'a', 'a', 'e', 'e', 'e', 'e', 'i', 'i', 'o', 'o', 'u', 'u', 'u', 'c', 'oe', 'ae'];
  $str  = str_replace($from, $to, $str);
  // Supprimer ponctuation et espaces multiples
  $str  = preg_replace('/[^a-z0-9\s]/u', '', $str);
  return preg_replace('/\s+/', ' ', trim($str));
}

// ── Noms joueurs ──
$st = $db->prepare("SELECT player_ids FROM games WHERE id = ? LIMIT 1");
$st->execute([$gid]);
$gRow = $st->fetch();
$pids = [];
if ($gRow && !empty($gRow['player_ids'])) {
  $dec = json_decode($gRow['player_ids'], true);
  if (json_last_error() === JSON_ERROR_NONE && is_array($dec)) $pids = array_map('intval', $dec);
  else {
    $parts = preg_split('/\s*,\s*/', $gRow['player_ids']);
    $pids = array_map('intval', array_filter($parts));
  }
}
$playersMap = [];
if (!empty($pids)) {
  $ph  = implode(',', array_fill(0, count($pids), '?'));
  $st2 = $db->prepare("SELECT id, first_name, last_name FROM players WHERE id IN ($ph)");
  $st2->execute($pids);
  foreach ($st2->fetchAll() as $p) {
    $playersMap[(int)$p['id']] = trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? ''));
  }
}
function playerName(int $pid, array $map): string
{
  return !empty($map[$pid]) ? $map[$pid] : 'Joueur #' . $pid;
}

// ── Attribution mimeurs (même logique que mini_7.php) ──
function m7_shuffle(array $arr, string $seed): array
{
  $tmp = [];
  foreach ($arr as $v) {
    $h = sha1($seed . '-mime-' . $v);
    $tmp[] = ['k' => hexdec(substr($h, 0, 12)), 'v' => $v];
  }
  usort($tmp, fn($a, $b) => $a['k'] <=> $b['k']);
  return array_column($tmp, 'v');
}
$shuffled = m7_shuffle($pids ?: [$currentPlayerId], (string)$gid);
$mimeurs = [];
foreach ($words as $i => $w) {
  $mimeurs[$i] = $shuffled[$i % count($shuffled)];
}

// ── Récupérer réponses ──
$st3 = $db->prepare("SELECT * FROM mini7_answers WHERE game_id = ? ORDER BY word_index");
$st3->execute([$gid]);
$grouped = [];
foreach ($st3->fetchAll() as $a) {
  $grouped[(int)$a['word_index']][] = $a;
}

// ── Calcul points ──
$playerPoints = [];
$ress = [];
foreach ($words as $idx => $word) {
  $normWord = m7_normalize($word);
  $foundBy  = [];

  if (!empty($grouped[$idx])) {
    foreach ($grouped[$idx] as $a) {
      if (m7_normalize($a['answer']) === $normWord) {
        $foundBy[] = (int)$a['player_id'];
      }
    }
  }

  $count = count($foundBy);
  $pts = match (true) {
    $count === 0        => 0,
    $count === 1        => 5,
    $count === 2        => 3,
    ($count >= 3 && $count <= 4) => 2,
    $count >= 5         => 1,
    default             => 0,
  };

  // Points aux devineurs
  foreach ($foundBy as $pid) {
    $playerPoints[$pid] = ($playerPoints[$pid] ?? 0) + $pts;
  }
  // Points au mimeur (même montant que les devineurs)
  $mimeurId = $mimeurs[$idx] ?? null;
  if ($mimeurId && $count > 0) {
    $playerPoints[$mimeurId] = ($playerPoints[$mimeurId] ?? 0) + $pts;
  }

  $ress[$idx] = [
    'word'       => $word,
    'foundBy'    => $foundBy,
    'pts'        => $pts,
    'mimeur_id'  => $mimeurId,
    'all_answers' => $grouped[$idx] ?? [],
  ];
}

// ── Finalize : enregistrer en BDD (idempotent) ──
$csrf = $_SESSION['csrf_token'] ?? '';
$alreadySaved = false;
try {
  // Vérifier si déjà sauvegardé
  $ck = $db->prepare("SELECT COUNT(*) FROM game_results WHERE game_id=? AND mini_id=? AND player_id=?");
  $ck->execute([$gid, $mid, $currentPlayerId]);
  $alreadySaved = (int)$ck->fetchColumn() > 0;
} catch (PDOException $e) {
}

$myScore = $playerPoints[$currentPlayerId] ?? 0;
if (!$alreadySaved) {
  try {
    $db->beginTransaction();
    $ins = $db->prepare("INSERT INTO game_results (game_id, mini_id, player_id, score, data) VALUES (?,?,?,?,?)");
    $ins->execute([$gid, $mid, $currentPlayerId, $myScore, json_encode(['points_detail' => $playerPoints])]);

    // Mettre à jour score + jeuFini
    $sel = $db->prepare("SELECT id, jeuFini, score FROM score WHERE ID_game=? AND ID_player=? LIMIT 1");
    $sel->execute([$gid, $currentPlayerId]);
    $srow = $sel->fetch();
    if ($srow) {
      $finished = json_decode($srow['jeuFini'] ?? '[]', true) ?: [];
      if (!in_array($mid, $finished, true)) $finished[] = $mid;
      $upd = $db->prepare("UPDATE score SET score=score+?, jeuFini=? WHERE id=?");
      $upd->execute([$myScore, json_encode(array_values($finished)), $srow['id']]);
    } else {
      $cre = $db->prepare("INSERT INTO score (ID_game, ID_player, score, jeuFini) VALUES (?,?,?,?)");
      $cre->execute([$gid, $currentPlayerId, $myScore, json_encode([$mid])]);
    }
    $db->commit();
  } catch (PDOException $e) {
    try {
      $db->rollBack();
    } catch (Exception $_) {
    }
  }
}
?>
<!doctype html>
<html lang="fr">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Résultats — Mimeurs Fous</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;900&family=DM+Sans:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
  <style>
    :root {
      --gold: #e8c97a;
      --red: #c0392b;
      --red2: #e74c3c;
      --teal: #1abc9c;
      --text: #f0e8d8;
      --muted: rgba(240, 232, 216, .5);
      --card: rgba(255, 255, 255, .03);
      --border: rgba(255, 255, 255, .08);
      --fh: 'Playfair Display', Georgia, serif;
      --fb: 'DM Sans', system-ui, sans-serif;
    }

    * {
      box-sizing: border-box;
      font-family: var(--fb);
      color: var(--text);
    }

    body {
      background: linear-gradient(180deg, #0a0a0f, #060610);
      padding: 16px;
      min-height: 100vh;
    }

    .wrap {
      max-width: 760px;
      margin: 0 auto;
      display: flex;
      flex-direction: column;
      gap: 20px;
    }

    h1 {
      font-family: var(--fh);
      font-size: 28px;
      color: var(--gold);
      margin: 0;
      text-align: center;
    }

    .my-score {
      background: linear-gradient(135deg, rgba(232, 201, 122, .1), rgba(232, 201, 122, .04));
      border: 1.5px solid rgba(232, 201, 122, .3);
      border-radius: 14px;
      padding: 18px 22px;
      display: flex;
      align-items: center;
      gap: 14px;
      flex-wrap: wrap;
    }

    .score-num {
      font-family: var(--fh);
      font-size: 52px;
      font-weight: 900;
      color: var(--gold);
      line-height: 1;
    }

    .score-lbl {
      font-size: 14px;
      color: var(--muted);
    }

    .score-name {
      font-family: var(--fh);
      font-size: 18px;
      color: var(--text);
    }

    .results-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
      gap: 10px;
    }

    .r-card {
      border-radius: 12px;
      padding: 14px;
      border: 1.5px solid var(--border);
      background: var(--card);
    }

    .r-card.found-by-me {
      border-color: rgba(26, 188, 156, .3);
      background: rgba(26, 188, 156, .04);
    }

    .r-card.mimed-and-found {
      border-color: rgba(232, 201, 122, .4);
      background: rgba(232, 201, 122, .12);
    }

    .r-card-header {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 8px;
      margin-bottom: 8px;
    }

    .r-word {
      font-family: var(--fh);
      font-size: 16px;
      font-weight: 700;
      color: var(--gold);
    }

    .r-num {
      font-size: 11px;
      color: var(--muted);
    }

    .r-pts {
      font-family: var(--fh);
      font-size: 18px;
      font-weight: 700;
      white-space: nowrap;
    }

    .pts-good {
      color: var(--teal);
    }

    .pts-none {
      color: var(--muted);
    }

    .r-mimeur {
      font-size: 12px;
      color: var(--muted);
      margin-bottom: 6px;
    }

    .r-finders {
      display: flex;
      flex-wrap: wrap;
      gap: 4px;
    }

    .finder-chip {
      font-size: 11px;
      padding: 2px 8px;
      border-radius: 8px;
      font-weight: 600;
    }

    .finder-me {
      background: rgba(26, 188, 156, .2);
      color: var(--teal);
      border: 1px solid rgba(26, 188, 156, .3);
    }

    .finder-other {
      background: rgba(255, 255, 255, .06);
      color: var(--muted);
    }

    .r-nobody {
      font-size: 12px;
      color: var(--muted);
      font-style: italic;
    }

    .scoreboard {
      background: var(--card);
      border: 1px solid var(--border);
      border-radius: 14px;
      padding: 18px;
    }

    .sb-title {
      font-family: var(--fh);
      font-size: 18px;
      color: var(--gold);
      margin: 0 0 12px;
    }

    .sb-row {
      display: flex;
      align-items: center;
      gap: 10px;
      padding: 8px 10px;
      border-radius: 8px;
      margin-bottom: 5px;
    }

    .sb-row.me {
      background: rgba(232, 201, 122, .08);
      border: 1px solid rgba(232, 201, 122, .2);
    }

    .sb-rank {
      font-family: var(--fh);
      font-size: 18px;
      font-weight: 700;
      width: 28px;
      text-align: center;
      color: var(--muted);
    }

    .sb-rank.gold {
      color: var(--gold);
    }

    .sb-rank.silver {
      color: #b0bec5;
    }

    .sb-rank.bronze {
      color: #cd7f32;
    }

    .sb-name {
      flex: 1;
      font-weight: 600;
      font-size: 14px;
    }

    .sb-score {
      font-family: var(--fh);
      font-size: 18px;
      font-weight: 700;
      color: var(--teal);
    }

    .home-btn {
      display: block;
      text-align: center;
      margin: 0 auto 30px;
      padding: 14px 32px;
      background: linear-gradient(135deg, var(--red), #8e1a0e);
      color: var(--gold);
      border: 0;
      border-radius: 10px;
      font-family: var(--fh);
      font-size: 18px;
      font-weight: 700;
      text-decoration: none;
      cursor: pointer;
      letter-spacing: .5px;
      box-shadow: 0 4px 18px rgba(192, 57, 43, .3);
      transition: all .2s;
    }

    .home-btn:hover {
      filter: brightness(1.1);
      transform: translateY(-2px);
      color: var(--gold);
    }
  </style>
</head>

<body>
  <div class="wrap">
    <h1>🎉 Résultats des Mimeurs Fous !</h1>

    <!-- Mon score -->
    <div class="my-score">
      <div class="score-num"><?php echo $myScore; ?></div>
      <div>
        <div class="score-name"><?php echo htmlspecialchars(playerName($currentPlayerId, $playersMap)); ?></div>
        <div class="score-lbl">points gagnés dans cette partie</div>
        <?php if ($alreadySaved): ?>
          <div style="font-size:11px;color:var(--teal);margin-top:4px">✓ Résultats déjà enregistrés</div>
        <?php else: ?>
          <div style="font-size:11px;color:var(--teal);margin-top:4px">✓ Score enregistré !</div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Résultats mot par mot -->
    <div class="results-grid">
      <?php foreach ($ress as $idx => $r):
        $meFound = in_array($currentPlayerId, $r['foundBy'], true);
        $iMimed = (int)$r['mimeur_id'] === $currentPlayerId;
        $someoneFound = !empty($r['foundBy']);
        $mimedAndFound = $iMimed && $someoneFound;
      ?>
        <div class="r-card <?php echo $mimedAndFound ? 'mimed-and-found' : ($meFound ? 'found-by-me' : ''); ?>">
          <div class="r-card-header">
            <div>
              <div class="r-num">Mot <?php echo $idx + 1; ?></div>
              <div class="r-word"><?php echo htmlspecialchars($r['word']); ?></div>
            </div>
            <?php if (count($r['foundBy']) > 0): ?>
              <div class="r-pts pts-good">+<?php echo $r['pts']; ?> pts</div>
            <?php else: ?>
              <div class="r-pts pts-none">0 pt</div>
            <?php endif; ?>
          </div>
          <div class="r-mimeur">🎬 Mimé par : <strong><?php echo htmlspecialchars(playerName((int)$r['mimeur_id'], $playersMap)); ?></strong></div>
          <?php if (!empty($r['foundBy'])): ?>
            <div class="r-finders">
              <?php foreach ($r['foundBy'] as $pid):
                $isMe = $pid === $currentPlayerId; ?>
                <span class="finder-chip <?php echo $isMe ? 'finder-me' : 'finder-other'; ?>">
                  <?php echo htmlspecialchars(playerName($pid, $playersMap)); ?><?php if ($isMe) echo ' ✓'; ?>
                </span>
              <?php endforeach; ?>
            </div>
          <?php else: ?>
            <div class="r-nobody">Personne n'a trouvé 😅</div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>

    <!-- Classement -->
    <?php if (!empty($playerPoints)):
      arsort($playerPoints);
      $rank = 0;
    ?>
      <div class="scoreboard">
        <div class="sb-title">🏆 Classement de la partie</div>
        <?php foreach ($playerPoints as $pid => $pts):
          $rank++;
          $rankClass = match ($rank) {
            1 => 'gold',
            2 => 'silver',
            3 => 'bronze',
            default => ''
          };
          $rankIcon  = match ($rank) {
            1 => '🥇',
            2 => '🥈',
            3 => '🥉',
            default => $rank . '.'
          };
        ?>
          <div class="sb-row <?php echo $pid === $currentPlayerId ? 'me' : ''; ?>">
            <div class="sb-rank <?php echo $rankClass; ?>"><?php echo $rankIcon; ?></div>
            <div class="sb-name"><?php echo htmlspecialchars(playerName((int)$pid, $playersMap)); ?></div>
            <div class="sb-score">+<?php echo $pts; ?> pts</div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <a href="home.php" class="home-btn">🏠 Retour à l'accueil</a>
  </div>
</body>

</html>