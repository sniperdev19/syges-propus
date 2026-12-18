<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_auth('etudiant');

$user     = $_SESSION['user'];
$etudiant = get_etudiant_by_id($user['id']);
$pdo      = getPDO();

// Parrain
$parrains = get_parrainage_parrain($user['id']);
$parrain  = $parrains[0] ?? null;

// Filleuls
$filleuls = get_parrainages_filleuls($user['id']);

// Rencontres (5 dernières)
$stmt = $pdo->prepare(
    'SELECT r.*, p.parrain_id, p.filleul_id,
            ep.nom AS parrain_nom, ep.prenom AS parrain_prenom,
            ef.nom AS filleul_nom, ef.prenom AS filleul_prenom
     FROM rencontres r
     JOIN parrainages p ON p.id = r.parrainage_id
     JOIN etudiants ep ON ep.id = p.parrain_id
     JOIN etudiants ef ON ef.id = p.filleul_id
     WHERE r.enregistre_par = ? OR p.parrain_id = ? OR p.filleul_id = ?
     ORDER BY r.date_rencontre DESC LIMIT 5'
);
$stmt->execute([$user['id'], $user['id'], $user['id']]);
$rencontres = $stmt->fetchAll();

// Activités (5 dernières)
$stmt = $pdo->prepare('SELECT * FROM activites WHERE etudiant_id = ? ORDER BY date_debut DESC LIMIT 5');
$stmt->execute([$user['id']]);
$activites = $stmt->fetchAll();

$pageTitle  = 'Tableau de bord';
$activeMenu = 'dashboard';
include __DIR__ . '/../includes/layout_etudiant.php';
?>

<div class="stats-grid">
  <div class="stat-card blue-accent">
    <div class="stat-icon blue"><i class="fas fa-user-friends"></i></div>
    <div class="stat-body">
      <div class="stat-value"><?= $parrain ? 1 : 0 ?></div>
      <div class="stat-label">Parrain</div>
    </div>
  </div>
  <div class="stat-card gold-accent">
    <div class="stat-icon gold"><i class="fas fa-users"></i></div>
    <div class="stat-body">
      <div class="stat-value"><?= count($filleuls) ?></div>
      <div class="stat-label">Filleul(s)</div>
    </div>
  </div>
  <div class="stat-card green-accent">
    <div class="stat-icon green"><i class="fas fa-calendar-check"></i></div>
    <div class="stat-body">
      <div class="stat-value"><?= count($rencontres) ?></div>
      <div class="stat-label">Rencontres</div>
    </div>
  </div>
  <div class="stat-card cyan-accent">
    <div class="stat-icon cyan"><i class="fas fa-layer-group"></i></div>
    <div class="stat-body">
      <div class="stat-value"><?= count($activites) ?></div>
      <div class="stat-label">Activités</div>
    </div>
  </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;margin-bottom:24px" class="dashboard-grid">

  <!-- Profil résumé -->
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
      <div class="info-grid">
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
      </div>
      <div class="mt-4">
        <a href="/PROJET ECOLE/SYGES PROPUS/etudiant/profil.php" class="btn btn-outline btn-sm">
          <i class="fas fa-user-edit"></i> Modifier le profil
        </a>
      </div>
    </div>
  </div>

  <!-- Parrainage résumé -->
  <div class="card">
    <div class="card-header">
      <i class="fas fa-people-arrows" style="color:var(--c-primary-600)"></i>
      <h3>Mon parrainage</h3>
      <a href="/PROJET ECOLE/SYGES PROPUS/etudiant/parrainage.php" class="btn btn-ghost btn-sm">Voir tout</a>
    </div>
    <div class="card-body">
      <?php if ($parrain): ?>
        <p class="text-xs text-muted mb-4" style="margin-bottom:12px;font-weight:600;text-transform:uppercase;letter-spacing:.05em">Mon Parrain</p>
        <div class="parrainage-card" style="margin-bottom:16px">
          <div class="parrainage-avatar" style="background:linear-gradient(135deg,#D97706,#B45309)">
            <?= h(initiales($parrain['nom'], $parrain['prenom'])) ?>
          </div>
          <div class="parrainage-info">
            <div class="parrainage-name"><?= h($parrain['prenom'] . ' ' . $parrain['nom']) ?></div>
            <div class="parrainage-meta"><?= h($parrain['identifiant']) ?> · <?= niveau_badge($parrain['niveau']) ?></div>
          </div>
        </div>
      <?php else: ?>
        <div class="empty-state" style="padding:24px">
          <i class="fas fa-user-slash"></i>
          <p>Aucun parrain assigné.</p>
        </div>
      <?php endif; ?>

      <?php if (!empty($filleuls)): ?>
        <p class="text-xs text-muted mb-4" style="margin-bottom:12px;margin-top:16px;font-weight:600;text-transform:uppercase;letter-spacing:.05em">
          Mes Filleul(s) (<?= count($filleuls) ?>)
        </p>
        <?php foreach ($filleuls as $f): ?>
          <div class="parrainage-card" style="margin-bottom:8px">
            <div class="parrainage-avatar"><?= h(initiales($f['nom'], $f['prenom'])) ?></div>
            <div class="parrainage-info">
              <div class="parrainage-name"><?= h($f['prenom'] . ' ' . $f['nom']) ?></div>
              <div class="parrainage-meta"><?= h($f['identifiant']) ?> · <?= niveau_badge($f['niveau']) ?></div>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>

      <?php if (!$parrain && empty($filleuls)): ?>
        <div class="empty-state" style="padding:20px">
          <i class="fas fa-people-arrows"></i>
          <h3>Aucun parrainage</h3>
          <p>Vous n'êtes lié à aucun parrainage pour l'instant.</p>
        </div>
      <?php endif; ?>
    </div>
  </div>

</div>

<!-- Dernières rencontres & activités -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:24px" class="dashboard-grid">

  <div class="card">
    <div class="card-header">
      <i class="fas fa-calendar-check" style="color:var(--c-success)"></i>
      <h3>Dernières rencontres</h3>
      <a href="/PROJET ECOLE/SYGES PROPUS/etudiant/rencontres.php" class="btn btn-ghost btn-sm">Voir tout</a>
    </div>
    <?php if (empty($rencontres)): ?>
      <div class="card-body">
        <div class="empty-state" style="padding:24px">
          <i class="fas fa-calendar-times"></i>
          <p>Aucune rencontre enregistrée.</p>
        </div>
      </div>
    <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Date</th><th>Lieu</th></tr></thead>
        <tbody>
          <?php foreach ($rencontres as $r): ?>
          <tr>
            <td><span class="badge badge-blue"><?= h(fmt_date($r['date_rencontre'])) ?></span></td>
            <td><?= h($r['lieu']) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-header">
      <i class="fas fa-layer-group" style="color:var(--c-accent)"></i>
      <h3>Dernières activités</h3>
      <a href="/PROJET ECOLE/SYGES PROPUS/etudiant/activites.php" class="btn btn-ghost btn-sm">Voir tout</a>
    </div>
    <?php if (empty($activites)): ?>
      <div class="card-body">
        <div class="empty-state" style="padding:24px">
          <i class="fas fa-inbox"></i>
          <p>Aucune activité enregistrée.</p>
        </div>
      </div>
    <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Titre</th><th>Type</th><th>Date</th></tr></thead>
        <tbody>
          <?php foreach ($activites as $a): ?>
          <tr>
            <td><?= h($a['titre']) ?></td>
            <td><span class="badge badge-gold"><?= h($a['type']) ?></span></td>
            <td><?= h(fmt_date($a['date_debut'])) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

</div>

<style>
@media(max-width:860px){.dashboard-grid{grid-template-columns:1fr !important}}
</style>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
