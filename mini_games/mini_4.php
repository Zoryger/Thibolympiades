<?php
// mini_games/mini_4.php
// "Vote pour celui qui..." mini-game
// Inclus par play_minigame.php : $pdo, $mini_id, $game_id, $_SESSION existent.

if (!isset($pdo) || !isset($mini_id)) {
    echo "<div class='alert'>Contexte invalide pour le mini-jeu.</div>";
    return;
}
$gameId = !empty($game_id) ? (int)$game_id : 25;
// Récupérer les joueurs de la partie (si play_minigame fournit $game_id on peut extraire player_ids)
$players = [];
$playerIds = []; // Initialisation pour utilisation ultérieure
if (!empty($game_id)) {
    // Récupérer les IDs des joueurs de la partie
    $gstmt = $pdo->prepare('SELECT player_ids FROM games WHERE id = ? LIMIT 1');
    $gstmt->execute([$game_id]);
    $grow = $gstmt->fetch();
    if ($grow) {
        $rawPlayerIds = $grow['player_ids'] ?? '';

        // Tenter de décoder JSON
        $decoded = json_decode($rawPlayerIds, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $playerIds = array_map('intval', $decoded);
        } else {
            // Fallback CSV/string split
            $parts = preg_split('/\s*,\s*/', $rawPlayerIds);
            $playerIds = array_map('intval', array_filter($parts, function ($v) {
                return $v !== '';
            }));
        }

        if (count($playerIds) > 0) {
            // Créer des placeholders pour la requête IN
            $ph = implode(',', array_fill(0, count($playerIds), '?'));
            // L'ordre de tri est important pour respecter l'ordre de la partie
            $pstmt = $pdo->prepare("SELECT id, first_name, last_name FROM players WHERE id IN ($ph) ORDER BY FIELD(id," . implode(',', $playerIds) . ")");
            $pstmt->execute($playerIds);
            $players = $pstmt->fetchAll();
        }
    }
}

// Fallback: si aucun joueur trouvé (mode dev ou erreur)
if (empty($players)) {
    // On utilise BETWEEN 30 AND 35 pour inclure 30 et 35
    $players = $pdo->query('SELECT id, first_name, last_name FROM players WHERE id BETWEEN 30 AND 35 ORDER BY id ASC')->fetchAll();

    // En mode dev, on ne peut pas garantir $playerIds, donc on le remplit
    if (empty($playerIds)) {
        $playerIds = array_column($players, 'id');
    }
}

// Récupérer les phrases pour ce mini
$phrasesStmt = $pdo->prepare('SELECT id, text FROM vote_phrases WHERE mini_id = ? ORDER BY id ASC');
$phrasesStmt->execute([$mini_id]);
$phrases = $phrasesStmt->fetchAll();
if (!$phrases) {
    echo "<div class='alert'>Aucune phrase de vote trouvée pour ce mini-jeu.</div>";
    return;
}

$csrf = $_SESSION['csrf_token'] ?? '';
$totalPlayers = count($playerIds); // Nombre total de joueurs dans la partie
?>

<style>
    /* styles scoped */
    .vote-wrap {
        display: flex;
        flex-direction: column;
        gap: 12px;
    }

    .vote-phrase {
        background: rgba(255, 255, 255, 0.02);
        padding: 12px;
        border-radius: 10px
    }

    .players-grid {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-top: 8px
    }

    .player-card {
        padding: 5px;
        border-radius: 10px;
        background: rgba(255, 255, 255, 0.03);
        cursor: pointer;
        min-width: 120px;
        text-align: center;
        flex: 1 1 auto;
        min-height: 50px;
        display: flex;
        flex-direction: column;
        justify-content: center;
        font-size: 14px;
    }

    @media (max-width: 480px) {
        .player-card {
            min-width: 80px;
            font-size: 12px;
            padding: 4px;
        }
    }

    @media (max-width: 360px) {
        .player-card {
            min-width: 70px;
            font-size: 11px;
            padding: 3px;
        }
    }

    .player-card.selected {
        outline: 2px solid rgba(124, 92, 255, 0.85);
        background: linear-gradient(90deg, rgba(124, 92, 255, 0.08), rgba(76, 192, 255, 0.04));
    }

    .player-card.submitting {
        animation: submitPulse 0.5s ease;
    }

    @keyframes submitPulse {
        0% {
            transform: scale(1);
        }

        50% {
            transform: scale(1.05);
        }

        100% {
            transform: scale(1);
        }
    }

    .controls {
        display: flex;
        gap: 8px;
        justify-content: center;
        margin-top: 12px;
    }

    .small {
        padding: 6px 8px;
        border-radius: 8px;
        font-size: 14px;
    }

    .btn {
        padding: 10px 12px;
        border-radius: 10px;
        border: 0;
        background: linear-gradient(90deg, #7c5cff, #4cc0ff);
        color: #04102a;
        font-weight: 600;
        cursor: pointer
    }

    .btn.ghost {
        background: transparent;
        border: 1px solid rgba(255, 255, 255, 0.06);
        color: inherit
    }

    .btn:disabled {
        opacity: 0.5;
        cursor: not-allowed;
    }

    .summary {
        margin-top: 12px;
        background: rgba(255, 255, 255, 0.02);
        padding: 10px;
        border-radius: 8px
    }

    .summary-item {
        border-left: 4px solid rgba(124, 92, 255, 0.3);
        background: linear-gradient(90deg, rgba(124, 92, 255, 0.05), transparent);
        padding: 12px;
        margin-bottom: 12px;
        border-radius: 8px;
        word-break: break-word;
    }

    .summary-item.winner-found {
        border-left-color: rgba(76, 192, 255, 0.6);
        background: linear-gradient(90deg, rgba(76, 192, 255, 0.08), transparent);
    }

    @media (max-width: 480px) {
        .summary-item {
            padding: 10px;
            margin-bottom: 10px;
            font-size: 13px;
        }
    }

    .summary-phrase {
        font-size: 15px;
        font-weight: 700;
        margin-bottom: 8px;
        color: rgba(230, 238, 248, 0.95);
    }

    .summary-winners {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin: 8px 0;
        align-items: center;
    }

    .summary-winners-label {
        font-size: 12px;
        color: rgba(76, 192, 255, 0.8);
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .score-chip {
        display: inline-block;
        padding: 6px 10px;
        border-radius: 8px;
        background: linear-gradient(90deg, rgba(76, 192, 255, 0.15), rgba(124, 92, 255, 0.1));
        border: 1px solid rgba(76, 192, 255, 0.3);
        margin: 0;
        font-weight: 600;
        color: rgba(230, 238, 248, 0.9);
        font-size: 12px;
    }

    .my-vote-section {
        margin-top: 10px;
        padding: 8px;
        border-radius: 6px;
        background: rgba(255, 255, 255, 0.02);
    }

    .my-vote-label {
        font-size: 12px;
        font-weight: 600;
        color: rgba(230, 238, 248, 0.7);
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin-bottom: 4px;
    }

    .vote-result-correct {
        color: rgba(76, 255, 128, 0.95);
        font-weight: 700;
    }

    .vote-result-wrong {
        color: rgba(255, 107, 107, 0.85);
        font-weight: 600;
    }

    .vote-chip {
        display: inline-block;
        padding: 4px 8px;
        border-radius: 6px;
        background: rgba(255, 255, 255, 0.05);
        border: 1px solid rgba(255, 255, 255, 0.1);
        margin-left: 4px;
        font-weight: 600;
    }

    .vote-chip.correct {
        background: linear-gradient(90deg, rgba(76, 255, 128, 0.15), rgba(76, 255, 128, 0.05));
        border-color: rgba(76, 255, 128, 0.3);
        color: rgba(76, 255, 128, 0.95);
    }

    .vote-chip.wrong {
        background: linear-gradient(90deg, rgba(255, 107, 107, 0.15), rgba(255, 107, 107, 0.05));
        border-color: rgba(255, 107, 107, 0.3);
        color: rgba(255, 107, 107, 0.85);
    }

    .loading-wait {
        padding: 20px;
        text-align: center;
        border: 1px dashed rgba(255, 255, 255, 0.1);
        border-radius: 10px;
        margin-top: 20px;
    }
</style>

<div id="vote-game" class="vote-wrap">
    <header style="display:flex;justify-content:space-between;align-items:center">
        <div>
            <h3 style="margin:0">Vote — Choisis la personne qui...</h3>
            <div style="color:rgba(230,238,248,0.75);font-size:13px">Phrase <span id="cur-phrase-index">1</span> / <?php echo count($phrases); ?> &nbsp; | &nbsp; Votes: <span id="votes-progress">0</span> / <?php echo count($phrases); ?></div>
        </div>
        <div style="text-align:right">
            <div style="font-size:13px;color:rgba(230,238,248,0.75)">Joueur : <?php echo htmlspecialchars($_SESSION['player_name'] ?? ''); ?></div>
        </div>
    </header>

    <div id="phrase-area">
    </div>

    <div class="controls">
        <button id="prev-btn" class="btn ghost small" disabled>Précédent</button>
        <button id="next-btn" class="btn small">Suivant</button>
    </div>

    <div id="wait-area" style="display:none" class="loading-wait">
        <p>🎉 Tous les votes sont enregistrés ! En attente des autres joueurs...</p>
        <div id="completion-status" style="font-size:14px;color:rgba(230,238,248,0.75)"></div>
        <button id="show-results-btn" class="btn small" style="margin-top:10px" disabled>Voir les Résultats</button>
        <button id="refresh-status" class="btn ghost small" style="margin-top:10px">Rafraîchir l'état</button>
    </div>

    <div id="summary-area" style="display:none" class="summary">
    </div>
</div>

<script>
    (function() {
        const phrases = <?php echo json_encode($phrases, JSON_UNESCAPED_UNICODE); ?>;
        const players = <?php echo json_encode($players, JSON_UNESCAPED_UNICODE); ?>;
        const miniId = <?php echo intval($mini_id); ?>;
        const gameId = <?php echo ($game_id !== null ? intval($game_id) : 'null'); ?>;
        const csrf = <?php echo json_encode($csrf); ?>;
        const meId = <?php echo json_encode($_SESSION['player_id'] ?? null); ?>;
        const totalPlayers = <?php echo $totalPlayers; ?>;
        const totalPhrases = phrases.length;

        let idx = 0;
        const total = phrases.length;
        let summaryFinalized = false; // 🔒 empêche le finalize multiple


        // UI refs
        const phraseArea = document.getElementById('phrase-area');
        const curIdxEl = document.getElementById('cur-phrase-index');
        const votesProgressEl = document.getElementById('votes-progress');
        const prevBtn = document.getElementById('prev-btn');
        const nextBtn = document.getElementById('next-btn');
        const controlsDiv = document.querySelector('.controls');
        const waitArea = document.getElementById('wait-area');
        const completionStatusEl = document.getElementById('completion-status');
        const showResultsBtn = document.getElementById('show-results-btn');
        const refreshStatusBtn = document.getElementById('refresh-status');
        const summaryArea = document.getElementById('summary-area');

        // Local store of choices for quick navigation (also persisted to server on each pick)
        // phrase_id -> chosen_player_id
        let myChoices = {};
        let myTotalVotes = 0; // Compteur pour vérifier si toutes les phrases ont été votées

        // --- Fonctions d'aide ---

        function escapeHtml(s) {
            if (s === null || s === undefined) return '';
            return String(s).replace(/[&<>"']/g, function(m) {
                return ({
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#39;'
                })[m];
            });
        }

        // Fonction utilitaire pour récupérer le nom d'un joueur par son ID
        function getPlayerName(playerId) {
            const pl = players.find(p => p.id == playerId);
            return pl ? (pl.first_name + (pl.last_name ? ' ' + pl.last_name : '')) : ('#' + playerId);
        }

        // --- Logique du vote ---

        function renderPhrase(i) {
            idx = i;
            curIdxEl.textContent = (idx + 1);
            votesProgressEl.textContent = myTotalVotes;
            const ph = phrases[idx];
            phraseArea.innerHTML = '';

            // Si on est en mode récap/attente, on n'affiche rien ici
            if (waitArea.style.display !== 'none' || summaryArea.style.display !== 'none') return;

            const container = document.createElement('div');
            container.className = 'vote-phrase';
            const ptext = document.createElement('div');
            ptext.innerHTML = '<strong>' + escapeHtml(ph.text) + '</strong>';
            container.appendChild(ptext);

            // players grid
            const grid = document.createElement('div');
            grid.className = 'players-grid';
            players.forEach(pl => {
                const card = document.createElement('button');
                card.type = 'button';
                card.className = 'player-card';
                card.dataset.playerId = pl.id;
                // Afficher le nom complet sur desktop, juste prénom sur mobile
                const isMobile = window.innerWidth < 480;
                const displayName = isMobile ? pl.first_name : (pl.first_name + ' ' + pl.last_name);
                const idDisplay = isMobile ? '' : ('#' + pl.id);
                card.innerHTML = '<div style="font-weight:700">' + escapeHtml(displayName) + '</div>' +
                    (idDisplay ? '<div style="font-size:12px;color:rgba(230,238,248,0.7)">' + idDisplay + '</div>' : '');
                // select if already picked
                if (myChoices[ph.id] && parseInt(myChoices[ph.id], 10) === parseInt(pl.id, 10)) {
                    card.classList.add('selected');
                }
                card.addEventListener('click', function() {
                    // mark selection visually
                    Array.from(grid.children).forEach(c => c.classList.remove('selected'));
                    card.classList.add('selected');

                    // Ajouter animation feedback
                    card.classList.add('submitting');
                    setTimeout(() => card.classList.remove('submitting'), 500);

                    // Si on vient de faire un choix sur une phrase non votée
                    if (!myChoices[ph.id]) myTotalVotes++;

                    // persist to server and update local choice
                    submitChoice(ph.id, pl.id);

                    // Mettre à jour le texte du bouton Suivant/Terminer + counter
                    votesProgressEl.textContent = myTotalVotes;
                    updateNextButtonText();
                });
                grid.appendChild(card);
            });
            container.appendChild(grid);

            // info line
            const info = document.createElement('div');
            info.style.marginTop = '8px';
            info.style.fontSize = '13px';
            info.style.color = 'rgba(230,238,248,0.75)';
            info.textContent = 'Choisis la personne la plus appropriée à la phrase.';
            container.appendChild(info);

            phraseArea.appendChild(container);

            // update nav buttons
            prevBtn.disabled = (idx === 0);
            updateNextButtonText();
        }

        function updateNextButtonText() {
            const allVoted = myTotalVotes === totalPhrases;

            if (idx === total - 1) {
                nextBtn.textContent = allVoted ? 'Terminer et voir l\'attente' : 'Terminer (Attention: votes incomplets!)';
                nextBtn.classList.remove('ghost');
                nextBtn.classList.add(allVoted ? 'btn' : 'ghost');
            } else {
                nextBtn.textContent = 'Suivant';
                nextBtn.classList.remove('ghost');
                nextBtn.classList.add('btn');
            }
        }


        // submit a choice to the server (upsert)
        async function submitChoice(phraseId, chosenPlayerId) {
            // optimistic store
            myChoices[phraseId] = chosenPlayerId;

            const payload = {
                csrf: csrf,
                mini_id: miniId,
                game_id: gameId,
                phrase_id: phraseId,
                chosen_player_id: chosenPlayerId
            };

            try {
                // console.log(miniId, gameId, phraseId, chosenPlayerId); // Décommenter si besoin de débogage
                const resp = await fetch('mini_4_submit.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify(payload)
                });
                const json = await resp.json();
                if (!json.ok) {
                    alert('Erreur lors de l\'enregistrement : ' + (json.error || 'inconnue'));
                } else {
                    // ok - rien d'autre à faire ici
                }
            } catch (err) {
                console.error(err);
                alert('Erreur réseau lors de l\'enregistrement de la réponse.');
            }
        }

        // --- Logique d'attente (synchronisation) ---

        function showWaitArea() {
            phraseArea.style.display = 'none';
            controlsDiv.style.display = 'none';
            summaryArea.style.display = 'none';
            waitArea.style.display = 'block';

            // Reset du compteur test à chaque entrée dans la zone d'attente
            if (gameId === 25) {
                localStorage.removeItem('test_completion_count_mini4');
            }

            let finalizeUrl = 'mini_4_finalize.php?mini_id=' + encodeURIComponent(miniId);
            if (gameId !== null) {
                finalizeUrl += '&game_id=' + encodeURIComponent(gameId);
            }
            fetch(finalizeUrl, {
                method: 'GET',
                credentials: 'same-origin'
            }).catch(err => console.error('Erreur finalize:', err));

            // Vérification initiale
            checkAllVotesCompleted();

            // Auto-refresh : 2s en mode test, 5s sinon
            const interval = gameId === 25 ? 2000 : 5000;
            const autoRefreshInterval = setInterval(() => {
                if (waitArea.style.display !== 'none') {
                    checkAllVotesCompleted();
                } else {
                    clearInterval(autoRefreshInterval);
                }
            }, interval);
        }

        async function checkAllVotesCompleted() {
            completionStatusEl.textContent = 'Vérification en cours...';
            showResultsBtn.disabled = true;

            // Mode test : game_id 25 → 1er appel = "en attente", 2ème = débloqué
            if (gameId === 25) {
                const key = 'test_completion_count_mini4';
                const count = parseInt(localStorage.getItem(key) || '0', 10) + 1;
                localStorage.setItem(key, count);

                if (count >= 2) {
                    localStorage.removeItem(key);
                    completionStatusEl.innerHTML = '✅ <strong>Tous les joueurs ont terminé !</strong>';
                    showResultsBtn.textContent = 'Voir les Résultats';
                    showResultsBtn.disabled = false;
                } else {
                    completionStatusEl.innerHTML = `Avancement : 1 / ${totalPlayers} joueurs ont terminé.`;
                    showResultsBtn.textContent = `En attente de ${totalPlayers - 1} joueur(s)...`;
                    showResultsBtn.disabled = true;
                }
                return;
            }

            try {
                // 🔴 FIX: Envoyer UNIQUEMENT mini_id et game_id
                // mini_4_completion.php récupère les player_ids depuis la DB pour éviter les limitations d'URL GET
                let completionUrl = 'mini_4_completion.php?mini_id=' + encodeURIComponent(miniId);
                if (gameId !== null) {
                    completionUrl += '&game_id=' + encodeURIComponent(gameId);
                }
                const resp = await fetch(completionUrl, {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json'
                    }
                });
                const json = await resp.json();

                if (!json.ok) {
                    completionStatusEl.textContent = 'Erreur lors de la vérification : ' + (json.error || 'inconnue');
                    return;
                }

                const {
                    total_votes,
                    required_votes,
                    completed_players,
                    total_players_in_game,
                    all_completed
                } = json.data;

                if (all_completed) {
                    completionStatusEl.innerHTML = '✅ <strong>Tous les joueurs ont terminé !</strong>';
                    showResultsBtn.textContent = 'Voir les Résultats';
                    showResultsBtn.disabled = false;
                } else {
                    const finishedCount = completed_players.length;
                    completionStatusEl.innerHTML = `Avancement : ${finishedCount} / ${total_players_in_game} joueurs ont terminé.`;
                    showResultsBtn.textContent = `En attente de ${total_players_in_game - finishedCount} joueur(s)...`;
                    showResultsBtn.disabled = true;
                }

            } catch (err) {
                console.error(err);
                completionStatusEl.textContent = 'Erreur réseau lors de la vérification de l\'état.';
            }
        }

        // Gestionnaires d'événements pour l'attente
        refreshStatusBtn.addEventListener('click', checkAllVotesCompleted);
        showResultsBtn.addEventListener('click', loadSummaryAndShow); // Le bouton "Résultat" appelle la fonction récap

        // --- Logique du récapitulatif/résultat ---

        // load summary from server (aggregated)
        async function loadSummaryAndShow() {
            waitArea.style.display = 'none';
            phraseArea.style.display = 'none';
            controlsDiv.style.display = 'none';
            summaryArea.innerHTML = '';

            try {
                // Si gameId est null, ne pas l'encoder dans l'URL pour éviter "null" en chaîne
                let summaryUrl = 'mini_4_summary.php?mini_id=' + encodeURIComponent(miniId);
                if (gameId !== null) {
                    summaryUrl += '&game_id=' + encodeURIComponent(gameId);
                    if (!summaryFinalized) {
                        summaryUrl += '&finalize=1';
                    }
                }

                const resp = await fetch(summaryUrl, {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json'
                    }
                });

                // 🔒 bloquer tout futur finalize
                summaryFinalized = true;
                const json = await resp.json();
                if (!json.ok) {
                    alert('Erreur lors de récupération du récapitulatif : ' + (json.error || 'inconnue'));
                    return;
                }
                const data = json.data; // array of { phrase_id, text, counts: {playerId:count...}, winners:[playerId...], topCount }

                // build UI
                summaryArea.innerHTML = '<h4>Résultats des votes</h4><p style="font-size:14px;color:rgba(230,238,248,0.75)">Score : Nombre de fois où ton vote était dans la majorité.</p>';
                let myScore = 0;

                data.forEach(item => {
                    const box = document.createElement('div');
                    box.className = 'summary-item';

                    // Ajouter classe spéciale si on a trouvé des gagnants
                    if (item.winners.length > 0) {
                        box.classList.add('winner-found');
                    }

                    const t = document.createElement('div');
                    t.className = 'summary-phrase';
                    t.innerHTML = escapeHtml(item.text);
                    box.appendChild(t);

                    // winners display
                    const winnersLine = document.createElement('div');
                    winnersLine.className = 'summary-winners';
                    const winnersLabel = document.createElement('div');
                    winnersLabel.className = 'summary-winners-label';
                    winnersLabel.textContent = '🏆 Plus choisi(s) :';
                    winnersLine.appendChild(winnersLabel);

                    item.winners.forEach((pid) => {
                        const name = getPlayerName(pid);
                        const span = document.createElement('span');
                        span.className = 'score-chip';
                        span.textContent = name + ' (' + item.topCount + ' vote' + (item.topCount > 1 ? 's' : '') + ')';
                        winnersLine.appendChild(span);
                    });
                    box.appendChild(winnersLine);

                    // my pick/result line
                    const myPick = myChoices[item.phrase_id] || null;
                    const youPicked = myPick ? getPlayerName(myPick) : '—';

                    // 🔴 FIX: Vérifier si MON VOTE est dans la majorité
                    const isMyPickWinner = myPick && item.winners.indexOf(parseInt(myPick, 10)) !== -1;
                    if (isMyPickWinner) {
                        myScore++; // +1 point si mon vote est dans la majorité
                    }

                    // Afficher mon vote et le résultat
                    const myVoteSection = document.createElement('div');
                    myVoteSection.className = 'my-vote-section';

                    const voteLabel = document.createElement('div');
                    voteLabel.className = 'my-vote-label';
                    voteLabel.textContent = '💭 Ton vote';
                    myVoteSection.appendChild(voteLabel);

                    const voteResult = document.createElement('div');
                    voteResult.style.marginTop = '4px';

                    const voteChip = document.createElement('span');
                    voteChip.className = 'vote-chip ' + (isMyPickWinner ? 'correct' : 'wrong');
                    voteChip.textContent = youPicked;

                    const voteStatus = document.createElement('span');
                    voteStatus.className = isMyPickWinner ? 'vote-result-correct' : 'vote-result-wrong';

                    if (isMyPickWinner) {
                        voteStatus.innerHTML = ' ✅ Vote dans la majorité !';
                    } else {
                        voteStatus.innerHTML = ' ✖ Vote non gagnant';
                    }

                    voteResult.appendChild(voteChip);
                    voteResult.appendChild(voteStatus);
                    myVoteSection.appendChild(voteResult);

                    box.appendChild(myVoteSection);
                    summaryArea.appendChild(box);
                });

                // Afficher le score final
                const scoreBox = document.createElement('div');
                scoreBox.style.marginTop = '20px';
                scoreBox.style.padding = '16px';
                scoreBox.style.borderRadius = '10px';
                scoreBox.style.background = 'linear-gradient(135deg, rgba(76, 192, 255, 0.1), rgba(124, 92, 255, 0.08))';
                scoreBox.style.border = '2px solid rgba(76, 192, 255, 0.3)';

                const scoreTitle = document.createElement('h3');
                scoreTitle.style.margin = '0 0 12px 0';
                scoreTitle.style.fontSize = '16px';
                scoreTitle.style.fontWeight = '700';
                scoreTitle.style.color = 'rgba(76, 192, 255, 0.95)';
                scoreTitle.style.textTransform = 'uppercase';
                scoreTitle.style.letterSpacing = '1px';
                scoreTitle.textContent = '🎯 Score Final';
                scoreBox.appendChild(scoreTitle);

                const scoreValue = document.createElement('div');
                scoreValue.style.fontSize = '32px';
                scoreValue.style.fontWeight = '900';
                scoreValue.style.background = 'linear-gradient(90deg, rgba(76, 255, 128, 0.9), rgba(76, 192, 255, 0.9))';
                scoreValue.style.webkitBackgroundClip = 'text';
                scoreValue.style.webkitTextFillColor = 'transparent';
                scoreValue.style.backgroundClip = 'text';
                scoreValue.style.marginBottom = '8px';
                scoreValue.textContent = myScore + ' point' + (myScore !== 1 ? 's' : '');
                scoreBox.appendChild(scoreValue);

                const scoreMessage = document.createElement('div');
                scoreMessage.style.fontSize = '14px';
                scoreMessage.style.color = 'rgba(230, 238, 248, 0.85)';
                scoreMessage.style.lineHeight = '1.5';
                scoreMessage.innerHTML = 'Tes votes étaient dans la majorité <span style="font-weight:700;color:rgba(76, 255, 128, 0.95)">' + myScore + ' fois</span> !';
                scoreBox.appendChild(scoreMessage);

                const submitBtn = document.createElement('button');
                submitBtn.className = 'btn';
                submitBtn.style.marginTop = '10px';
                submitBtn.textContent = 'Terminer la partie et envoyer mon score';

                submitBtn.addEventListener('click', function() {
                    if (window.reportMinigameResult) {
                        // build details
                        const details = data.map(it => ({
                            phrase_id: it.phrase_id,
                            winners: it.winners,
                            topCount: it.topCount,
                            myPick: myChoices[it.phrase_id] || null,
                            isMyPickWinner: (myChoices[it.phrase_id] && it.winners.indexOf(parseInt(myChoices[it.phrase_id], 10)) !== -1)
                        }));
                        window.reportMinigameResult({
                            score: myScore,
                            total_phrases: data.length,
                            details: details
                        });
                    } else {
                        alert('Impossible d\'envoyer le résultat : reporter manquant.');
                    }
                });
                scoreBox.appendChild(submitBtn);
                summaryArea.appendChild(scoreBox);

                // show
                summaryArea.style.display = 'block';

            } catch (err) {
                console.error(err);
                alert('Erreur réseau en récupérant le récapitulatif.');
                // En cas d'erreur, revenir à la zone d'attente
                showWaitArea();
            }
        }

        // --- Navigation et initialisation ---

        // Charger les votes précédents (si l'utilisateur revient sur la page)
        async function loadPreviousChoices() {
            try {
                const gameIdParam = gameId === null ? '' : encodeURIComponent(gameId);
                // mini_4_my_answers.php (à créer, voir ci-dessous)
                const resp = await fetch('mini_4_my_answers.php?mini_id=' + encodeURIComponent(miniId) + '&game_id=' + gameIdParam, {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json'
                    }
                });
                const json = await resp.json();
                if (json.ok && json.data) {
                    myChoices = {};
                    json.data.forEach(item => {
                        myChoices[item.phrase_id] = item.chosen_player_id;
                    });
                    myTotalVotes = Object.keys(myChoices).length;

                    // Si on a déjà tout voté, on passe directement à l'attente
                    if (myTotalVotes === totalPhrases) {
                        showWaitArea();
                    }
                }
            } catch (err) {
                console.error('Erreur lors du chargement des votes précédents.', err);
            }
            renderPhrase(idx); // Premier rendu après chargement des choix
        }

        // navigation handlers
        prevBtn.addEventListener('click', function() {
            if (idx > 0) renderPhrase(idx - 1);
        });
        nextBtn.addEventListener('click', function() {
            if (idx >= total - 1) {
                // On est à la dernière phrase
                const allVoted = myTotalVotes === totalPhrases;

                if (allVoted) {
                    // Tous les votes complétés, passer à l'attente
                    showWaitArea();
                } else {
                    // Votes incomplets - confirmer avant de passer
                    if (confirm("Attention : vous n'avez pas voté pour toutes les phrases. Voulez-vous continuer quand même ?")) {
                        showWaitArea();
                    }
                }
            } else {
                renderPhrase(idx + 1);
            }
        });

        // initial load
        loadPreviousChoices();

    })();
</script>