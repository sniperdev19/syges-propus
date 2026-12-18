<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_auth('responsable');

$user = $_SESSION['user'];
$pdo  = getPDO();
$dept = (int)$user['departement_id'];

$typeColors = ['académique'=>'badge-blue','culturel'=>'badge-cyan','sportif'=>'badge-green','social'=>'badge-gold','autre'=>'badge-gray'];

$stmt = $pdo->prepare(
    'SELECT a.*, e.prenom, e.nom, e.niveau, f.nom AS filiere_nom
     FROM activites a
     JOIN etudiants e ON e.id = a.etudiant_id
     JOIN filieres f  ON f.id = e.filiere_id
     WHERE e.departement_id = ?' . resp_scope('e') . '
     ORDER BY a.date_debut DESC'
);
$stmt->execute([$dept]);
$activites = $stmt->fetchAll();

$pageTitle  = 'Activités';
$activeMenu = 'activites';
include __DIR__ . '/../includes/layout_responsable.php';
?>

<div class="page-header">
  <div class="page-header-text">
    <h1>Activités</h1>
    <p>Consultez toutes les activités déclarées dans votre département.</p>
  </div>
  <div class="page-header-actions">
    <button class="btn btn-white" data-export-table="table-activites" data-filename="activites_<?= date('Ymd') ?>">
      <i class="fas fa-file-download"></i> Exporter
    </button>
  </div>
</div>

<div class="card">
  <div class="toolbar">
    <div class="search-wrap">
      <i class="fas fa-search"></i>
      <input type="text" class="search-input" placeholder="Rechercher..." data-search-table="table-activites">
    </div>
    <span style="margin-left:auto;font-size:.84rem;color:var(--c-text-2)"><?= count($activites) ?> activité(s)</span>
  </div>

  <div class="table-wrap">
    <table class="table" id="table-activites">
      <thead>
        <tr><th>Étudiant</th><th>Niveau</th><th>Filière</th><th>Titre</th><th>Type</th><th>Date début</th><th>Date fin</th></tr>
      </thead>
      <tbody>
        <?php if (empty($activites)): ?>
          <tr><td colspan="7" class="table-empty"><i class="fas fa-inbox"></i>Aucune activité déclarée.</td></tr>
        <?php else: ?>
          <?php foreach ($activites as $a): ?>
          <tr>
            <td><strong><?= h($a['prenom'] . ' ' . $a['nom']) ?></strong></td>
            <td><?= niveau_badge($a['niveau']) ?></td>
            <td><span class="badge badge-gray"><?= h($a['filiere_nom']) ?></span></td>
            <td><?= h($a['titre']) ?></td>
            <td><span class="badge <?= $typeColors[$a['type']] ?? 'badge-gray' ?>"><?= h(ACTIVITE_TYPES[$a['type']] ?? $a['type']) ?></span></td>
            <td><?= h(fmt_date($a['date_debut'])) ?></td>
            <td><?= h($a['date_fin'] ? fmt_date($a['date_fin']) : '—') ?></td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
