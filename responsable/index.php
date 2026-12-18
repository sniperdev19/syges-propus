<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_auth('responsable');

$user = $_SESSION['user'];
$pdo  = getPDO();
$dept = $user['departement_id'];

// Stats
$stats = [];
$stmt  = $pdo->prepare('SELECT COUNT(*) FROM etudiants WHERE departement_id = ?' . resp_scope('etudiants'));
$stmt->execute([$dept]); $stats['etudiants'] = $stmt->fetchColumn();

$stmt = $pdo->prepare(
    'SELECT COUNT(*) FROM parrainages p
     JOIN etudiants e ON e.id = p.parrain_id
     WHERE e.departement_id = ? AND p.actif = 1' . resp_scope('e')
);
$stmt->execute([$dept]); $stats['parrainages'] = $stmt->fetchColumn();

$stmt = $pdo->prepare(
    'SELECT COUNT(*) FROM rencontres r
     JOIN parrainages p ON p.id = r.parrainage_id
     JOIN etudiants e ON e.id = p.parrain_id
     WHERE e.departement_id = ?' . resp_scope('e')
);
$stmt->execute([$dept]); $stats['rencontres'] = $stmt->fetchColumn();

$stmt = $pdo->prepare(
    'SELECT COUNT(*) FROM activites a
     JOIN etudiants e ON e.id = a.etudiant_id
     WHERE e.departement_id = ?' . resp_scope('e')
);
$stmt->execute([$dept]); $stats['activites'] = $stmt->fetchColumn();

// Étudiants par niveau
$stmt = $pdo->prepare(
    'SELECT niveau, COUNT(*) AS nb FROM etudiants WHERE departement_id = ?' . resp_scope('etudiants') . ' GROUP BY niveau'
);
$stmt->execute([$dept]);
$parNiveau = [];
foreach ($stmt->fetchAll() as $row) $parNiveau[$row['niveau']] = $row['nb'];

// Étudiants non-parrainés
$stmt = $pdo->prepare(
    'SELECT COUNT(*) FROM etudiants e
     LEFT JOIN parrainages p ON (p.parrain_id = e.id OR p.filleul_id = e.id) AND p.actif = 1
     WHERE e.departement_id = ? AND p.id IS NULL' . resp_scope('e')
);
$stmt->execute([$dept]);
$stats['non_parraines'] = $stmt->fetchColumn();

// Dernières rencontres (5)
$stmt = $pdo->prepare(
    'SELECT r.*, ep.prenom AS pp, ep.nom AS pn, ef.prenom AS fp, ef.nom AS fn
     FROM rencontres r
     JOIN parrainages p ON p.id = r.parrainage_id
     JOIN etudiants ep ON ep.id = p.parrain_id
     JOIN etudiants ef ON ef.id = p.filleul_id
     WHERE ep.departement_id = ?' . resp_scope('ep') . '
     ORDER BY r.date_rencontre DESC LIMIT 5'
);
$stmt->execute([$dept]);
$dernRencontres = $stmt->fetchAll();

$pageTitle  = 'Tableau de bord';
$activeMenu = 'dashboard';
include __DIR__ . '/../includes/layout_responsable.php';
?>

<div class="stats-grid">
  <div class="stat-card blue-accent">
    <div class="stat-icon blue"><i class="fas fa-user-graduate"></i></div>
    <div class="stat-body">
      <div class="stat-value"><?= $stats['etudiants'] ?></div>
      <div class="stat-label">Étudiants</div>
    </div>
  </div>
  <div class="stat-card gold-accent">
    <div class="stat-icon gold"><i class="fas fa-people-arrows"></i></div>
    <div class="stat-body">
      <div class="stat-value"><?= $stats['parrainages'] ?></div>
      <div class="stat-label">Parrainages actifs</div>
    </div>
  </div>
  <div class="stat-card green-accent">
    <div class="stat-icon green"><i class="fas fa-calendar-check"></i></div>
    <div class="stat-body">
      <div class="stat-value"><?= $stats['rencontres'] ?></div>
      <div class="stat-label">Rencontres</div>
    </div>
  </div>
  <div class="stat-card red-accent">
    <div class="stat-icon red"><i class="fas fa-user-slash"></i></div>
    <div class="stat-body">
      <div class="stat-value"><?= $stats['non_parraines'] ?></div>
      <div class="stat-label">Non parrainés</div>
    </div>
  </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;margin-bottom:24px">

  <!-- Distribution par niveau -->
  <div class="card">
    <div class="card-header">
      <i class="fas fa-chart-bar" style="color:var(--c-primary-600)"></i>
      <h3>Étudiants par niveau</h3>
    </div>
    <div class="card-body">
      <?php
      $total = array_sum($parNiveau);
      foreach (['L1','L2','L3'] as $niv):
        $nb  = $parNiveau[$niv] ?? 0;
        $pct = $total > 0 ? round($nb / $total * 100) : 0;
        $color = ['L1'=>'var(--c-success)','L2'=>'var(--c-primary-600)','L3'=>'var(--c-accent)'][$niv];
      ?>
      <div style="margin-bottom:16px">
        <div style="display:flex;justify-content:space-between;margin-bottom:6px">
          <span style="font-weight:700;font-size:.875rem"><?= $niv ?></span>
          <span style="font-size:.84rem;color:var(--c-text-2)"><?= $nb ?> étudiant(s) — <?= $pct ?>%</span>
        </div>
        <div style="height:8px;background:var(--c-border);border-radius:9999px;overflow:hidden">
          <div style="height:100%;width:<?= $pct ?>%;background:<?= $color ?>;border-radius:9999px;transition:width .6s ease"></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- Actions rapides -->
  <div class="card">
    <div class="card-header">
      <i class="fas fa-bolt" style="color:var(--c-accent)"></i>
      <h3>Actions rapides</h3>
    </div>
    <div class="card-body">
      <div style="display:flex;flex-direction:column;gap:10px">
        <a href="/PROJET ECOLE/SYGES PROPUS/responsable/etudiants.php" class="btn btn-outline" style="justify-content:flex-start">
          <i class="fas fa-user-plus"></i> Ajouter un étudiant
        </a>
        <a href="/PROJET ECOLE/SYGES PROPUS/responsable/parrainages.php?action=generate" class="btn btn-outline" style="justify-content:flex-start">
          <i class="fas fa-magic"></i> Générer les parrainages
        </a>
        <a href="/PROJET ECOLE/SYGES PROPUS/responsable/etudiants.php?import=1" class="btn btn-outline" style="justify-content:flex-start">
          <i class="fas fa-file-upload"></i> Importer des étudiants (CSV)
        </a>
        <a href="/PROJET ECOLE/SYGES PROPUS/responsable/parrainages.php?export=1" class="btn btn-outline" style="justify-content:flex-start">
          <i class="fas fa-file-download"></i> Exporter les parrainages
        </a>
      </div>
    </div>
  </div>

</div>

<!-- Dernières rencontres -->
<div class="card">
  <div class="card-header">
    <i class="fas fa-calendar-check" style="color:var(--c-success)"></i>
    <h3>Dernières rencontres</h3>
    <a href="/PROJET ECOLE/SYGES PROPUS/responsable/rencontres.php" class="btn btn-ghost btn-sm">Voir tout</a>
  </div>
  <?php if (empty($dernRencontres)): ?>
    <div class="card-body"><div class="empty-state" style="padding:32px">
      <i class="fas fa-calendar-times"></i><p>Aucune rencontre enregistrée dans votre département.</p>
    </div></div>
  <?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Date</th><th>Parrain</th><th>Filleul</th><th>Lieu</th></tr></thead>
      <tbody>
        <?php foreach ($dernRencontres as $r): ?>
        <tr>
          <td><span class="badge badge-blue"><?= h(fmt_date($r['date_rencontre'])) ?></span></td>
          <td><strong><?= h($r['pp'] . ' ' . $r['pn']) ?></strong></td>
          <td><?= h($r['fp'] . ' ' . $r['fn']) ?></td>
          <td><i class="fas fa-map-marker-alt" style="color:var(--c-danger);margin-right:4px"></i><?= h($r['lieu']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<style>@media(max-width:820px){div[style*="grid-template-columns:1fr 1fr"]{grid-template-columns:1fr !important}}</style>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
