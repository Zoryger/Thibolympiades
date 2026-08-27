<?php
// mini_9_finalize.php - Résultats du Téléphone Arabe Dessiné (interface arbitre)
require_once __DIR__ . '/config.php';
session_start();
if (empty($_SESSION['player_id'])) {
    header('Location: index.php');
    exit;
}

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

// Récupérer équipes et résultats
$st = $db->prepare(
    'SELECT team_num, state, word FROM mini9_teams WHERE game_id = ? ORDER BY team_num ASC'
);
$st->execute([$gid]);
$teams = [];
foreach ($st->fetchAll() as $t) {
    $teams[(int)$t['team_num']] = ['state' => $t['state'], 'word' => $t['word']];
}

// Récupérer drawings (la chaîne dessin→mot→dessin→...)
$st2 = $db->prepare(
    'SELECT team_num, player_idx, drawing_data, word FROM mini9_drawings WHERE game_id = ? ORDER BY team_num ASC, player_idx ASC'
);
$st2->execute([$gid]);
$drawings = [];
foreach ($st2->fetchAll() as $d) {
    $tn = (int)$d['team_num'];
    if (!isset($drawings[$tn])) $drawings[$tn] = [];
    $drawings[$tn][(int)$d['player_idx']] = [
        'drawing_data' => $d['drawing_data'],
        'word' => $d['word'],
    ];
}

// Récupérer joueurs
$st3 = $db->prepare("SELECT player_ids FROM games WHERE id = ? LIMIT 1");
$st3->execute([$gid]);
$gameRow = $st3->fetch();
$pids = [];
if ($gameRow && !empty($gameRow['player_ids'])) {
    $dec = json_decode($gameRow['player_ids'], true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($dec)) {
        $pids = array_map('intval', $dec);
    }
}

$playersMap = [];
if (!empty($pids)) {
    $ph = implode(',', array_fill(0, count($pids), '?'));
    $st4 = $db->prepare("SELECT id, first_name, last_name FROM players WHERE id IN ($ph)");
    $st4->execute($pids);
    foreach ($st4->fetchAll() as $p) {
        $playersMap[(int)$p['id']] = trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? ''));
    }
}
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Téléphone Arabe — Résultats</title>
    <link rel="stylesheet" href="style.css?v=<?= time(); ?>">
    <style>
        .center {
            display: flex;
            justify-content: center;
            padding: 24px;
        }

        .card {
            width: 100%;
            max-width: 800px;
            padding: 28px;
            border-radius: 12px;
            background: linear-gradient(180deg, rgba(255, 255, 255, 0.03), rgba(255, 255, 255, 0.02));
            box-shadow: 0 8px 30px rgba(2, 6, 23, 0.6);
            backdrop-filter: blur(6px);
            color: #e6eef8;
        }

        .card h1 {
            margin: 0 0 6px;
            font-size: 28px;
            color: #e8c97a;
        }

        .card .subtitle {
            margin: 0 0 18px;
            color: rgba(230, 238, 248, 0.75);
        }

        .teams {
            display: grid;
            gap: 20px;
            margin-top: 16px;
        }

        .team-card {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            padding: 16px;
        }

        .team-header {
            font-size: 16px;
            font-weight: bold;
            color: #e8c97a;
            margin-bottom: 12px;
        }

        .chain {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            align-items: center;
            margin: 12px 0;
        }

        .chain-item {
            background: rgba(255, 255, 255, 0.08);
            border-radius: 8px;
            padding: 8px 12px;
            font-size: 13px;
            text-align: center;
        }

        .chain-item.word {
            background: rgba(255, 215, 0, 0.15);
            color: #ffd700;
            font-weight: 600;
        }

        .arrow {
            color: rgba(230, 238, 248, 0.4);
            font-size: 12px;
        }

        .btn {
            display: inline-block;
            margin-top: 16px;
            padding: 12px 24px;
            background: linear-gradient(90deg, #e8c97a, #ffd700);
            color: #0a0a0f;
            border: 0;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
        }

        .btn:hover {
            opacity: 0.9;
        }
    </style>
</head>

<body>
    <main class="center">
        <section class="card">
            <h1>📞 Téléphone Arabe Dessiné</h1>
            <p class="subtitle">Partie #<?php echo $gid; ?></p>

            <div class="teams">
                <?php foreach ($teams as $teamNum => $teamData): ?>
                    <div class="team-card">
                        <div class="team-header">Équipe <?php echo $teamNum; ?></div>

                        <div style="margin-bottom: 12px;">
                            <strong style="color: #ffd700;">Mot original:</strong>
                            <span style="font-size: 18px; color: #ffd700;"><?php echo htmlspecialchars($teamData['word'] ?? '?'); ?></span>
                        </div>

                        <?php if (isset($drawings[$teamNum]) && !empty($drawings[$teamNum])): ?>
                            <div class="chain">
                                <div class="chain-item word"><?php echo htmlspecialchars($teamData['word'] ?? '?'); ?></div>

                                <?php foreach ($drawings[$teamNum] as $idx => $d):
                                    if ($idx === 999) continue; // Skip final guess for now
                                    $pairIdx = $idx;
                                ?>
                                    <div class="arrow">→</div>
                                    <?php if (!empty($d['drawing_data'])): ?>
                                        <div class="chain-item">🎨 Dessin</div>
                                    <?php endif; ?>

                                    <?php if (!empty($d['word'])): ?>
                                        <div class="arrow">→</div>
                                        <div class="chain-item word"><?php echo htmlspecialchars($d['word']); ?></div>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>

                            <?php if (isset($drawings[$teamNum][999])): ?>
                                <div style="margin-top: 12px; padding: 12px; background: rgba(26,188,156,0.1); border-radius: 8px;">
                                    <strong style="color: #1abc9c;">Devinette finale:</strong>
                                    <span style="font-size: 14px;"><?php echo htmlspecialchars($drawings[$teamNum][999]['word'] ?? '?'); ?></span>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <div style="color: rgba(230,238,248,0.5);">Aucun résultat enregistré.</div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <div style="margin-top: 24px; padding: 16px; background: rgba(255,215,0,0.1); border-radius: 10px; border-left: 3px solid #ffd700;">
                <strong>🎤 À l'arbitre:</strong>
                <p style="margin: 8px 0 0; font-size: 13px; color: rgba(230,238,248,0.8);">
                    Les points pour ce jeu sont attribués selon le jugement de l'arbitre sur la qualité de la transformation entre le mot initial et la devinette finale de chaque équipe.
                </p>
            </div>

            <center>
                <a href="home.php" class="btn">← Retour à l'accueil</a>
            </center>
        </section>
    </main>
</body>

</html>