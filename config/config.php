<?php
/**
 * SYGES PROPUS — Configuration globale
 */

define('APP_NAME',    'SYGES PROPUS');
define('APP_UNIV',    'Université UIYA');
define('APP_VERSION', '1.0.0');

// Durée de session inactive (30 min)
define('SESSION_LIFETIME', 1800);

// Types d'activités
define('ACTIVITE_TYPES', [
    'académique' => 'Académique',
    'culturel'   => 'Culturel',
    'sportif'    => 'Sportif',
    'social'     => 'Social',
    'autre'      => 'Autre',
]);

// Niveaux
define('NIVEAUX', ['L1', 'L2', 'L3']);

// Démarrer la session une seule fois
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_strict_mode', 1);
    session_set_cookie_params(['samesite' => 'Lax']);
    session_start();
}
