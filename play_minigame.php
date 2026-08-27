<?php
/**
 * Dispatcher principal des mini-jeux
 * Gère le chargement et les retours de résultats via AJAX
 */
require_once __DIR__ . '/config.php';

// Capture des paramètres d'entrée
$id_du_jeu = isset($_GET['mini_id']) ? (int)$_GET['mini_id'] : 0;
$has_m6 = isset($_GET['m6action']);
$has_m9 = isset($_GET['m9action']);
$has_m10 = isset($_GET['m10action']);

// Handler spécifique pour les appels API directs des mini-jeux 6, 9 et 10
if (($has_m6 && $id_du_jeu === 6) || ($has_m9 && $id_du_jeu === 9) || ($has_m10 && $id_du_jeu === 10)) {
    $conn = createPdoConnection();
    
    if (!$conn) {
        header('Content-Type: application/json');
        die(json_encode(['ok' => false, 'error' => 'No DB connection']));
    }

    $current_gid = isset($_GET['game_id']) ? (int)$_GET['game_id'] : null;
    $target_file = __DIR__ . "/mini_games/mini_{$id_du_jeu}.php";

    if (file_exists($target_file)) {
        // Créer les aliases de variables attendues par les mini-jeux
        $pdo = $conn;
        $game_id = $current_gid;
        $mini_id = $id_du_jeu;
        
        include $target_file;
        exit; // On s'arrête ici si le fichier gère sa propre sortie
    } else {
        header('Content-Type: application/json');
        die(json_encode(['ok' => false, 'error' => 'Game component missing']));
    }
}

// Sécurité : session obligatoire pour l'affichage
if (!isset($_SESSION['player_id']) || empty($_SESSION['player_id'])) {
    header('Location: index.php');
    exit;
}

$active_player_id = (int) $_SESSION['player_id'];
$conn = createPdoConnection();

if (!$conn) {
    http_response_code(500);
    die("Internal Server Error: DB Link failed");
}

// Gestion simple du jeton de sécurité
function get_session_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf_token'];
}

// Détection requête AJAX pour enregistrement des scores
$is_special_call = (isset($_GET['m6action']) && (int)$_GET['mini_id'] === 6) ||
                   (isset($_GET['m9action']) && (int)$_GET['mini_id'] === 9) ||
                   (isset($_GET['m10action']) && (int)$_GET['mini_id'] === 10);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$is_special_call) {
    $raw_data = file_get_contents('php://input');
    $payload = json_decode($raw_data, true);

    if (is_array($payload)) {
        // Check sécu CSRF
        $incoming_token = $payload['csrf'] ?? '';
        if (!hash_equals($_SESSION['csrf_token'] ?? '', (string)$incoming_token)) {
            http_response_code(403);
            die(json_encode(['ok' => false, 'error' => 'Security token mismatch']));
        }

        $mini_ref = (int)($payload['mini_id'] ?? 0);
        $game_ref = ($payload['game_id'] !== 'null' && isset($payload['game_id'])) ? (int)$payload['game_id'] : null;
        $pts = isset($payload['score']) ? (int)$payload['score'] : null;
        $extra_logs = $payload['data'] ?? null;

        if ($mini_ref > 0) {
            try {
                $conn->beginTransaction();

                // 1. Log du résultat brut
                $ins_res = $conn->prepare('INSERT INTO game_results (game_id, mini_id, player_id, score, data) VALUES (?, ?, ?, ?, ?)');
                $blob = $extra_logs ? json_encode($extra_logs, JSON_UNESCAPED_UNICODE) : null;
                $ins_res->execute([$game_ref, $mini_ref, $active_player_id, $pts, $blob]);
                $last_id = (int)$conn->lastInsertId();

                // 2. Update du flag jeuFini dans la table score
                if ($game_ref && $game_ref > 0) {
                    $check = $conn->prepare('SELECT ID, jeuFini FROM score WHERE ID_game = ? AND ID_player = ? LIMIT 1');
                    $check->execute([$game_ref, $active_player_id]);
                    $row = $check->fetch();

                    if ($row) {
                        $list = [];
                        $raw_fini = $row['jeuFini'] ?? '';

                        if (!empty(trim($raw_fini))) {
                            $decoded = json_decode($raw_fini, true);
                            $list = is_array($decoded) ? array_map('intval', $decoded) : 
                                    array_map('intval', array_filter(explode(',', $raw_fini)));
                        }

                        if (!in_array($mini_ref, $list, true)) {
                            $list[] = $mini_ref;
                            $upd = $conn->prepare('UPDATE score SET jeuFini = ? WHERE ID = ?');
                            $upd->execute([json_encode(array_values($list)), $row['ID']]);
                        }
                    } else {
                        // Nouveau record de score
                        $init_json = json_encode([$mini_ref]);
                        $val_score = $pts ?? 0;
                        $conn->prepare('INSERT INTO score (ID_game, ID_player, score, jeuFini) VALUES (?, ?, ?, ?)')
                             ->execute([$game_ref, $active_player_id, $val_score, $init_json]);
                    }
                }

                $conn->commit();
                header('Content-Type: application/json');
                echo json_encode(['ok' => true, 'id' => $last_id]);
                exit;

            } catch (PDOException $ex) {
                if ($conn->inTransaction()) $conn->rollBack();
                http_response_code(500);
                die(json_encode(['ok' => false, 'error' => 'DB Write Error', 'msg' => $ex->getMessage()]));
            }
        }
    }
}

// Logique d'affichage (GET)
$m_id = isset($_GET['mini_id']) ? (int)$_GET['mini_id'] : 0;
$g_id = !empty($_GET['game_id']) ? (int)$_GET['game_id'] : null;

if ($m_id <= 0) die("Paramètre manquant.");

$get_meta = $conn->prepare('SELECT * FROM mini_game WHERE id = ? LIMIT 1');
$get_meta->execute([$m_id]);
$game_info = $get_meta->fetch();

if (!$game_info) die("Le mini-jeu {$m_id} n'existe pas en base.");

$path_mini = __DIR__ . "/mini_games/mini_{$m_id}.php";
$can_load = is_file($path_mini);
$security_key = get_session_token();

// Alias des variables pour les mini-jeux (ils s'attendent à $pdo, $mini_id, $game_id, $csrf)
$pdo = $conn;
$mini_id = $m_id;
$game_id = $g_id;
$csrf = $security_key;

?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Play - <?php echo htmlspecialchars($game_info['name']); ?></title>
    <link rel="stylesheet" href="style.css">
    <style>
        body {
            background: #071033;
            background: linear-gradient(180deg, #071033 0%, #04102a 100%);
            color: #e6eef8;
            font-family: 'Inter', sans-serif;
            margin: 0; padding: 15px;
        }
        .wrapper {
            display: flex; justify-content: center; align-items: flex-start;
        }
        .main-container {
            width: 100%; max-width: 920px;
            background: rgba(255, 255, 255, 0.02);
            padding: 20px; border-radius: 10px;
        }
        .viewport-game {
            margin: 20px 0 40px 0; padding: 15px;
            background: rgba(0, 0, 0, 0.2);
            border-radius: 8px; min-height: 300px;
        }
        .sub-text { color: rgba(230, 238, 248, 0.6); font-size: 0.9rem; }
        .action-btn {
            padding: 10px 20px; border-radius: 6px; border: none;
            background: linear-gradient(135deg, #7c5cff 0%, #4cc0ff 100%);
            color: #04102a; font-weight: 600; cursor: pointer;
        }
        .action-btn.danger { background: #d32f2f; color: white; text-decoration: none; display: inline-block; }
    </style>
</head>
<body>

<main class="wrapper">
    <section class="main-container">
        <header style="display:flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-start;">
            <div style="flex: 1; min-width: 300px;">
                <h2 style="margin: 0 0 10px 0;">Module : <?php echo htmlspecialchars($game_info['name']); ?></h2>
                <div class="sub-text" style="background:#99236B; color:#fff; padding:8px; border-radius:4px;">
                    <?php echo nl2br(htmlspecialchars($game_info['description'] ?? '')); ?>
                </div>
            </div>
            <div style="text-align: right;">
                <p style="font-size: 0.85rem; opacity: 0.8;">Utilisateur : <?php echo htmlspecialchars($_SESSION['player_name'] ?? 'Inconnu'); ?></p>
                <a class="action-btn danger" href="home.php">Quitter</a>
            </div>
        </header>

        <div class="viewport-game" id="game-area">
            <?php if ($can_load): ?>
                <?php include $path_mini; ?>
            <?php else: ?>
                <div style="text-align:center; padding:40px;">
                    <p>Composant <code>mini_<?php echo $m_id; ?>.php</code> introuvable.</p>
                    <div style="margin-top:20px;">
                        <button class="action-btn" onclick="sendDevScore(100)">Debug Win (100)</button>
                        <button class="action-btn" style="background:#444; color:#ccc" onclick="sendDevScore(0)">Debug Lose (0)</button>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </section>
</main>

<script>
    // Dispatcher de résultat global
    window.reportMinigameResult = function(obj) {
        const stats = obj || {};
        stats._timestamp = Date.now();

        const dataOut = {
            csrf: '<?php echo $security_key ?>',
            mini_id: <?php echo (int)$m_id; ?>,
            game_id: <?php echo is_null($g_id) ? 'null' : (int)$g_id; ?>,
            score: (stats.score !== undefined) ? stats.score : 0,
            data: stats
        };

        // Verrouillage des interactions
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
            throw new Error("Bad Response from server");
        })
        .then(parsed => {
            if (parsed.ok) {
                window.location.href = 'home.php';
            } else {
                throw new Error(parsed.error || "Unknown error");
            }
        })
        .catch(err => {
            console.error("Upload failed:", err);
            alert("Erreur de transmission : " + err.message);
            document.querySelectorAll('button').forEach(btn => btn.disabled = false);
        });
    };

    // Helper pour le mode debug
    function sendDevScore(s) {
        window.reportMinigameResult({ score: s, debug: true });
    }
</script>

</body>
</html>