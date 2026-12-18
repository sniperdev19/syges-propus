<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_auth('etudiant');

$user   = $_SESSION['user'];
$pdo    = getPDO();
$errors = [];

// ── Créer une activité ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_add'])) {
    csrf_check();
    $titre      = trim($_POST['titre']      ?? '');
    $description = trim($_POST['description'] ?? '');
    $lieu       = trim($_POST['lieu']        ?? '');
    $type       = $_POST['type']             ?? 'autre';
    $date_debut = $_POST['date_debut']       ?? '';
    $date_fin   = $_POST['date_fin']         ?? null;

    if (!$titre)      $errors[] = 'Le titre est requis.';
    if (!$date_debut) $errors[] = 'La date de début est requise.';

    if (empty($errors)) {
        $pdo->prepare(
            'INSERT INTO activites (etudiant_id, titre, description, lieu, type, date_debut, date_fin)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([$user['id'], $titre, $description ?: null, $lieu ?: null, $type, $date_debut, $date_fin ?: null]);
        flash('success', 'Activité créée avec succès.');
        header('Location: activites.php');
        exit;
    }
}

// ── Supprimer une activité ──
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $pdo->prepare('DELETE FROM activites WHERE id = ? AND etudiant_id = ?')
        ->execute([(int)$_GET['delete'], $user['id']]);
    flash('success', 'Activité supprimée.');
    header('Location: activites.php');
    exit;
}

// ── Récupérer les activités ──
$stmt = $pdo->prepare('SELECT * FROM activites WHERE etudiant_id = ? ORDER BY date_debut DESC');
$stmt->execute([$user['id']]);
$activites = $stmt->fetchAll();

$typeColors = [
    'académique' => 'badge-blue',
    'culturel'   => 'badge-cyan',
    'sportif'    => 'badge-green',
    'social'     => 'badge-gold',
    'autre'      => 'badge-gray',
];

$pageTitle  = 'Activités';
$activeMenu = 'activites';
include __DIR__ . '/../includes/layout_etudiant.php';
?>

<div class="page-header">
  <div class="page-header-text">
    <h1>Activités</h1>
    <p>Créez et gérez vos activités de parrainage.</p>
  </div>
  <div class="page-header-actions">
    <button class="btn btn-primary" data-modal="modal-activite">
      <i class="fas fa-plus"></i> Nouvelle activité
    </button>
  </div>
</div>

<?php if (!empty($errors)): ?>
  <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i>
    <div><?php foreach ($errors as $e) echo '<div>' . h($e) . '</div>'; ?></div>
  </div>
<?php endif; ?>

<!-- Vue grille des activités -->
<?php if (empty($activites)): ?>
  <div class="card">
    <div class="card-body">
      <div class="empty-state">
        <i class="fas fa-layer-group"></i>
        <h3>Aucune activité</h3>
        <p>Commencez par créer votre première activité.</p>
        <button class="btn btn-primary mt-4" data-modal="modal-activite" style="margin-top:16px">
          <i class="fas fa-plus"></i> Créer une activité
        </button>
      </div>
    </div>
  </div>
<?php else: ?>
  <div class="card mb-4">
    <div class="toolbar">
      <div class="search-wrap">
        <i class="fas fa-search"></i>
        <input type="text" class="search-input" placeholder="Rechercher..." data-search-table="table-activites">
      </div>
      <select class="form-select" style="width:160px;padding:7px 10px;font-size:.84rem" id="filterType">
        <option value="">Tous les types</option>
        <?php foreach (ACTIVITE_TYPES as $k => $v): ?>
          <option value="<?= h($k) ?>"><?= h($v) ?></option>
        <?php endforeach; ?>
      </select>
      <div style="margin-left:auto;font-size:.84rem;color:var(--c-text-2)"><?= count($activites) ?> activité(s)</div>
    </div>
    <div class="table-wrap">
      <table class="table" id="table-activites">
        <thead>
          <tr>
            <th>Titre</th>
            <th>Type</th>
            <th>Lieu</th>
            <th>Date début</th>
            <th>Date fin</th>
            <th>Description</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($activites as $a): ?>
          <tr data-type="<?= h($a['type']) ?>">
            <td><strong><?= h($a['titre']) ?></strong></td>
            <td>
              <span class="badge <?= $typeColors[$a['type']] ?? 'badge-gray' ?>">
                <?= h(ACTIVITE_TYPES[$a['type']] ?? $a['type']) ?>
              </span>
            </td>
            <td><?= h($a['lieu'] ?? '—') ?></td>
            <td><?= h(fmt_date($a['date_debut'])) ?></td>
            <td><?= h($a['date_fin'] ? fmt_date($a['date_fin']) : '—') ?></td>
            <td style="max-width:180px">
              <span title="<?= h($a['description'] ?? '') ?>" style="display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                <?= h($a['description'] ? mb_strimwidth($a['description'], 0, 50, '…') : '—') ?>
              </span>
            </td>
            <td>
              <a href="activites.php?delete=<?= $a['id'] ?>"
                 class="btn btn-ghost btn-icon btn-sm"
                 data-confirm="Supprimer cette activité ?"
                 title="Supprimer">
                <i class="fas fa-trash" style="color:var(--c-danger)"></i>
              </a>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<!-- ── Modal nouvelle activité ── -->
<div class="modal-overlay" id="modal-activite">
  <div class="modal" style="max-width:600px">
    <div class="modal-header">
      <i class="fas fa-layer-group" style="color:var(--c-primary-600)"></i>
      <h4>Nouvelle activité</h4>
      <button class="modal-close"><i class="fas fa-times"></i></button>
    </div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action_add" value="1">
      <div class="modal-body">
        <div class="form-grid">
          <div class="form-group full">
            <label class="form-label">Titre <span class="req">*</span></label>
            <input type="text" name="titre" class="form-input" placeholder="Titre de l'activité" required>
          </div>
          <div class="form-group">
            <label class="form-label">Type <span class="req">*</span></label>
            <select name="type" class="form-select" required>
              <?php foreach (ACTIVITE_TYPES as $k => $v): ?>
                <option value="<?= h($k) ?>"><?= h($v) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Lieu</label>
            <input type="text" name="lieu" class="form-input" placeholder="Amphithéâtre A, Terrain...">
          </div>
          <div class="form-group">
            <label class="form-label">Date de début <span class="req">*</span></label>
            <input type="date" name="date_debut" class="form-input" required value="<?= date('Y-m-d') ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Date de fin</label>
            <input type="date" name="date_fin" class="form-input">
          </div>
          <div class="form-group full">
            <label class="form-label">Description</label>
            <textarea name="description" class="form-textarea" placeholder="Décrivez l'activité..."></textarea>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost modal-close">Annuler</button>
        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Créer</button>
      </div>
    </form>
  </div>
</div>

<script>
document.getElementById('filterType')?.addEventListener('change', function() {
    const val = this.value;
    document.querySelectorAll('#table-activites tbody tr').forEach(row => {
        row.style.display = (!val || row.dataset.type === val) ? '' : 'none';
    });
});
</script>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
