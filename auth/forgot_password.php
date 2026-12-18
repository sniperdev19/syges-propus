<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$bp      = '/PROJET ECOLE/SYGES PROPUS';
$message = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim($_POST['email'] ?? '');
    $role  = $_POST['role'] ?? '';

    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = 'Veuillez saisir une adresse email valide.';
    } else {
        $pdo   = getPDO();
        $found = false;

        if ($role === 'responsable') {
            $stmt = $pdo->prepare('SELECT id FROM responsables WHERE email = ?');
            $stmt->execute([$email]);
            $found = (bool) $stmt->fetch();
        } elseif ($role === 'admin') {
            $stmt = $pdo->prepare('SELECT id FROM admins WHERE email = ?');
            $stmt->execute([$email]);
            $found = (bool) $stmt->fetch();
        }

        // Par sécurité, on affiche toujours le même message
        $success = true;
        $message = 'Si cet email existe dans notre système, vous recevrez les instructions de réinitialisation.';
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mot de passe oublié — SYGES PROPUS</title>
    <link rel="stylesheet" href="<?= $bp ?>/assets/css/auth.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .auth-form-panel { min-height: 100vh; background: #F8FAFC; }
        .back-link { display:inline-flex;align-items:center;gap:6px;font-size:.84rem;color:#64748B;margin-bottom:24px;text-decoration:none; }
        .back-link:hover { color:#1E3A8A; }
    </style>
</head>
<body>
<div class="auth-shell">
  <div class="auth-brand">
    <div class="brand-logo">
      <div class="brand-logo-icon">🎓</div>
      <div class="brand-logo-text">
        <div class="brand-logo-title">SYGES PROPUS</div>
        <div class="brand-logo-sub">Université UIYA</div>
      </div>
    </div>
    <div class="brand-main">
      <div class="brand-tagline">Récupération<br>de <em>compte</em>.</div>
      <p class="brand-desc">Saisissez votre adresse email et nous vous enverrons les instructions pour réinitialiser votre mot de passe.</p>
    </div>
    <div class="brand-footer">© <?= date('Y') ?> Université UIYA</div>
  </div>

  <div class="auth-form-panel">
    <div class="auth-form-box">
      <a href="<?= $bp ?>/auth/login.php" class="back-link"><i class="fas fa-arrow-left"></i> Retour à la connexion</a>

      <div class="auth-form-title">Mot de passe oublié</div>
      <p class="auth-form-sub">Entrez votre email pour recevoir les instructions.</p>

      <?php if ($message && $success): ?>
        <div class="auth-success"><i class="fas fa-check-circle"></i><?= h($message) ?></div>
      <?php elseif ($message): ?>
        <div class="auth-error"><i class="fas fa-exclamation-circle"></i><?= h($message) ?></div>
      <?php endif; ?>

      <?php if (!$success): ?>
      <form method="post">
        <?= csrf_field() ?>
        <div class="auth-field">
          <label class="auth-label">Rôle du compte</label>
          <div class="auth-input-wrap">
            <i class="fas fa-user-tag field-icon"></i>
            <select name="role" class="auth-input" style="padding-left:36px">
              <option value="responsable">Responsable</option>
              <option value="admin">Administrateur</option>
            </select>
          </div>
        </div>

        <div class="auth-field">
          <label class="auth-label" for="email">Adresse email</label>
          <div class="auth-input-wrap">
            <i class="fas fa-envelope field-icon"></i>
            <input type="email" id="email" name="email" class="auth-input"
                   placeholder="votre@email.edu" autocomplete="email">
          </div>
        </div>

        <button type="submit" class="auth-submit">
          <i class="fas fa-paper-plane"></i> Envoyer les instructions
        </button>
      </form>
      <?php endif; ?>
    </div>
  </div>
</div>
<script src="<?= $bp ?>/assets/js/main.js"></script>
</body>
</html>
