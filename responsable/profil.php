<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_auth('responsable');

$user   = $_SESSION['user'];
$pdo    = getPDO();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $current = $_POST['current_password'] ?? '';
    $new     = $_POST['new_password']     ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (!$current || !$new || !$confirm) {
        $errors[] = 'Tous les champs sont requis.';
    } elseif (strlen($new) < 8) {
        $errors[] = 'Le nouveau mot de passe doit contenir au moins 8 caractères.';
    } elseif ($new !== $confirm) {
        $errors[] = 'Les mots de passe ne correspondent pas.';
    } else {
        $stmt = $pdo->prepare('SELECT password_hash FROM responsables WHERE id = ?');
        $stmt->execute([$user['id']]);
        $row = $stmt->fetch();
        if (!$row || !password_verify($current, $row['password_hash'])) {
            $errors[] = 'Mot de passe actuel incorrect.';
        } else {
            $pdo->prepare('UPDATE responsables SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_BCRYPT), $user['id']]);
            flash('success', 'Mot de passe modifié.');
            header('Location: profil.php');
            exit;
        }
    }
}

$pageTitle  = 'Mon profil';
$activeMenu = 'profil';
include __DIR__ . '/../includes/layout_responsable.php';
?>

<div class="page-header">
  <div class="page-header-text"><h1>Mon profil</h1></div>
</div>

<div style="max-width:540px">
  <div class="card">
    <div class="profile-card" style="border-radius:14px 14px 0 0">
      <div class="profile-avatar-lg" style="background:rgba(255,255,255,.2)"><?= h(initiales($user['nom'], $user['prenom'])) ?></div>
      <div class="profile-name"><?= h($user['prenom'] . ' ' . $user['nom']) ?></div>
      <div class="profile-sub"><?= h($user['email']) ?></div>
      <div class="profile-badges">
        <span class="profile-badge">Responsable</span>
        <span class="profile-badge"><?= h($user['dept_nom']) ?></span>
      </div>
    </div>
    <div class="card-body">
      <?php if (!empty($errors)): ?>
        <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i>
          <div><?php foreach ($errors as $e) echo '<div>' . h($e) . '</div>'; ?></div>
        </div>
      <?php endif; ?>
      <form method="post">
        <?= csrf_field() ?>
        <div class="form-grid" style="grid-template-columns:1fr">
          <div class="form-group">
            <label class="form-label">Mot de passe actuel <span class="req">*</span></label>
            <input type="password" name="current_password" class="form-input" placeholder="••••••••">
          </div>
          <div class="form-group">
            <label class="form-label">Nouveau mot de passe <span class="req">*</span></label>
            <input type="password" name="new_password" class="form-input" placeholder="••••••••" minlength="8">
          </div>
          <div class="form-group">
            <label class="form-label">Confirmer <span class="req">*</span></label>
            <input type="password" name="confirm_password" class="form-input" placeholder="••••••••">
          </div>
        </div>
        <div class="form-actions mt-4">
          <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Mettre à jour</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
