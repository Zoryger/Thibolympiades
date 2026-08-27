<?php
require_once __DIR__ . '/config.php';

// Connexion PDO
try {
    $db = createPdoConnection();
    if (!$db) {
        throw new Exception('DB connection failed');
    }
} catch (Exception $e) {
    die("Erreur DB : " . htmlspecialchars($e->getMessage()));
}

// Vérification session
if (empty($_SESSION['player_id'])) {
    die("Session invalide");
}

$currentPlayerId = (int)$_SESSION['player_id'];

// Vérification POST
if (empty($_POST['game_id']) || empty($_POST['points'])) {
    die("Données manquantes");
}

$gid = (int)$_POST['game_id'];
$points  = $_POST['points'];

// On ne garde que les points du joueur courant
if (!isset($points[$currentPlayerId])) {
    die("Aucun point à attribuer pour ce joueur");
}

$pts = (int)$points[$currentPlayerId];

try {
    $q = $db->prepare("
        UPDATE score
        SET score = score + ?
        WHERE ID_game = ? AND ID_player = ?
    ");
    $q->execute([$pts, $gid, $currentPlayerId]);
} catch (PDOException $e) {
    die("Erreur SQL : " . htmlspecialchars($e->getMessage()));
}

// Redirection vers home.php
?>
<!doctype html>
<html lang="fr">

<head>
    <meta charset="utf-8">
    <title>Mini-jeu terminé</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        body {
            background: linear-gradient(180deg, #071033, #04102a);
            color: #e6eef8;
            font-family: Inter, system-ui, Arial;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
        }

        .card {
            background: rgba(255, 255, 255, 0.02);
            padding: 24px;
            border-radius: 12px;
            text-align: center;
        }
    </style>
</head>

<body>
    <div class="card">
        <h2>✅ Points enregistrés !</h2>
        <p>Redirection vers l’accueil…</p>
    </div>
    <script>
        setTimeout(() => {
            window.location.href = 'home.php';
        }, 2000);
    </script>
</body>

</html>