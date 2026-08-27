<?php
// mini_8_results.php - Résultats finaux du Sniper de Couleurs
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

// Détecter si le joueur est un compte test
$isTestAccount = false;
try {
    $chk = $db->prepare("SELECT is_test_account FROM players WHERE id = ? LIMIT 1");
    $chk->execute([$currentPlayerId]);
    $row = $chk->fetch();
    $isTestAccount = !empty($row['is_test_account']);
} catch (Exception $e) {}

$backUrl = $isTestAccount ? 'test_minigame.php' : 'home.php';
$backLabel = $isTestAccount ? '← Retour au mode test' : '← Retour à l\'accueil';

// Récupérer les résultats de mini_8 depuis game_results
$st = $db->prepare(
    "SELECT r.player_id, r.score, r.data,
            p.first_name, p.last_name,
            CONCAT(p.first_name, ' ', p.last_name) AS player_name
     FROM game_results r
     JOIN players p ON r.player_id = p.id
     WHERE r.game_id = ? AND r.mini_id = 8
     ORDER BY r.score DESC"
);
$st->execute([$gid]);
$ress = $st->fetchAll();

if (empty($ress)) {
    echo "Aucun résultat trouvé.";
    exit;
}
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sniper de Couleurs — Résultats</title>
    <link rel="stylesheet" href="style.css?v=<?= time(); ?>">
    <style>
        .center {
            display: flex;
            justify-content: center;
            padding: 24px;
        }

        .card {
            width: 100%;
            max-width: 620px;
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
            color: #00ff88;
        }

        .card .subtitle {
            margin: 0 0 18px;
            color: rgba(230, 238, 248, 0.75);
        }

        .results-table {
            width: 100%;
            margin-top: 16px;
        }

        .result-row {
            display: flex;
            gap: 12px;
            padding: 12px;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 8px;
            margin-bottom: 8px;
            align-items: center;
        }

        .result-row.you {
            background: rgba(0, 255, 136, 0.1);
            border-left: 3px solid #00ff88;
        }

        .rank {
            font-weight: bold;
            font-size: 18px;
            color: #00ff88;
            min-width: 30px;
            text-align: center;
        }

        .rank.gold   { color: #ffd700; }
        .rank.silver { color: #c0c0c0; }
        .rank.bronze { color: #cd7f32; }

        .player-name {
            flex: 1;
        }

        .score {
            background: rgba(0, 255, 136, 0.2);
            padding: 4px 12px;
            border-radius: 6px;
            font-weight: bold;
            color: #00ff88;
        }

        .stats {
            font-size: 12px;
            color: rgba(230, 238, 248, 0.6);
        }

        .btn {
            display: inline-block;
            margin-top: 16px;
            padding: 12px 24px;
            background: linear-gradient(90deg, #00ff88, #3da9fc);
            color: #04102a;
            border: 0;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
        }

        .btn:hover {
            opacity: 0.9;
        }
    </style>
</head>

<body>
    <main class="center">
        <section class="card">
            <h1>🎯 Sniper de Couleurs — Résultats</h1>
            <p class="subtitle">Partie #<?php echo $gid; ?></p>

            <div class="results-table">
                <?php foreach ($ress as $idx => $r):
                    $rank = $idx + 1;
                    $isYou = $r['player_id'] == $currentPlayerId;
                    $data = json_decode($r['data'], true) ?? [];
                    $accuracy = $data['accuracy'] ?? 0;
                    $errs = $data['errors'] ?? 0;
                    $rankClass = '';
                    if ($rank === 1) $rankClass = 'gold';
                    elseif ($rank === 2) $rankClass = 'silver';
                    elseif ($rank === 3) $rankClass = 'bronze';
                ?>
                    <div class="result-row<?php echo $isYou ? ' you' : ''; ?>">
                        <div class="rank <?php echo $rankClass; ?>"><?php echo $rank; ?>.</div>
                        <div class="player-name">
                            <div><?php echo htmlspecialchars($r['player_name']); ?><?php echo $isYou ? ' (toi)' : ''; ?></div>
                            <div class="stats">
                                ⏱️ <?php echo (int)($data['total_secs'] ?? 0); ?>s
                                | 🎯 <?php echo $accuracy; ?>%
                                | ❌ <?php echo $errs; ?> erreurs
                            </div>
                        </div>
                        <div class="score"><?php echo $r['score']; ?> pts</div>
                    </div>
                <?php endforeach; ?>
            </div>

            <center>
                <a href="<?php echo $backUrl; ?>" class="btn"><?php echo htmlspecialchars($backLabel); ?></a>
            </center>
        </section>
    </main>
</body>

</html>