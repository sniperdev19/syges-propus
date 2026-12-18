<?php
/**
 * SYGES PROPUS — Page d'accueil
 * Redirige vers la connexion ou le bon espace selon le rôle de session
 */

require_once __DIR__ . '/config/config.php';

$bp = '/PROJET ECOLE/SYGES PROPUS';

if (isset($_SESSION['user_role'])) {
    $role = $_SESSION['user_role'];
    header('Location: ' . $bp . '/' . $role . '/index.php');
    exit;
}

header('Location: ' . $bp . '/auth/login.php');
exit;
