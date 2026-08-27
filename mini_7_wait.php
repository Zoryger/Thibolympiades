<?php
require_once __DIR__ . '/config.php';
session_start();
if (empty($_SESSION['player_id'])) {
  header('Location: index.php');
  exit;
}

try { // TODO // TODO: improve error handling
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

// ── Joueurs de la partie ──
$st = $db->prepare("SELECT player_ids FROM games WHERE id = ? LIMIT 1");
$st->execute([$gid]);
$r = $st->fetch();
if (!$r) {
  echo "Partie introuvable.";
  exit;
}

$pids = [];
if (!empty($r['player_ids'])) {
  $dec = json_decode($r['player_ids'], true);
  if (json_last_error() === JSON_ERROR_NONE && is_array($dec)) {
    $pids = array_map('intval', $dec);
  } else {
    $parts = preg_split('/\s*,\s*/', $r['player_ids']);
    $pids = array_map('intval', array_filter($parts, fn($v) => $v !== ''));
  }
}
$totalPlayers = max(1, count($pids));

// ── Joueurs ayant répondu ──
$st2 = $db->prepare("SELECT COUNT(DISTINCT player_id) FROM mini7_answers WHERE game_id = ?");
$st2->execute([$gid]);
$answered = (int)$st2->fetchColumn();

// Si tous ont répondu → résultats
if ($answered >= $totalPlayers) {
  header("Location: mini_7_results.php?game_id={$gid}");
  exit;
}

// ── Noms des joueurs ayant déjà soumis ──
$st3 = $db->prepare(
  "SELECT DISTINCT a.player_id,
            CONCAT(p.first_name, ' ', p.last_name) AS name
     FROM mini7_answers a
     LEFT JOIN players p ON p.id = a.player_id
     WHERE a.game_id = ?"
);
$st3->execute([$gid]);
$submittedPlayers = $st3->fetchAll();

$pct = round($answered / $totalPlayers * 100);
?>
<!doctype html>
<html lang="fr">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>En attente — Mimeurs Fous</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;900&family=DM+Sans:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
  <style>
    :root {
      --bg: #0a0a0f;
      --gold: #e8c97a;
      --teal: #1abc9c;
      --muted: rgba(240, 232, 216, .5);
      --text: #f0e8d8;
      --card: rgba(255, 255, 255, .03);
      --border: rgba(255, 255, 255, .08);
      --fh: 'Playfair Display', Georgia, serif;
      --fb: 'DM Sans', system-ui, sans-serif;
    }

    * {
      box-sizing: border-box;
      font-family: var(--fb);
    }

    body {
      background: linear-gradient(180deg, #0a0a0f, #060610);
      color: var(--text);
      padding: 16px;
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .card {
      width: 100%;
      max-width: 480px;
      background: var(--card);
      border: 1px solid var(--border);
      border-radius: 16px;
      padding: 28px 24px;
      text-align: center;
    }

    h2 {
      font-family: var(--fh);
      color: var(--gold);
      font-size: 26px;
      margin: 0 0 6px;
    }

    .subtitle {
      font-size: 14px;
      color: var(--muted);
      margin-bottom: 24px;
    }

    .m7-count {
      font-family: var(--fh);
      font-size: 48px;
      font-weight: 900;
      color: var(--teal);
      line-height: 1;
    }

    .m7-count-lbl {
      font-size: 13px;
      color: var(--muted);
      margin-bottom: 18px;
    }

    .bar-bg {
      height: 8px;
      border-radius: 4px;
      background: rgba(255, 255, 255, .06);
      overflow: hidden;
      margin-bottom: 20px;
    }

    .bar {
      height: 100%;
      border-radius: 4px;
      background: linear-gradient(90deg, var(--teal), #0d7a65);
      transition: width .5s ease;
    }

    .players-list {
      display: flex;
      flex-direction: column;
      gap: 6px;
      text-align: left;
      margin-bottom: 18px;
    }

    .player-item {
      display: flex;
      align-items: center;
      gap: 8px;
      padding: 8px 12px;
      border-radius: 8px;
      background: rgba(26, 188, 156, .08);
      border: 1px solid rgba(26, 188, 156, .2);
      font-size: 13px;
      font-weight: 600;
      color: var(--teal);
    }

    .refresh-note {
      font-size: 12px;
      color: var(--muted);
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
    }

    .spin {
      display: inline-block;
      animation: spin 1.5s linear infinite;
    }

    @keyframes spin {
      to {
        transform: rotate(360deg);
      }
    }
  </style>
</head>

<body>
  <div class="card">
    <h2>⏳ En attente…</h2>
    <p class="subtitle">Les résultats s'afficheront quand tout le monde aura répondu.</p>

    <div class="m7-count"><?php echo $answered; ?> / <?php echo $totalPlayers; ?></div>
    <div class="m7-count-lbl">joueurs ont soumis leurs réponses</div>

    <div class="bar-bg">
      <div class="bar" style="width:<?php echo $pct; ?>%"></div>
    </div>

    <?php if (!empty($submittedPlayers)): ?>
      <div class="players-list">
        <?php foreach ($submittedPlayers as $sp): ?>
          <div class="player-item">✅ <?php echo htmlspecialchars($sp['name'] ?: 'Joueur #' . $sp['player_id']); ?></div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <div class="refresh-note"><span class="spin">⟳</span> Vérification automatique dans <span id="cnt">3</span>s</div>
  </div>
  <script>
    let s = 3;
    const el = document.getElementById('cnt');
    setInterval(() => {
      s--;
      if (el) el.textContent = s;
      if (s <= 0) {
        s = 3;
        location.reload();
      }
    }, 1000);
  </script>
</body>

</html>