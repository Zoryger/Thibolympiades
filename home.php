<?php
// Page d'accueil - affiche le jeu actif du joueur
require_once __DIR__ . '/config.php';

// Vérifier que le joueur est connecté
if (empty($_SESSION['player_id'])) {
    header('Location: index.php');
    exit;
}

$pid = (int) $_SESSION['player_id'];
$playerName = htmlspecialchars($_SESSION['player_name'] ?? 'Joueur');

// Initialiser les variables de jeu
$current_game = null;
$players_in_game = [];
$game_mini_id = null;
$game_mini_name = null;
$player = null; // Infos détaillées du joueur
$is_test_account = false;

try {
    $db = createPdoConnection();
    if (!$db) {
        throw new Exception('Erreur connection DB');
    }

    // Récupérer les infos du joueur (incluant is_test_account)
    $playerStmt = $db->prepare("SELECT id, first_name, last_name, is_test_account FROM players WHERE id = ? LIMIT 1");
    $playerStmt->execute([$pid]);
    $player = $playerStmt->fetch();

    if ($player) {
        $is_test_account = (bool)$player['is_test_account'];
    }

    // Si compte test, on affiche seulement le mode test (pas la partie normale)

    $q = "SELECT * FROM games WHERE active = 1 ORDER BY created_at DESC, id DESC";
    $res = $db->query($q);

    while ($game = $res->fetch()) {
        // Parser player_ids (peut être JSON ou CSV)
        $pids = [];
        if (!empty($game['player_ids'])) {
            $decoded = json_decode($game['player_ids'], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $pids = array_map('intval', $decoded);
            } else {
                // Fallback CSV format
                $parts = preg_split('/\s*,\s*/', $game['player_ids']);
                $pids = array_map('intval', array_filter($parts, function ($v) {
                    return $v !== '';
                }));
            }
        }

        // Vérifier si ce joueur est dans ce jeu
        if (in_array($pid, $pids, true)) {
            $current_game = $game;

            // Récupérer les detailles des joueurs
            if (count($pids) > 0) {
                $ph = implode(',', array_fill(0, count($pids), '?'));
                $stmt = $db->prepare("SELECT id, first_name, last_name FROM players WHERE id IN ($ph)");
                $stmt->execute($pids);
                $tmp_players = $stmt->fetchAll();

                // Réordonner selon l'ordre original
                $pmap = [];
                foreach ($tmp_players as $p) {
                    $pmap[$p['id']] = $p;
                }
                $ordered_players = [];
                foreach ($pids as $pid_tmp) {
                    if (isset($pmap[$pid_tmp])) {
                        $ordered_players[] = $pmap[$pid_tmp];
                    }
                }
                $players_in_game = $ordered_players;
            }

            // Récupérer le mini-jeu courant (TODO: simplifier cette logique)
            // Le champ colonne peut avoir différentes casses...
            $ord_game = $current_game['OrdreGame'] ?? ($current_game['ordregame'] ?? ($current_game['Ordre_Game'] ?? ''));
            $ord_actuel = $current_game['OrdreActuel'] ?? ($current_game['ordreactuel'] ?? ($current_game['Ordre_Actuel'] ?? ''));
            $ord_valide = $current_game['OrdreValide'] ?? ($current_game['ordrevalide'] ?? ($current_game['Ordre_Valide'] ?? ''));

            // Vérifier si on est bloqué
            if (isset($ord_game[$ord_actuel]) && $ord_game[$ord_actuel] == $ord_valide) {
                $is_disabled = "disabled-link";
            } else {
                $is_disabled = '';
            }

            // Parser OrdreGame (CSV -> array)
            $ordre_list = [];
            if (is_string($ord_game) && strlen(trim($ord_game)) > 0) {
                $parts = preg_split('/\s*,\s*/', trim($ord_game));
                $ordre_list = array_values(array_filter(array_map('intval', $parts), function ($v) {
                    return $v > 0;
                }));
            }

            // Parser OrdreActuel
            $ord_idx = null;
            if ($ord_actuel !== null && $ord_actuel !== '') {
                if (is_numeric($ord_actuel)) {
                    $ord_idx = (int)$ord_actuel;
                }
            }

            // Principal: OrdreActuel = position 1-based dans OrdreGame
            if ($ord_idx !== null && count($ordre_list) > 0) {
                $pos = $ord_idx - 1; // Position 0-based
                if (isset($ordre_list[$pos]) && $ordre_list[$pos] > 0) {
                    $game_mini_id = $ordre_list[$pos];
                }
            }

            // Fallback: OrdreActuel contient directement l'id
            if ($game_mini_id === null && $ord_idx !== null && $ord_idx > 0) {
                $game_mini_id = $ord_idx;
            }

            // Fallback: prendre le premier element de OrdreGame
            if ($game_mini_id === null && count($ordre_list) > 0) {
                $game_mini_id = $ordre_list[0];
            }

            // Récupérer le nom du mini-jeu
            if ($game_mini_id !== null) {
                $m_query = 'SELECT id, name FROM mini_game WHERE id = ? LIMIT 1';
                $m_stmt = $db->prepare($m_query);
                $m_stmt->execute([$game_mini_id]);
                $mini_row = $m_stmt->fetch();
                if ($mini_row) {
                    $game_mini_name = $mini_row['name'];
                }
            }

            // On a trouvé le jeu -> exit
            break;
        }
    }
} catch (PDOException $ex) {
    $db_error = $ex->getMessage();
    $current_game = null;
}
?>
<!doctype html>
<html lang="fr">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=5">
    <title>Thibolympiade<?php if ($is_test_account) echo ' - Mode Test'; ?></title>
    <link rel="stylesheet" href="style.css?v=<?= time(); ?>">
    <style>
        /* Local UI tweaks */
        .card {
            max-width: 900px;
            margin: 20px auto;
            padding: 18px;
        }

        .game-meta {
            margin-top: 8px;
            color: rgba(230, 238, 248, 0.75);
            font-size: 14px;
        }

        .players-list {
            margin-top: 12px;
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .player-chip {
            background: rgba(255, 255, 255, 0.03);
            padding: 8px 10px;
            border-radius: 8px;
            font-size: 14px;
        }

        .muted {
            color: rgba(230, 238, 248, 0.65);
            font-size: 13px;
        }

        /* Mode Test Styling */
        .test-mode-container {
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 16px;
            background: linear-gradient(135deg, #0a1628 0%, #1c0845 100%);
        }

        .test-mode-card {
            width: 100%;
            max-width: 600px;
            background: linear-gradient(135deg, rgba(124, 92, 255, 0.12), rgba(76, 192, 255, 0.08));
            border: 1px solid rgba(124, 92, 255, 0.25);
            border-radius: 16px;
            padding: 40px 24px;
            text-align: center;
        }

        @media (max-width: 480px) {
            .test-mode-card {
                padding: 28px 18px;
                border-radius: 12px;
            }
        }

        .test-mode-icon {
            font-size: 64px;
            margin-bottom: 16px;
            animation: bounce 2s infinite;
        }

        @keyframes bounce {

            0%,
            100% {
                transform: translateY(0);
            }

            50% {
                transform: translateY(-8px);
            }
        }

        .test-mode-card h1 {
            margin: 0 0 8px;
            font-size: clamp(28px, 7vw, 36px);
            color: #4cc0ff;
            font-weight: 700;
            letter-spacing: -0.5px;
        }

        .test-mode-card p {
            margin: 0 0 28px;
            color: rgba(230, 238, 248, 0.75);
            font-size: 14px;
            line-height: 1.6;
        }

        .test-mode-btn {
            display: inline-block;
            background: linear-gradient(135deg, #4cc0ff 0%, #7c5cff 100%);
            color: #04102a;
            padding: 14px 32px;
            border-radius: 8px;
            font-weight: 700;
            font-size: 14px;
            text-decoration: none;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            transition: all 0.3s ease;
            box-shadow: 0 8px 20px rgba(76, 192, 255, 0.3);
            cursor: pointer;
            border: none;
            margin-bottom: 12px;
        }

        .test-mode-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 28px rgba(76, 192, 255, 0.4);
        }

        .test-mode-btn:active {
            transform: translateY(0);
        }

        .test-mode-logout {
            display: inline-block;
            background: rgba(255, 255, 255, 0.08);
            color: #e6eef8;
            padding: 10px 20px;
            border-radius: 6px;
            font-weight: 600;
            font-size: 12px;
            text-decoration: none;
            transition: all 0.2s ease;
            border: 1px solid rgba(255, 255, 255, 0.15);
            text-transform: uppercase;
            letter-spacing: 0.3px;
            margin-top: 6px;
        }

        .test-mode-logout:hover {
            background: rgba(255, 255, 255, 0.12);
            border-color: rgba(255, 255, 255, 0.25);
        }
    </style>
</head>

<body>

    <?php if ($is_test_account): ?>
        <!-- MODE TEST - Affichage simplifié -->
        <div class="test-mode-container">
            <div class="test-mode-card">
                <div class="test-mode-icon">🧪</div>
                <h1>Mode Test</h1>
                <p>Bienvenue <?php echo $playerName; ?>! 👋</p>
                <p style="font-size: 13px; color: rgba(230, 238, 248, 0.65); margin-bottom: 32px;">
                    Testez tous les mini-jeux librement, sans limite de tentatives et sans impacter vos scores.
                </p>
                <a href="test_minigame.php?game_id=<?php echo $current_game['id']; ?>" class="test-mode-btn">
                    ▶ Accéder au Mode Test
                </a>
                <br>
                <form method="post" action="logout.php" style="display: inline;">
                    <button type="submit" class="test-mode-logout">Déconnection</button>
                </form>
            </div>
        </div>

    <?php else: ?>
        <!-- MODE NORMAL - Affichage du jeu -->
        <header>
            <center>
                <form method="post" action="logout.php" style="margin-top:18px">
                    <button type="submit" class="btn">Se déconnecter</button>
                </form>
            </center>
        </header>
        <main class="center">
            <section class="card">
                <h1>Bienvenue, <?php echo $playerName; ?> 🎉</h1>
                <p class="muted">Tu es connecté·e — ci-dessous ta partie active la plus récente.</p>

                <?php if (!empty($db_error)): ?>
                    <div class="alert">Erreur de connexion à la base de données. (<?php echo htmlspecialchars($db_error); ?>)</div>
                <?php endif; ?>

                <?php if ($current_game): ?>
                    <h2><?php echo htmlspecialchars($current_game['title'] ?? 'Partie sans titre'); ?></h2>

                    <div class="game-meta">
                        <div><strong>ID partie :</strong> <?php echo htmlspecialchars($current_game['id']); ?></div>
                        <div><strong>Créée le :</strong> <?php echo htmlspecialchars($current_game['created_at']); ?></div>
                    </div>
                    <h3>Joueurs :</h3>
                    <div class="players-list" aria-label="Joueurs de la partie">

                        <?php if (count($players_in_game) > 0): ?>
                            <?php foreach ($players_in_game as $gp): ?>
                                <div class="player-chip"><?php echo htmlspecialchars($gp['first_name'] . ' ' . $gp['last_name']); ?> (#<?php echo intval($gp['id']); ?>)</div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="player-chip">Liste des joueurs non disponible</div>
                        <?php endif; ?>
                    </div>

                    <?php
                    // --- Vérifier si le joueur a déjà fini ce mini-jeu pour cette partie ---
                    // Par sécurité on initialise $alreadyFinished = false
                    $alreadyFinished = false;

                    if (!empty($db) && $current_game && $game_mini_id !== null) {
                        try {
                            $chk = $db->prepare('SELECT jeuFini FROM score WHERE ID_game = ? AND ID_player = ? LIMIT 1');
                            $chk->execute([intval($current_game['id']), $pid]);
                            $scoreRow = $chk->fetch();

                            if ($scoreRow && array_key_exists('jeuFini', $scoreRow)) {
                                $raw = $scoreRow['jeuFini'];

                                if ($raw !== null && $raw !== '') {
                                    // tenter JSON
                                    $decoded = json_decode($raw, true);
                                    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                                        $finishedList = array_map('intval', $decoded);
                                    } else {
                                        // fallback CSV "1,2,3"
                                        $parts = preg_split('/\s*,\s*/', (string)$raw);
                                        $finishedList = array_map('intval', array_filter($parts, function ($v) {
                                            return $v !== '';
                                        }));
                                    }

                                    if (in_array(intval($game_mini_id), $finishedList, true)) {
                                        $alreadyFinished = true;
                                    }
                                }
                            }
                        } catch (Exception $e) {
                            // en cas d'erreur DB, on laisse $alreadyFinished = false (afficher le bouton)
                            // tu peux logger $e->getMessage() si besoin
                        }
                    }
                    ?>


                    <div style="margin:30px 0;">
                        <?php if ($game_mini_id !== null && $game_mini_name !== null): ?>

                            <?php if ($alreadyFinished): ?>
                                <!-- Jeu déjà terminé pour ce joueur -> on cache le lien actif et on affiche un message -->
                                <div class="pill" style="display:inline-block;padding:10px 14px;background:rgba(255,255,255,0.03);border-radius:10px">
                                    Jeu « <?php echo htmlspecialchars($game_mini_name); ?> » déjà joué ✅
                                </div>
                            <?php else: ?>
                                <a class="btn <?php echo $is_disabled; ?>" href="play_minigame.php?mini_id=<?php echo intval($game_mini_id); ?>&game_id=<?php echo intval($current_game['id']); ?>">
                                    Lancer le jeu « <?php echo htmlspecialchars($game_mini_name); ?> »
                                </a>
                            <?php endif; ?>

                        <?php elseif ($game_mini_id !== null): ?>

                            <?php if ($alreadyFinished): ?>
                                <div class="pill" style="display:inline-block;padding:10px 14px;background:rgba(255,255,255,0.03);border-radius:10px">
                                    Jeu #<?php echo intval($game_mini_id); ?> déjà joué ✅
                                </div>
                            <?php else: ?>
                                <a class="btn <?php echo $is_disabled; ?>" href="play_minigame.php?mini_id=<?php echo intval($game_mini_id); ?>&game_id=<?php echo intval($current_game['id']); ?>">
                                    Lancer le jeu #<?php echo intval($game_mini_id); ?>
                                </a>
                            <?php endif; ?>

                        <?php else: ?>
                            <a class="btn <?php echo $is_disabled; ?>" href="game.php?game_id=<?php echo intval($current_game['id']); ?>">Accéder à la partie</a>
                        <?php endif; ?>
                    </div>


                <?php else: ?>
                    <div style="margin-top:12px">
                        <p>Aucune partie active ne contient ton identifiant, ou la base de données ne répond pas.</p>
                        <p class="muted">Si tu penses qu'il devrait y en avoir une, contacte le beau brun ténébreux au yeux bleu qui gère le jeu.</p>
                    </div>
                <?php endif; ?>

                <?php if ($current_game): ?>

                    <!-- === SECTION SCORE / CLASSEMENT === -->
                    <?php
                    // Sécurité : s'assurer que $db et $current_game existent
                    $gameId = intval($current_game['id']);
                    $myScore = 0;
                    $myScoreRowExists = false;
                    $topPlayers = [];
                    $placement = null;
                    $totalPlayers = 0;

                    try {
                        // Récupérer le score du joueur courant pour cette partie (s'il existe)
                        $stmt = $db->prepare('SELECT score FROM score WHERE ID_game = ? AND ID_player = ? LIMIT 1');
                        $stmt->execute([$gameId, $pid]);
                        $r = $stmt->fetch();
                        if ($r !== false) {
                            $myScore = (int)$r['score'];
                            $myScoreRowExists = true;
                        } else {
                            $myScore = 0;
                        }

                        // Récupérer top 3 (nom + score)
                        $tstmt = $db->prepare('
        SELECT s.ID_player, s.score, p.first_name, p.last_name
        FROM score s
        LEFT JOIN players p ON p.id = s.ID_player
        WHERE s.ID_game = ?
        ORDER BY s.score DESC, s.ID_player ASC
        LIMIT 3
      ');
                        $tstmt->execute([$gameId]);
                        $topPlayers = $tstmt->fetchAll();

                        // Nombre total de joueurs dans la table score pour cette game
                        $countStmt = $db->prepare('SELECT COUNT(*) FROM score WHERE ID_game = ?');
                        $countStmt->execute([$gameId]);
                        $totalPlayers = (int)$countStmt->fetchColumn();

                        // Calcul du placement : 1 + nombre de joueurs ayant un score STRICTEMENT supérieur
                        $placeStmt = $db->prepare('SELECT COUNT(*) FROM score WHERE ID_game = ? AND score > ?');
                        $placeStmt->execute([$gameId, $myScore]);
                        $higher = (int)$placeStmt->fetchColumn();
                        $placement = $higher + 1;
                    } catch (Exception $e) {
                        // en cas d'erreur, on laisse les valeurs par défaut et on affiche un message léger
                        $placement = null;
                    }
                    ?>
                    <br>
                    <hr><br>
                    <section class="box" aria-labelledby="score-title" style="margin-top:18px">
                        <h2 id="score-title">Score & classement</h2>

                        <div style="display:flex;flex-direction:column;gap:10px">
                            <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
                                <div class="pill" style="font-size:16px;padding:10px 14px">
                                    Ton score : <strong><?php echo intval($myScore); ?></strong>
                                </div>
                                <div class="pill" style="font-size:14px;padding:8px 12px">
                                    Placement : <strong><?php echo $placement !== null ? intval($placement) : '—'; ?></strong>
                                    <?php if ($totalPlayers > 0): ?> / <?php echo intval($totalPlayers); ?><?php endif; ?>
                                </div>
                                <div class="muted" style="font-size:13px">Partie #<?php echo intval($gameId); ?></div>
                            </div>

                            <div>
                                <div style="font-weight:600;margin-bottom:6px">Top 3 joueurs</div>
                                <?php if (count($topPlayers) > 0): ?>
                                    <ol style="padding-left:18px;margin:0">
                                        <?php foreach ($topPlayers as $i => $tp):
                                            $pid = intval($tp['ID_player']);
                                            $pname = trim(($tp['first_name'] ?? '') . ' ' . ($tp['last_name'] ?? ''));
                                            if ($pname === '') $pname = 'Joueur #' . $pid;
                                            $pscore = intval($tp['score']);
                                        ?>
                                            <li style="margin:6px 0">
                                                <span style="font-weight:700"><?php echo htmlspecialchars($pname); ?></span>
                                                <span style="color:rgba(230,238,248,0.7)"> — <?php echo $pscore; ?> pts</span>
                                                <?php if ($pid === $pid): ?><span style="margin-left:8px;color:#7c5cff"> (toi)</span><?php endif; ?>
                                            </li>
                                        <?php endforeach; ?>
                                    </ol>
                                <?php else: ?>
                                    <div class="muted">Aucun score enregistré pour cette partie.</div>
                                <?php endif; ?>
                            </div>

                            <div style="font-size:13px;color:rgba(230,238,248,0.72)">
                                <?php if ($placement !== null): ?>
                                    <?php if ($placement === 1): ?>
                                        Bravo — tu es en tête ! 🏆
                                    <?php elseif ($placement === 2): ?>
                                        Pas mal — tu es sur le podium ! 🥈
                                    <?php elseif ($placement === 3): ?>
                                        Pas mal — tu es sur le podium ! 🥉
                                    <?php else: ?>
                                        Continue comme ça — vise le top 3 !
                                    <?php endif; ?>
                                <?php else: ?>
                                    Classement non disponible.
                                <?php endif; ?>
                            </div>
                        </div>
                    </section>

                <?php endif; ?>

            </section>

        </main>

    <?php endif; ?>

</body>

</html>