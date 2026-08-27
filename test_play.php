<?php
/**
 * test_play.php — Version test des mini-jeux
 * Identique à play_minigame.php mais sans session de jeu
 * Les résultats sont enregistrés mais marqués comme test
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
    http_response_code(500);
    die("Erreur de connexion à la base de données");
}

$check = $db->prepare("SELECT is_test_account FROM players WHERE id = ? LIMIT 1");
$check->execute([$pid]);
$player = $check->fetch();

if (!$player || !$player['is_test_account']) {
    http_response_code(403);
    die("Accès refusé.");
}

// Récupérer le mini-jeu demandé
$m_id = isset($_GET['mini_id']) ? (int)$_GET['mini_id'] : 0;
if ($m_id <= 0) {
    die("Mini-jeu invalid");
}

$get_meta = $db->prepare('SELECT * FROM mini_game WHERE id = ? LIMIT 1');
$get_meta->execute([$m_id]);
$game_info = $get_meta->fetch();

if (!$game_info) {
    die("Le mini-jeu {$m_id} n'existe pas");
}

$path_mini = __DIR__ . "/mini_games/mini_{$m_id}.php";
$can_load = is_file($path_mini);

// Fonction pour générer/récupérer le token CSRF
function get_session_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf_token'];
}

$security_key = get_session_token();

// Gestion des résultats POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw_data = file_get_contents('php://input');
    $payload = json_decode($raw_data, true);

    if (is_array($payload)) {
        // Vérifier CSRF
        $incoming_token = $payload['csrf'] ?? '';
        if (!hash_equals($_SESSION['csrf_token'] ?? '', (string)$incoming_token)) {
            http_response_code(403);
            die(json_encode(['ok' => false, 'error' => 'CSRF invalid']));
        }

        $mini_ref = (int)($payload['mini_id'] ?? 0);
        $pts = isset($payload['score']) ? (int)$payload['score'] : null;
        $extra_logs = $payload['data'] ?? null;

        if ($mini_ref > 0 && $pts !== null) {
            try {
                // Enregistrer dans game_results avec game_id = NULL pour marquer comme test
                $ins = $db->prepare('INSERT INTO game_results (game_id, mini_id, player_id, score, data) VALUES (?, ?, ?, ?, ?)');
                $blob = $extra_logs ? json_encode($extra_logs, JSON_UNESCAPED_UNICODE) : null;
                $ins->execute([null, $mini_ref, $pid, $pts, $blob]);
                
                header('Content-Type: application/json');
                echo json_encode(['ok' => true, 'message' => 'Test enregistré']);
                exit;
            } catch (PDOException $e) {
                http_response_code(500);
                die(json_encode(['ok' => false, 'error' => 'DB error']));
            }
        }
    }
}

// Alias des variables pour les mini-jeux
$pdo = $db;
$mini_id = $m_id;
$game_id = $_GET['game_id']; // Pas de game_id en mode test
$csrf = $security_key;
$g_id = $_GET['game_id'];
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=5">
    <title>🧪 <?php echo htmlspecialchars($game_info['name']); ?> - Test</title>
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
            padding: 0;
        }

        .wrapper {
            display: flex;
            justify-content: center;
            align-items: flex-start;
            padding: 12px;
            min-height: 100vh;
        }

        .main-container {
            width: 100%;
            max-width: 1000px;
            background: transparent;
            padding: 0;
            border-radius: 0;
        }

        .test-header-bar {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            margin-bottom: 16px;
            padding: 12px 14px;
            background: linear-gradient(135deg, rgba(124, 92, 255, 0.1), rgba(76, 192, 255, 0.1));
            border-radius: 10px;
            border: 1px solid rgba(124, 92, 255, 0.2);
        }

        .header-left {
            flex: 1;
            min-width: 200px;
        }

        .header-left h2 {
            margin: 0 0 6px;
            font-size: clamp(18px, 5vw, 20px);
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: 700;
            color: #4cc0ff;
        }

        .test-badge-header {
            display: inline-block;
            background: rgba(76, 192, 255, 0.2);
            padding: 4px 10px;
            border-radius: 4px;
            font-size: 10px;
            font-weight: 700;
            color: #4cc0ff;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            margin-right: 8px;
        }

        .header-left p {
            margin: 0;
            font-size: 12px;
            color: rgba(230, 238, 248, 0.7);
            line-height: 1.4;
        }

        .header-right {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 8px;
            text-align: right;
        }

        .header-right p {
            margin: 0;
            font-size: 11px;
            color: rgba(230, 238, 248, 0.6);
        }

        .back-btn-test {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 14px;
            background: linear-gradient(135deg, rgba(76, 192, 255, 0.15), rgba(124, 92, 255, 0.15));
            border: 1px solid rgba(76, 192, 255, 0.3);
            border-radius: 6px;
            color: #4cc0ff;
            text-decoration: none;
            font-weight: 600;
            font-size: 12px;
            transition: all 0.2s ease;
            cursor: pointer;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }

        .back-btn-test:hover {
            background: linear-gradient(135deg, rgba(76, 192, 255, 0.25), rgba(124, 92, 255, 0.25));
            border-color: rgba(76, 192, 255, 0.5);
            transform: translateX(-2px);
        }

        .viewport-game {
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid rgba(124, 92, 255, 0.2);
            border-radius: 12px;
            min-height: 400px;
            padding: 14px;
            overflow: auto;
        }

        @media (max-width: 767px) {
            .test-header-bar {
                flex-direction: column;
                gap: 12px;
            }

            .header-right {
                align-items: flex-start;
                text-align: left;
            }

            .viewport-game {
                min-height: 300px;
                padding: 10px;
            }
        }
    </style>
</head>
<body>

<main class="wrapper">
    <section class="main-container">
        <div class="test-header-bar">
            <div class="header-left">
                <h2>
                    <span class="test-badge-header">🧪 Test</span>
                    <?php echo htmlspecialchars($game_info['name']); ?>
                </h2>
                <p><?php echo nl2br(htmlspecialchars($game_info['description'] ?? '')); ?></p>
            </div>
            <div class="header-right">
                <p>Mode: <strong>TEST</strong></p>
                <a href="test_minigame.php" class="back-btn-test">← Retour</a>
            </div>
        </div>

        <div class="viewport-game" id="game-area">
            <?php if ($can_load): ?>
                <?php include $path_mini; ?>
            <?php else: ?>
                <div style="text-align:center;padding:40px;color:rgba(230,238,248,0.7)">
                    <p style="font-size:14px;margin-bottom:8px">⚠️ Mini-jeu non disponible</p>
                    <p style="font-size:12px;color:rgba(230,238,248,0.5)">mini_<?php echo $m_id; ?>.php est introuvable</p>
                </div>
            <?php endif; ?>
        </div>
    </section>
</main>

<script>
    // Dispatcher résultats mode test
    window.reportMinigameResult = function(obj) {
        const stats = obj || {};
        stats._timestamp = Date.now();
        stats._testMode = true;

        const dataOut = {
            csrf: '<?php echo $security_key ?>',
            mini_id: <?php echo (int)$m_id; ?>,
            game_id: null,
            score: (stats.score !== undefined) ? stats.score : 0,
            data: stats
        };

        document.querySelectorAll('button').forEach(btn => btn.disabled = true);

        fetch(window.location.href, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(dataOut)
        })
        .then(res => {
            if (res.headers.get("content-type")?.includes("application/json")) {
                return res.json();
            }
            throw new Error("Invalid response");
        })
        .then(parsed => {
            if (parsed.ok) {
                setTimeout(() => {
                    window.location.href = 'test_minigame.php';
                }, 1500);
                alert('✅ Test enregistré!');
            } else {
                throw new Error(parsed.error || "Unknown error");
            }
        })
        .catch(err => {
            console.error("Upload failed:", err);
            alert("❌ Erreur: " + err.message);
            document.querySelectorAll('button').forEach(btn => btn.disabled = false);
        });
    };

    function testDevScore(s) {
        window.reportMinigameResult({ score: s, debug: true });
    }
</script>

</body>
</html>
