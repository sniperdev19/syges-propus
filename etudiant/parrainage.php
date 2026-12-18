<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_auth('etudiant');

$user    = $_SESSION['user'];
$parrain  = null;
$filleuls = [];

$parrainsData = get_parrainage_parrain($user['id']);
$parrain      = $parrainsData[0] ?? null;
$filleuls     = get_parrainages_filleuls($user['id']);

$pageTitle  = 'Mon parrainage';
$activeMenu = 'parrainage';
include __DIR__ . '/../includes/layout_etudiant.php';
?>

<div class="page-header">
  <div class="page-header-text">
    <h1>Mon parrainage</h1>
    <p>Visualisez votre parrain et vos filleuls dans votre filière.</p>
  </div>
</div>

<?php if (!$parrain && empty($filleuls)): ?>
  <div class="card">
    <div class="card-body">
      <div class="empty-state">
        <i class="fas fa-people-arrows"></i>
        <h3>Aucun parrainage actif</h3>
        <p>Vous n'êtes actuellement lié à aucun parrainage. Contactez votre responsable de département.</p>
      </div>
    </div>
  </div>
<?php else: ?>

  <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px">

    <!-- Mon Parrain -->
    <div class="card">
      <div class="card-header">
        <i class="fas fa-user-tie" style="color:var(--c-accent)"></i>
        <h3>Mon Parrain</h3>
      </div>
      <div class="card-body">
        <?php if ($parrain): ?>
          <div class="parrainage-card" style="border-color:var(--c-accent-100);background:#FFFBEB">
            <div class="parrainage-avatar" style="background:linear-gradient(135deg,#D97706,#B45309);width:54px;height:54px;font-size:1.1rem">
              <?= h(initiales($parrain['nom'], $parrain['prenom'])) ?>
            </div>
            <div class="parrainage-info">
              <div class="parrainage-name" style="font-size:1rem"><?= h($parrain['prenom'] . ' ' . $parrain['nom']) ?></div>
              <div class="parrainage-meta" style="margin-top:4px">
                <span style="font-family:monospace;font-size:.8rem"><?= h($parrain['identifiant']) ?></span>
              </div>
              <div style="margin-top:6px;display:flex;gap:6px;flex-wrap:wrap">
                <?= niveau_badge($parrain['niveau']) ?>
                <span class="badge badge-gray"><?= h($parrain['filiere_nom']) ?></span>
              </div>
            </div>
          </div>
          <p class="text-sm text-muted" style="margin-top:12px">
            <i class="fas fa-info-circle" style="color:var(--c-accent)"></i>
            Parrainage actif depuis le <?= h(fmt_date($parrain['created_at'])) ?>
          </p>
        <?php else: ?>
          <div class="empty-state" style="padding:32px">
            <i class="fas fa-user-slash"></i>
            <h3>Pas de parrain</h3>
            <p>Vous n'avez pas encore de parrain assigné.</p>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Mes Filleuls -->
    <div class="card">
      <div class="card-header">
        <i class="fas fa-users" style="color:var(--c-primary-600)"></i>
        <h3>Mes Filleul(s)</h3>
        <span class="badge badge-blue"><?= count($filleuls) ?></span>
      </div>
      <div class="card-body">
        <?php if (empty($filleuls)): ?>
          <div class="empty-state" style="padding:32px">
            <i class="fas fa-user-friends"></i>
            <h3>Aucun filleul</h3>
            <p>Vous n'avez pas encore de filleuls assignés.</p>
          </div>
        <?php else: ?>
          <div style="display:flex;flex-direction:column;gap:10px">
            <?php foreach ($filleuls as $f): ?>
              <div class="parrainage-card">
                <div class="parrainage-avatar"><?= h(initiales($f['nom'], $f['prenom'])) ?></div>
                <div class="parrainage-info">
                  <div class="parrainage-name"><?= h($f['prenom'] . ' ' . $f['nom']) ?></div>
                  <div class="parrainage-meta">
                    <span style="font-family:monospace;font-size:.78rem"><?= h($f['identifiant']) ?></span>
                  </div>
                  <div style="margin-top:5px;display:flex;gap:6px;flex-wrap:wrap">
                    <?= niveau_badge($f['niveau']) ?>
                    <span class="badge badge-gray"><?= h($f['filiere_nom']) ?></span>
                  </div>
                </div>
                <a href="/PROJET ECOLE/SYGES PROPUS/etudiant/rencontres.php?filleul=<?= $f['id'] ?>" class="btn btn-outline btn-sm">
                  <i class="fas fa-calendar-plus"></i>
                </a>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

  </div>

  <!-- Arbre de parrainage visuel -->
  <?php if ($parrain || !empty($filleuls)): ?>
  <div class="card mt-6">
    <div class="card-header">
      <i class="fas fa-sitemap" style="color:var(--c-primary-600)"></i>
      <h3>Arbre de parrainage</h3>
    </div>
    <div class="card-body" style="text-align:center;padding:32px">
      <div style="display:inline-flex;flex-direction:column;align-items:center;gap:0">

        <?php if ($parrain): ?>
        <div style="background:var(--c-accent-50);border:2px solid var(--c-accent-100);border-radius:12px;padding:12px 20px;min-width:160px;text-align:center">
          <div style="font-size:1.5rem;margin-bottom:4px">👤</div>
          <div style="font-weight:700;font-size:.875rem"><?= h($parrain['prenom'] . ' ' . $parrain['nom']) ?></div>
          <div style="font-size:.72rem;color:var(--c-text-2)"><?= niveau_badge($parrain['niveau']) ?></div>
        </div>
        <div style="width:2px;height:24px;background:var(--c-border-dark)"></div>
        <?php endif; ?>

        <!-- MOI -->
        <div style="background:var(--c-primary-50);border:2px solid var(--c-primary-200);border-radius:12px;padding:12px 20px;min-width:160px;text-align:center;position:relative">
          <div style="font-size:1.5rem;margin-bottom:4px">🎓</div>
          <div style="font-weight:700;font-size:.875rem"><?= h($user['prenom'] . ' ' . $user['nom']) ?></div>
          <div><?= niveau_badge($user['niveau']) ?></div>
          <span style="position:absolute;top:-8px;right:-8px;background:var(--c-primary-600);color:#fff;font-size:.65rem;padding:2px 8px;border-radius:9999px;font-weight:700">MOI</span>
        </div>

        <?php if (!empty($filleuls)): ?>
        <div style="width:2px;height:24px;background:var(--c-border-dark)"></div>
        <div style="display:flex;gap:16px;flex-wrap:wrap;justify-content:center">
          <?php foreach ($filleuls as $f): ?>
          <div style="background:#F8FAFC;border:2px solid var(--c-border);border-radius:12px;padding:12px 20px;min-width:140px;text-align:center">
            <div style="font-size:1.3rem;margin-bottom:4px">👤</div>
            <div style="font-weight:600;font-size:.8rem"><?= h($f['prenom'] . ' ' . $f['nom']) ?></div>
            <div><?= niveau_badge($f['niveau']) ?></div>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>

      </div>
    </div>
  </div>
  <?php endif; ?>

<?php endif; ?>

<style>
@media(max-width:700px){div[style*="grid-template-columns:1fr 1fr"]{grid-template-columns:1fr !important}}
</style>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
