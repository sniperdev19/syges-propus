<?php
require_once __DIR__ . '/../config/config.php';

session_unset();
session_destroy();

// Rediriger vers la page de login
header('Location: /PROJET ECOLE/SYGES PROPUS/auth/login.php');
exit;
