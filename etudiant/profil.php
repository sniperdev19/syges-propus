<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_auth('etudiant');

$user     = $_SESSION['user'];
$pdo      = getPDO();
$errors   = [];

// ── Changement de mot de passe ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $current  = $_POST['current_password']  ?? '';
    $new      = $_POST['new_password']      ?? '';
    $confirm  = $_POST['confirm_password']  ?? '';

    if (!$current || !$new || !$confirm) {
        $errors[] = 'Tous les champs sont requis.';
    } elseif (strlen($new) < 8) {
        $errors[] = 'Le nouveau mot de passe doit contenir au moins 8 caractères.';
    } elseif ($new !== $confirm) {
        $errors[] = 'Les mots de passe ne correspondent pas.';
    } else {
        $stmt = $pdo->prepare('SELECT password_hash FROM etudiants WHERE id = ?');
        $stmt->execute([$user['id']]);
        $row = $stmt->fetch();

        if (!$row || !password_verify($current, $row['password_hash'])) {
            $errors[] = 'Mot de passe actuel incorrect.';
        } else {
            $hash = password_hash($new, PASSWORD_BCRYPT);
            $pdo->prepare('UPDATE etudiants SET password_hash = ? WHERE id = ?')
                ->execute([$hash, $user['id']]);
            flash('success', 'Mot de passe modifié avec succès.');
            header('Location: profil.php');
            exit;
        }
    }
}

$etudiant   = get_etudiant_by_id($user['id']);
$pageTitle  = 'Mon profil';
$activeMenu = 'profil';
include __DIR__ . '/../includes/layout_etudiant.php';
?>

<div class="page-header">
  <div class="page-header-text">
    <h1>Mon profil</h1>
    <p>Consultez vos informations personnelles et modifiez votre mot de passe.</p>
  </div>
</div>

<div style="display:grid;grid-template-columns:340px 1fr;gap:24px;align-items:start">

  <!-- Carte de profil -->
  <div class="card">
    <div class="profile-card" style="border-radius:14px 14px 0 0">
      <div class="profile-avatar-lg"><?= h(initiales($etudiant['nom'], $etudiant['prenom'])) ?></div>
      <div class="profile-name"><?= h($etudiant['prenom'] . ' ' . $etudiant['nom']) ?></div>
      <div class="profile-sub"><?= h($etudiant['identifiant']) ?></div>
      <div class="profile-badges">
        <span class="profile-badge"><?= h($etudiant['niveau']) ?></span>
        <span class="profile-badge"><?= h($etudiant['filiere_nom']) ?></span>
      </div>
    </div>
    <div class="card-body">
      <div style="display:flex;flex-direction:column;gap:14px">
        <div class="info-item">
          <span class="info-label">Identifiant</span>
          <span class="info-value" style="font-family:monospace;font-size:.95rem"><?= h($etudiant['identifiant']) ?></span>
        </div>
        <div class="info-item">
          <span class="info-label">Filière</span>
          <span class="info-value"><?= h($etudiant['filiere_nom']) ?></span>
        </div>
        <div class="info-item">
          <span class="info-label">Département</span>
          <span class="info-value"><?= h($etudiant['dept_nom']) ?></span>
        </div>
        <div class="info-item">
          <span class="info-label">Niveau</span>
          <span class="info-value"><?= niveau_badge($etudiant['niveau']) ?></span>
        </div>
        <div class="info-item">
          <span class="info-label">Sexe</span>
          <span class="info-value"><?= ['M' => 'Masculin', 'F' => 'Féminin'][$etudiant['sexe'] ?? ''] ?? '—' ?></span>
        </div>
        <div class="info-item">
          <span class="info-label">Numéro</span>
          <span class="info-value"><?= h($etudiant['numero'] ?? '—') ?></span>
        </div>
        <div class="info-item">
          <span class="info-label">Inscrit le</span>
          <span class="info-value"><?= h(fmt_date($etudiant['created_at'])) ?></span>
        </div>
      </div>
    </div>
  </div>

  <!-- Changement de mot de passe -->
  <div class="card">
    <div class="card-header">
      <i class="fas fa-lock" style="color:var(--c-primary-600)"></i>
      <h3>Changer le mot de passe</h3>
    </div>
    <div class="card-body">
      <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
          <i class="fas fa-exclamation-circle"></i>
          <div><?php foreach ($errors as $e) echo '<div>' . h($e) . '</div>'; ?></div>
        </div>
      <?php endif; ?>

      <form method="post">
        <?= csrf_field() ?>
        <div class="form-grid" style="grid-template-columns:1fr">
          <div class="form-group">
            <label class="form-label">Mot de passe actuel <span class="req">*</span></label>
            <div style="position:relative">
              <input type="password" name="current_password" class="form-input" placeholder="••••••••">
            </div>
          </div>
          <div class="form-group">
            <label class="form-label">Nouveau mot de passe <span class="req">*</span></label>
            <input type="password" name="new_password" class="form-input" placeholder="••••••••" minlength="8">
            <span class="form-hint">Minimum 8 caractères</span>
          </div>
          <div class="form-group">
            <label class="form-label">Confirmer le nouveau mot de passe <span class="req">*</span></label>
            <input type="password" name="confirm_password" class="form-input" placeholder="••••••••">
          </div>
        </div>
        <div class="form-actions mt-4">
          <button type="submit" class="btn btn-primary">
            <i class="fas fa-save"></i> Mettre à jour
          </button>
        </div>
      </form>
    </div>
  </div>

</div>

<style>
@media(max-width:860px){div[style*="340px"]{grid-template-columns:1fr !important}}
</style>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
