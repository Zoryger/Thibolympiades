<?php
// Admin dashboard - Manager les jeux et joueurs
require_once __DIR__ . '/config.php';

// Dev mode
if (APP_DEBUG) {
    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);
}

// Protéger la page
if (empty($_SESSION['player_id']) || empty($_SESSION['player_admin'])) {
    header('Location: index.php');
    exit;
}

// Helper pour DB
function getPdo()
{
    return createPdoConnection();
}

// ---- CSRF (sécurité basique) ----
function csrf_token()
{
  if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
  }
  return $_SESSION['csrf_token'];
}

function check_csrf($token)
{
  // Check token validity
  return !empty($token) && hash_equals($_SESSION['csrf_token'] ?? '', $token);
}

// ---- Vérifier que c'est un admin ----
$db = getPdo();
$pid = $_SESSION['player_id'] ?? null;

if (!$pid) {
  header('Location: index.php');
  exit;
}

$q = $db->prepare('SELECT id, first_name, last_name, is_admin FROM players WHERE id = ? LIMIT 1');
$q->execute([$pid]);
$current = $q->fetch();

// Vérifier perms
if (!$current || !$current['is_admin']) {
  http_response_code(403);
  echo "<!doctype html><html><head><meta charset='utf-8'><title>Refusé</title></head><body style='font-family:sans-serif;padding:24px'>Accès refusé — admin seulement.</body></html>";
  exit;
}

// ---------- Actions POST ----------
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';

  // Delete player
  if ($action === 'delete_player' && check_csrf($_POST['csrf'] ?? '')) {
    $delId = (int)($_POST['player_id'] ?? 0);
    if ($delId > 0) {
      $q = $db->prepare('DELETE FROM players WHERE id = ?');
      $q->execute([$delId]);
      $msg = "Joueur #{$delId} supprimé.";
    }
  }

  // Add player
  if ($action === 'add_player' && check_csrf($_POST['csrf'] ?? '')) {
    $first = trim($_POST['first_name'] ?? '');
    $last  = trim($_POST['last_name'] ?? '');
    $sexe  = $_POST['sexe'] ?? null;
    $is_admin = isset($_POST['is_admin']) && $_POST['is_admin'] === '1' ? 1 : 0;

    if ($first !== '' && $last !== '' && $sexe !== null) {
      $q = $db->prepare('INSERT INTO players (first_name, last_name, sexe, is_admin) VALUES (?, ?, ?, ?)');
      $q->execute([$first, $last, $sexe, $is_admin]);
      $msg = 'Joueur ajouté.';
    } else {
      $msg = 'Prénom, nom et sexe requis.';
    }
  }

  // Edit player
  if ($action === 'edit_player' && check_csrf($_POST['csrf'] ?? '')) {
    $id = (int)($_POST['id'] ?? 0);
    $first = trim($_POST['first_name'] ?? '');
    $last  = trim($_POST['last_name'] ?? '');
    $sexe  = trim($_POST['sexe'] ?? '');
    $is_admin = isset($_POST['is_admin']) && $_POST['is_admin'] === '1' ? 1 : 0;
    if ($id > 0 && $first !== '' && $last !== '') {
      $q = $db->prepare('UPDATE players SET first_name = ?, last_name = ?, is_admin = ?, sexe = ? WHERE id = ?');
      $q->execute([$first, $last, $is_admin, $sexe, $id]);
      $msg = 'Joueur modifié.';
    } else $msg = 'Champs invalides.';
  }

  // Create game (version améliorée : OrdreGame / OrdreActuel + création des scores à 0)
if ($action === 'create_game' && check_csrf($_POST['csrf'] ?? '')) {
    $title = trim($_POST['title'] ?? '');
    $selectedPlayers = $_POST['players'] ?? [];
    $selectedPlayersIds = array_values(array_map('intval', $selectedPlayers));

    // Récupération de la liste de mini-jeux envoyée (doit être dans l'ordre voulu)
    $minigame = $_POST['minigame'] ?? []; // ex: [3,1,7]
    // Normalisation : entier >0 et suppression des doublons en conservant l'ordre
    $minigameIds = [];
    foreach ($minigame as $m) {
      $id = (int)$m;
      if ($id > 0 && !in_array($id, $minigameIds, true)) $minigameIds[] = $id;
    }

    if ($title === '') $title = 'Partie ' . date('Y-m-d H:i');

    if (count($selectedPlayersIds) === 0) {
      $msg = 'Sélectionne au moins un joueur.';
    } else {
      try {
        // transaction pour insérer game + lignes score atomiquement
        $db->beginTransaction();

        $playerJson = json_encode($selectedPlayersIds);

        // OrdreGame : CSV des mini-jeux dans l'ordre choisi (ex: "3,1,7")
        $ordreGameCsv = count($minigameIds) ? implode(',', $minigameIds) : null;

        // OrdreActuel : si on a des mini-jeux on met l'ID du premier, sinon 0
        $ordreActuel = 1;

        $sql = 'INSERT INTO games (title, player_ids, OrdreGame, OrdreActuel, created_by, created_at) VALUES (?, ?, ?, ?, ?, NOW())';
        $q = $db->prepare($sql);
        $q->execute([$title, $playerJson, $ordreGameCsv, $ordreActuel, $current['id']]);

        // id de la partie nouvellement créée
        $newGameId = (int)$db->lastInsertId();

        // Prépare l'insert dans score
        $insScore = $db->prepare('INSERT INTO score (ID_game, ID_player, score) VALUES (?, ?, ?)');

        foreach ($selectedPlayersIds as $pid) {
          // protège les valeurs
          $pid = (int)$pid;
          $insScore->execute([$newGameId, $pid, 0]);
        }

        $db->commit();
        $msg = 'Partie créée et scores initialisés.';
      } catch (Exception $e) {
        try { $db->rollBack(); } catch (Exception $_) {}
        $msg = 'Erreur lors de la création de la partie : ' . $e->getMessage();
      }
    }
}


  // Toggle game active / inactive
  if ($action === 'toggle_game' && check_csrf($_POST['csrf'] ?? '')) {
    $gid = (int)($_POST['game_id'] ?? 0);
    if ($gid > 0) {
      // Récupérer l'état courant
      $q = $db->prepare('SELECT active FROM games WHERE id = ? LIMIT 1');
      $q->execute([$gid]);
      $r = $q->fetch();
      if ($r) {
        $newState = ($r['active'] == 1) ? 0 : 1;
        $q = $db->prepare('UPDATE games SET active = ? WHERE id = ?');
        $q->execute([$newState, $gid]);
        $msg = 'Partie #' . $gid . ' est maintenant ' . ($newState ? 'active' : 'inactive') . '.';
      } else {
        $msg = 'Partie non trouvée.';
      }
    }
  }

  // modif OrdreGame
  // --- AJOUT : modifier OrdreGame / OrdreActuel proprement ---
  if ($action === 'ordre_game' && check_csrf($_POST['csrf'] ?? '')) {
    $gid = (int)($_POST['game_id'] ?? 0);
    $raw = trim($_POST['valOrdreGame'] ?? '');

    if ($gid > 0) {
      // Normaliser la chaine en une liste d'entiers valides
      // Acceptons "1,2,3" ou " 1 , 2 ,3 "
      $parts = $raw === '' ? [] : preg_split('/\s*,\s*/', $raw);
      $ids = [];
      foreach ($parts as $p) {
        $n = (int)$p;
        if ($n > 0 && !in_array($n, $ids, true)) $ids[] = $n;
      }

      // Construire la valeur CSV propre ou NULL si vide
      $ordreCsv = count($ids) ? implode(',', $ids) : null;
      // OrdreActuel = id du premier mini-jeu (ou NULL)
      $ordreActuel = 1;

      try {
        // Vérifier que la game existe (optionnel mais propre)
        $q = $db->prepare('SELECT id FROM games WHERE id = ? LIMIT 1');
        $q->execute([$gid]);
        $r = $q->fetch();

        if ($r) {
          // Mettre à jour OrdreGame et OrdreActuel
          $uStmt = $db->prepare('UPDATE games SET OrdreGame = ?, OrdreActuel = ? WHERE id = ?');
          // Si $ordreCsv est null, on passe null (il sera inséré comme NULL)
          $uStmt->execute([$ordreCsv, $ordreActuel, $gid]);

          $msg = 'Ordre de la partie #' . $gid . ' mis à jour.';
        } else {
          $msg = 'Partie non trouvée.';
        }
      } catch (PDOException $e) {
        // Ne pas divulguer d'informations sensibles ; log si besoin
        $msg = 'Erreur lors de la mise à jour (voir logs).';
        // error_log($e->getMessage());
      }
    } else {
      $msg = 'ID de partie invalide.';
    }
  }

  // modif OrdreValide
  if ($action === 'ordre_valide' && check_csrf($_POST['csrf'] ?? '')) {
    $gid = (int)($_POST['game_id'] ?? 0);
    $raw = trim($_POST['valOrdreValide'] ?? '');

    if ($gid > 0) {
      // Normaliser la chaine en une liste d'entiers valides
      // Acceptons "1,2,3" ou " 1 , 2 ,3 "
      $parts = $raw === '' ? [] : preg_split('/\s*,\s*/', $raw);
      $ids = [];
      foreach ($parts as $p) {
        $n = (int)$p;
        if ($n > 0 && !in_array($n, $ids, true)) $ids[] = $n;
      }

      // Construire la valeur CSV propre ou NULL si vide
      $ordreCsv = count($ids) ? implode(',', $ids) : null;
      // OrdreActuel = id du premier mini-jeu (ou NULL)
      $ordreActuel = 0;

      try {
        // Vérifier que la game existe (optionnel mais propre)
        $q = $db->prepare('SELECT id FROM games WHERE id = ? LIMIT 1');
        $q->execute([$gid]);
        $r = $q->fetch();

        if ($r) {
          // Mettre à jour OrdreGame et OrdreActuel
          $uStmt = $db->prepare('UPDATE games SET OrdreActuel = ? WHERE id = ?');
          // Si $ordreCsv est null, on passe null (il sera inséré comme NULL)
          $uStmt->execute([$ordreCsv, $gid]);

          $msg = 'Ordre de la partie #' . $gid . ' mis à jour.';
        } else {
          $msg = 'Partie non trouvée.';
        }
      } catch (PDOException $e) {
        // Ne pas divulguer d'informations sensibles ; log si besoin
        $msg = 'Erreur lors de la mise à jour (voir logs).';
        // error_log($e->getMessage());
      }
    } else {
      $msg = 'ID de partie invalide.';
    }
  }


  // Delete game
  if ($action === 'delete_game' && check_csrf($_POST['csrf'] ?? '')) {
    $gId = (int)($_POST['game_id'] ?? 0);
    if ($gId > 0) {
      $q = $db->prepare('DELETE FROM games WHERE id = ?');
      $q->execute([$gId]);
      $msg = "Partie #{$gId} supprimée.";
    }
  }
    
// === Save scores (upsert) ===
if ($action === 'save_scores' && check_csrf($_POST['csrf'] ?? '')) {
    $gid = (int)($_POST['game_id'] ?? 0);
    $postedScores = $_POST['score'] ?? [];      // array player_id => score
    $postedJeux = $_POST['jeuFini'] ?? [];      // array player_id => "1,2,3"

    if ($gid <= 0) {
        $msg = 'ID de partie invalide pour sauvegarde des scores.';
    } else {
        try {
            $db->beginTransaction();

            // statements préparés
            $sel = $db->prepare('SELECT ID FROM score WHERE ID_game = ? AND ID_player = ? LIMIT 1');
            $upd = $db->prepare('UPDATE score SET score = ?, jeuFini = ? WHERE ID = ?');
            $ins = $db->prepare('INSERT INTO score (ID_game, ID_player, score, jeuFini) VALUES (?, ?, ?, ?)');

            // union des pids fournis dans score ou jeuFini
            $pids = array_keys($postedScores + $postedJeux);

            foreach ($pids as $pidRaw) {
                $pid = (int)$pidRaw;
                if ($pid <= 0) continue;

                // valeur score (par défaut 0)
                $val = isset($postedScores[$pidRaw]) ? (int)$postedScores[$pidRaw] : 0;

                // jeuFini : sanitize -> keep digits and commas, remove duplicate commas/spaces
                $rawJeu = (string)($postedJeux[$pidRaw] ?? '');
                // supprimer tout ce qui n'est pas chiffre ou virgule
                $san = preg_replace('/[^0-9,]/', '', $rawJeu);
                // normaliser virgules (supprimer doublons et bords)
                $parts = array_filter(array_map('trim', explode(',', $san)), function($v){ return $v !== ''; });
                // cast to int and remove duplicates while preserving order
                $cleanParts = [];
                foreach ($parts as $p) {
                    $n = (int)$p;
                    if ($n > 0 && !in_array($n, $cleanParts, true)) $cleanParts[] = $n;
                }
                $jeuFiniClean = count($cleanParts) ? implode(',', $cleanParts) : null;

                // select existing
                $sel->execute([$gid, $pid]);
                $r = $sel->fetch();

                if ($r) {
                    // update existing row: score + jeuFini
                    $upd->execute([$val, $jeuFiniClean, $r['ID']]);
                } else {
                    // insert
                    $ins->execute([$gid, $pid, $val, $jeuFiniClean]);
                }
            }

            $db->commit();
            $msg = 'Scores et jeux finis sauvegardés.';
        } catch (Exception $e) {
            try { $db->rollBack(); } catch (Exception $_) {}
            $msg = 'Erreur lors de la sauvegarde des scores : ' . $e->getMessage();
        }
    }
}


}

// ---------- Fetch lists ----------
$players = $db->query('SELECT * FROM players ORDER BY id DESC')->fetchAll();
$games = $db->query('SELECT * FROM games ORDER BY id DESC LIMIT 50')->fetchAll();
$mini_games = $db->query('SELECT * FROM mini_game WHERE is_active = 1 ORDER BY id DESC')->fetchAll();

$csrf = csrf_token();
$displayName = htmlspecialchars($current['first_name'] . ' ' . $current['last_name']);
?>
<!doctype html>
<html lang="fr">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Thibolympiade <br> Admin</title>
  <link rel="stylesheet" href="style.css?v=<?= time(); ?>">
</head>

<body>
  <main class="center">
    <section class="card admin-card">
      <header class="admin-head">
        <div>
          <h1 style='text-align:center'>Thibolympiade <br> Admin</h1>
          <p class="subtitle small">Connecté en tant que <?php echo $displayName ?></p>
        </div>
        <div class="admin-actions">
          <form method="post" action="logout.php"><button class="btn ghost" type="submit">Se déconnecter</button></form>
        </div>
      </header>

      <?php if ($msg): ?>
        <div class="alert"><?php echo htmlspecialchars($msg); ?></div>
      <?php endif; ?>

      <!-- Add player -->
      <section class="box">
        <h2>Ajouter un joueur</h2>
        <form method="post" class="stack">
          <input type="hidden" name="csrf" value="<?php echo $csrf ?>">
          <input type="hidden" name="action" value="add_player">
          <div class="row">
            <label class="field">Prénom
              <input name="first_name" required style='width:35%'>
            </label><br><br>
            <label class="field">Nom
              <input name="last_name" required style='width:35%'>
            </label><br><br>
            <label class="field">Sexe<br>
              <label><input type="radio" name="sexe" value="F" required> Femme</label>
              <label><input type="radio" name="sexe" value="M" required> Homme</label>
            </label>
          </div><br>
          <label class="checkbox"><input type="checkbox" name="is_admin" value="1"> Donner les droits admin</label><br><br>
          <div class="row">
            <button class="btn" type="submit">Ajouter</button>
          </div>
        </form>
      </section>

      <!-- Create game -->
      <section class="box">
        <h2>Créer une partie</h2>
        <form method="post" class="stack">
          <input type="hidden" name="csrf" value="<?php echo $csrf ?>">
          <input type="hidden" name="action" value="create_game">
          <label class="field">Titre (optionnel)<input name="title" placeholder="Titre de la partie" style='width:35%'></label><br><br>
          <div class="small">Sélectionne les joueurs :</div><br>
          <div class="players-list">
            <?php foreach ($players as $p): ?>
              <label class="player-item">
                <input type="checkbox" name="players[]" value="<?php echo $p['id'] ?>">
                <span class="pid"><?php echo $p['id'] ?></span>
                <span><?php echo htmlspecialchars("{$p['first_name']} {$p['last_name']}"); ?></span>
                <?php if ($p['is_admin']): ?><span class="tag">admin</span><?php endif; ?>
              </label>
            <?php endforeach; ?>
          </div><br>

          <div class="small">Sélectionne les minis jeux :</div><br>
          <div class="players-list">
            <?php foreach ($mini_games as $p): ?>
              <label class="player-item">
                <input type="checkbox" name="minigame[]" value="<?php echo $p['id'] ?>">
                <span class="pid"><?php echo $p['id'] ?></span>
                <span><?php echo htmlspecialchars("{$p['name']} // {$p['game_type']}"); ?></span>
              </label>
            <?php endforeach; ?>
          </div><br>
          <div class="row">
            <button class="btn" type="submit">Créer la partie</button>
          </div>
        </form>
      </section>

      <!-- Players table -->
      <section class="box">
        <h2>Joueurs</h2>
        <div class="table-wrap">
          <table class="table">
            <thead>
              <tr>
                <th>ID</th>
                <th>Prénom</th>
                <th>Nom</th>
                <th>Admin</th>
                <th>Créé</th>
                <th style='width:250px;'>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($players as $p): ?>
                <tr>
                  <td class=""><?php echo $p['id'] ?></td>
                  <td><?php echo htmlspecialchars($p['first_name']) ?></td>
                  <td><?php echo htmlspecialchars($p['last_name']) ?></td>
                  <td class=""><?php echo $p['is_admin'] ? '✅' : '' ?></td>
                  <td class="small"><?php echo $p['created_at'] ?></td>
                  <td>
                    <form method="post" class="inline-form" style='flex-direction:row !important; flex-wrap:wrap;'>
                      <input type="hidden" name="csrf" value="<?php echo $csrf ?>">
                      <input type="hidden" name="action" value="edit_player">
                      <input type="hidden" name="id" value="<?php echo $p['id'] ?>">
                      <input name="first_name" value="<?php echo htmlspecialchars($p['first_name']) ?>" class="mini-input" style='width:45%'>
                      <input name="last_name" value="<?php echo htmlspecialchars($p['last_name']) ?>" class="mini-input" style='width:45%'>
                      <div style='display: flex;justify-content: center;align-items: end;'>
                        <label class="checkbox-inline"><input type="checkbox" name="is_admin" value="1" <?php echo $p['is_admin'] ? 'checked' : '' ?>> Admin</label>
                        <label class="field">
                          <center>Sexe</center>
                          <label><input type="radio" name="sexe" value="F" required <?php echo $p['sexe'] == "F" ? 'checked' : '' ?>> Femme</label>
                          <label><input type="radio" name="sexe" value="M" required <?php echo $p['sexe'] == "M" ? 'checked' : '' ?>> Homme</label>
                        </label>
                      </div>
                      <button class="btn small" type="submit">Modifier</button>
                    </form>

                    <form method="post" onsubmit="return confirm('Supprimer le joueur #<?php echo $p['id'] ?> ?')" class="inline-form">
                      <input type="hidden" name="csrf" value="<?php echo $csrf ?>">
                      <input type="hidden" name="action" value="delete_player">
                      <input type="hidden" name="player_id" value="<?php echo $p['id'] ?>">
                      <button class="btn ghost small" type="submit">Supprimer</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>


      <!-- Games -->
      <section class="box">
        <h2>Parties récentes</h2>
        <div class="table-wrap">
          <table class="table">
            <thead>
              <tr>
                <th>ID</th>
                <th>Titre</th>
                <th>Joueurs</th>
                <th>OrdreGame</th>
                <th>OrdreActuel</th>
                <th>Actif</th>
                <th>Créé le</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($games as $g): ?>
                <tr>
                  <td class=""><?php echo $g['id'] ?></td>
                  <td><?php echo htmlspecialchars($g['title']) ?></td>
                  <td class="small"><?php echo htmlspecialchars($g['player_ids']) ?></td>
                  <td class="small">
                    <form method="post" style="display:inline-flex;flex-direction:column;gap:6px;min-width:220px;">
                      <input type="hidden" name="csrf" value="<?php echo $csrf ?>">
                      <input type="hidden" name="action" value="ordre_game">
                      <input type="hidden" name="game_id" value="<?php echo $g['id'] ?>">

                      <!-- Champ texte : afficher la valeur actuelle (proprement échappée) -->
                      <input name="valOrdreGame" type="text" style="width:85px;padding:6px;border-radius:6px;border:1px solid rgba(255,255,255,0.06)"
                        value="<?php echo htmlspecialchars($g['OrdreGame'] ?? $g['OrdreGame'] ?? ''); ?>"
                        placeholder="ex: 3,1,7">

                      <div style="display:flex;flex-direction: column;gap:6px;margin-top:4px">
                        <button style='max-width:fit-content' class="btn small" type="submit">Enregistrer</button>
                      </div>
                    </form>
                  </td>

                  <td class="small">
                    <form method="post" style="display:inline-flex;flex-direction:column;gap:6px;min-width:220px;">
                      <input type="hidden" name="csrf" value="<?php echo $csrf ?>">
                      <input type="hidden" name="action" value="ordre_valide">
                      <input type="hidden" name="game_id" value="<?php echo $g['id'] ?>">

                      <!-- Champ texte : afficher la valeur actuelle (proprement échappée) -->
                      <input name="valOrdreValide" type="text" style="width:85px;padding:6px;border-radius:6px;border:1px solid rgba(255,255,255,0.06)"
                        value="<?php echo htmlspecialchars($g['OrdreActuel'] ?? $g['OrdreActuel'] ?? ''); ?>"
                        placeholder="ex: 3,1,7">

                      <div style="display:flex;flex-direction: column;gap:6px;margin-top:4px">
                        <button style='max-width:fit-content' class="btn small" type="submit">Enregistrer</button>
                      </div>
                    </form>
                  </td>

                  <td class=""><?php echo (!empty($g['active']) && $g['active'] == 1) ? '✅' : '' ?></td>
                  <td class="small"><?php echo $g['created_at'] ?></td>
                  <td>
                    <!-- Toggle active form -->
                    <form method="post" style="display:inline;margin-right:6px">
                      <input type="hidden" name="csrf" value="<?php echo $csrf ?>">
                      <input type="hidden" name="action" value="toggle_game">
                      <input type="hidden" name="game_id" value="<?php echo $g['id'] ?>">
                      <button class="btn <?php echo (!empty($g['active']) && $g['active'] == 1) ? 'ghost' : '' ?> small" type="submit">
                        <?php echo (!empty($g['active']) && $g['active'] == 1) ? 'Désactiver' : 'Activer' ?>
                      </button>
                    </form><br>

                    <!-- Optional: Delete game (careful!) -->
                    <form method="post" onsubmit="return confirm('Supprimer la partie #<?php echo $g['id'] ?> ?')" style="display:inline">
                      <input type="hidden" name="csrf" value="<?php echo $csrf ?>">
                      <input type="hidden" name="action" value="delete_game">
                      <input type="hidden" name="game_id" value="<?php echo $g['id'] ?>">
                      <button class="btn ghost small" type="submit">Supprimer</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>

		<!-- Scores / édition rapide pour une game active -->
<section class="box">
  <h2>Gérer les scores (partie active)</h2>

  <?php
  // récupérer parties actives courtes
  $activeGames = $db->query('SELECT id, title, player_ids FROM games WHERE active = 1 ORDER BY created_at DESC')->fetchAll();
  // id sélectionnée (GET) pour affichage
  $viewGameId = isset($_GET['view_game']) ? (int)$_GET['view_game'] : (count($activeGames) ? intval($activeGames[0]['id']) : 0);

  // si viewGameId est invalide, prend la première active
  if ($viewGameId <= 0 && count($activeGames)) $viewGameId = intval($activeGames[0]['id']);
  ?>

  <form method="get" style="display:flex;gap:8px;align-items:center;margin-bottom:12px">
    <label style="font-size:13px">Choisir une partie active :
      <select name="view_game" onchange="this.form.submit()" style="margin-left:8px;padding:6px;border-radius:6px">
        <?php foreach ($activeGames as $ag): ?>
          <option value="<?php echo intval($ag['id']); ?>" <?php echo ($viewGameId === (int)$ag['id']) ? 'selected' : ''; ?>>
            #<?php echo intval($ag['id']); ?> — <?php echo htmlspecialchars($ag['title'] ?: 'Partie sans titre'); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>
    <noscript><button class="btn small" type="submit">Voir</button></noscript>
  </form>

  <?php if ($viewGameId > 0): 
      // récupérer players de la partie
      $gstmt = $db->prepare('SELECT * FROM games WHERE id = ? LIMIT 1');
      $gstmt->execute([$viewGameId]);
      $gdata = $gstmt->fetch();

      // parse player_ids (json ou csv)
      $pv = [];
      if (!empty($gdata['player_ids'])) {
        $tmp = json_decode($gdata['player_ids'], true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($tmp)) {
          $pv = array_map('intval', $tmp);
        } else {
          $parts = preg_split('/\s*,\s*/', $gdata['player_ids']);
          $pv = array_map('intval', array_filter($parts, function($v){ return $v !== ''; }));
        }
      }

      if (count($pv) === 0) {
        echo '<div class="muted">Aucun joueur listé pour cette partie.</div>';
      } else {
        // récupérer les infos joueurs et scores en une requête
        $placeholders = implode(',', array_fill(0, count($pv), '?'));
        $playersStmt = $db->prepare("SELECT p.id, p.first_name, p.last_name, s.score, s.ID as score_row_id, s.jeuFini
                                     FROM players p
                                     LEFT JOIN score s ON s.ID_player = p.id AND s.ID_game = ?
                                     WHERE p.id IN ($placeholders)
                                     ORDER BY FIELD(p.id, $placeholders)");
        // build params: first param = game id, then player ids twice (once for IN placeholders)
        $params = array_merge([$viewGameId], $pv, $pv);
        $playersStmt->execute($params);
        $rs = $playersStmt->fetchAll();

        // form to update scores (POST)
        ?>
        <div class="table-wrap">
        <form method="post" onsubmit="return confirm('Sauvegarder les scores pour la partie #<?php echo intval($viewGameId); ?> ?')">
          <input type="hidden" name="csrf" value="<?php echo $csrf ?>">
          <input type="hidden" name="action" value="save_scores">
          <input type="hidden" name="game_id" value="<?php echo intval($viewGameId); ?>">
	
          <table class="table" style="width:100%;margin-top:8px">
            <thead>
              <tr><td>Joueur</td><td>Score</td><td>Jeux finis</td></tr>
            </thead>
            <tbody>
              <?php foreach ($rs as $r): 
                $pid = intval($r['id']);
                $pname = trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''));
                if ($pname === '') $pname = 'Joueur #' . $pid;
                $pscore = isset($r['score']) ? intval($r['score']) : 0;
                $jeuFini = $r['jeuFini'] ?? null;
              ?>
                <tr>
                  <td><?php echo htmlspecialchars($pname); ?> (#<?php echo $pid; ?>)</td>
                  <td style="width:120px">
                    <input type="number" name="score[<?php echo $pid; ?>]" value="<?php echo $pscore; ?>" min="0" style="width:100px;padding:6px;border-radius:6px">
                  </td>
                  <td>
                    <input type="text" name="jeuFini[<?php echo $pid; ?>]" value="<?php echo htmlspecialchars($jeuFini); ?>" placeholder="ex: 2,5" style="padding:6px;border-radius:6px;width:180px">
                    <div class="muted" style="font-size:12px">Entrez ids mini-jeux finis séparés par des virgules</div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
           

          <div style="margin-top:10px;display:flex;gap:8px">
            <button class="btn" type="submit">Enregistrer les scores</button>
            <a class="btn ghost" href="admin.php">Annuler</a>
          </div>
        </form>
             </div>
      <?php
      } // end if players count
    endif; // viewGameId
  ?>
</section>

        
    </section>
  </main>

  <script>
    (function() {
      document.addEventListener('DOMContentLoaded', function() {

        // Récupère toutes les .box et transforme
        document.querySelectorAll('.box').forEach(function(box, idx) {
          // éviter double transformation
          if (box.dataset.collapsible === '1') return;

          // repérer le titre existant (<h2>) dans la box
          var h2 = box.querySelector('h2');
          var titleText = h2 ? h2.textContent.trim() : ('Section ' + (idx + 1));

          // créer le header cliquable
          var head = document.createElement('div');
          head.className = 'box-head';
          head.setAttribute('role', 'button');
          head.setAttribute('tabindex', '0');
          head.setAttribute('aria-expanded', 'false');
          head.setAttribute('aria-controls', 'collapsible-' + idx);

          // titre
          var title = document.createElement('h2');
          title.textContent = titleText;

          // meta (optionnel) - place pour future info
          var meta = document.createElement('div');
          meta.className = 'meta';
          meta.innerHTML = ''; // tu peux mettre un résumé ici si tu veux

          // chevron / icone
          var chev = document.createElement('span');
          chev.className = 'chev';
          chev.innerHTML = '&#9654;'; // triangle ►

          // build head
          var left = document.createElement('div');
          left.style.display = 'flex';
          left.style.alignItems = 'center';
          left.style.gap = '12px';
          left.appendChild(title);

          var right = document.createElement('div');
          right.style.display = 'flex';
          right.style.alignItems = 'center';
          right.appendChild(chev);

          head.appendChild(left);
          head.appendChild(right);

          // créer le content wrapper et déplacer tout le contenu sauf le h2 dedans
          var content = document.createElement('div');
          content.className = 'collapsible-content';
          content.id = 'collapsible-' + idx;

          // déplacer les enfants (sauf le H2) vers content
          var children = Array.from(box.childNodes);
          children.forEach(function(node) {
            if (node === h2) return; // on supprime le h2 original
            content.appendChild(node);
          });

          // nettoyer le H2 original
          if (h2) h2.remove();

          // ajouter head + content dans la box
          box.appendChild(head);
          box.appendChild(content);

          // marquer transformé
          box.dataset.collapsible = '1';
          // fermé par défaut
          box.classList.remove('open');
          box.classList.add('collapsed');

          // toggle function
          function openPanel() {
            box.classList.add('open');
            box.classList.remove('collapsed');
            head.setAttribute('aria-expanded', 'true');
            // allow body lock on mobile if desired
          }

          function closePanel() {
            box.classList.remove('open');
            box.classList.add('collapsed');
            head.setAttribute('aria-expanded', 'false');
          }

          function toggle() {
            if (box.classList.contains('open')) closePanel();
            else openPanel();
          }

          // events : click + keyboard enter/space
          head.addEventListener('click', toggle);
          head.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ' || e.key === 'Spacebar') {
              e.preventDefault();
              toggle();
            }
          });

        }); // end foreach

      }); // DOMContentLoaded
    })();
  </script>


</body>

</html>