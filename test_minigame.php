<?php

/**
 * test_minigame.php — Mode Test
 * Permet de choisir et rejouer les mini-jeux librement sans blocage
 * Réservé aux comptes test (is_test_account = 1)
 */
require_once __DIR__ . '/config.php';

// Vérifier authentification
if (empty($_SESSION['player_id'])) {
    header('Location: index.php');
    exit;
}

$pid = (int) $_SESSION['player_id'];

// Vérifier que c'est un compte test
$db = createPdoConnection();
if (!$db) {
    die("Erreur de connexion à la base de données");
}

$check = $db->prepare("SELECT is_test_account FROM players WHERE id = ? LIMIT 1");
$check->execute([$pid]);
$player = $check->fetch();

if (!$player || !$player['is_test_account']) {
    http_response_code(403);
    die("Accès refusé. Mode test réservé aux comptes test.");
}
$game_id = $_GET['game_id'] ?? null;

// Mini-jeux en cours de développement (afficher un avertissement)
$wip_games = [10];

// Récupérer la liste des mini-jeux
$games = $db->query("SELECT id, name, description FROM mini_game ORDER BY id")->fetchAll();

// Traitement POST: redirection vers le mini-jeu sélectionné
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mini_id = isset($_POST['mini_id']) ? (int)$_POST['mini_id'] : 0;
    if ($mini_id > 0) {
        header("Location: test_play.php?mini_id={$mini_id}&game_id={$game_id}");
        exit;
    }
}

?>
<!doctype html>
<html lang="fr">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=5">
    <title>🧪 Mode Test - Thibolympiade</title>
    <link rel="stylesheet" href="style.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: linear-gradient(135deg, #0a1628 0%, #1c0845 100%);
            color: #e6eef8;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', 'Roboto', 'Inter', sans-serif;
            min-height: 100vh;
            padding: 12px;
        }

        .test-container {
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
        }

        .test-header {
            text-align: center;
            margin-bottom: 32px;
            padding: 24px 16px;
            background: linear-gradient(135deg, rgba(124, 92, 255, 0.1), rgba(76, 192, 255, 0.1));
            border-radius: 12px;
            border: 1px solid rgba(124, 92, 255, 0.2);
        }

        .test-header h1 {
            margin: 0 0 8px;
            font-size: clamp(24px, 6vw, 36px);
            color: #4cc0ff;
            font-weight: 700;
            letter-spacing: -0.5px;
        }

        .test-header p {
            margin: 4px 0 0;
            color: rgba(230, 238, 248, 0.7);
            font-size: clamp(13px, 3vw, 14px);
            font-weight: 500;
        }

        .test-badge {
            display: inline-block;
            background: linear-gradient(135deg, #4cc0ff, #7c5cff);
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            margin-top: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            box-shadow: 0 4px 12px rgba(76, 192, 255, 0.3);
        }

        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 16px;
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.15);
            border-radius: 8px;
            color: #e6eef8;
            text-decoration: none;
            font-weight: 600;
            font-size: 13px;
            margin-bottom: 16px;
            transition: all 0.2s ease;
            cursor: pointer;
        }

        .back-btn:hover {
            background: rgba(255, 255, 255, 0.12);
            border-color: rgba(255, 255, 255, 0.25);
            transform: translateX(-2px);
        }

        .info-box {
            background: linear-gradient(135deg, rgba(76, 192, 255, 0.08), rgba(124, 92, 255, 0.08));
            border: 1px solid rgba(76, 192, 255, 0.2);
            padding: 16px;
            border-radius: 8px;
            margin-bottom: 28px;
            font-size: 13px;
            color: rgba(230, 238, 248, 0.85);
            line-height: 1.6;
        }

        .info-box strong {
            color: #4cc0ff;
        }

        .games-grid {
            display: grid;
            gap: 12px;
            margin-top: 8px;
        }

        @media (min-width: 480px) {
            .games-grid {
                grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
                gap: 16px;
            }
        }

        @media (min-width: 768px) {
            .games-grid {
                grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
                gap: 18px;
            }
        }

        .game-card {
            background: linear-gradient(135deg, rgba(124, 92, 255, 0.12), rgba(76, 192, 255, 0.08));
            border: 1px solid rgba(124, 92, 255, 0.25);
            border-radius: 12px;
            padding: 16px;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.23, 1, 0.320, 1);
            text-decoration: none;
            color: inherit;
            display: flex;
            flex-direction: column;
            height: 100%;
            position: relative;
            overflow: hidden;
        }

        .game-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(135deg, rgba(76, 192, 255, 0.1), transparent);
            opacity: 0;
            transition: opacity 0.3s ease;
            pointer-events: none;
        }

        .game-card:active {
            background: linear-gradient(135deg, rgba(124, 92, 255, 0.2), rgba(76, 192, 255, 0.15));
            transform: scale(0.98);
        }

        @media (hover: hover) {
            .game-card:hover {
                background: linear-gradient(135deg, rgba(124, 92, 255, 0.2), rgba(76, 192, 255, 0.15));
                border-color: rgba(76, 192, 255, 0.5);
                transform: translateY(-4px);
                box-shadow: 0 12px 28px rgba(124, 92, 255, 0.25);
            }

            .game-card:hover::before {
                opacity: 1;
            }
        }

        .game-card>* {
            position: relative;
            z-index: 1;
        }

        .game-card-id {
            display: inline-block;
            background: rgba(76, 192, 255, 0.2);
            padding: 4px 10px;
            border-radius: 4px;
            font-size: 10px;
            font-weight: 700;
            color: #4cc0ff;
            width: fit-content;
            margin-bottom: 10px;
            letter-spacing: 0.3px;
            text-transform: uppercase;
        }

        .game-card-name {
            font-size: clamp(14px, 4vw, 16px);
            font-weight: 700;
            color: #7c5cff;
            margin: 0 0 10px;
            line-height: 1.3;
        }

        .game-card-desc {
            font-size: 12px;
            color: rgba(230, 238, 248, 0.65);
            flex-grow: 1;
            margin-bottom: 14px;
            line-height: 1.4;
        }

        .game-card-btn {
            background: linear-gradient(135deg, #7c5cff 0%, #4cc0ff 100%);
            color: #04102a;
            border: none;
            padding: 10px 14px;
            border-radius: 6px;
            font-weight: 700;
            font-size: 12px;
            cursor: pointer;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            transition: all 0.2s ease;
            box-shadow: 0 4px 12px rgba(76, 192, 255, 0.2);
        }

        .game-card-btn:active {
            transform: scale(0.96);
        }

        @media (hover: hover) {
            .game-card-btn:hover {
                transform: translateY(-2px);
                box-shadow: 0 6px 16px rgba(76, 192, 255, 0.3);
            }
        }

        /* ── Badge WIP ── */
        .wip-banner {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            background: rgba(255, 170, 0, 0.1);
            border: 1px solid rgba(255, 170, 0, 0.35);
            border-radius: 7px;
            padding: 8px 10px;
            margin-bottom: 12px;
            position: relative;
        }

        .wip-icon {
            font-size: 15px;
            flex-shrink: 0;
            line-height: 1.4;
        }

        .wip-text {
            font-size: 11px;
            color: rgba(255, 200, 80, 0.9);
            line-height: 1.5;
            font-weight: 600;
        }

        .wip-text span {
            display: block;
            font-weight: 700;
            color: #ffb830;
            margin-bottom: 1px;
        }

        /* Tooltip au survol de l'icône info */
        .wip-info-wrap {
            position: relative;
            display: inline-flex;
            align-items: center;
            cursor: default;
            margin-left: 2px;
        }

        .wip-info-wrap .wip-tooltip {
            display: none;
            position: absolute;
            bottom: calc(100% + 6px);
            left: 50%;
            transform: translateX(-80%);
            background: #1a1530;
            border: 1px solid rgba(255, 170, 0, 0.4);
            border-radius: 7px;
            padding: 8px 10px;
            font-size: 11px;
            color: rgba(230, 238, 248, 0.85);
            white-space: nowrap;
            z-index: 10000;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.5);
            pointer-events: none;
            line-height: 1.5;
        }

        .wip-info-wrap:hover .wip-tooltip {
            display: block;
        }
    </style>
</head>

<body>

    <div class="test-container">
        <a href="home.php" class="back-btn">← Retour à l'accueil</a>

        <div class="test-header">
            <h1>🧪 Mode Test</h1>
            <p>Sélectionnez un mini-jeu à tester</p>
            <div class="test-badge">✓ Testeur</div>
        </div>

        <div class="info-box">
            <strong>💡 Conseil:</strong> Testez tous les mini-jeux autant de fois que vous le souhaitez. <b>Certains mini-jeu peuvent être un peu différent en mode test pour pouvoir tester de manière optimale !</b>
        </div>

        <div class="games-grid">
            <?php foreach ($games as $game): ?>
                <?php $is_wip = in_array((int)$game['id'], $wip_games); ?>
                <form method="POST" action="" style="display: contents;">
                    <input type="hidden" name="mini_id" value="<?php echo $game['id']; ?>">
                    <button type="submit" class="game-card">
                        <div class="game-card-id">Mini #<?php echo $game['id']; ?></div>
                        <div class="game-card-name"><?php echo htmlspecialchars($game['name']); ?></div>

                        <?php if ($is_wip): ?>
                            <div class="wip-banner" onclick="event.stopPropagation()">
                                <span class="wip-icon">⚠️</span>
                                <div class="wip-text">
                                    <span>En cours de développement</span>
                                    Des bugs peuvent apparaître lors du test.
                                </div>
                                <div class="wip-info-wrap" title="">
                                    <span style="font-size:13px; color:#ffb830; margin-left:4px;">ℹ️</span>
                                    <div class="wip-tooltip">
                                        Ce mini-jeu n'est pas encore finalisé.<br>
                                        Certaines fonctionnalités peuvent manquer<br>
                                        ou se comporter de façon inattendue.
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="game-card-desc">
                            <?php echo htmlspecialchars($game['description'] ?? '—'); ?>
                        </div>
                        <div type="submit" class="game-card-btn">▶ Tester</div>
                    </button>
                </form>
            <?php endforeach; ?>
        </div>
    </div>

</body>

</html>