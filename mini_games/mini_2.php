<?php

// mini_games/mini_2.php - Blind test (version décompte 7 min + essais illimités + nav prev/next)
// Doit être inclus par play_minigame.php qui initialise : $pdo, $mini_id, $game_id, $_SESSION, etc.

if (!isset($pdo) || !isset($mini_id)) {
  echo "<div class='alert'>Contexte invalide pour le mini-jeu.</div>";
  return;
}

// Récupérer tous les extraits pour ce mini_id, ordonnés par excerpt_num
$excerptsStmt = $pdo->prepare('SELECT excerpt_num, title, file_path, catego FROM blind_excerpts WHERE mini_id = ? ORDER BY excerpt_num ASC');
$excerptsStmt->execute([$mini_id]);
$excerpts = $excerptsStmt->fetchAll();

if (!$excerpts) {
  echo "<div class='alert'>Aucun extrait trouvé pour ce mini-jeu.</div>";
  return;
}

// Build JSON array for JS
$jsExcerpts = [];
foreach ($excerpts as $row) {
  $jsExcerpts[] = [
    'excerpt_num' => (int)$row['excerpt_num'],
    'title' => $row['title'],
    'file' => $row['file_path'],
    'category'    => $row['catego'] ?? ''
  ];
}
// Mélanger aléatoirement l'ordre des extraits
shuffle($jsExcerpts);

$csrf = $_SESSION['csrf_token'] ?? '';
$game_id = isset($_GET["game_id"]) ? $_GET["game_id"] : null;
?>

<div id="blind-container">
  <div style="display:flex;gap:12px;align-items:flex-start;flex-wrap:wrap">
    <div style="flex:1;width:100%;">
      <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;font-size:12px;">
        <div>
          <div style="font-size:12px;color:rgba(230,238,248,0.85); width:max-content;">
            Extrait <span id="current-index">1</span> / <?php echo count($jsExcerpts); ?>
          </div>
          <div style="margin-top:8px;color:rgba(255,187,0,0.9);font-size:12px;">
            <strong>Catégorie:</strong> <span class='catego'>—</span>
          </div>
          <div style="font-size:12px;color:rgba(230,238,248,0.7);margin-top:6px;display:none;" id="excerpt-title"></div>
        </div>
        <div style="text-align:center;">
          <div style="font-size:12px;color:rgba(230,238,248,0.7)">Temps restant</div>
          <div id="timer" style="font-weight:700;font-size:16px;margin-top:7px;">15:00</div>
        </div>
      </div>
      <center><button id="start-btn" class="btn" style="margin-left:8px">Démarrer</button></center>

      <div id="contenue" style="display:none;margin-top:10px;">
        <audio id="audio-player" controls preload="auto" style="width:100%;margin-top:8px;min-height:44px">
          <source id="audio-source" src="" type="audio/mpeg">
          Ton navigateur ne supporte pas la balise audio.
        </audio>

        <div style="margin-top:8px">
          <input id="answer-input" type="text" placeholder="Entrez le titre ici..." style="width:100%;padding:10px;border-radius:8px;border:1px solid rgba(255,255,255,0.06);background:transparent;color:inherit" disabled>
        </div>

        <div style="margin-top:8px;display:flex;gap:8px;flex-wrap:wrap;align-items:center">
          <button id="submit-answer" class="btn" disabled>Soumettre</button>
          <button style='display:none;' id="skip-btn" class="btn ghost" disabled>Passer</button>
          <button id="finish-btn" class="btn ghost" disabled>Terminer et envoyer score</button>

          <!-- Navigation -->
          <div style="margin-left:auto;display:flex;gap:8px;align-items:center">
            <button id="prev-btn" class="btn ghost small">Précédent</button>
            <button id="next-btn" class="btn ghost small">Suivant</button>
          </div>
        </div>

        <div id="feedback" style="margin-top:10px;font-size:14px;color:rgba(255,220,200,0.95)"></div>
      </div>
    </div>

    <aside style="width:320px;min-width:190px">
      <div style="font-size:14px;margin-bottom:8px">Statut réponses</div>
      <div id="status-list" style="max-height:520px;overflow:auto;border-radius:8px;padding:8px;background:rgba(255,255,255,0.02)">
        <!-- rempli en JS -->
      </div>
    </aside>
  </div>
</div>

<style>
  @keyframes pulse {

    0%,
    100% {
      opacity: 1;
    }

    50% {
      opacity: 0.4;
    }
  }

  #audio-player {
    width: 100%;
    margin-top: 8px;
    min-height: 44px;
  }

  @media (max-width: 480px) {
    #audio-player {
      min-height: 50px;
      /* Bigger for thumbs */
    }
  }

  @media (max-width: 720px) {
    #blind-container>div {
      flex-direction: column;
    }

    /* #blind-container>div>div:first-child {
      flex: 1;
      min-width: 280px;
    } */

    #blind-container aside {
      width: 100% !important;
      min-width: 100% !important;
      order: -1;
      /* Move sidebar ABOVE on mobile */
      max-height: 300px;
      overflow-y: auto;
      margin-bottom: 12px;
    }
  }
</style>

<script>
  (function() {

    const excerpts = <?php echo json_encode($jsExcerpts, JSON_UNESCAPED_UNICODE); ?>;
    const miniId = <?php echo intval($mini_id); ?>;
    const gameId = <?php echo ($game_id !== null ? (int)$game_id : 'null'); ?>;
    const csrf = <?php echo json_encode($csrf); ?>;

    // DOM
    const audio = document.getElementById('audio-player');
    const audioSrc = document.getElementById('audio-source');
    const curIdxEl = document.getElementById('current-index');
    const excerptTitleEl = document.getElementById('excerpt-title');
    const answerInput = document.getElementById('answer-input');
    const submitBtn = document.getElementById('submit-answer');
    const skipBtn = document.getElementById('skip-btn');
    const finishBtn = document.getElementById('finish-btn');
    const startBtn = document.getElementById('start-btn');
    const timerEl = document.getElementById('timer');
    const statusList = document.getElementById('status-list');
    const feedback = document.getElementById('feedback');
    const ctn = document.getElementById("contenue");
    const prevBtn = document.getElementById('prev-btn');
    const nextBtn = document.getElementById('next-btn');
    const categoSpan = document.querySelector('.catego');

    // State
    let idx = 0;
    const myAnswers = {}; // excerpt_num -> { answer, is_correct, position, response_ms }
    let started = false;
    const totalMsAllowed = 15 * 60 * 1000; // 15 minutes in ms
    let countdownEndTs = null;
    let countdownInterval = null;

    // utils
    function msToMMSS(ms) {
      if (ms < 0) ms = 0;
      const s = Math.floor(ms / 1000);
      const m = Math.floor(s / 60);
      const ss = s % 60;
      return String(m).padStart(2, '0') + ':' + String(ss).padStart(2, '0');
    }

    function updateTimer() {
      if (!started || !countdownEndTs) return;
      const remaining = countdownEndTs - Date.now();
      timerEl.textContent = msToMMSS(remaining);

      // Couleur selon temps restant
      if (remaining <= 90 * 1000) {
        timerEl.style.color = '#ff5454ff'; // rouge < 1 min
        timerEl.style.animation = 'pulse 0.8s ease-in-out infinite';
      } else if (remaining <= 5 * 60 * 1000) {
        timerEl.style.color = '#e2873cff'; // orange < 5 min
        timerEl.style.animation = '';
      } else {
        timerEl.style.color = '';
        timerEl.style.animation = '';
      }

      if (remaining <= 0) {
        // time's up
        clearInterval(countdownInterval);
        timerEl.textContent = '00:00';
        finishGame(true); // auto finish
      }
    }

    // UI helpers
    function setControlsEnabled(enabled) {
      answerInput.disabled = !enabled;
      submitBtn.disabled = !enabled;
      skipBtn.disabled = !enabled;
      // finishBtn est géré séparément pour rester toujours accessible après démarrage
      if (!enabled) {
        finishBtn.disabled = true;
      }
      // Si enabled, on ne change que si started (voir updateFinishBtnState)
    }

    function updateFinishBtnState() {
      // Le bouton "Terminer et envoyer" doit être actif dès que le jeu a commencé
      finishBtn.disabled = !started;
    }

    function appendStatusLine(text) {
      const div = document.createElement('div');
      div.style.padding = '6px';
      div.style.borderBottom = '1px solid rgba(255,255,255,0.02)';
      div.textContent = text;
      statusList.prepend(div);
    }

    function refreshStatusList() {
      const correct = Object.values(myAnswers).filter(a => a.is_correct).length;
      const answered = Object.keys(myAnswers).length;
      const pct = Math.round((correct / excerpts.length) * 100);

      statusList.innerHTML = `
    <div style="margin-bottom:8px;font-size:12px;color:rgba(230,238,248,0.7)">
      ✅ ${correct}/${excerpts.length} trouvés
      <div style="margin-top:4px;height:4px;background:rgba(255,255,255,0.08);border-radius:2px">
        <div style="width:${pct}%;height:100%;background:#4ade80;border-radius:2px;transition:width .3s"></div>
      </div>
    </div>`;
      for (let j = 0; j < excerpts.length; j++) {
        const en = excerpts[j].excerpt_num;
        const s = myAnswers[en];
        const row = document.createElement('div');
        row.style.display = 'flex';
        row.style.justifyContent = 'space-between';
        row.style.padding = '6px 4px';
        row.style.alignItems = 'center';
        const left = document.createElement('div');
        left.textContent = 'Extrait ' + en;
        const right = document.createElement('div');
        right.style.fontSize = '13px';
        right.style.color = 'rgba(230,238,248,0.75)';
        row.style.background = (j === idx) ? 'rgba(255,255,255,0.06)' : ''; // 3. EXTRAIT ACTIF
        row.style.borderRadius = '6px';
        row.style.cursor = 'pointer';
        row.title = 'Aller à cet extrait';
        row.addEventListener('click', function() {
          if (started) loadIndex(j);
        });

        // Bordure gauche pour l'extrait actif (plus visible que le fond)
        if (j === idx) {
          row.style.background = 'rgba(255,255,255,0.06)';
          row.style.borderLeft = '3px solid rgba(255,187,0,0.7)';
          row.style.paddingLeft = '5px';
        } else {
          row.style.borderLeft = '3px solid transparent';
          row.style.paddingLeft = '5px';
        }
        if (s) {
          right.textContent = (s.is_correct ? '✅' : '✖') + (s.position ? (' • #' + s.position) : '') + (s.answer ? (' • ' + s.answer) : '');
        } else {
          right.textContent = '—';
        }
        row.appendChild(left);
        row.appendChild(right);
        statusList.appendChild(row);
      }
    }

    function updateCategoryDisplay(e) {
      // e : l'objet excerpt courant (optionnel)
      let cat = '';
      if (e && typeof e.category !== 'undefined' && e.category !== null && e.category !== '') {
        cat = String(e.category).trim();
      }

      if (!cat) cat = '—'; // valeur par défaut
      if (categoSpan) categoSpan.textContent = cat;
    }

    function loadIndex(i) {
      if (i < 0 || i >= excerpts.length) return;
      idx = i;
      const e = excerpts[idx];
      const excerpt_num = e.excerpt_num;

      curIdxEl.textContent = (idx + 1);
      excerptTitleEl.textContent = e.title ? e.title : '';
      audioSrc.src = e.file;
      audio.load();
      feedback.textContent = '';
      refreshStatusList();
      updateCategoryDisplay(e);

      // si on a déjà une réponse pour cet extrait et qu'elle est correcte,
      // on désactive l'input et le bouton de soumission
      const stored = myAnswers[excerpt_num];
      if (stored && stored.is_correct) {
        // afficher la réponse enregistrée (si disponible) et bloquer saisie
        answerInput.value = stored.answer || '';
        answerInput.disabled = true;
        submitBtn.disabled = true;
        skipBtn.disabled = true;
        updateFinishBtnState(); // finishBtn reste actif si started
        // indiquer visuellement que c'est verrouillé (optionnel)
        feedback.textContent = 'Extrait déjà trouvé — modification désactivée.';
      } else {
        // pas (encore) correct : remet l'input à zéro (si on veut) et activer/désactiver selon started
        answerInput.value = '';
        feedback.textContent = '';
        if (started) {
          setControlsEnabled(true);
          updateFinishBtnState();
          try {
            answerInput.focus();
          } catch (err) {}
        } else {
          setControlsEnabled(false);
        }
      }
    }

    // Start: set countdown end timestamp and enable controls, show UI
    startBtn.addEventListener('click', function() {
      if (started) return;
      started = true;
      countdownEndTs = Date.now() + totalMsAllowed;
      // update immediately and every 250ms
      updateTimer();
      countdownInterval = setInterval(updateTimer, 250);
      setControlsEnabled(true);
      updateFinishBtnState(); // Activer le bouton Terminer
      startBtn.disabled = true;
      startBtn.textContent = 'En cours';
      ctn.style.display = 'block';
      loadIndex(idx);
      // try autoplay (may be blocked)
      // audio.play().catch(()=>{});
    });

    // submit per-excerpt (essais illimités)
    async function submitAnswer(goNext = true) {
      if (!started) {
        alert('Démarre d\'abord le décompte en cliquant sur "Démarrer".');
        return;
      }
      const e = excerpts[idx];
      const excerpt_num = e.excerpt_num;
      const answer = answerInput.value.trim();

      if (answer === '') {
        if (!confirm('Répondre vide — confirmer ?')) {
          return;
        }
      }

      // disable controls while pending
      setControlsEnabled(false);
      feedback.textContent = 'Envoi de la réponse ...';

      const payload = {
        csrf: csrf,
        mini_id: miniId,
        game_id: gameId,
        excerpt_num: excerpt_num,
        answer_text: answer,
        response_ms: Date.now()
      };

      try {
        const resp = await fetch('mini_2_submit.php', {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json'
          },
          body: JSON.stringify(payload)
        });

        let json = null;
        try {
          json = await resp.json();
        } catch (err) {
          throw new Error('Réponse serveur invalide');
        }

        if (!json.ok) {
          throw new Error(json.error || 'Erreur serveur');
        }

        // store local result (overwrite previous attempts for same excerpt)
        myAnswers[excerpt_num] = {
          answer: answer,
          is_correct: !!json.is_correct,
          position: json.position || null,
          response_ms: payload.response_ms
        };

        if (json.is_correct) {
          // store local result (overwrite previous attempts for same excerpt)
          myAnswers[excerpt_num] = {
            answer: answer,
            is_correct: !!json.is_correct,
            position: json.position || null,
            response_ms: payload.response_ms
          };

          appendStatusLine('Extrait ' + excerpt_num + ' — ✅ Correct ! Rang: ' + (json.position || '?'));
          feedback.textContent = 'Correct — passage au morceau suivant.';
          refreshStatusList();

          // verrouille la saisie pour cet extrait immédiatement
          answerInput.disabled = true;
          submitBtn.disabled = true;
          skipBtn.disabled = true;
          updateFinishBtnState(); // S'assurer que le bouton "Terminer" reste actif

          if (goNext) {
            setTimeout(() => {
              if (idx < excerpts.length - 1) {
                loadIndex(idx + 1);
              } else {
                // On est à la dernière musique, verrouiller l'état
                updateFinishBtnState();
              }
            }, 450);
          }
        } else {
          // incorrect but unlimited attempts allowed
          appendStatusLine('Extrait ' + excerpt_num + ' — ✖ incorrect (réessaye)');
          feedback.textContent = 'Incorrect — réessaie autant que nécessaire.';
          refreshStatusList();
          setControlsEnabled(true);
          updateFinishBtnState();
          try {
            answerInput.focus();
          } catch (err) {}
        }

      } catch (err) {
        console.error(err);
        alert('Erreur réseau ou serveur : ' + (err.message || err));
        feedback.textContent = '';
        setControlsEnabled(true);
      }
    }

    submitBtn.addEventListener('click', function() {
      submitAnswer(true);
    });

    // skip: mark as skipped (counts as failed) and goto next
    skipBtn.addEventListener('click', function() {
      const e = excerpts[idx];
      const excerpt_num = e.excerpt_num;
      myAnswers[excerpt_num] = {
        answer: null,
        is_correct: false,
        position: null,
        response_ms: Date.now()
      };
      appendStatusLine('Extrait ' + excerpt_num + ' — Passé (considéré échoué)');
      refreshStatusList();
      if (idx < excerpts.length - 1) {
        loadIndex(idx + 1);
      } else {
        finishGame(true);
      }
    });

    // Navigation
    prevBtn.addEventListener('click', function() {
      if (idx > 0) {
        loadIndex(idx - 1);
      }
    });
    nextBtn.addEventListener('click', function() {
      if (idx < excerpts.length - 1) {
        loadIndex(idx + 1);
      } else {
        // at end -> offer finish
        if (confirm('Fin des extraits. Souhaites-tu terminer maintenant ?')) finishGame(true);
      }
    });

    // finish button triggers finalization
    function finishGame(skipConfirm = false) {
      if (!skipConfirm) {
        const correct2 = Object.values(myAnswers).filter(a => a.is_correct).length;
        const total = excerpts.length;
        const remaining = excerpts.length - Object.keys(myAnswers).length;
        const msg = `Terminer la partie ?\n\n✅ Trouvés : ${correct2}/${total}\n❓ Non répondus : ${remaining}\n\nTon score sera envoyé définitivement.`;
        if (!confirm(msg)) return;
      }
      // avoid double finish
      if (!started && countdownInterval === null) {
        // Allow finish even if never started? We'll still compute results.
      }
      // stop countdown
      if (countdownInterval) {
        clearInterval(countdownInterval);
        countdownInterval = null;
      }
      // compute totals
      const totalMs = countdownEndTs ?
        Math.max(0, ((started ? Date.now() : countdownEndTs) - (countdownEndTs - totalMsAllowed))) :
        0;

      const totalSec = Math.floor(totalMs / 1000);

      // compute correct count
      let correct = 0;
      const answersArr = [];
      for (let i = 0; i < excerpts.length; i++) {
        const en = excerpts[i].excerpt_num;
        const s = myAnswers[en] || {
          answer: null,
          is_correct: false,
          position: null
        };
        if (s.is_correct) correct++;
        answersArr.push({
          excerpt_num: en,
          answer: s.answer || null,
          is_correct: !!s.is_correct,
          position: s.position || null,
          response_ms: s.response_ms || null
        });
      }

      // disable UI
      setControlsEnabled(false);
      updateFinishBtnState(); // Désactiver finishBtn pendant l'envoi
      feedback.textContent = 'Envoi du score...';
      startBtn.disabled = true;
      prevBtn.disabled = true;
      nextBtn.disabled = true;

      // call global reporter (play_minigame.php will record in game_results and redirect)
      if (window.reportMinigameResult) {
        window.reportMinigameResult({
          score: correct,
          total: excerpts.length,
          time_seconds: totalSec,
          details: answersArr
        });
      } else {
        alert('Impossible d\'envoyer le résultat : fonction report indisponible.');
      }
    }

    finishBtn.addEventListener('click', () => finishGame(false));

    // Enter key submits (when started and input focused)
    answerInput.addEventListener('keydown', function(e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        submitAnswer(true);
      }
    });

    // Initial UI state
    setControlsEnabled(false);
    updateFinishBtnState(); // Assurer que finishBtn est désactivé au départ
    timerEl.textContent = msToMMSS(totalMsAllowed);
    loadIndex(0);

  })();
</script>