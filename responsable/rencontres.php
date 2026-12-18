<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_auth('responsable');

$user = $_SESSION['user'];
$pdo  = getPDO();
$dept = (int)$user['departement_id'];

$stmt = $pdo->prepare(
    'SELECT r.*, ep.prenom AS pp, ep.nom AS pn, ep.niveau AS p_niv,
            ef.prenom AS fp, ef.nom AS fn, ef.niveau AS f_niv,
            f.nom AS filiere_nom
     FROM rencontres r
     JOIN parrainages p ON p.id = r.parrainage_id
     JOIN etudiants ep  ON ep.id = p.parrain_id
     JOIN etudiants ef  ON ef.id = p.filleul_id
     JOIN filieres f    ON f.id  = ep.filiere_id
     WHERE ep.departement_id = ?' . resp_scope('ep') . '
     ORDER BY r.date_rencontre DESC'
);
$stmt->execute([$dept]);
$rencontres = $stmt->fetchAll();

$pageTitle  = 'Rencontres';
$activeMenu = 'rencontres';
include __DIR__ . '/../includes/layout_responsable.php';
?>

<div class="page-header">
  <div class="page-header-text">
    <h1>Rencontres</h1>
    <p>Consultez toutes les rencontres de votre département.</p>
  </div>
  <div class="page-header-actions">
    <button class="btn btn-white" data-export-table="table-rencontres" data-filename="rencontres_<?= date('Ymd') ?>">
      <i class="fas fa-file-download"></i> Exporter
    </button>
  </div>
</div>

<div class="card">
  <div class="toolbar">
    <div class="search-wrap">
      <i class="fas fa-search"></i>
      <input type="text" class="search-input" placeholder="Rechercher..." data-search-table="table-rencontres">
    </div>
    <span style="margin-left:auto;font-size:.84rem;color:var(--c-text-2)"><?= count($rencontres) ?> rencontre(s)</span>
  </div>

  <div class="table-wrap">
    <table class="table" id="table-rencontres">
      <thead>
        <tr><th>Date</th><th>Parrain</th><th>Filleul</th><th>Filière</th><th>Lieu</th><th>Commentaire</th></tr>
      </thead>
      <tbody>
        <?php if (empty($rencontres)): ?>
          <tr><td colspan="6" class="table-empty"><i class="fas fa-calendar-times"></i>Aucune rencontre.</td></tr>
        <?php else: ?>
          <?php foreach ($rencontres as $r): ?>
          <tr>
            <td><span class="badge badge-blue"><?= h(fmt_date($r['date_rencontre'])) ?></span></td>
            <td><strong><?= h($r['pp'] . ' ' . $r['pn']) ?></strong> <?= niveau_badge($r['p_niv']) ?></td>
            <td><?= h($r['fp'] . ' ' . $r['fn']) ?> <?= niveau_badge($r['f_niv']) ?></td>
            <td><span class="badge badge-gray"><?= h($r['filiere_nom']) ?></span></td>
            <td><i class="fas fa-map-marker-alt" style="color:var(--c-danger);margin-right:4px"></i><?= h($r['lieu']) ?></td>
            <td style="max-width:200px"><span title="<?= h($r['commentaire'] ?? '') ?>" style="display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= h($r['commentaire'] ? mb_strimwidth($r['commentaire'],0,60,'…') : '—') ?></span></td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
