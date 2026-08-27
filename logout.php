<?php
// Déconnexion
require_once __DIR__ . '/config.php';

// Nettoyer la session
session_unset();
session_destroy();

// Redirect to login
header('Location: index.php');
exit;