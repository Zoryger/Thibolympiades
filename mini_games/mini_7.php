<?php
// mini_games/mini_7.php — Les Mimeurs Fous !
// Contexte attendu : $pdo (PDO), $mini_id, $game_id, $_SESSION

if (empty($_SESSION['player_id'])) {
    echo "<p class='m7-alert'>Session invalide.</p>"; return;
}
if (!isset($pdo)) {
    echo "<p class='m7-alert'>Erreur interne (DB).</p>"; return;
}

$playerId   = (int)$_SESSION['player_id'];
$playerName = $_SESSION['player_name'] ?? 'Joueur';
$gameId     = isset($game_id) ? (int)$game_id : (isset($_GET['game_id']) ? (int)$_GET['game_id'] : 0);
$csrf       = $_SESSION['csrf_token'] ?? '';

$mimeDuration = 45;
$words = [
    'Policier', 'Jack Sparrow', 'Pigeon', 'Plombier', 'Étoile de mer',
    'Zinedine Zidane', 'Valise', 'Girafe', 'Donald Trump', 'Béquille'
];

// ── Joueurs de la partie ──
$playerIds = [$playerId];
if ($gameId > 0) {
    try {
        $st = $pdo->prepare("SELECT player_ids FROM games WHERE id = ? LIMIT 1");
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
    } catch (Exception $e) {}
}

// ── Noms joueurs ──
$playersMap = [];
try {
    $ph  = implode(',', array_fill(0, count($playerIds), '?'));
    $st2 = $pdo->prepare("SELECT id, first_name, last_name FROM players WHERE id IN ($ph)");
    $st2->execute($playerIds);
    foreach ($st2->fetchAll() as $p) {
        $n = trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? ''));
        $playersMap[(int)$p['id']] = $n ?: 'Joueur #' . $p['id'];
    }
} catch (Exception $e) {}

// Fallback : joueur courant
if (empty($playersMap)) {
    $playersMap[$playerId] = $playerName;
}

$playerList = array_keys($playersMap); // IDs ordonnés

// ── Attribution mimeurs (déterministe, seed = gameId) ──
// Shuffle déterministe des joueurs pour varier les mimeurs
function m7_shuffle(array $arr, string $seed): array {
    $tmp = [];
    foreach ($arr as $v) {
        $h = sha1($seed . '-mime-' . $v);
        $tmp[] = ['k' => hexdec(substr($h, 0, 12)), 'v' => $v];
    }
    usort($tmp, fn($a, $b) => $a['k'] <=> $b['k']);
    return array_column($tmp, 'v');
}
$shuffledPlayers = m7_shuffle($playerList, (string)$gameId);

$mimeurs = [];
foreach ($words as $i => $word) {
    $pid = $shuffledPlayers[$i % count($shuffledPlayers)];
    $mimeurs[$i] = ['id' => $pid, 'name' => $playersMap[$pid] ?? 'Joueur #'.$pid];
}
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;900&family=DM+Sans:wght@400;500;600&display=swap" rel="stylesheet">

<style>
:root {
  --bg:      #0a0a0f;
  --card:    rgba(255,255,255,0.03);
  --border:  rgba(255,255,255,0.08);
  --gold:    #e8c97a;
  --red:     #c0392b;
  --red2:    #e74c3c;
  --teal:    #1abc9c;
  --text:    #f0e8d8;
  --muted:   rgba(240,232,216,0.5);
  --r:       14px; --r-sm: 8px;
  --fh: 'Playfair Display', Georgia, serif;
  --fb: 'DM Sans', system-ui, sans-serif;
}
#m7 * { box-sizing: border-box; font-family: var(--fb); }
#m7 { display: flex; flex-direction: column; gap: 20px; }

/* ── Header ── */
.m7-header { text-align: center; padding: 8px 0; }
.m7-title {
  font-family: var(--fh); font-size: 30px; font-weight: 900;
  color: var(--gold); letter-spacing: 1px; margin: 0 0 4px;
  text-shadow: 0 2px 20px rgba(232,201,122,.3);
}
.m7-subtitle { font-size: 13px; color: var(--muted); }

/* ── Splash ── */
#m7-splash { display: flex; flex-direction: column; gap: 20px; }
#m7-game   { display: none; flex-direction: column; gap: 16px; }

.spl-inner { display: flex; flex-direction: column; align-items: center; gap: 20px; max-width: 480px; margin: 0 auto; text-align: center; }
.spl-rules { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; width: 100%; }
.spl-rule  { background: var(--card); border: 1px solid var(--border); border-radius: var(--r); padding: 14px 12px; text-align: left; }
.spl-rule-icon  { font-size: 22px; margin-bottom: 6px; }
.spl-rule-title { font-family: var(--fh); font-size: 13px; font-weight: 700; color: var(--gold); margin-bottom: 3px; }
.spl-rule-desc  { font-size: 11px; color: var(--muted); line-height: 1.5; }

.m7-start-btn {
  background: linear-gradient(135deg, var(--red), #8e1a0e);
  color: var(--gold); border: 0; border-radius: var(--r);
  padding: 16px 44px; font-family: var(--fh); font-size: 20px; font-weight: 700;
  letter-spacing: 1px; cursor: pointer; box-shadow: 0 6px 24px rgba(192,57,43,.4);
  transition: all .2s; width: 100%; max-width: 320px;
}
.m7-start-btn:hover { filter: brightness(1.1); transform: translateY(-2px); }

/* ── Word cards ── */
.m7-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 12px; }

.m7-card {
  border-radius: var(--r); padding: 16px 14px;
  border: 1.5px solid var(--border); background: var(--card);
  display: flex; flex-direction: column; gap: 10px;
  position: relative; overflow: hidden;
}
.m7-card::before {
  content: ''; position: absolute; top: 0; left: 0; right: 0; height: 3px;
}
.m7-card.is-mimer { border-color: rgba(192,57,43,.35); }
.m7-card.is-mimer::before { background: linear-gradient(90deg, var(--red), #ff7675); }
.m7-card.is-guesser { border-color: rgba(26,188,156,.25); }
.m7-card.is-guesser::before { background: linear-gradient(90deg, var(--teal), #55efc4); }

.m7-card-num {
  position: absolute; top: 10px; right: 12px;
  font-family: var(--fh); font-size: 13px; font-weight: 700; color: var(--muted);
}
.m7-card-role {
  display: inline-flex; align-items: center; gap: 6px;
  font-size: 11px; font-weight: 600; text-transform: uppercase;
  letter-spacing: 1px; padding: 3px 10px; border-radius: 20px;
}
.role-mimer  { background: rgba(192,57,43,.2); color: var(--red2); border: 1px solid rgba(192,57,43,.3); }
.role-guesser { background: rgba(26,188,156,.15); color: var(--teal); border: 1px solid rgba(26,188,156,.25); }

.m7-card-mimeur { font-size: 13px; color: var(--muted); }
.m7-card-mimeur strong { color: var(--text); font-weight: 600; }

.m7-hint {
  font-size: 12px; color: var(--muted);
  background: rgba(255,255,255,.03); padding: 6px 10px;
  border-radius: var(--r-sm); border: 1px dashed var(--border);
}

/* Word reveal button */
.m7-reveal-btn {
  background: linear-gradient(135deg, var(--red), #8e1a0e);
  color: var(--gold); border: 0; border-radius: var(--r-sm);
  padding: 10px 16px; font-family: var(--fh); font-size: 15px; font-weight: 700;
  cursor: pointer; transition: all .18s; letter-spacing: .5px; width: 100%;
}
.m7-reveal-btn:hover { filter: brightness(1.1); }

.m7-word-reveal {
  text-align: center; padding: 12px;
  background: rgba(192,57,43,.1); border-radius: var(--r-sm);
  border: 1px solid rgba(192,57,43,.25);
}
.m7-word-text {
  font-family: var(--fh); font-size: 26px; font-weight: 900;
  color: var(--gold); letter-spacing: 1px; margin-bottom: 6px;
}
.m7-timer-ring-wrap { display: flex; flex-direction: column; align-items: center; gap: 4px; }
.m7-timer-text {
  font-family: var(--fh); font-size: 22px; font-weight: 700;
  transition: color .3s;
}
.m7-timer-text.normal { color: var(--teal); }
.m7-timer-text.warn   { color: var(--gold); }
.m7-timer-text.danger { color: var(--red2); animation: blink-t .6s ease infinite alternate; }
@keyframes blink-t { from{opacity:1} to{opacity:.3} }
.m7-timer-bar-bg { width: 100%; height: 5px; border-radius: 3px; background: rgba(255,255,255,.07); overflow: hidden; margin-top: 4px; }
.m7-timer-bar    { height: 100%; border-radius: 3px; background: var(--teal); transition: width 1s linear, background .3s; }
.m7-disabled-note { font-size: 12px; color: var(--muted); text-align: center; padding: 10px; }

/* Input */
.m7-input-wrap { display: flex; flex-direction: column; gap: 6px; }
.m7-input {
  width: 100%; padding: 10px 14px; border-radius: var(--r-sm);
  border: 1.5px solid var(--border); background: rgba(0,0,0,.3);
  color: var(--text); font-family: var(--fb); font-size: 14px;
  transition: border-color .2s;
}
.m7-input:focus { outline: none; border-color: rgba(26,188,156,.5); }
.m7-input.filled { border-color: rgba(26,188,156,.4); background: rgba(26,188,156,.05); }
.m7-input.error  { border-color: var(--red2); animation: shake .3s ease; }
@keyframes shake { 0%,100%{transform:translateX(0)} 25%{transform:translateX(-5px)} 75%{transform:translateX(5px)} }
.m7-char-count { font-size: 10px; color: var(--muted); text-align: right; }

/* Submit */
.m7-submit-wrap {
  background: var(--card); border: 1px solid var(--border);
  border-radius: var(--r); padding: 16px; display: flex;
  align-items: center; gap: 14px; flex-wrap: wrap;
}
.m7-submit-note { flex: 1; min-width: 160px; font-size: 12px; color: var(--muted); }
.m7-progress-info { font-size: 13px; color: var(--text); font-weight: 600; }
.m7-progress-info span { color: var(--teal); }

.m7-btn {
  padding: 12px 24px; border: 0; border-radius: var(--r-sm);
  font-family: var(--fh); font-size: 16px; font-weight: 700;
  letter-spacing: .5px; cursor: pointer; transition: all .18s;
  display: inline-flex; align-items: center; gap: 8px;
}
.m7-btn-primary { background: linear-gradient(135deg, var(--teal), #0d7a65); color: #fff; box-shadow: 0 4px 16px rgba(26,188,156,.25); }
.m7-btn-primary:hover { filter: brightness(1.08); transform: translateY(-1px); }
.m7-btn-primary:disabled { opacity: .4; cursor: not-allowed; transform: none; filter: none; }
.m7-alert { color: var(--red2); padding: 10px; font-size: 14px; }
</style>

<div id="m7">
  <!-- ════ SPLASH ════ -->
  <div id="m7-splash">
    <div class="spl-inner">
      <div class="m7-header">
        <h2 class="m7-title">🎭 Les Mimeurs Fous !</h2>
        <p class="m7-subtitle">Mime ton mot — fais deviner ton équipe avant la fin du temps !</p>
      </div>
      <div class="spl-rules">
        <div class="spl-rule"><div class="spl-rule-icon">🎬</div><div class="spl-rule-title">Tu mimes</div><div class="spl-rule-desc">Clique sur "Afficher le mot" quand c'est ton tour. 45 secondes !</div></div>
        <div class="spl-rule"><div class="spl-rule-icon">🔍</div><div class="spl-rule-title">Tu devines</div><div class="spl-rule-desc">Entre ta réponse dans le champ. L'indice : le nombre de lettres.</div></div>
        <div class="spl-rule"><div class="spl-rule-icon">🏆</div><div class="spl-rule-title">Points</div><div class="spl-rule-desc">Moins de joueurs trouvent = plus de points ! 1 seul = 5 pts.</div></div>
        <div class="spl-rule"><div class="spl-rule-icon">⏳</div><div class="spl-rule-title">Attente</div><div class="spl-rule-desc">Soumets tes réponses. La page des résultats s'affiche quand tout le monde a joué.</div></div>
      </div>
      <button class="m7-start-btn" id="m7-start-btn">🎭 Commencer</button>
    </div>
  </div>

  <!-- ════ GAME ════ -->
  <div id="m7-game">
    <div class="m7-header">
      <h2 class="m7-title">🎭 Les Mimeurs Fous !</h2>
      <p class="m7-subtitle">Partie #<?php echo $gameId; ?> — <?php echo $meHtml = htmlspecialchars($playersMap[$playerId] ?? $playerName); ?></p>
    </div>

    <form id="m7-form">
      <input type="hidden" name="game_id" value="<?php echo $gameId; ?>">
      <input type="hidden" name="csrf"    value="<?php echo htmlspecialchars($csrf); ?>">

      <div class="m7-grid">
        <?php foreach ($words as $i => $word):
          $mimeur   = $mimeurs[$i];
          $isMimeur = $mimeur['id'] === $playerId;
          $len      = mb_strlen($word, 'UTF-8');
          $minLen   = max(1, $len - 1);
          $maxLen   = $len + 1;
        ?>
        <div class="m7-card <?php echo $isMimeur ? 'is-mimer' : 'is-guesser'; ?>" data-index="<?php echo $i; ?>">
          <span class="m7-card-num"><?php echo $i + 1; ?>/<?php echo count($words); ?></span>

          <div>
            <span class="m7-card-role <?php echo $isMimeur ? 'role-mimer' : 'role-guesser'; ?>">
              <?php echo $isMimeur ? '🎬 Tu mimes' : '🔍 Tu devines'; ?>
            </span>
          </div>

          <div class="m7-card-mimeur">
            Mimeur : <strong><?php echo htmlspecialchars($mimeur['name']); ?></strong>
          </div>

          <div class="m7-hint">
            🔠 Entre <?php echo $minLen; ?> et <?php echo $maxLen; ?> lettres (espaces inclus)
          </div>

          <?php if ($isMimeur): ?>
            <button type="button" class="m7-reveal-btn" data-index="<?php echo $i; ?>"
                    data-duration="<?php echo $mimeDuration; ?>">
              👁 Afficher mon mot
            </button>
            <div class="m7-word-reveal" id="reveal-<?php echo $i; ?>" style="display:none">
              <div class="m7-word-text"><?php echo htmlspecialchars($word); ?></div>
              <div class="m7-timer-ring-wrap">
                <div class="m7-timer-text normal" id="ttext-<?php echo $i; ?>"><?php echo $mimeDuration; ?>s</div>
                <div class="m7-timer-bar-bg"><div class="m7-timer-bar" id="tbar-<?php echo $i; ?>" style="width:100%"></div></div>
              </div>
            </div>
            <div class="m7-disabled-note">🤫 Tu mimes, pas de réponse pour toi</div>
          <?php else: ?>
            <div class="m7-input-wrap">
              <input type="text" class="m7-input" name="answers[<?php echo $i; ?>]"
                     data-index="<?php echo $i; ?>"
                     placeholder="Ta proposition…"
                     maxlength="80"
                     autocomplete="off">
              <div class="m7-char-count" id="cc-<?php echo $i; ?>">
                Indice : <?php echo $minLen; ?>–<?php echo $maxLen; ?> lettres
              </div>
            </div>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>

      <div class="m7-submit-wrap" style="margin-top:8px">
        <div>
          <div class="m7-progress-info">Réponses : <span id="m7-filled">0</span> / <?php echo count(array_filter($mimeurs, fn($m) => $m['id'] !== $playerId)); ?></div>
          <div class="m7-submit-note" style="margin-top:4px">Tu peux soumettre avec des champs vides — ils seront ignorés.</div>
        </div>
        <button type="submit" class="m7-btn m7-btn-primary" id="m7-submit-btn">
          ✅ Valider mes réponses
        </button>
      </div>
    </form>
  </div>
</div>

<script>
(function () {
  const GAME_ID   = <?php echo intval($gameId); ?>;
  const PLAYER_ID = <?php echo intval($playerId); ?>;
  const MINI_ID   = <?php echo intval($mini_id ?? 7); ?>;
  const CSRF      = <?php echo json_encode($csrf); ?>;
  const DURATION  = <?php echo intval($mimeDuration); ?>;
  const TOTAL_GUESS = <?php echo count(array_filter($mimeurs, fn($m) => $m['id'] !== $playerId)); ?>;

  const splash  = document.getElementById('m7-splash');
  const gameDiv = document.getElementById('m7-game');
  const startBtn = document.getElementById('m7-start-btn');
  const form    = document.getElementById('m7-form');
  const submitBtn = document.getElementById('m7-submit-btn');
  const filledEl  = document.getElementById('m7-filled');

  // ── Splash → Game ──
  startBtn.addEventListener('click', () => {
    splash.style.display = 'none';
    gameDiv.style.display = 'flex';
  });

  // ── Live fill counter ──
  function updateFilled() {
    const inputs = form.querySelectorAll('.m7-input');
    let filled = 0;
    inputs.forEach(inp => { if (inp.value.trim() !== '') filled++; });
    filledEl.textContent = filled;
  }
  form.querySelectorAll('.m7-input').forEach(inp => {
    inp.addEventListener('input', () => {
      updateFilled();
      inp.classList.toggle('filled', inp.value.trim() !== '');
    });
  });
  updateFilled();

  // ── Reveal buttons with countdown ──
  document.querySelectorAll('.m7-reveal-btn').forEach(btn => {
    btn.addEventListener('click', function () {
      const idx      = this.dataset.index;
      const reveal   = document.getElementById('reveal-' + idx);
      const ttext    = document.getElementById('ttext-' + idx);
      const tbar     = document.getElementById('tbar-' + idx);
      let   left     = DURATION;

      this.disabled  = true;
      this.style.opacity = '.4';
      reveal.style.display = 'block';
      ttext.className = 'm7-timer-text normal';
      ttext.textContent = left + 's';
      tbar.style.width  = '100%';
      tbar.style.background = 'var(--teal)';

      const iv = setInterval(() => {
        left--;
        ttext.textContent = left + 's';
        tbar.style.width  = Math.max(0, left / DURATION * 100) + '%';

        if (left <= 15 && left > 7) {
          ttext.className    = 'm7-timer-text warn';
          tbar.style.background = 'var(--gold)';
        }
        if (left <= 7) {
          ttext.className    = 'm7-timer-text danger';
          tbar.style.background = 'var(--red2)';
        }
        if (left <= 0) {
          clearInterval(iv);
          reveal.style.display = 'none';
        }
      }, 1000);
    });
  });

  // ── Form submit → AJAX → redirect ──
  form.addEventListener('submit', function (e) {
    e.preventDefault();

    submitBtn.disabled = true;
    submitBtn.textContent = '⏳ Envoi…';

    const formData = new FormData(form);
    const answers = {};
    for (const [key, val] of formData.entries()) {
      if (key.startsWith('answers[')) {
        const idx = key.replace('answers[', '').replace(']', '');
        if (val.trim() !== '') answers[parseInt(idx, 10)] = val.trim();
      }
    }

    fetch('mini_7_submit.php', {
      method:  'POST',
      headers: { 'Content-Type': 'application/json' },
      credentials: 'same-origin',
      body: JSON.stringify({
        csrf:    CSRF,
        game_id: GAME_ID,
        answers: answers
      })
    })
    .then(r => r.json())
    .then(json => {
      if (json.ok) {
        window.location.href = 'mini_7_wait.php?game_id=' + GAME_ID;
      } else {
        alert('Erreur : ' + (json.error || 'inconnue'));
        submitBtn.disabled = false;
        submitBtn.textContent = '✅ Valider mes réponses';
      }
    })
    .catch(err => {
      console.error(err);
      alert('Erreur réseau. Réessaie.');
      submitBtn.disabled = false;
      submitBtn.textContent = '✅ Valider mes réponses';
    });
  });
})();
</script>