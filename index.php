<?php
// Page de connexion - Auth joueurs
require_once __DIR__ . '/config.php';

// Afficher les erreurs en développement
if (APP_DEBUG) {
  ini_set('display_errors', 1);
  ini_set('display_startup_errors', 1);
  error_reporting(E_ALL);
}

$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // Récupérer et nettoyer les données
  $prenom = strtolower(trim($_POST['first_name'] ?? ''));
  $nom = strtolower(trim($_POST['last_name'] ?? ''));

  // Validation simple
  if ($prenom === '' || $nom === '') {
    $msg = 'Veuillez saisir votre prénom et nom.';
  } else {
    // Connexion à la BDD
    $db = createPdoConnection();

    if (!$db) {
      var_dump($db);
      $msg = 'Problème de connexion à la base. Réessaye plus tard ou contacte un admin.';
    } else {
      try {
        // Chercher le joueur
        $query = 'SELECT id, first_name, last_name, is_admin FROM players WHERE first_name = ? AND last_name = ? LIMIT 1';
        $p = $db->prepare($query);
        $p->execute([$prenom, $nom]);
        $user = $p->fetch();

        if ($user) {
          // Joueur trouvé -> créer la session
          $_SESSION['player_id'] = $user['id'];
          $_SESSION['player_admin'] = $user['is_admin'];
          $_SESSION['player_name'] = $user['first_name'] . ' ' . $user['last_name'];

          // Rediriger selon le rôle
          if ($user['is_admin'] == 1) {
            header('Location: admin.php');
            exit;
          } else {
            header('Location: home.php');
            exit;
          }
        } else {
          $msg = 'Utilisateur non trouvé. Vérifiez votre prénom/nom ou demandez l\'inscription.';
        }
      } catch (PDOException $ex) {
        $msg = 'Erreur BDD: ' . htmlspecialchars($ex->getMessage());
      }
    }
  }
}
?>
<!doctype html>
<html lang="fr">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Thibolympiade — Connexion</title>
  <link rel="stylesheet" href="style.css?v=<?= time(); ?>">
</head>

<body>
  <main class="center">
    <section class="card">
      <h1>Thibolympiade</h1>
      <p class="subtitle">Connexion joueur</p>

      <?php if ($msg): ?>
        <div class="alert"><?php echo $msg; ?></div>
      <?php endif; ?>

      <div class="info-test" style="background-color: #071033; padding: 10px; margin-bottom: 20px; font-size: 0.9em; border-radius: 4px; text-align: left; border: 1px solid #4cc0ff; border-left: 4px solid #4cc0ff; line-height: 1.75;">
        💡 <strong>Mode Test :</strong> Pour tester le site, entrez <code style="background-color: #4cc0ff;">test</code> dans les champs Prénom et Nom.
      </div>

      <form method="post" class="form">
        <label for="first_name">Prénom</label>
        <input id="first_name" name="first_name" type="text" placeholder="Ton prénom" required>

        <label for="last_name">Nom</label>
        <input id="last_name" name="last_name" type="text" placeholder="Ton nom" required>

        <button type="submit" class="btn">Se connecter</button>
      </form>

    </section>
  </main>
</body>

</html>