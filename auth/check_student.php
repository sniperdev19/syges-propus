<?php
/**
 * Endpoint AJAX — vérifie si un identifiant étudiant existe
 * et retourne son statut first_connect.
 * Réponse JSON : { found: bool, first_connect: 0|1 }
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json');

$identifiant = strtoupper(trim($_GET['identifiant'] ?? ''));

if (!preg_match('/^[^\x00-\x1F\x7F]{2,50}$/u', $identifiant)) {
    echo json_encode(['found' => false, 'first_connect' => null]);
    exit;
}

$pdo  = getPDO();
$stmt = $pdo->prepare('SELECT first_connect FROM etudiants WHERE LOWER(identifiant) = LOWER(?)');
$stmt->execute([$identifiant]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$row) {
    echo json_encode(['found' => false, 'first_connect' => null]);
} else {
    echo json_encode(['found' => true, 'first_connect' => (int)$row['first_connect']]);
}
