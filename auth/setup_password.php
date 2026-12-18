<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$bp = '/PROJET ECOLE/SYGES PROPUS';

// Vérifier qu'on vient bien d'un flux première connexion
if (empty($_SESSION['user_id']) || empty($_SESSION['first_connect_pending']) || ($_SESSION['user_role'] ?? '') !== 'etudiant') {
    header('Location: ' . $bp . '/auth/login.php');
    exit;
}

$pdo    = getPDO();
$userId = (int)$_SESSION['user_id'];
$user   = $_SESSION['user'];
$errors = [];

// Vérifier que l'étudiant est toujours en attente de setup
if (empty($user) || (int)($user['first_connect'] ?? 0) !== 0) {
    unset($_SESSION['first_connect_pending']);
    header('Location: ' . $bp . '/etudiant/index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $new     = $_POST['new_password']     ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (strlen($new) < 8) {
        $errors[] = 'Le mot de passe doit contenir au moins 8 caractères.';
    } elseif ($new !== $confirm) {
        $errors[] = 'Les mots de passe ne correspondent pas.';
    } elseif (strtolower($new) === strtolower($user['identifiant'])) {
        $errors[] = 'Vous ne pouvez pas utiliser votre identifiant comme mot de passe.';
    } else {
        $pdo->prepare(
            'UPDATE etudiants SET password_hash = ?, first_connect = 1 WHERE id = ?'
        )->execute([password_hash($new, PASSWORD_BCRYPT), $userId]);

        // Mettre à jour la session et supprimer le flag de setup
        $_SESSION['user']['first_connect'] = 1;
        unset($_SESSION['first_connect_pending']);

        flash('success', 'Bienvenue ! Votre mot de passe a été configuré avec succès.');
        header('Location: ' . $bp . '/etudiant/index.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Configuration du mot de passe — SYGES PROPUS</title>
  <link rel="stylesheet" href="<?= $bp ?>/assets/css/auth.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    .setup-steps { display:flex; gap:0; margin-bottom:28px; }
    .setup-step  { flex:1; text-align:center; padding:8px 4px; font-size:.75rem; font-weight:600; color:#94A3B8; position:relative; }
    .setup-step.done   { color:#059669; }
    .setup-step.active { color:#1E3A8A; }
    .setup-step::after { content:''; position:absolute; top:22px; left:50%; right:-50%; height:2px; background:#E2E8F0; z-index:0; }
    .setup-step:last-child::after { display:none; }
    .step-dot { width:28px;height:28px;border-radius:50%;border:2px solid #E2E8F0;background:#fff;display:flex;align-items:center;justify-content:center;margin:0 auto 4px;font-size:.8rem;position:relative;z-index:1; }
    .setup-step.done   .step-dot { background:#059669;border-color:#059669;color:#fff; }
    .setup-step.active .step-dot { background:#1E3A8A;border-color:#1E3A8A;color:#fff; }
    .password-rules { background:#F8FAFC;border:1px solid #E2E8F0;border-radius:8px;padding:12px 14px;margin-bottom:16px;font-size:.8rem; }
    .rule { display:flex;align-items:center;gap:8px;padding:3px 0;color:#64748B; }
    .rule.ok  { color:#059669; }
    .rule.bad { color:#DC2626; }
    .rule i   { width:14px;text-align:center; }
    .strength-bar  { height:4px;border-radius:2px;background:#E2E8F0;margin-top:6px;overflow:hidden; }
    .strength-fill { height:100%;border-radius:2px;transition:width .3s,background .3s;width:0; }
    .welcome-banner { background:linear-gradient(135deg,#1E3A8A,#1D4ED8);color:#fff;border-radius:12px;padding:18px 20px;margin-bottom:24px;display:flex;gap:14px;align-items:center; }
    .welcome-icon   { width:44px;height:44px;background:rgba(255,255,255,.2);border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:1.3rem;flex-shrink:0; }
  </style>
</head>
<body>
<div class="auth-shell">

  <!-- ── Branding ── -->
  <div class="auth-brand">
    <div class="brand-logo">
      <div class="brand-logo-icon">🎓</div>
      <div class="brand-logo-text">
        <div class="brand-logo-title">SYGES PROPUS</div>
        <div class="brand-logo-sub">Université UIYA</div>
      </div>
    </div>
    <div class="brand-main">
      <div class="brand-tagline">Bienvenue,<br><em><?= h($user['prenom']) ?></em>.</div>
      <p class="brand-desc">Pour sécuriser votre compte, veuillez choisir un mot de passe personnel avant d'accéder à votre espace.</p>
      <div class="brand-features">
        <div class="brand-feature"><div class="brand-feature-dot"><i class="fas fa-check"></i></div>Identifiant vérifié</div>
        <div class="brand-feature"><div class="brand-feature-dot"><i class="fas fa-lock"></i></div>Configuration du mot de passe</div>
        <div class="brand-feature"><div class="brand-feature-dot"><i class="fas fa-door-open"></i></div>Accès à votre espace</div>
      </div>
    </div>
    <div class="brand-footer">© <?= date('Y') ?> Université UIYA — SYGES PROPUS v1.0</div>
  </div>

  <!-- ── Formulaire ── -->
  <div class="auth-form-panel">
    <div class="auth-form-box">

      <!-- Indicateur d'étapes -->
      <div class="setup-steps">
        <div class="setup-step done">
          <div class="step-dot"><i class="fas fa-check"></i></div>
          Identification
        </div>
        <div class="setup-step active">
          <div class="step-dot">2</div>
          Mot de passe
        </div>
        <div class="setup-step">
          <div class="step-dot">3</div>
          Accès
        </div>
      </div>

      <!-- Bannière de bienvenue -->
      <div class="welcome-banner">
        <div class="welcome-icon">👋</div>
        <div>
          <div style="font-weight:700;margin-bottom:2px">Bonjour, <?= h($user['prenom'] . ' ' . $user['nom']) ?> !</div>
          <div style="font-size:.82rem;opacity:.85"><?= h($user['filiere_nom']) ?> · <?= h($user['niveau']) ?> · <?= h($user['dept_nom']) ?></div>
        </div>
      </div>

      <div class="auth-form-title" style="font-size:1.25rem;margin-bottom:4px">Choisissez votre mot de passe</div>
      <p class="auth-form-sub">Ce mot de passe remplacera votre identifiant comme clé d'accès. Gardez-le secret.</p>

      <?php if (!empty($errors)): ?>
        <div class="auth-error"><i class="fas fa-exclamation-circle"></i>
          <div><?php foreach ($errors as $e) echo '<div>' . h($e) . '</div>'; ?></div>
        </div>
      <?php endif; ?>

      <form method="post" id="form-setup">
        <?= csrf_field() ?>

        <div class="auth-field">
          <label class="auth-label" for="new_password">Nouveau mot de passe <span style="color:#DC2626">*</span></label>
          <div class="auth-input-wrap">
            <i class="fas fa-lock field-icon"></i>
            <input type="password" id="new_password" name="new_password" class="auth-input"
                   placeholder="8 caractères minimum" autocomplete="new-password" required>
            <button type="button" class="eye-toggle"><i class="fas fa-eye"></i></button>
          </div>
          <div class="strength-bar"><div class="strength-fill" id="strength-fill"></div></div>
        </div>

        <!-- Règles de validation en temps réel -->
        <div class="password-rules">
          <div class="rule" id="rule-len"><i class="fas fa-circle"></i> Au moins 8 caractères</div>
          <div class="rule" id="rule-upper"><i class="fas fa-circle"></i> Une lettre majuscule</div>
          <div class="rule" id="rule-digit"><i class="fas fa-circle"></i> Un chiffre</div>
          <div class="rule" id="rule-id"><i class="fas fa-circle"></i> Différent de votre identifiant</div>
        </div>

        <div class="auth-field">
          <label class="auth-label" for="confirm_password">Confirmer le mot de passe <span style="color:#DC2626">*</span></label>
          <div class="auth-input-wrap">
            <i class="fas fa-lock field-icon"></i>
            <input type="password" id="confirm_password" name="confirm_password" class="auth-input"
                   placeholder="••••••••" autocomplete="new-password" required>
            <button type="button" class="eye-toggle"><i class="fas fa-eye"></i></button>
          </div>
          <div id="match-hint" style="font-size:.78rem;margin-top:4px"></div>
        </div>

        <button type="submit" class="auth-submit">
          <i class="fas fa-shield-alt"></i> Enregistrer et accéder à mon espace
        </button>
      </form>

    </div>
  </div>

</div>

<script src="<?= $bp ?>/assets/js/main.js"></script>
<script>
(function () {
  const pwd       = document.getElementById('new_password');
  const confirm   = document.getElementById('confirm_password');
  const fill      = document.getElementById('strength-fill');
  const matchHint = document.getElementById('match-hint');
  const identifiant = '<?= strtolower(h($user['identifiant'])) ?>';

  function checkRule(id, ok) {
    const el = document.getElementById(id);
    if (!el) return;
    el.className = 'rule ' + (ok ? 'ok' : 'bad');
    el.querySelector('i').className = 'fas fa-' + (ok ? 'check-circle' : 'times-circle');
  }

  function strength(v) {
    let s = 0;
    if (v.length >= 8)              s++;
    if (v.length >= 12)             s++;
    if (/[A-Z]/.test(v))            s++;
    if (/[0-9]/.test(v))            s++;
    if (/[^A-Za-z0-9]/.test(v))    s++;
    return Math.min(s, 4);
  }

  const colors = ['#EF4444','#F97316','#EAB308','#22C55E'];
  const widths  = ['25%','50%','75%','100%'];

  pwd.addEventListener('input', function () {
    const v = this.value;
    const s = strength(v);
    fill.style.width      = v ? widths[s] : '0';
    fill.style.background = v ? colors[s] : '';

    checkRule('rule-len',   v.length >= 8);
    checkRule('rule-upper', /[A-Z]/.test(v));
    checkRule('rule-digit', /[0-9]/.test(v));
    checkRule('rule-id',    v.toLowerCase() !== identifiant);

    if (confirm.value) checkMatch();
  });

  function checkMatch() {
    if (!confirm.value) { matchHint.innerHTML = ''; return; }
    if (pwd.value === confirm.value) {
      matchHint.innerHTML = '<span style="color:#059669"><i class="fas fa-check-circle"></i> Les mots de passe correspondent.</span>';
    } else {
      matchHint.innerHTML = '<span style="color:#DC2626"><i class="fas fa-times-circle"></i> Les mots de passe ne correspondent pas.</span>';
    }
  }
  confirm.addEventListener('input', checkMatch);
})();
</script>
</body>
</html>
