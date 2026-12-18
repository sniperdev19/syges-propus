<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_auth('etudiant');

$user = $_SESSION['user'];
$pdo  = getPDO();

// Trouver le parrainage de l'étudiant (en tant que parrain ou filleul)
$stmt = $pdo->prepare(
    'SELECT p.id AS parrainage_id FROM parrainages p
     WHERE (p.parrain_id = ? OR p.filleul_id = ?) AND p.actif = 1 LIMIT 1'
);
$stmt->execute([$user['id'], $user['id']]);
$parrainage = $stmt->fetch();

// ── Traitement formulaire ──
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $parrainage_id  = (int)($_POST['parrainage_id']  ?? 0);
    $date_rencontre = trim($_POST['date_rencontre']  ?? '');
    $lieu           = trim($_POST['lieu']             ?? '');
    $commentaire    = trim($_POST['commentaire']      ?? '');

    if (!$date_rencontre) $errors[] = 'La date est requise.';
    if (!$lieu)           $errors[] = 'Le lieu est requis.';
    if (!$parrainage_id)  $errors[] = 'Parrainage introuvable.';

    if (empty($errors)) {
        $pdo->prepare(
            'INSERT INTO rencontres (parrainage_id, enregistre_par, date_rencontre, lieu, commentaire)
             VALUES (?, ?, ?, ?, ?)'
        )->execute([$parrainage_id, $user['id'], $date_rencontre, $lieu, $commentaire]);
        flash('success', 'Rencontre enregistrée avec succès.');
        header('Location: rencontres.php');
        exit;
    }
}

// ── Suppression ──
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $pdo->prepare('DELETE FROM rencontres WHERE id = ? AND enregistre_par = ?')
        ->execute([$id, $user['id']]);
    flash('success', 'Rencontre supprimée.');
    header('Location: rencontres.php');
    exit;
}

// ── Récupérer les rencontres ──
$stmt = $pdo->prepare(
    'SELECT r.*,
            ep.nom AS parrain_nom, ep.prenom AS parrain_prenom,
            ef.nom AS filleul_nom, ef.prenom AS filleul_prenom,
            p.parrain_id, p.filleul_id
     FROM rencontres r
     JOIN parrainages p ON p.id = r.parrainage_id
     JOIN etudiants ep  ON ep.id = p.parrain_id
     JOIN etudiants ef  ON ef.id = p.filleul_id
     WHERE p.parrain_id = ? OR p.filleul_id = ?
     ORDER BY r.date_rencontre DESC'
);
$stmt->execute([$user['id'], $user['id']]);
$rencontres = $stmt->fetchAll();

// Parrainages disponibles pour le formulaire
$stmt2 = $pdo->prepare(
    'SELECT p.id, ep.prenom AS parrain_p, ep.nom AS parrain_n, ep.niveau AS parrain_niv,
            ef.prenom AS filleul_p, ef.nom AS filleul_n, ef.niveau AS filleul_niv
     FROM parrainages p
     JOIN etudiants ep ON ep.id = p.parrain_id
     JOIN etudiants ef ON ef.id = p.filleul_id
     WHERE (p.parrain_id = ? OR p.filleul_id = ?) AND p.actif = 1'
);
$stmt2->execute([$user['id'], $user['id']]);
$parrainages_dispo = $stmt2->fetchAll();

$pageTitle  = 'Rencontres';
$activeMenu = 'rencontres';
include __DIR__ . '/../includes/layout_etudiant.php';
?>

<div class="page-header">
  <div class="page-header-text">
    <h1>Rencontres</h1>
    <p>Enregistrez et consultez les rencontres de parrainage.</p>
  </div>
  <div class="page-header-actions">
    <?php if (!empty($parrainages_dispo)): ?>
      <button class="btn btn-primary" data-modal="modal-rencontre">
        <i class="fas fa-plus"></i> Nouvelle rencontre
      </button>
    <?php endif; ?>
  </div>
</div>

<?php if (!empty($errors)): ?>
  <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i>
    <div><?php foreach ($errors as $e) echo '<div>' . h($e) . '</div>'; ?></div>
  </div>
<?php endif; ?>

<div class="card">
  <div class="toolbar">
    <div class="search-wrap">
      <i class="fas fa-search"></i>
      <input type="text" class="search-input" placeholder="Rechercher..." data-search-table="table-rencontres">
    </div>
    <div style="margin-left:auto;font-size:.84rem;color:var(--c-text-2)">
      <?= count($rencontres) ?> rencontre(s)
    </div>
  </div>

  <div class="table-wrap">
    <table class="table" id="table-rencontres">
      <thead>
        <tr>
          <th>Date</th>
          <th>Parrain</th>
          <th>Filleul</th>
          <th>Lieu</th>
          <th>Commentaire</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rencontres)): ?>
          <tr><td colspan="6" class="table-empty">
            <i class="fas fa-calendar-times"></i>
            Aucune rencontre enregistrée.
          </td></tr>
        <?php else: ?>
          <?php foreach ($rencontres as $r): ?>
          <tr>
            <td><span class="badge badge-blue"><?= h(fmt_date($r['date_rencontre'])) ?></span></td>
            <td><strong><?= h($r['parrain_prenom'] . ' ' . $r['parrain_nom']) ?></strong></td>
            <td><?= h($r['filleul_prenom'] . ' ' . $r['filleul_nom']) ?></td>
            <td><i class="fas fa-map-marker-alt" style="color:var(--c-danger);margin-right:4px"></i><?= h($r['lieu']) ?></td>
            <td style="max-width:200px">
              <span title="<?= h($r['commentaire'] ?? '') ?>" style="display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                <?= h($r['commentaire'] ? mb_strimwidth($r['commentaire'], 0, 60, '…') : '—') ?>
              </span>
            </td>
            <td>
              <?php if ($r['enregistre_par'] == $user['id']): ?>
              <a href="rencontres.php?delete=<?= $r['id'] ?>"
                 class="btn btn-ghost btn-icon btn-sm"
                 data-confirm="Supprimer cette rencontre ?"
                 title="Supprimer">
                <i class="fas fa-trash" style="color:var(--c-danger)"></i>
              </a>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ── Modal nouvelle rencontre ── -->
<?php if (!empty($parrainages_dispo)): ?>
<div class="modal-overlay" id="modal-rencontre">
  <div class="modal">
    <div class="modal-header">
      <i class="fas fa-calendar-plus" style="color:var(--c-primary-600)"></i>
      <h4>Nouvelle rencontre</h4>
      <button class="modal-close"><i class="fas fa-times"></i></button>
    </div>
    <form method="post">
      <?= csrf_field() ?>
      <div class="modal-body">
        <div class="form-grid" style="grid-template-columns:1fr">

          <div class="form-group">
            <label class="form-label">Parrainage concerné <span class="req">*</span></label>
            <select name="parrainage_id" class="form-select" required>
              <?php foreach ($parrainages_dispo as $p): ?>
                <option value="<?= $p['id'] ?>">
                  <?= h($p['parrain_p'] . ' ' . $p['parrain_n']) ?> (<?= h($p['parrain_niv']) ?>)
                  → <?= h($p['filleul_p'] . ' ' . $p['filleul_n']) ?> (<?= h($p['filleul_niv']) ?>)
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label">Date de la rencontre <span class="req">*</span></label>
            <input type="date" name="date_rencontre" class="form-input" required
                   value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>">
          </div>

          <div class="form-group">
            <label class="form-label">Lieu <span class="req">*</span></label>
            <input type="text" name="lieu" class="form-input" placeholder="Bibliothèque, Cafétéria..." required>
          </div>

          <div class="form-group">
            <label class="form-label">Commentaire</label>
            <textarea name="commentaire" class="form-textarea" placeholder="Notes sur la rencontre..."></textarea>
          </div>

        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost modal-close">Annuler</button>
        <button type="submit" class="btn btn-primary">
          <i class="fas fa-save"></i> Enregistrer
        </button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
