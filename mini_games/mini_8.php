<?php
// mini_games/mini_8.php — 🎯 Sniper de Couleurs (Effet Stroop)
// Contexte attendu : $pdo, $mini_id, $game_id, $_SESSION

if (empty($_SESSION['player_id'])) { echo "<p>Session invalide.</p>"; return; }
$playerId = (int)$_SESSION['player_id'];
$gameId = isset($game_id) && (int)$game_id !== 0 ? (int)$game_id : 25;
$csrf     = $_SESSION['csrf_token'] ?? '';
$miniId   = isset($mini_id) ? (int)$mini_id : 8;
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Space+Mono:wght@400;700&display=swap" rel="stylesheet">

<style>
:root {
  --neon:   #00ff88;
  --warn:   #ff3c5f;
  --dim:    #888;
  --text:   #f5f5f5;
  --card:   rgba(255,255,255,0.04);
  --border: rgba(255,255,255,0.08);
  --fh: 'Bebas Neue', sans-serif;
  --fm: 'Space Mono', monospace;
}
#m8 * { box-sizing: border-box; }
#m8 { display:flex; flex-direction:column; gap:0; font-family:var(--fm); }

/* ── SPLASH ── */
#m8-splash { display:flex; flex-direction:column; align-items:center; gap:18px; padding:8px 0; }
.s8-title {
  font-family:var(--fh); font-size:38px; letter-spacing:3px;
  color:var(--neon); text-shadow:0 0 30px rgba(0,255,136,.4);
  margin:0; text-align:center; line-height:1;
}
.s8-sub { font-size:13px; color:var(--dim); text-align:center; line-height:1.6; }

.s8-demo-wrap {
  display:flex; flex-direction:column; align-items:center; gap:10px;
  background:var(--card); border:1px solid var(--border);
  border-radius:16px; padding:18px 22px; width:100%; max-width:420px;
}
.s8-demo-label { font-size:11px; letter-spacing:2px; color:var(--dim); text-transform:uppercase; }
.s8-demo-word  { font-family:var(--fh); font-size:52px; letter-spacing:4px; line-height:1; }
.s8-demo-hint  { font-size:12px; color:var(--dim); text-align:center; }
.s8-demo-btns  { display:flex; gap:8px; flex-wrap:wrap; justify-content:center; }
.s8-demo-btn   {
  padding:9px 14px; border-radius:9px; border:2px solid transparent;
  font-family:var(--fh); font-size:17px; letter-spacing:1px;
  background:rgba(0,0,0,.35); cursor:default; text-shadow:0 0 8px currentColor;
}

/* 4 règles en grille 2x2 */
.s8-rules { display:grid; grid-template-columns:1fr 1fr; gap:9px; width:100%; max-width:420px; }
.s8-rule  { background:var(--card); border:1px solid var(--border); border-radius:10px; padding:12px; }
.s8-rule-icon { font-size:20px; margin-bottom:5px; }
.s8-rule-t { font-size:12px; font-weight:700; color:var(--text); margin-bottom:3px; }
.s8-rule-d { font-size:11px; color:var(--dim); line-height:1.5; }

.s8-score-table { width:100%; max-width:420px; background:var(--card); border:1px solid var(--border); border-radius:10px; padding:12px 16px; }
.s8-score-row { display:flex; justify-content:space-between; padding:4px 0; border-bottom:1px solid var(--border); font-size:12px; color:var(--dim); }
.s8-score-row:last-child { border-bottom:0; }
.s8-score-row strong { color:var(--neon); font-family:var(--fh); font-size:16px; letter-spacing:1px; }

.s8-start-btn {
  background:var(--neon); color:#0d0d0d; border:0; border-radius:12px;
  padding:16px 44px; font-family:var(--fh); font-size:22px; letter-spacing:2px;
  cursor:pointer; box-shadow:0 0 30px rgba(0,255,136,.35);
  transition:all .18s; width:100%; max-width:420px;
}
.s8-start-btn:hover { filter:brightness(1.1); transform:translateY(-2px); }

/* ── GAME ── */
#m8-game { display:none; flex-direction:column; align-items:center; gap:0; min-height:340px; }

.m8-hud { display:flex; justify-content:space-between; align-items:center; width:100%; padding:10px 4px 6px; }
.m8-hud-item { display:flex; flex-direction:column; align-items:center; gap:2px; }
.m8-hud-val { font-family:var(--fh); font-size:26px; letter-spacing:1px; color:var(--neon); line-height:1; transition:color .2s; }
.m8-hud-val.danger { color:var(--warn) !important; animation:hpulse .45s ease infinite alternate; }
@keyframes hpulse { from{opacity:1} to{opacity:.35} }
.m8-hud-lbl { font-size:9px; letter-spacing:2px; color:var(--dim); text-transform:uppercase; }

.m8-prog-bg { width:100%; height:4px; background:rgba(255,255,255,.06); border-radius:2px; overflow:hidden; margin-bottom:10px; }
.m8-prog-fill { height:100%; background:var(--neon); border-radius:2px; transition:width .1s linear; box-shadow:0 0 8px rgba(0,255,136,.5); }

.m8-stage { display:flex; flex-direction:column; align-items:center; width:100%; gap:14px; }
.m8-word-wrap {
  display:flex; align-items:center; justify-content:center;
  width:100%; padding:22px 14px; border-radius:16px;
  border:1px solid var(--border); min-height:130px;
  position:relative; overflow:hidden; transition:background .15s;
}
.m8-word {
  font-family:var(--fh); font-size:58px; letter-spacing:5px;
  line-height:1; text-align:center;
  text-shadow:0 0 24px currentColor; position:relative; z-index:1;
}
@keyframes word-in { from{transform:scale(.75);opacity:0} to{transform:scale(1);opacity:1} }
.m8-word.pop { animation:word-in .12s cubic-bezier(.2,1.5,.3,1) forwards; }
@keyframes shake-bad { 0%,100%{transform:translateX(0)} 20%{transform:translateX(-8px)} 60%{transform:translateX(8px)} }
.m8-word-wrap.bad { animation:shake-bad .25s ease; border-color:rgba(255,60,95,.5) !important; }
@keyframes flash-ok { 0%,100%{} 50%{box-shadow:inset 0 0 40px rgba(0,255,136,.15)} }
.m8-word-wrap.ok { animation:flash-ok .25s ease; }

.m8-colors { display:grid; grid-template-columns:1fr 1fr 1fr; gap:9px; width:100%; }
.m8-color-btn {
  padding:13px 6px; border:2px solid transparent; border-radius:11px;
  font-family:var(--fh); font-size:19px; letter-spacing:1.5px;
  cursor:pointer; transition:transform .1s, filter .1s;
  background:rgba(0,0,0,.3); -webkit-tap-highlight-color:transparent;
}
.m8-color-btn:hover  { transform:scale(1.06); filter:brightness(1.2); }
.m8-color-btn:active { transform:scale(.95); }

/* ── RESULT ── */
#m8-result { display:none; flex-direction:column; align-items:center; gap:16px; padding:8px 0; }
.m8-result-score {
  font-family:var(--fh); font-size:84px; letter-spacing:4px;
  color:var(--neon); text-shadow:0 0 40px rgba(0,255,136,.5); line-height:1;
}
.m8-result-lbl  { font-size:12px; letter-spacing:3px; color:var(--dim); text-transform:uppercase; }
.m8-result-time { font-family:var(--fh); font-size:18px; color:var(--text); letter-spacing:1px; text-align:center; line-height:1.6; }
.m8-result-detail { display:grid; grid-template-columns:1fr 1fr 1fr; gap:9px; width:100%; max-width:400px; }
.m8-stat { background:var(--card); border:1px solid var(--border); border-radius:10px; padding:11px; text-align:center; }
.m8-stat-val { font-family:var(--fh); font-size:26px; letter-spacing:1px; }
.m8-stat-lbl { font-size:10px; letter-spacing:1px; color:var(--dim); text-transform:uppercase; margin-top:3px; }

.m8-finish-btn {
  background:var(--neon); color:#0d0d0d; border:0; border-radius:10px;
  padding:14px 32px; font-family:var(--fh); font-size:20px; letter-spacing:2px;
  cursor:pointer; transition:all .18s; width:100%; max-width:360px;
  box-shadow:0 0 24px rgba(0,255,136,.3);
}
.m8-finish-btn:hover { filter:brightness(1.1); transform:translateY(-1px); }
.m8-finish-btn:disabled { opacity:.4; cursor:not-allowed; transform:none; filter:none; }
</style>

<div id="m8">

<!-- ════ SPLASH ════ -->
<div id="m8-splash">
  <div>
    <h2 class="s8-title">🎯 Sniper<br>de Couleurs</h2>
    <p class="s8-sub">Triple piège : le mot, l'encre ET le fond te mentent.<br>Clique sur la vraie couleur de l'encre !</p>
  </div>

  <div class="s8-demo-wrap">
    <div class="s8-demo-label">Exemple — quelle est la couleur de l'encre ?</div>
    <div style="padding:14px 20px;border-radius:10px;background:#3a9eff22;border:1px solid #3a9eff44">
      <div class="s8-demo-word" style="color:#ff3c5f">VERT</div>
    </div>
    <div class="s8-demo-hint">Fond bleu · Mot dit "VERT" · Encre <strong style="color:#ff3c5f">ROUGE</strong><br>👆 Bonne réponse : ROUGE</div>
    <div class="s8-demo-btns">
      <div class="s8-demo-btn" style="color:#ffd166;border-color:#ffd16644">JAUNE</div>
      <div class="s8-demo-btn" style="color:#ff3c5f;border-color:#ff3c5f88">VERT</div>
      <div class="s8-demo-btn" style="color:#3a9eff;border-color:#3a9eff44">ROUGE</div>
    </div>
    <div class="s8-demo-hint" style="color:var(--warn);font-size:11px">⚠️ Les boutons sont aussi en fausses couleurs — lis le LABEL, pas la couleur du texte !</div>
  </div>

  <!-- 4 règles en grille 2×2 -->
  <div class="s8-rules">
    <div class="s8-rule"><div class="s8-rule-icon">🎨</div><div class="s8-rule-t">Triple Stroop</div><div class="s8-rule-d">Mot ≠ encre ≠ fond ≠ boutons. Tout te ment en même temps !</div></div>
    <div class="s8-rule"><div class="s8-rule-icon">⚡</div><div class="s8-rule-t">60 mots</div><div class="s8-rule-d">Réponds le plus vite possible aux 60 mots enchaînés.</div></div>
    <div class="s8-rule"><div class="s8-rule-icon">❌</div><div class="s8-rule-t">Erreurs</div><div class="s8-rule-d">Chaque mauvais clic ajoute 4 secondes à ton temps.</div></div>
    <div class="s8-rule"><div class="s8-rule-icon">🏆</div><div class="s8-rule-t">30 pts max</div><div class="s8-rule-d">Sous 90s → 30 pts. Après : -1 pt toutes les 2s.</div></div>
  </div>

  <div class="s8-score-table">
    <div style="font-size:11px;letter-spacing:2px;color:var(--dim);text-transform:uppercase;margin-bottom:8px">Barème de points</div>
    <div class="s8-score-row"><span>Sous 90 sec</span><strong>30 pts</strong></div>
    <div class="s8-score-row"><span>90–92 sec</span><strong>29 pts</strong></div>
    <div class="s8-score-row"><span>+2 sec</span><strong>-1 pt</strong></div>
    <div class="s8-score-row"><span>Chaque erreur</span><strong>+4 sec ⚠</strong></div>
    <div class="s8-score-row"><span>Minimum</span><strong>1 pt</strong></div>
  </div>

  <button class="s8-start-btn" id="m8-start-btn">▶ DÉMARRER</button>
</div>

<!-- ════ GAME ════ -->
<div id="m8-game">
  <div class="m8-hud">
    <div class="m8-hud-item">
      <div class="m8-hud-val" id="m8-elapsed">0.0s</div>
      <div class="m8-hud-lbl">Temps</div>
    </div>
    <div class="m8-hud-item">
      <div class="m8-hud-val" id="m8-word-num">1/60</div>
      <div class="m8-hud-lbl">Mot</div>
    </div>
    <div class="m8-hud-item">
      <div class="m8-hud-val" id="m8-penalties">+0s</div>
      <div class="m8-hud-lbl">Pénalités</div>
    </div>
  </div>

  <div class="m8-prog-bg"><div class="m8-prog-fill" id="m8-prog" style="width:0%"></div></div>

  <div class="m8-stage">
    <div class="m8-word-wrap" id="m8-word-wrap">
      <div class="m8-word" id="m8-word">—</div>
    </div>
    <div class="m8-colors" id="m8-btns"></div>
  </div>
</div>

<!-- ════ RESULT ════ -->
<div id="m8-result">
  <div class="m8-result-lbl">Temps final</div>
  <div class="m8-result-time" id="m8-final-time">—</div>
  <div class="m8-result-score" id="m8-final-score">—</div>
  <div class="m8-result-lbl">points gagnés</div>
  <div class="m8-result-detail">
    <div class="m8-stat"><div class="m8-stat-val" id="m8-s-correct" style="color:var(--neon)">—</div><div class="m8-stat-lbl">Corrects</div></div>
    <div class="m8-stat"><div class="m8-stat-val" id="m8-s-errors"  style="color:var(--warn)">—</div><div class="m8-stat-lbl">Erreurs</div></div>
    <div class="m8-stat"><div class="m8-stat-val" id="m8-s-pct"     style="color:var(--text)">—</div><div class="m8-stat-lbl">Précision</div></div>
  </div>
  <button class="m8-finish-btn" id="m8-finish-btn">✅ TERMINER</button>
</div>

</div><!-- #m8 -->

<script>
(function(){
  const GAME_ID  = <?php echo intval($gameId); ?>;
  const PLAYER_ID= <?php echo intval($playerId); ?>;
  const MINI_ID  = <?php echo intval($miniId); ?>;
  const CSRF     = <?php echo json_encode($csrf); ?>;
  const TOTAL        = 60;
  const PENALTY_CLICK = 4;   // s par mauvais clic
  const BASE_SEC      = 90;  // seuil pour 30 pts
  const MAX_PTS       = 30;
  const SEC_PER_PT    = 2;   // -1 pt toutes les 2s au-delà de 90s

  const COLORS = [
    { label:'ROUGE',  css:'#ff3c5f', key:'rouge'  },
    { label:'VERT',   css:'#00ff88', key:'vert'   },
    { label:'BLEU',   css:'#3a9eff', key:'bleu'   },
    { label:'JAUNE',  css:'#ffd166', key:'jaune'  },
    { label:'ORANGE', css:'#ff8c42', key:'orange' },
    { label:'VIOLET', css:'#b97aff', key:'violet' },
  ];

  const BG_COLORS = [
    'rgba(255,60,95,.18)',   'rgba(0,255,136,.15)',  'rgba(58,158,255,.18)',
    'rgba(255,209,102,.16)', 'rgba(255,140,66,.17)', 'rgba(185,122,255,.16)',
  ];

  // ── Génération des mots ──
  function generateWords() {
    const words = [];
    for (let i = 0; i < TOTAL; i++) {
      const inkIdx  = Math.floor(Math.random() * COLORS.length);
      let   wordIdx = (inkIdx + 1 + Math.floor(Math.random() * (COLORS.length - 1))) % COLORS.length;
      let   bgIdx   = Math.floor(Math.random() * BG_COLORS.length);
      while (bgIdx === inkIdx) bgIdx = Math.floor(Math.random() * BG_COLORS.length);
      words.push({
        word:   COLORS[wordIdx].label,
        inkKey: COLORS[inkIdx].key,
        inkCss: COLORS[inkIdx].css,
        bg:     BG_COLORS[bgIdx],
      });
    }
    return words;
  }

  // ── Boutons Stroop : texte dans la mauvaise couleur ──
  function shuffleBtns() {
    document.querySelectorAll('.m8-color-btn').forEach(btn => {
      const ownCss = COLORS.find(c => c.key === btn.dataset.key).css;
      let fakeCss;
      do { fakeCss = COLORS[Math.floor(Math.random() * COLORS.length)].css; }
      while (fakeCss === ownCss);
      btn.style.color       = fakeCss;
      btn.style.borderColor = fakeCss + '55';
      btn.style.textShadow  = `0 0 10px ${fakeCss}`;
    });
  }

  // State
  let words = [], idx = 0, errors = 0, penaltySecs = 0;
  let startTime = 0, globalTimerInt = null;
  let wordAllowed = true, finished = false;
  let finalPayload = null;

  // DOM
  const splash    = document.getElementById('m8-splash');
  const gameDiv   = document.getElementById('m8-game');
  const resultDiv = document.getElementById('m8-result');
  const wordEl    = document.getElementById('m8-word');
  const wordWrap  = document.getElementById('m8-word-wrap');
  const btnsEl    = document.getElementById('m8-btns');
  const elapsedEl = document.getElementById('m8-elapsed');
  const wordNumEl = document.getElementById('m8-word-num');
  const penEl     = document.getElementById('m8-penalties');
  const progEl    = document.getElementById('m8-prog');
  const finishBtn = document.getElementById('m8-finish-btn');

  // ── Construire les 6 boutons ──
  COLORS.forEach(c => {
    const btn = document.createElement('button');
    btn.className   = 'm8-color-btn';
    btn.textContent = c.label;
    btn.dataset.key = c.key;
    btn.addEventListener('click', () => onAnswer(c.key));
    btnsEl.appendChild(btn);
  });

  // ── Réponse joueur ──
  function onAnswer(key) {
    if (finished || !wordAllowed) return;
    wordAllowed = false;

    const current = words[idx];
    const correct = key === current.inkKey;

    wordWrap.classList.remove('ok', 'bad');
    void wordWrap.offsetWidth;
    wordWrap.classList.add(correct ? 'ok' : 'bad');

    if (!correct) {
      errors++;
      penaltySecs += PENALTY_CLICK;
      penEl.textContent = '+' + penaltySecs + 's';
      penEl.classList.add('danger');
      setTimeout(() => penEl.classList.remove('danger'), 500);
    }

    idx++;
    if (idx >= TOTAL) finishGame();
    else setTimeout(showWord, correct ? 80 : 200);
  }

  // ── Afficher le mot courant ──
  function showWord() {
    if (finished) return;
    wordAllowed = true;
    const w = words[idx];

    wordEl.style.color = w.inkCss;
    wordEl.textContent = w.word;
    wordEl.classList.remove('pop');
    void wordEl.offsetWidth;
    wordEl.classList.add('pop');

    wordWrap.style.background = w.bg;
    wordWrap.classList.remove('ok', 'bad');

    shuffleBtns();

    wordNumEl.textContent = (idx + 1) + '/' + TOTAL;
    progEl.style.width    = (idx / TOTAL * 100) + '%';
  }

  // ── Timer global ──
  function startGlobalTimer() {
    startTime = performance.now();
    globalTimerInt = setInterval(() => {
      const elapsed = (performance.now() - startTime) / 1000;
      elapsedEl.textContent = elapsed.toFixed(1) + 's';
      if (elapsed > BASE_SEC) elapsedEl.classList.add('danger');
    }, 100);
  }

  // ── Calcul score ──
  function calcScore(totalSecs) {
    if (totalSecs <= BASE_SEC) return MAX_PTS;
    const extra = totalSecs - BASE_SEC;
    return Math.max(1, MAX_PTS - Math.floor(extra / SEC_PER_PT));
  }

  // ── Fin de partie : affiche résultats, ATTEND le clic Terminer ──
  function finishGame() {
    finished = true;
    clearInterval(globalTimerInt);
    wordWrap.style.background = 'transparent';

    const rawSecs   = (performance.now() - startTime) / 1000;
    const totalSecs = rawSecs + penaltySecs;
    const score     = calcScore(totalSecs);
    const correct   = TOTAL - errors;
    const pct       = Math.round(Math.max(0, correct) / TOTAL * 100);

    // Stocker le payload pour l'envoyer au clic du bouton
    finalPayload = { score, time_raw: +rawSecs.toFixed(2), time_total: +totalSecs.toFixed(2), errors, correct: Math.max(0, correct), accuracy: pct };

    gameDiv.style.display   = 'none';
    resultDiv.style.display = 'flex';

    document.getElementById('m8-final-time').textContent  =
      rawSecs.toFixed(2) + 's brut + ' + penaltySecs + 's pénalités = ' + totalSecs.toFixed(2) + 's';
    document.getElementById('m8-final-score').textContent = score;
    document.getElementById('m8-s-correct').textContent   = Math.max(0, correct);
    document.getElementById('m8-s-errors').textContent    = errors;
    document.getElementById('m8-s-pct').textContent       = pct + '%';
  }

  // ── Bouton Terminer : envoie le score et redirige ──
  finishBtn.addEventListener('click', () => {
    if (!finalPayload) return;
    finishBtn.disabled    = true;
    finishBtn.textContent = '⏳ Envoi…';

    const payload = {
      csrf: CSRF,
      mini_id: MINI_ID,
      game_id: GAME_ID,
      time_raw: finalPayload.time_raw,
      errors: finalPayload.errors,
      correct: finalPayload.correct,
      accuracy: finalPayload.accuracy
    };

    fetch('mini_8_submit.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    })
    .then(r => r.json())
    .then(json => {
      if (json?.ok) {
        // Si c'est une partie officielle avec game_id, aller à la page d'attente
        if (GAME_ID > 0) {
          window.location.href = 'mini_8_completion.php?game_id=' + GAME_ID;
        } else {
          window.location.href = 'home.php';
        }
      } else {
        alert('Erreur : ' + (json?.error || 'inconnue'));
        finishBtn.disabled = false;
        finishBtn.textContent = '✅ TERMINER';
      }
    })
    .catch(err => {
      console.error(err);
      alert('Erreur lors de l\'envoi');
      finishBtn.disabled = false;
      finishBtn.textContent = '✅ TERMINER';
    });
  });

  // ── Démarrer ──
  document.getElementById('m8-start-btn').addEventListener('click', () => {
    words = generateWords();
    idx = 0; errors = 0; penaltySecs = 0; finished = false; finalPayload = null;
    penEl.textContent = '+0s';
    elapsedEl.classList.remove('danger');
    penEl.classList.remove('danger');
    splash.style.display  = 'none';
    gameDiv.style.display = 'flex';
    showWord();
    startGlobalTimer();
  });

})();
</script>