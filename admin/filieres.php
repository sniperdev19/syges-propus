<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_auth('admin');

$pdo    = getPDO();
$errors = [];
ensure_resp_filieres_table();
$depts   = get_departements();
$deptIds = array_map('intval', array_column($depts, 'id'));

// ── Ajouter / modifier une filière ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['add', 'edit'], true)) {
    csrf_check();
    $id   = (int)($_POST['id'] ?? 0);
    $nom  = trim($_POST['nom'] ?? '');
    $code = strtoupper(trim($_POST['code'] ?? ''));
    $dept = (int)($_POST['departement_id'] ?? 0);

    if (!$nom || !$code || !in_array($dept, $deptIds, true)) $errors[] = 'Tous les champs sont requis.';
    elseif (!preg_match('/^[A-Z0-9_-]{2,20}$/', $code)) $errors[] = 'Code invalide (2 à 20 caractères : lettres, chiffres, - ou _).';
    else {
        $chk = $pdo->prepare('SELECT id FROM filieres WHERE code = ? AND departement_id = ? AND id <> ?');
        $chk->execute([$code, $dept, $id]);
        if ($chk->fetch()) $errors[] = 'Ce code existe déjà dans ce département.';
        elseif ($_POST['action'] === 'add') {
            $pdo->prepare('INSERT INTO filieres (nom, code, departement_id) VALUES (?,?,?)')->execute([$nom, $code, $dept]);
            flash('success', 'Filière créée.');
            header('Location: filieres.php'); exit;
        } else {
            // Le département ne peut pas changer si des étudiants y sont inscrits
            $cur = $pdo->prepare('SELECT departement_id FROM filieres WHERE id = ?');
            $cur->execute([$id]);
            $oldDept = (int)$cur->fetchColumn();
            $nb = $pdo->prepare('SELECT COUNT(*) FROM etudiants WHERE filiere_id = ?');
            $nb->execute([$id]);
            if (!$oldDept) $errors[] = 'Filière introuvable.';
            elseif ($oldDept !== $dept && $nb->fetchColumn() > 0) $errors[] = 'Impossible de changer le département : des étudiants sont inscrits dans cette filière.';
            else {
                $pdo->prepare('UPDATE filieres SET nom=?, code=?, departement_id=? WHERE id=?')->execute([$nom, $code, $dept, $id]);
                if ($oldDept !== $dept) {
                    // Retire les rattachements devenus incohérents
                    $pdo->prepare('DELETE FROM responsable_filieres WHERE filiere_id = ?')->execute([$id]);
                }
                flash('success', 'Filière modifiée.');
                header('Location: filieres.php'); exit;
            }
        }
    }
}

// ── Supprimer ──
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $nb = $pdo->prepare('SELECT COUNT(*) FROM etudiants WHERE filiere_id = ?');
    $nb->execute([$id]);
    if ($nb->fetchColumn() > 0) flash('error', 'Suppression impossible : des étudiants sont inscrits dans cette filière.');
    else {
        $pdo->prepare('DELETE FROM filieres WHERE id = ?')->execute([$id]);
        flash('success', 'Filière supprimée.');
    }
    header('Location: filieres.php'); exit;
}

$filieres = $pdo->query(
    'SELECT f.*, d.nom AS dept_nom,
            (SELECT COUNT(*) FROM etudiants e WHERE e.filiere_id = f.id) AS nb_etudiants,
            (SELECT COUNT(*) FROM responsable_filieres rf WHERE rf.filiere_id = f.id) AS nb_resp
     FROM filieres f JOIN departements d ON d.id = f.departement_id
     ORDER BY d.nom, f.nom'
)->fetchAll();

$pageTitle  = 'Filières';
$activeMenu = 'filieres';
include __DIR__ . '/../includes/layout_admin.php';
?>

<div class="page-header">
  <div class="page-header-text">
    <h1>Filières</h1>
    <p>Créez les filières de chaque département.</p>
  </div>
  <div class="page-header-actions">
    <button class="btn btn-primary" data-modal="modal-fil" onclick="openFil()"><i class="fas fa-plus"></i> Nouvelle filière</button>
  </div>
</div>

<div class="card">
  <div class="toolbar">
    <div class="search-wrap">
      <i class="fas fa-search"></i>
      <input type="text" class="search-input" placeholder="Rechercher..." data-search-table="table-fil">
    </div>
    <span style="margin-left:auto;font-size:.84rem;color:var(--c-text-2)"><?= count($filieres) ?> filière(s)</span>
  </div>
  <div class="table-wrap">
    <table class="table" id="table-fil">
      <thead><tr><th>Filière</th><th>Code</th><th>Département</th><th>Étudiants</th><th>Responsables</th><th>Actions</th></tr></thead>
      <tbody>
        <?php if (empty($filieres)): ?>
          <tr><td colspan="6" class="table-empty"><i class="fas fa-sitemap"></i>Aucune filière.</td></tr>
        <?php else: foreach ($filieres as $f): ?>
          <tr>
            <td style="font-weight:600"><?= h($f['nom']) ?></td>
            <td><span class="badge badge-blue"><?= h($f['code']) ?></span></td>
            <td><span class="badge badge-gray"><?= h($f['dept_nom']) ?></span></td>
            <td style="text-align:center"><?= (int)$f['nb_etudiants'] ?></td>
            <td style="text-align:center"><?= (int)$f['nb_resp'] ?></td>
            <td>
              <div style="display:flex;gap:4px">
                <button type="button" class="btn btn-ghost btn-icon btn-sm" title="Modifier" data-modal="modal-fil"
                        onclick='openFil(<?= h(json_encode(["id"=>(int)$f["id"],"nom"=>$f["nom"],"code"=>$f["code"],"dept"=>(int)$f["departement_id"]])) ?>)'>
                  <i class="fas fa-pen"></i></button>
                <a href="filieres.php?delete=<?= $f['id'] ?>" class="btn btn-ghost btn-icon btn-sm"
                   data-confirm="Supprimer la filière <?= h($f['nom']) ?> ?" title="Supprimer">
                  <i class="fas fa-trash" style="color:var(--c-danger)"></i></a>
              </div>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="modal-overlay" id="modal-fil">
  <div class="modal" style="max-width:480px">
    <div class="modal-header">
      <i class="fas fa-sitemap" style="color:var(--c-primary-600)"></i>
      <h4 id="fil-title">Nouvelle filière</h4>
      <button class="modal-close"><i class="fas fa-times"></i></button>
    </div>
    <form method="post">
      <input type="hidden" name="action" id="fil-action" value="add">
      <input type="hidden" name="id" id="fil-id" value="0">
      <?= csrf_field() ?>
      <div class="modal-body">
        <?php if (!empty($errors)): ?>
          <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i>
            <div><?php foreach ($errors as $e) echo '<div>' . h($e) . '</div>'; ?></div></div>
        <?php endif; ?>
        <div class="form-grid" style="grid-template-columns:1fr">
          <div class="form-group">
            <label class="form-label">Nom <span class="req">*</span></label>
            <input type="text" name="nom" id="fil-nom" class="form-input" maxlength="100" required value="<?= h($_POST['nom'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Code <span class="req">*</span></label>
            <input type="text" name="code" id="fil-code" class="form-input" maxlength="20" required placeholder="Ex : INFO" style="text-transform:uppercase" value="<?= h($_POST['code'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Département <span class="req">*</span></label>
            <select name="departement_id" id="fil-dept" class="form-select" required>
              <option value="">Choisir...</option>
              <?php foreach ($depts as $d): ?>
                <option value="<?= $d['id'] ?>" <?= (($_POST['departement_id'] ?? 0) == $d['id']) ? 'selected' : '' ?>><?= h($d['nom']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost modal-close">Annuler</button>
        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Enregistrer</button>
      </div>
    </form>
  </div>
</div>
<script>
function openFil(d) {
  d = d || {id: 0, nom: '', code: '', dept: ''};
  document.getElementById('fil-title').textContent = d.id ? 'Modifier la filière' : 'Nouvelle filière';
  document.getElementById('fil-action').value = d.id ? 'edit' : 'add';
  document.getElementById('fil-id').value = d.id;
  document.getElementById('fil-nom').value = d.nom;
  document.getElementById('fil-code').value = d.code;
  document.getElementById('fil-dept').value = d.dept;
}
</script>
<?php if (!empty($errors)): ?>
<script>document.getElementById('modal-fil').classList.add('open');</script>
<?php endif; ?>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
