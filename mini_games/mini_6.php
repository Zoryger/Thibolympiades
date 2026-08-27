<?php
// mini_games/mini_6.php
// Mini 6 — Chasse à l'Objet Vague (jeu d'équipe, temps réel)
// Contexte attendu : $pdo (PDO), $mini_id, $game_id, $_SESSION

// ══════════════════════════════════════════════════════════════
// HANDLER AJAX — intercepté AVANT tout HTML
// Le JS fetch vers play_minigame.php?mini_id=6&game_id=X&m6action=poll|validate|unvalidate
// ══════════════════════════════════════════════════════════════
$m6action = $_GET['m6action'] ?? $_POST['m6action'] ?? null;

if ($m6action !== null && isset($pdo)) {
  // Couper tout output précédent (play_minigame.php peut avoir commencé)
  while (ob_get_level()) ob_end_clean();
  header('Content-Type: application/json; charset=utf-8');
  header('Cache-Control: no-store');

  $gid = (int)($game_id ?? $_GET['game_id'] ?? 0) ?: 25;
  $pid = (int)($_SESSION['player_id'] ?? 0);

  if ($pid <= 0) {
    echo json_encode(['ok' => false, 'error' => 'Non authentifié']);
    exit;
  }

  // ── GET : retourner validations ──
  if ($m6action === 'poll' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($gid <= 0) {
      echo json_encode(['ok' => false, 'error' => 'game_id manquant']);
      exit;
    }
    try {
      $st = $pdo->prepare(
        'SELECT task_id, team, player_id, player_name
                 FROM mini6_validations WHERE game_id = ?
                 ORDER BY task_id ASC, id ASC'
      );
      $st->execute([$gid]);
      $byTask = [];
      foreach ($st->fetchAll() as $r) {
        $tid = (int)$r['task_id'];
        $byTask[$tid][] = [
          'player_id'   => (int)$r['player_id'],
          'player_name' => $r['player_name'],
          'team'        => $r['team'],
        ];
      }
      echo json_encode(['ok' => true, 'validations' => $byTask]);
    } catch (PDOException $e) {
      $msg = strpos($e->getMessage(), "doesn't exist") !== false
        ? "Table mini6_validations absente — exécute le SQL de création."
        : $e->getMessage();
      echo json_encode(['ok' => false, 'error' => $msg]);
    }
    exit;
  }

  // ── POST : valider / dévalider ──
  if (in_array($m6action, ['validate', 'unvalidate'], true) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw   = file_get_contents('php://input');
    $input = json_decode($raw, true) ?: [];

    // CSRF
    $token = (string)($input['csrf'] ?? '');
    if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), $token)) {
      echo json_encode(['ok' => false, 'error' => 'CSRF invalide']);
      exit;
    }

    $taskId     = isset($input['task_id'])     ? (int)$input['task_id']                              : -1;
    $team       = isset($input['team'])         ? strtoupper(substr((string)$input['team'], 0, 1))    : '';
    $playerName = isset($input['player_name'])  ? mb_substr(trim((string)$input['player_name']), 0, 80) : '';

    if ($gid <= 0 || $taskId < 0 || $taskId >= 10 || !in_array($team, ['A', 'B'], true)) {
      echo json_encode(['ok' => false, 'error' => 'Paramètres invalides']);
      exit;
    }

    try {
      if ($m6action === 'unvalidate') {
        $st = $pdo->prepare('DELETE FROM mini6_validations WHERE game_id=? AND task_id=? AND player_id=?');
        $st->execute([$gid, $taskId, $pid]);
      } else {
        $st = $pdo->prepare(
          'INSERT INTO mini6_validations (game_id, team, task_id, player_id, player_name)
                     VALUES (?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE player_name=VALUES(player_name)'
        );
        $st->execute([$gid, $team, $taskId, $pid, $playerName]);
      }
      echo json_encode(['ok' => true]);
    } catch (PDOException $e) {
      echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
  }

  echo json_encode(['ok' => false, 'error' => 'Action inconnue : ' . $m6action]);
  exit;
}

// ══════════════════════════════════════════════════════════════
// AFFICHAGE NORMAL (inclusion par play_minigame.php)
// ══════════════════════════════════════════════════════════════
if (!isset($pdo)) {
  echo "<div class='alert'>Contexte invalide pour le mini-jeu (PDO requis).</div>";
  return;
}

// game_id est optionnel (peut être null en mode test)
$gameId = !empty($game_id) ? (int)$game_id : 25;
$playerId = (int)$_SESSION['player_id'];
$csrf     = $_SESSION['csrf_token'] ?? '';
// ── Récupérer player_ids depuis la game ──
try {
  $playerIds = [];

  if ($gameId !== null) {
    $gstmt = $pdo->prepare('SELECT player_ids FROM games WHERE id = ? LIMIT 1');
    $gstmt->execute([$gameId]);
    $g = $gstmt->fetch();
    if (!$g) {
      echo "<div class='alert'>Partie introuvable (id={$gameId}).</div>";
      return;
    }

    if (!empty($g['player_ids'])) {
      $decoded = json_decode($g['player_ids'], true);
      if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
        $playerIds = array_map('intval', $decoded);
      } else {
        $parts     = preg_split('/\s*,\s*/', $g['player_ids']);
        $playerIds = array_map('intval', array_filter($parts, fn($v) => $v !== ''));
      }
    }
  } else {
    // Mode test: utiliser juste le joueur courant
    $playerIds = [(int)$_SESSION['player_id']];
  }
} catch (Exception $e) {
  echo "<div class='alert'>Erreur BDD : " . htmlspecialchars($e->getMessage()) . "</div>";
  return;
}
if (count($playerIds) === 0) {
  echo "<div class='alert'>Aucun joueur listé.</div>";
  return;
}

// ── Noms joueurs ──
$playersMap = [];
try {
  $ph    = implode(',', array_fill(0, count($playerIds), '?'));
  $pstmt = $pdo->prepare("SELECT id, first_name, last_name FROM players WHERE id IN ($ph)");
  $pstmt->execute($playerIds);
  foreach ($pstmt->fetchAll() as $pr) {
    $first = trim($pr['first_name'] ?? '');
    $last  = trim($pr['last_name']  ?? '');
    $name  = $first . ($last !== '' ? ' ' . mb_strtoupper(mb_substr($last, 0, 1)) . '.' : '');
    $playersMap[(int)$pr['id']] = $name !== '' ? $name : 'Joueur #' . $pr['id'];
  }
} catch (Exception $e) {
}

// ── Shuffle déterministe (seed = game_id) ──
function m6_shuffle(array $arr, string $seed): array
{
  $tmp = [];
  foreach ($arr as $v) {
    $h = sha1($seed . '-' . $v);
    $tmp[] = ['k' => hexdec(substr($h, 0, 12)), 'v' => $v];
  }
  usort($tmp, fn($a, $b) => $a['k'] <=> $b['k']);
  return array_column($tmp, 'v');
}

$shuffled = m6_shuffle($playerIds, (string)$gameId);
$teamA = [];
$teamB = [];
foreach ($shuffled as $i => $pid) {
  if ($i % 2 === 0) $teamA[] = (int)$pid;
  else              $teamB[] = (int)$pid;
}

$myTeamKey  = in_array($playerId, $teamA, true) ? 'A' : 'B';
$myTeamName = $myTeamKey === 'A' ? 'Équipe 1' : 'Équipe 2';
$myName     = $playersMap[$playerId] ?? ($_SESSION['player_name'] ?? 'Moi');
$meHtml     = htmlspecialchars($myName);

// ── Les 10 objets ──
$tasks = [
  ['emoji' => '🔴', 'label' => 'Rouge'],
  ['emoji' => '💧', 'label' => 'Rafraîchissant'],
  ['emoji' => '⭕', 'label' => 'Rond'],
  ['emoji' => '🪶', 'label' => 'Doux'],
  ['emoji' => '🧵', 'label' => 'Textile'],
  ['emoji' => '✨', 'label' => 'Brillant'],
  ['emoji' => '🌿', 'label' => 'Vivant'],
  ['emoji' => '🪨', 'label' => 'Solide'],
  ['emoji' => '🌈', 'label' => 'Multi-Colore'],
  ['emoji' => '🤸', 'label' => 'Élastique'],
];
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;800&family=Nunito:wght@400;600;700&display=swap" rel="stylesheet">

<style>
  :root {
    --a1: #ff6b2b;
    --a2: #3ec9a7;
    --gold: #ffd166;
    --danger: #ff4f4f;
    --surface: rgba(255, 255, 255, 0.04);
    --border: rgba(255, 255, 255, 0.07);
    --text: #eef2f7;
    --muted: rgba(238, 242, 247, 0.52);
    --r: 12px;
    --r-sm: 8px;
    --fh: 'Barlow Condensed', sans-serif;
    --fb: 'Nunito', sans-serif;
  }

  #m6-splash *,
  #m6 * {
    box-sizing: border-box;
    font-family: var(--fb);
    color: var(--text);
  }

  #m6-splash {
    display: flex;
    flex-direction: column;
    gap: 18px;
  }

  #m6 {
    display: none;
    flex-direction: column;
    gap: 18px;
  }

  /* ── SPLASH ── */
  .spl-inner {
    display: flex;
    flex-direction: column;
    align-items: center;
    max-width: 460px;
    margin: 0 auto;
    text-align: center;
    gap: 18px;
  }

  .spl-title {
    font-family: var(--fh);
    font-size: 32px;
    font-weight: 800;
    letter-spacing: 2px;
    text-transform: uppercase;
    color: var(--gold);
    line-height: 1.1;
    margin: 0;
  }

  .spl-sub {
    font-size: 14px;
    color: var(--muted);
  }

  .spl-rules {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
    width: 100%;
  }

  .spl-rule {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--r);
    padding: 13px 11px;
    text-align: left;
  }

  .spl-rule-icon {
    font-size: 22px;
    margin-bottom: 5px;
  }

  .spl-rule-title {
    font-weight: 700;
    font-size: 13px;
    margin-bottom: 3px;
  }

  .spl-rule-desc {
    font-size: 11px;
    color: var(--muted);
    line-height: 1.45;
  }

  .spl-teams-wrap {
    width: 100%;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--r);
    padding: 14px 16px;
  }

  .spl-teams-title {
    font-family: var(--fh);
    font-size: 13px;
    text-transform: uppercase;
    letter-spacing: 1px;
    color: var(--muted);
    margin-bottom: 10px;
  }

  .spl-teams-grid {
    display: flex;
    gap: 10px;
  }

  .spl-team {
    flex: 1;
  }

  .spl-team-name {
    font-family: var(--fh);
    font-size: 15px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .5px;
    margin-bottom: 6px;
  }

  .col-a {
    color: var(--a1);
  }

  .col-b {
    color: var(--a2);
  }

  .spl-player {
    font-size: 12px;
    padding: 4px 8px;
    border-radius: 6px;
    background: rgba(0, 0, 0, 0.2);
    margin-bottom: 4px;
    font-weight: 600;
  }

  .spl-player.is-me.ta {
    background: rgba(255, 107, 43, .2);
    color: var(--a1);
    font-weight: 800;
  }

  .spl-player.is-me.tb {
    background: rgba(62, 201, 167, .16);
    color: var(--a2);
    font-weight: 800;
  }

  .spl-start-btn {
    background: linear-gradient(90deg, var(--a1), var(--gold));
    color: #0e1117;
    border: 0;
    border-radius: var(--r);
    padding: 16px 40px;
    font-family: var(--fh);
    font-size: 20px;
    font-weight: 800;
    letter-spacing: 1.5px;
    text-transform: uppercase;
    cursor: pointer;
    box-shadow: 0 4px 22px rgba(255, 107, 43, .35);
    width: 100%;
    max-width: 320px;
    transition: all .18s;
  }

  .spl-start-btn:hover {
    filter: brightness(1.08);
    transform: translateY(-2px);
  }

  /* ── GAME header ── */
  .m6-hdr {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
  }

  .m6-title {
    font-family: var(--fh);
    font-size: 26px;
    font-weight: 800;
    letter-spacing: 1.5px;
    color: var(--gold);
    text-transform: uppercase;
    margin: 0;
    line-height: 1;
  }

  .m6-badge {
    padding: 6px 14px;
    border-radius: 16px;
    font-family: var(--fh);
    font-size: 14px;
    font-weight: 800;
    letter-spacing: .5px;
    text-transform: uppercase;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    white-space: nowrap;
  }

  .m6-badge.ta {
    background: rgba(255, 107, 43, .12);
    border: 1.5px solid rgba(255, 107, 43, .35);
    color: var(--a1);
  }

  .m6-badge.tb {
    background: rgba(62, 201, 167, .1);
    border: 1.5px solid rgba(62, 201, 167, .3);
    color: var(--a2);
  }

  /* Timer */
  .m6-timer-wrap {
    background: rgba(255, 107, 43, .08);
    border: 1.5px solid rgba(255, 107, 43, .25);
    border-radius: var(--r-sm);
    padding: 8px 14px;
  }

  .m6-timer {
    font-family: var(--fh);
    font-size: 30px;
    letter-spacing: 2px;
    color: var(--a1);
    line-height: 1;
    transition: color .3s;
  }

  .m6-timer.warn {
    color: var(--gold);
  }

  .m6-timer.danger {
    color: var(--danger);
    animation: blink-t .7s ease infinite alternate;
  }

  @keyframes blink-t {
    from {
      opacity: 1
    }

    to {
      opacity: .4
    }
  }

  .m6-timer-lbl {
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 1px;
    color: var(--muted);
    font-family: var(--fh);
  }

  /* Teams */
  .m6-teams {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
  }

  @media(max-width:400px) {
    .m6-teams {
      grid-template-columns: 1fr;
    }
  }

  .tc {
    border-radius: var(--r);
    padding: 12px 14px;
    border: 1.5px solid var(--border);
    background: var(--surface);
    position: relative;
    overflow: hidden;
  }

  .tc::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 3px;
  }

  .tc.ta {
    border-color: rgba(255, 107, 43, .22);
  }

  .tc.ta::before {
    background: linear-gradient(90deg, var(--a1), #ffb47a);
  }

  .tc.tb {
    border-color: rgba(62, 201, 167, .2);
  }

  .tc.tb::before {
    background: linear-gradient(90deg, var(--a2), #7eecd7);
  }

  .tc-name {
    font-family: var(--fh);
    font-size: 16px;
    font-weight: 800;
    letter-spacing: 1px;
    text-transform: uppercase;
    margin-bottom: 8px;
  }

  .ta .tc-name {
    color: var(--a1);
  }

  .tb .tc-name {
    color: var(--a2);
  }

  .p-chip {
    display: flex;
    align-items: center;
    gap: 7px;
    padding: 6px 9px;
    border-radius: var(--r-sm);
    background: rgba(0, 0, 0, .18);
    margin-bottom: 5px;
    font-size: 12px;
    font-weight: 600;
  }

  .p-chip.me {
    font-weight: 800;
    color: #0e1117;
  }

  .ta .p-chip.me {
    background: var(--a1);
  }

  .tb .p-chip.me {
    background: var(--a2);
  }

  .p-av {
    width: 24px;
    height: 24px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 10px;
    font-weight: 800;
    flex-shrink: 0;
  }

  .ta .p-av {
    background: rgba(255, 107, 43, .25);
    color: var(--a1);
  }

  .tb .p-av {
    background: rgba(62, 201, 167, .2);
    color: var(--a2);
  }

  .ta .p-chip.me .p-av,
  .tb .p-chip.me .p-av {
    background: rgba(0, 0, 0, .2);
    color: #0e1117;
  }

  /* Progress */
  .m6-prog {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--r);
    padding: 12px 16px;
  }

  .m6-prog-hdr {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 8px;
  }

  .m6-prog-lbl {
    font-family: var(--fh);
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: 1px;
    color: var(--muted);
  }

  .m6-prog-count {
    font-family: var(--fh);
    font-size: 22px;
    font-weight: 800;
    color: var(--gold);
  }

  .m6-bar-bg {
    height: 7px;
    border-radius: 4px;
    background: rgba(255, 255, 255, .06);
    overflow: hidden;
  }

  .m6-bar {
    height: 100%;
    border-radius: 4px;
    background: linear-gradient(90deg, var(--a1), var(--gold));
    transition: width .4s cubic-bezier(.4, 0, .2, 1);
  }

  /* Tasks */
  .m6-sec-title {
    font-family: var(--fh);
    font-size: 17px;
    font-weight: 800;
    letter-spacing: 1px;
    text-transform: uppercase;
    margin: 0 0 12px;
  }

  .tasks-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(148px, 1fr));
    gap: 10px;
  }

  .tcard {
    position: relative;
    cursor: pointer;
    border-radius: var(--r);
    border: 1.5px solid var(--border);
    background: rgba(255, 255, 255, .025);
    padding: 14px 10px 12px;
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    gap: 6px;
    transition: border-color .2s, background .2s, transform .15s;
    user-select: none;
    -webkit-tap-highlight-color: transparent;
  }

  .tcard:hover {
    border-color: rgba(255, 209, 102, .3);
    background: rgba(255, 209, 102, .04);
    transform: translateY(-2px);
  }

  .tcard:active {
    transform: scale(.97);
  }

  .t-num {
    position: absolute;
    top: 7px;
    left: 9px;
    font-family: var(--fh);
    font-size: 11px;
    font-weight: 800;
    color: var(--muted);
  }

  .t-emoji {
    font-size: 26px;
    line-height: 1;
  }

  .t-label {
    font-size: 13px;
    font-weight: 700;
    line-height: 1.25;
  }

  .t-check {
    width: 20px;
    height: 20px;
    border-radius: 50%;
    border: 2px solid var(--border);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 10px;
    color: transparent;
    transition: all .2s;
    flex-shrink: 0;
  }

  .t-validators {
    width: 100%;
    display: flex;
    flex-direction: column;
    gap: 3px;
    margin-top: 3px;
    min-height: 0;
  }

  .v-chip {
    font-size: 10px;
    font-weight: 700;
    padding: 2px 7px;
    border-radius: 8px;
    line-height: 1.4;
    text-align: center;
  }

  .v-chip.mine {
    background: rgba(255, 209, 102, .2);
    color: var(--gold);
  }

  .v-chip.other {
    background: rgba(255, 255, 255, .06);
    color: var(--muted);
  }

  /* Done */
  .tcard.done {
    border-color: rgba(255, 209, 102, .45);
    background: rgba(255, 209, 102, .07);
  }

  .tcard.done .t-label {
    color: var(--gold);
  }

  .tcard.done .t-check {
    background: var(--gold);
    border-color: var(--gold);
    color: #0e1117;
    font-weight: 900;
  }

  .tcard.done .t-num {
    color: var(--gold);
  }

  @keyframes pop {
    0% {
      transform: scale(.5);
      opacity: 0
    }

    65% {
      transform: scale(1.2)
    }

    100% {
      transform: scale(1);
      opacity: 1
    }
  }

  .tcard.just-done .t-check {
    animation: pop .3s cubic-bezier(.2, 1.4, .3, 1) forwards;
  }

  /* Sync + finish */
  .m6-footer {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    padding: 14px 16px;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--r);
  }

  .m6-sync {
    font-size: 11px;
    color: var(--muted);
    display: flex;
    align-items: center;
    gap: 5px;
  }

  .sync-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: var(--a2);
    animation: pdot 2s ease infinite;
  }

  .sync-dot.off {
    background: var(--danger);
    animation: none;
  }

  @keyframes pdot {

    0%,
    100% {
      opacity: 1
    }

    50% {
      opacity: .3
    }
  }

  .m6-fnote {
    font-size: 12px;
    color: var(--muted);
    flex: 1;
    min-width: 160px;
  }

  /* Buttons */
  .m6-btn {
    padding: 12px 22px;
    border-radius: var(--r-sm);
    border: 0;
    font-family: var(--fh);
    font-size: 16px;
    font-weight: 800;
    letter-spacing: 1px;
    text-transform: uppercase;
    cursor: pointer;
    transition: all .18s;
    display: inline-flex;
    align-items: center;
    gap: 8px;
  }

  .m6-btn-finish {
    background: linear-gradient(90deg, #ff4f4f, #ff9100);
    color: #fff;
    box-shadow: 0 4px 14px rgba(255, 79, 79, .25);
  }

  .m6-btn-finish:hover {
    filter: brightness(1.08);
    transform: translateY(-1px);
  }

  .m6-btn:disabled {
    opacity: .45;
    cursor: not-allowed;
    transform: none !important;
    filter: none !important;
  }
</style>

<!-- ════ SPLASH ════ -->
<div id="m6-splash">
  <div class="spl-inner">
    <div>
      <h2 class="spl-title">🔦 Chasse à l'Objet Vague</h2>
      <p class="spl-sub">Un jeu d'équipe — 15 minutes pour trouver le plus d'objets possible !</p>
    </div>

    <div class="spl-rules">
      <div class="spl-rule">
        <div class="spl-rule-icon">👥</div>
        <div class="spl-rule-title">2 équipes</div>
        <div class="spl-rule-desc">Formées automatiquement. Travaillez ensemble !</div>
      </div>
      <div class="spl-rule">
        <div class="spl-rule-icon">⏱️</div>
        <div class="spl-rule-title">15 minutes</div>
        <div class="spl-rule-desc">Le chrono démarre quand tu appuies.</div>
      </div>
      <div class="spl-rule">
        <div class="spl-rule-icon">✅</div>
        <div class="spl-rule-title">Valider un objet</div>
        <div class="spl-rule-desc">Coche quand tu le trouves. Ton équipe le voit en temps réel !</div>
      </div>
      <div class="spl-rule">
        <div class="spl-rule-icon">🏆</div>
        <div class="spl-rule-title">Score</div>
        <div class="spl-rule-desc">Plus d'objets trouvés = plus de points pour ton équipe.</div>
      </div>
    </div>

    <div class="spl-teams-wrap">
      <div class="spl-teams-title">Composition des équipes</div>
      <div class="spl-teams-grid">
        <div class="spl-team">
          <div class="spl-team-name col-a">🔥 Équipe 1</div>
          <?php foreach ($teamA as $pid): $isMe = $pid === $playerId; ?>
            <div class="spl-player<?php echo $isMe ? ' is-me ta' : ''; ?>">
              <?php echo htmlspecialchars($playersMap[$pid] ?? 'Joueur #' . $pid); ?>
              <?php if ($isMe): ?> ← toi<?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="spl-team">
          <div class="spl-team-name col-b">💚 Équipe 2</div>
          <?php foreach ($teamB as $pid): $isMe = $pid === $playerId; ?>
            <div class="spl-player<?php echo $isMe ? ' is-me tb' : ''; ?>">
              <?php echo htmlspecialchars($playersMap[$pid] ?? 'Joueur #' . $pid); ?>
              <?php if ($isMe): ?> ← toi<?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <div style="text-align:center">
      <button class="spl-start-btn" id="m6-start-btn">▶ Démarrer (15 min)</button>
      <div style="font-size:12px;color:var(--muted);margin-top:8px">Appuie quand tout le monde est prêt !</div>
    </div>
  </div>
</div>

<!-- ════ GAME ════ -->
<div id="m6">

  <!-- Header -->
  <div class="m6-hdr">
    <div>
      <h2 class="m6-title">🔦 Chasse à l'Objet Vague</h2>
      <div style="margin-top:5px">
        <span class="m6-badge <?php echo $myTeamKey === 'A' ? 'ta' : 'tb'; ?>"><?php echo $meHtml; ?> · <?php echo $myTeamName; ?></span>
      </div>
    </div>
    <div class="m6-timer-wrap">
      <div class="m6-timer-lbl">Temps restant</div>
      <div class="m6-timer" id="m6-timer">15:00</div>
    </div>
  </div>

  <!-- Teams -->
  <div class="m6-teams">
    <div class="tc ta">
      <div class="tc-name">🔥 Équipe 1</div>
      <?php foreach ($teamA as $pid):
        $n = $playersMap[$pid] ?? 'Joueur #' . $pid;
        $isMe = $pid === $playerId;
        $ini = mb_strtoupper(mb_substr(preg_replace('/[^a-zA-ZÀ-ÿ]/u', '', $n), 0, 2));
      ?>
        <div class="p-chip<?php echo $isMe ? ' me' : ''; ?>">
          <div class="p-av"><?php echo htmlspecialchars($ini ?: '?'); ?></div>
          <?php echo htmlspecialchars($n); ?>
          <?php if ($isMe): ?><span style="font-size:10px;opacity:.7"> (moi)</span><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="tc tb">
      <div class="tc-name">💚 Équipe 2</div>
      <?php foreach ($teamB as $pid):
        $n = $playersMap[$pid] ?? 'Joueur #' . $pid;
        $isMe = $pid === $playerId;
        $ini = mb_strtoupper(mb_substr(preg_replace('/[^a-zA-ZÀ-ÿ]/u', '', $n), 0, 2));
      ?>
        <div class="p-chip<?php echo $isMe ? ' me' : ''; ?>">
          <div class="p-av"><?php echo htmlspecialchars($ini ?: '?'); ?></div>
          <?php echo htmlspecialchars($n); ?>
          <?php if ($isMe): ?><span style="font-size:10px;opacity:.7"> (moi)</span><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- Progress -->
  <div class="m6-prog">
    <div class="m6-prog-hdr">
      <span class="m6-prog-lbl">Objets validés — mon équipe</span>
      <span class="m6-prog-count" id="m6-count">0 / <?php echo count($tasks); ?></span>
    </div>
    <div class="m6-bar-bg">
      <div class="m6-bar" id="m6-bar" style="width:0%"></div>
    </div>
  </div>

  <!-- Tasks -->
  <div>
    <div class="m6-sec-title">🎯 Les <?php echo count($tasks); ?> objets à trouver</div>
    <div class="tasks-grid" id="m6-tasks">
      <?php foreach ($tasks as $i => $t): ?>
        <div class="tcard" data-id="<?php echo $i; ?>" role="button" tabindex="0" aria-pressed="false">
          <span class="t-num"><?php echo $i + 1; ?></span>
          <span class="t-emoji"><?php echo $t['emoji']; ?></span>
          <span class="t-label"><?php echo htmlspecialchars($t['label']); ?></span>
          <span class="t-check">✓</span>
          <div class="t-validators" id="tv-<?php echo $i; ?>"></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- Footer -->
  <div class="m6-footer">
    <div>
      <div class="m6-sync">
        <div class="sync-dot" id="m6-sync-dot"></div><span id="m6-sync-txt">Synchronisation active</span>
      </div>
      <div class="m6-fnote" style="margin-top:5px">Le jeu se termine automatiquement à 0:00.</div>
    </div>
    <button class="m6-btn m6-btn-finish" id="m6-finish-btn">⏹ Terminer</button>
  </div>

</div>

<script>
  (function() {
    const GAME_ID = <?php echo ($gameId !== null ? intval($gameId) : 'null'); ?>;
    const PLAYER_ID = <?php echo intval($playerId); ?>;
    const MINI_ID = <?php echo intval($mini_id); ?>;
    const MY_TEAM = <?php echo json_encode($myTeamKey); ?>;
    const MY_NAME = <?php echo json_encode($myName); ?>;
    const CSRF = <?php echo json_encode($csrf); ?>;
    const TOTAL_SECS = 15 * 60;
    const TOTAL_TASKS = <?php echo count($tasks); ?>;
    const POLL_MS = 3000;

    let remSecs = TOTAL_SECS;
    let timerInt = null,
      pollInt = null;
    let finished = false,
      started = false;
    let validations = {}; // taskId(int) -> [{player_id, player_name, team}]

    /* ── Debug helper: affiche l'URL du poll dans la console ── */
    console.info('[mini6] Session player_id =', <?php echo intval($playerId); ?>);
    console.info('[mini6] game_id =', GAME_ID);

    /* ── DOM ── */
    const splash = document.getElementById('m6-splash');
    const game = document.getElementById('m6');
    const startBtn = document.getElementById('m6-start-btn');
    const finishBtn = document.getElementById('m6-finish-btn');
    const timerEl = document.getElementById('m6-timer');
    const countEl = document.getElementById('m6-count');
    const barEl = document.getElementById('m6-bar');
    const syncDot = document.getElementById('m6-sync-dot');
    const syncTxt = document.getElementById('m6-sync-txt');
    const tasksEl = document.getElementById('m6-tasks');

    /* ── Helpers ── */
    const esc = s => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    const fmt = s => {
      s = Math.max(0, s);
      return String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
    };

    /* ── Timer ── */
    function startTimer() {
      timerEl.textContent = fmt(remSecs);
      timerInt = setInterval(() => {
        if (finished) return;
        remSecs--;
        timerEl.textContent = fmt(remSecs);
        if (remSecs <= 180 && remSecs > 60) timerEl.className = 'm6-timer warn';
        if (remSecs <= 60) timerEl.className = 'm6-timer danger';
        if (remSecs <= 0) {
          clearInterval(timerInt);
          finalizeAndSend(true);
        }
      }, 1000);
    }

    /* ── Polling ── */
    function startPolling() {
      doPoll();
      pollInt = setInterval(doPoll, POLL_MS);
    }

    // URL de base = play_minigame.php (la page courante qui inclut mini_6.php)
    // On ajoute m6action en GET pour que mini_6.php intercepte la requête AJAX
    let BASE_URL = 'play_minigame.php?mini_id=' + MINI_ID;
    if (GAME_ID !== null) {
      BASE_URL += '&game_id=' + GAME_ID;
    }
    const POLL_GET_URL = BASE_URL + '&m6action=poll';
    const POLL_POST_BASE = BASE_URL; // m6action ajouté dans l'URL pour le POST aussi

    function doPoll() {
      fetch(POLL_GET_URL, {
          credentials: 'same-origin'
        })
        .then(r => {
          if (!r.ok) throw new Error('HTTP ' + r.status);
          const ct = r.headers.get('content-type') || '';
          if (!ct.includes('application/json')) throw new Error('Réponse non-JSON — vérifie les logs PHP');
          return r.json();
        })
        .then(json => {
          if (!json.ok) {
            syncDot.className = 'sync-dot off';
            syncTxt.textContent = '⚠ ' + (json.error || 'Erreur serveur');
            return;
          }
          syncDot.className = 'sync-dot';
          syncTxt.textContent = 'Synchronisé';
          applyValidations(json.validations || {});
        })
        .catch(err => {
          syncDot.className = 'sync-dot off';
          syncTxt.textContent = 'Hors ligne — ' + err.message;
          console.warn('[mini6 poll error]', err);
        });
    }

    /* ── Apply server validations ── */
    function applyValidations(data) {
      // Convert keys to int
      const normalized = {};
      for (const k in data) normalized[parseInt(k, 10)] = data[k];
      validations = normalized;

      let myTeamDone = 0;
      for (let i = 0; i < TOTAL_TASKS; i++) {
        const list = validations[i] || [];
        const card = tasksEl.querySelector('.tcard[data-id="' + i + '"]');
        const tvWrap = document.getElementById('tv-' + i);
        if (!card || !tvWrap) continue;

        const myTeamList = list.filter(v => v.team === MY_TEAM);
        const iDoneIt = list.some(v => v.player_id === PLAYER_ID);
        const teamHasDone = myTeamList.length > 0;

        const wasDone = card.classList.contains('done');
        card.classList.toggle('done', teamHasDone);
        if (!wasDone && teamHasDone) {
          card.classList.add('just-done');
          setTimeout(() => card.classList.remove('just-done'), 400);
        }
        card.setAttribute('aria-pressed', iDoneIt ? 'true' : 'false');

        // Validator chips (my team only)
        tvWrap.innerHTML = myTeamList.map(v => {
          const mine = v.player_id === PLAYER_ID;
          const label = mine ? '✓ ' + v.player_name + ' (toi)' : v.player_name;
          return '<div class="v-chip ' + (mine ? 'mine' : 'other') + '">' + esc(label) + '</div>';
        }).join('');

        if (teamHasDone) myTeamDone++;
      }

      countEl.textContent = myTeamDone + ' / ' + TOTAL_TASKS;
      barEl.style.width = Math.round(myTeamDone / TOTAL_TASKS * 100) + '%';
    }

    /* ── Toggle ── */
    function toggleTask(card) {
      const taskId = parseInt(card.dataset.id, 10);
      const myEntry = (validations[taskId] || []).find(v => v.player_id === PLAYER_ID);
      const action = myEntry ? 'unvalidate' : 'validate';

      // Optimistic update
      if (!myEntry) {
        validations[taskId] = [...(validations[taskId] || []), {
          player_id: PLAYER_ID,
          player_name: MY_NAME,
          team: MY_TEAM
        }];
      } else {
        validations[taskId] = (validations[taskId] || []).filter(v => v.player_id !== PLAYER_ID);
      }
      applyValidations(validations);

      fetch(POLL_POST_BASE + '&m6action=' + action, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json'
          },
          credentials: 'same-origin',
          body: JSON.stringify({
            csrf: CSRF,
            game_id: GAME_ID,
            task_id: taskId,
            team: MY_TEAM,
            player_name: MY_NAME
          })
        })
        .then(r => {
          if (!r.ok) throw new Error('HTTP ' + r.status);
          return r.json();
        })
        .then(json => {
          if (!json.ok) {
            console.warn('[mini6 toggle error]', json.error);
            doPoll(); // revert optimistic
          } else {
            setTimeout(doPoll, 400); // refresh team state
          }
        })
        .catch(err => {
          console.warn('[mini6 toggle network]', err);
          doPoll();
        });
    }

    /* ── Wire cards ── */
    tasksEl.querySelectorAll('.tcard').forEach(card => {
      card.addEventListener('click', () => {
        if (started && !finished) toggleTask(card);
      });
      card.addEventListener('keydown', e => {
        if ((e.key === ' ' || e.key === 'Enter') && started && !finished) {
          e.preventDefault();
          toggleTask(card);
        }
      });
    });

    /* ── Start ── */
    startBtn.addEventListener('click', () => {
      splash.style.display = 'none';
      game.style.display = 'flex';
      started = true;
      startTimer();
      startPolling();
    });

    /* ── Finish ── */
    finishBtn.addEventListener('click', () => {
      if (!confirm('Terminer et envoyer tes résultats maintenant ?')) return;
      finalizeAndSend(false);
    });

    function finalizeAndSend(auto) {
      if (finished) return;
      finished = true;
      clearInterval(timerInt);
      clearInterval(pollInt);
      finishBtn.disabled = true;

      const myDone = Object.keys(validations)
        .filter(k => (validations[k] || []).some(v => v.player_id === PLAYER_ID))
        .length;

      const payload = {
        score: myDone,
        total: TOTAL_TASKS,
        team: MY_TEAM,
        my_validations: Object.keys(validations)
          .filter(k => (validations[k] || []).some(v => v.player_id === PLAYER_ID))
          .map(Number),
        time_elapsed: TOTAL_SECS - remSecs,
        auto_finish: auto,
      };

      if (typeof window.reportMinigameResult === 'function') {
        window.reportMinigameResult(payload);
      } else {
        fetch(location.href, {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json'
            },
            body: JSON.stringify({
              csrf: CSRF,
              mini_id: MINI_ID,
              game_id: GAME_ID,
              score: payload.score,
              data: payload
            })
          })
          .then(r => r.json())
          .then(json => {
            if (json?.ok) window.location.href = 'home.php';
            else {
              alert('Erreur : ' + (json?.error || 'inconnue'));
              finishBtn.disabled = false;
            }
          })
          .catch(() => {
            window.location.href = 'home.php';
          });
      }
    }
  })();
</script>