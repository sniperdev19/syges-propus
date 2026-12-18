<?php
/**
 * SYGES PROPUS — Initialisation de l'arborescence
 * Accédez à cette page UNE SEULE FOIS via : http://localhost/PROJET%20ECOLE/SYGES%20PROPUS/init.php
 * Le script créera tous les dossiers nécessaires.
 */

$base = __DIR__;
$dirs = [
    'database', 'config',
    'assets/css', 'assets/js',
    'includes',
    'auth',
    'etudiant',
    'responsable',
    'admin',
];

$ok = []; $err = [];
foreach ($dirs as $d) {
    $path = $base . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $d);
    if (!is_dir($path)) {
        if (mkdir($path, 0755, true)) { $ok[] = $d; }
        else { $err[] = $d; }
    } else {
        $ok[] = $d . ' (existait déjà)';
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>SYGES PROPUS — Init</title>
    <style>
        body{font-family:sans-serif;max-width:600px;margin:60px auto;background:#f8fafc;color:#0f172a}
        h1{color:#1e3a8a;font-size:1.5rem}
        .ok{color:#059669;background:#ecfdf5;padding:6px 12px;border-radius:6px;margin:4px 0;font-size:.9rem}
        .err{color:#dc2626;background:#fef2f2;padding:6px 12px;border-radius:6px;margin:4px 0;font-size:.9rem}
        .done{background:#1e3a8a;color:#fff;padding:16px 24px;border-radius:10px;margin-top:20px;font-weight:600}
    </style>
</head>
<body>
    <h1>🏗️ Initialisation de l'arborescence SYGES PROPUS</h1>
    <?php foreach($ok as $d): ?>
        <div class="ok">✅ <?= htmlspecialchars($d) ?></div>
    <?php endforeach; ?>
    <?php foreach($err as $d): ?>
        <div class="err">❌ Impossible de créer : <?= htmlspecialchars($d) ?></div>
    <?php endforeach; ?>
    <?php if(empty($err)): ?>
        <div class="done">✅ Tous les dossiers sont prêts. Supprimez ce fichier init.php.</div>
    <?php else: ?>
        <p style="color:#dc2626">Des erreurs se sont produites. Vérifiez les permissions.</p>
    <?php endif; ?>
</body>
</html>
