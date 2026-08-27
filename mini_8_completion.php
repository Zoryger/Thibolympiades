<?php
// mini_8_completion.php - Attendre que tous les joueurs terminent le Sniper de Couleurs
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

// Récupérer joueurs de la partie
$st = $db->prepare("SELECT player_ids FROM games WHERE id = ? LIMIT 1");
$st->execute([$gid]);
$r = $st->fetch();
if (!$r) {
    echo "Partie introuvable.";
    exit;
}

$pids = [];
if (!empty($r['player_ids'])) {
    $dec = json_decode($r['player_ids'], true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($dec)) {
        $pids = array_map('intval', $dec);
    } else {
        $parts = preg_split('/\s*,\s*/', $r['player_ids']);
        $pids = array_map('intval', array_filter($parts, fn($v) => $v !== ''));
    }
}
$totalPlayers = max(1, count($pids));

// Vérifier si tous les joueurs ont terminé le mini 8 via jeuFini dans la table score
$answered = 0;
$finished = [];

foreach ($pids as $pid) {
    $st2 = $db->prepare("SELECT jeuFini FROM score WHERE ID_game = ? AND ID_player = ? LIMIT 1");
    $st2->execute([$gid, $pid]);
    $scoreRow = $st2->fetch();

    if ($scoreRow && !empty($scoreRow['jeuFini'])) {
        $jeuFiniArray = json_decode($scoreRow['jeuFini'], true);
        if (is_array($jeuFiniArray) && in_array(8, $jeuFiniArray, true)) {
            $answered++;
            // Récupérer le nom du joueur
            $st_name = $db->prepare("SELECT CONCAT(first_name, ' ', last_name) FROM players WHERE id = ?");
            $st_name->execute([$pid]);
            $finished[$pid] = $st_name->fetchColumn() ?: "Joueur #$pid";
        }
    }
}

// Si tous ont répondu → résultats
if ($answered >= $totalPlayers) {
    header("Location: mini_8_results.php?game_id={$gid}");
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
            max-width: 480px;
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

        .waiting {
            text-align: center;
            padding: 24px 0;
        }

        .spinner {
            font-size: 32px;
            animation: spin 2s linear infinite;
        }

        @keyframes spin {
            to {
                transform: rotate(360deg);
            }
        }

        .list {
            margin: 16px 0;
        }

        .list-item {
            padding: 10px;
            margin: 6px 0;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 8px;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .list-item.finished {
            color: #00ff88;
        }

        .list-item.pending {
            color: rgba(230, 238, 248, 0.6);
        }

        .dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
        }

        .dot.finished {
            background: #00ff88;
        }

        .dot.pending {
            background: #888;
            animation: blink 1s infinite;
        }

        @keyframes blink {

            0%,
            100% {
                opacity: 1;
            }

            50% {
                opacity: 0.5;
            }
        }
    </style>
</head>

<body>
    <main class="center">
        <section class="card">
            <h1>🎯 Sniper de Couleurs</h1>
            <p class="subtitle">Résultats en cours…</p>

            <div class="waiting">
                <div class="spinner">⏳</div>
                <p style="margin-top: 12px; color: rgba(230,238,248,0.7);">
                    <?php echo $answered; ?> / <?php echo $totalPlayers; ?> joueurs ont finalisé
                </p>
            </div>

            <div class="list">
                <?php foreach ($pids as $pid): ?>
                    <?php $name = htmlspecialchars(
                        $db->query("SELECT CONCAT(first_name, ' ', last_name) FROM players WHERE id = " . (int)$pid)
                            ->fetchColumn() ?: 'Joueur #' . $pid
                    ); ?>
                    <div class="list-item <?php echo isset($finished[$pid]) ? 'finished' : 'pending'; ?>">
                        <div class="dot <?php echo isset($finished[$pid]) ? 'finished' : 'pending'; ?>"></div>
                        <?php echo $name; ?>
                        <?php echo isset($finished[$pid]) ? ' ✓' : ''; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <p style="font-size: 13px; color: rgba(230,238,248,0.6); margin-top: 16px; text-align: center;">
                La page se met à jour automatiquement chaque 2 secondes…
            </p>
        </section>
    </main>

    <script>
    <?php if ($gid === 25): ?>
    // Mode test : forcer la redirection après 2 refreshes
    const key = 'test_refresh_count_mini8';
    const count = parseInt(localStorage.getItem(key) || '0', 10) + 1;
    localStorage.setItem(key, count);

    if (count >= 2) {
        localStorage.removeItem(key);
        window.location.href = 'mini_8_results.php?game_id=25';
    } else {
        setTimeout(() => location.reload(), 2000);
    }
    <?php else: ?>
    // Auto-refresh every 2 seconds
    setTimeout(() => {
        location.reload();
    }, 2000);
    <?php endif; ?>
</script>
</body>

</html>