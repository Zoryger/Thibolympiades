<?php
// mini_games/mini_3.php
// Poker menteur (Perudo) — 5 dés, faces 1..5 + "Perudo" (wild face).
// Ajouts: cooldown 20s entre chaque lancer, son de dés (WebAudio), vibration.
// Inclus par play_minigame.php (contexte : $mini_id, $game_id, $_SESSION, $pdo...).

if (!isset($_SESSION)) session_start();
$csrf = $_SESSION['csrf_token'] ?? '';
?>

<style>
  /* Mini styling scoped to this mini-game */
  #perudo-wrap {
    display: flex;
    flex-direction: column;
    gap: 12px;
  }

  .dice-row {
    display: flex;
    gap: 12px;
    align-items: center;
    justify-content: center;
    flex-wrap: wrap;
  }

  .die {
    width: 72px;
    height: 72px;
    border-radius: 12px;
    background: linear-gradient(180deg, #fff, #e9eef8);
    color: #102;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 28px;
    font-weight: 700;
    box-shadow: 0 8px 18px rgba(2, 6, 23, 0.45);
    transform-origin: center;
    transition: transform 600ms cubic-bezier(.2, .9, .32, 1), box-shadow 200ms;
    user-select: none;
  }

  @media (max-width: 480px) {
    .die {
      width: 56px;
      height: 56px;
      font-size: 20px;
    }
  }

  .die.face-perudo {
    background: linear-gradient(180deg, #ffd27a, #ffb84d);
    color: #2b0b00;
    font-size: 12px;
  }

  @media (max-width: 480px) {
    .die.face-perudo {
      font-size: 10px;
    }
  }

  .die.rolling {
    /* On garde tes 2750ms */
    animation: rollAnim 2750ms ease-in-out;
    /* On s'assure que la position finale correspond à la fin de l'anim */
    transform: rotateX(1440deg) rotateY(1440deg) scale(1);
  }

  @keyframes rollAnim {
    0% {
      transform: rotateX(0deg) rotateY(0deg) scale(1);
    }

    /* Au milieu, on lui donne déjà une énorme rotation pour simuler la vitesse */
    /* 50% {
      transform: rotateX(720deg) rotateY(1080deg) scale(1.1);
    } */

    /* Fin de l'animation : 1440deg = 4 tours complets */
    100% {
      transform: rotateX(1440deg) rotateY(1440deg) scale(1);
    }
  }

  .controls {
    display: flex;
    gap: 8px;
    justify-content: center;
    align-items: center;
    flex-wrap: wrap;
    margin-top: 6px;
  }

  .btn {
    padding: 10px 14px;
    border-radius: 10px;
    border: 0;
    background: linear-gradient(90deg, #7c5cff, #4cc0ff);
    color: #04102a;
    font-weight: 700;
    cursor: pointer;
  }

  .btn.ghost {
    background: transparent;
    border: 1px solid rgba(255, 255, 255, 0.06);
    color: inherit;
  }

  .small {
    padding: 6px 8px;
    border-radius: 8px;
    font-size: 14px;
  }

  .meta {
    text-align: center;
    color: rgba(230, 238, 248, 0.75);
    font-size: 14px;
    margin-top: 8px;
  }

  .result-list {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    justify-content: center;
    margin-top: 8px;
  }

  .pill {
    padding: 6px 10px;
    border-radius: 12px;
    background: rgba(255, 255, 255, 0.03);
    font-size: 14px
  }

  .legend {
    display: flex;
    gap: 10px;
    justify-content: center;
    margin-top: 8px;
    font-size: 13px;
    color: rgba(230, 238, 248, 0.7)
  }

  /* cooldown badge */
  .cooldown {
    font-weight: 700;
    color: #fff;
    background: rgba(255, 87, 87, 0.4);
    padding: 6px 10px;
    border-radius: 8px;
    animation: cooldownPulse 1s infinite;
  }

  @keyframes cooldownPulse {

    0%,
    100% {
      opacity: 1;
    }

    50% {
      opacity: 0.6;
    }
  }
</style>

<!-- AUDIO -->
<audio id="rollSound">
  <source src="../media/musique/des.mp3" type="audio/mpeg">
</audio>
<audio id="loseSound">
  <source src="../media/musique/ohh.mp3" type="audio/mpeg">
</audio>

<div id="perudo-wrap">
  <h3>Poker menteur — Perudo 🎲</h3>

  <div class="dice-row" id="dice-row"></div>

  <div class="controls">
    <div class="pill" id="dice-left">Dés restants : 5</div> <!-- ★ AJOUT -->
    <div class="pill" id="roll-count">Dernier lancer : —</div>
    <div class="pill" id="perudo-time">Temps : 00:00</div>
  </div>

  <div class="controls">
    <button id="perudo-roll" class="btn">Lancer les dés</button>
    <div id="cooldown-badge" class="cooldown" style="display:none"></div>

    <!-- ★ AJOUT -->
    <button id="perudo-lose-die" class="btn ghost small">
      ❌ Perdu la manche (−1 dé)
    </button>

    <button id="perudo-finish" class="btn ghost small" disabled>Terminer</button>
  </div>

  <div id="perudo-feedback" style="text-align:center;margin-top:8px"></div>
</div>

<script>
  (function() {

    /* ================= CONFIG ================= */
    let diceCount = 5; // ★ MODIFIÉ (avant const)
    const minDice = 1; // ★ AJOUT
    const cooldownMs = 20000;

    const faceMap = {
      1: '1',
      2: '2',
      3: '3',
      4: '4',
      5: '5',
      6: 'Perudo'
    };

    /* ================= DOM ================= */
    const row = document.getElementById('dice-row');
    const rollBtn = document.getElementById('perudo-roll');
    const finishBtn = document.getElementById('perudo-finish');
    const loseDieBtn = document.getElementById('perudo-lose-die'); // ★ AJOUT
    const rollCountEl = document.getElementById('roll-count');
    const diceLeftEl = document.getElementById('dice-left'); // ★ AJOUT
    const feedback = document.getElementById('perudo-feedback');
    const timeEl = document.getElementById('perudo-time');
    const cooldownBadge = document.getElementById('cooldown-badge');

    let diceEls = []; // ★ MODIFIÉ
    let lastValues = [];
    let rollNumber = 0;
    let rolling = false;
    let cooldownEnd = 0;
    let startTs = null;
    let timerInterval = null;

    /* ================= UI ================= */
    function updateDiceUI() { // ★ AJOUT
      row.innerHTML = '';
      diceEls = [];

      for (let i = 0; i < diceCount; i++) {
        const d = document.createElement('div');
        d.className = 'die';
        d.textContent = '—';
        row.appendChild(d);
        diceEls.push(d);
      }
      diceLeftEl.textContent = `Dés restants : ${diceCount}`;
    }

    function randomRoll() {
      return Math.floor(Math.random() * 6) + 1;
    }

    function renderValues(values) {
      values.forEach((v, i) => {
        const el = diceEls[i];
        el.textContent = v === 6 ? '★' : v;
        el.classList.toggle('face-perudo', v === 6);
      });
      rollCountEl.textContent = 'Dernier lancer : #' + rollNumber;
    }

    function startTimer() {
      startTs = Date.now();
      timerInterval = setInterval(() => {
        const s = Math.floor((Date.now() - startTs) / 1000);
        timeEl.textContent =
          'Temps : ' +
          String(Math.floor(s / 60)).padStart(2, '0') + ':' +
          String(s % 60).padStart(2, '0');
      }, 500);
    }

    /* ================= GAME ================= */
    function doRoll() {
      if (rolling || Date.now() < cooldownEnd) return;

      rolling = true;
      rollNumber++;
      rollBtn.disabled = true;
      loseDieBtn.disabled = true;

      if (!startTs) startTimer();

      // Jouer le son des dés
      const rollSound = document.getElementById('rollSound');
      if (rollSound) {
        rollSound.currentTime = 0;
        rollSound.play().catch(err => console.log('Erreur lecture son des:', err));
      }

      diceEls.forEach(d => d.classList.add('rolling'));

      setTimeout(() => {
        lastValues = Array.from({
          length: diceCount
        }, randomRoll);
        renderValues(lastValues);
        diceEls.forEach(d => d.classList.remove('rolling'));

        feedback.textContent = 'Résultat : ' + lastValues.map(v => faceMap[v]).join(' • ');
        finishBtn.disabled = false;
        rolling = false;

        cooldownEnd = Date.now() + cooldownMs;
        cooldownBadge.style.display = 'inline-block';
        feedback.textContent = '⏱️ Cooldown 20s avant prochain lancer...';

        const cd = setInterval(() => {
          const r = Math.ceil((cooldownEnd - Date.now()) / 1000);
          cooldownBadge.textContent = r + 's';
          if (r <= 0) {
            clearInterval(cd);
            cooldownBadge.style.display = 'none';
            rollBtn.disabled = false;
            loseDieBtn.disabled = false;
            feedback.textContent = '✅ Cooldown terminé, tu peux relancer !';
          }
        }, 200);

      }, 2750);
    }

    function loseDie() { // ★ AJOUT
      if (diceCount <= minDice) {
        feedback.textContent = '⚠️ La partie est terminé, tu as perdu !';
        return;
      }
      diceCount--;
      updateDiceUI();
      feedback.textContent = `❌ Manche perdue → ${diceCount} dé(s) pour la suite`;
      // Jouer le son de perte
      const loseSound = document.getElementById('loseSound');
      if (loseSound) {
        loseSound.currentTime = 0;
        loseSound.play().catch(err => console.log('Erreur lecture son perte:', err));
      }
    }

    function finishGame() {
      // Bug fix: Validate that at least one roll has occurred
      if (rollNumber === 0) {
        feedback.textContent = '⚠️ Tu dois lancer les dés au moins une fois avant de terminer !';
        return;
      }

      clearInterval(timerInterval);
      if (window.reportMinigameResult) {
        window.reportMinigameResult({
          dice: lastValues,
          dice_left: diceCount,
          rolls: rollNumber,
          time_ms: Date.now() - startTs
        });
      }
    }

    /* ================= EVENTS ================= */
    rollBtn.onclick = doRoll;
    loseDieBtn.onclick = loseDie; // ★ AJOUT
    finishBtn.onclick = finishGame;

    /* ================= INIT ================= */
    updateDiceUI(); // ★ AJOUT
    finishBtn.disabled = true;

  })();
</script>