<?php
/**
 * SYGES PROPUS — Connexion base de données
 */

define('DB_HOST', 'localhost');
define('DB_NAME', 'syges_propus');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

function getPDO(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            die('<div style="font-family:sans-serif;padding:40px;color:#dc2626;background:#fef2f2;border-radius:8px;margin:40px auto;max-width:600px">
                <h2 style="margin:0 0 12px">⚠️ Erreur de connexion base de données</h2>
                <p>' . htmlspecialchars($e->getMessage()) . '</p>
                <p style="color:#6b7280;font-size:.875rem">Vérifiez que WAMP est démarré et que la base <strong>syges_propus</strong> existe.</p>
            </div>');
        }
    }
    return $pdo;
}
