<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_auth('admin');

$pdo    = getPDO();
$errors = [];
ensure_resp_filieres_table();
$allFilieres = get_filieres();   // avec dept_nom

/** Enregistre le rattachement d'un responsable (uniquement des filières de son département). */
function save_resp_filieres(PDO $pdo, int $respId, int $deptId, array $ids): void {
    $pdo->prepare('DELETE FROM responsable_filieres WHERE responsable_id = ?')->execute([$respId]);
    $ids = array_unique(array_map('intval', $ids));
    if (!$ids) return;
    $in   = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT id FROM filieres WHERE departement_id = ? AND id IN ($in)");
    $stmt->execute(array_merge([$deptId], $ids));
    $ins = $pdo->prepare('INSERT INTO responsable_filieres (responsable_id, filiere_id) VALUES (?,?)');
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $fid) $ins->execute([$respId, $fid]);
}

// ── Modifier les filières d'un responsable ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'filieres') {
    csrf_check();
    $rid  = (int)($_POST['responsable_id'] ?? 0);
    $stmt = $pdo->prepare('SELECT departement_id FROM responsables WHERE id = ?');
    $stmt->execute([$rid]);
    $rd = (int)$stmt->fetchColumn();
    if ($rd) {
        save_resp_filieres($pdo, $rid, $rd, (array)($_POST['filiere_ids'] ?? []));
        flash('success', 'Filières du responsable mises à jour.');
    } else flash('error', 'Responsable introuvable.');
    header('Location: responsables.php');
    exit;
}

// ── Ajouter un responsable ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add') {
    csrf_check();
    $prenom = trim($_POST['prenom']  ?? '');
    $nom    = trim($_POST['nom']     ?? '');
    $email  = trim($_POST['email']   ?? '');
    $pass   = $_POST['password']     ?? '';
    $dept   = (int)($_POST['departement_id'] ?? 0);

    if (!$prenom || !$nom || !$email || !$pass || !$dept) $errors[] = 'Tous les champs sont requis.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email invalide.';
    elseif (strlen($pass) < 8) $errors[] = 'Mot de passe trop court (8 min).';
    else {
        $chk = $pdo->prepare('SELECT id FROM responsables WHERE email = ?');
        $chk->execute([$email]);
        if ($chk->fetch()) $errors[] = 'Cet email est déjà utilisé.';
        else {
            $pdo->prepare('INSERT INTO responsables (prenom,nom,email,password_hash,departement_id) VALUES (?,?,?,?,?)')
                ->execute([$prenom, $nom, $email, password_hash($pass, PASSWORD_BCRYPT), $dept]);
            save_resp_filieres($pdo, (int)$pdo->lastInsertId(), $dept, (array)($_POST['filiere_ids'] ?? []));
            flash('success', 'Responsable ajouté avec succès.');
            header('Location: responsables.php');
            exit;
        }
    }
}

// ── Toggle actif/bloqué ──
if (isset($_GET['toggle']) && is_numeric($_GET['toggle'])) {
    $pdo->prepare('UPDATE responsables SET actif = 1-actif WHERE id = ?')->execute([(int)$_GET['toggle']]);
    header('Location: responsables.php');
    exit;
}

// ── Supprimer ──
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $pdo->prepare('DELETE FROM responsables WHERE id = ?')->execute([(int)$_GET['delete']]);
    flash('success', 'Responsable supprimé.');
    header('Location: responsables.php');
    exit;
}

$depts = get_departements();
$stmt  = $pdo->query(
    'SELECT r.*, d.nom AS dept_nom,
            COUNT(e.id) AS nb_etudiants
     FROM responsables r
     JOIN departements d ON d.id = r.departement_id
     LEFT JOIN etudiants e ON e.departement_id = r.departement_id
     GROUP BY r.id, r.prenom, r.nom, r.email, r.actif, r.created_at, r.departement_id, d.nom
     ORDER BY r.created_at DESC'
);
$responsables = $stmt->fetchAll();
$respFil = [];
foreach ($pdo->query('SELECT rf.responsable_id, f.id, f.nom FROM responsable_filieres rf JOIN filieres f ON f.id = rf.filiere_id ORDER BY f.nom')->fetchAll() as $row) {
    $respFil[$row['responsable_id']][(int)$row['id']] = $row['nom'];
}

$pageTitle  = 'Responsables';
$activeMenu = 'responsables';
include __DIR__ . '/../includes/layout_admin.php';
?>

<div class="page-header">
  <div class="page-header-text">
    <h1>Responsables</h1>
    <p>Gérez les comptes responsables par département.</p>
  </div>
  <div class="page-header-actions">
    <button class="btn btn-primary" data-modal="modal-add"><i class="fas fa-user-plus"></i> Ajouter</button>
  </div>
</div>

<div class="card">
  <div class="toolbar">
    <div class="search-wrap">
      <i class="fas fa-search"></i>
      <input type="text" class="search-input" placeholder="Rechercher..." data-search-table="table-resp">
    </div>
    <span style="margin-left:auto;font-size:.84rem;color:var(--c-text-2)"><?= count($responsables) ?> compte(s)</span>
  </div>

  <div class="table-wrap">
    <table class="table" id="table-resp">
      <thead>
        <tr><th>Responsable</th><th>Email</th><th>Département</th><th>Filières</th><th>Étudiants</th><th>Statut</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php if (empty($responsables)): ?>
          <tr><td colspan="7" class="table-empty"><i class="fas fa-users"></i>Aucun responsable.</td></tr>
        <?php else: ?>
          <?php foreach ($responsables as $r): ?>
          <tr>
            <td>
              <div style="display:flex;align-items:center;gap:10px">
                <div style="width:36px;height:36px;border-radius:50%;background:var(--c-primary-100);color:var(--c-primary-700);display:flex;align-items:center;justify-content:center;font-size:.8rem;font-weight:700">
                  <?= h(initiales($r['nom'], $r['prenom'])) ?>
                </div>
                <div>
                  <div style="font-weight:600"><?= h($r['prenom'] . ' ' . $r['nom']) ?></div>
                  <div style="font-size:.74rem;color:var(--c-text-2)">Depuis <?= h(fmt_date($r['created_at'])) ?></div>
                </div>
              </div>
            </td>
            <td><?= h($r['email']) ?></td>
            <td><span class="badge badge-gray"><?= h($r['dept_nom']) ?></span></td>
            <td>
              <?php if (!empty($respFil[$r['id']])): foreach ($respFil[$r['id']] as $fn): ?>
                <span class="badge badge-blue" style="margin:1px"><?= h($fn) ?></span>
              <?php endforeach; else: ?>
                <span style="font-size:.76rem;color:var(--c-text-2)">Toutes (département)</span>
              <?php endif; ?>
            </td>
            <td style="text-align:center"><?= $r['nb_etudiants'] ?></td>
            <td>
              <?php if ($r['actif']): ?>
                <span class="badge badge-green"><i class="fas fa-circle" style="font-size:.5rem"></i> Actif</span>
              <?php else: ?>
                <span class="badge badge-red"><i class="fas fa-ban"></i> Bloqué</span>
              <?php endif; ?>
            </td>
            <td>
              <div style="display:flex;gap:4px">
                <button type="button" class="btn btn-ghost btn-icon btn-sm" title="Gérer les filières" data-modal="modal-fil"
                        onclick='openFil(<?= h(json_encode(["id"=>(int)$r["id"],"nom"=>$r["prenom"]." ".$r["nom"],"dept"=>(int)$r["departement_id"],"ids"=>array_keys($respFil[$r["id"]] ?? [])])) ?>)'>
                  <i class="fas fa-sitemap" style="color:var(--c-primary-600)"></i></button>
                <a href="responsables.php?toggle=<?= $r['id'] ?>"
                   class="btn btn-ghost btn-icon btn-sm"
                   title="<?= $r['actif'] ? 'Bloquer' : 'Activer' ?>">
                  <i class="fas fa-<?= $r['actif'] ? 'ban' : 'check-circle' ?>" style="color:<?= $r['actif'] ? 'var(--c-danger)' : 'var(--c-success)' ?>"></i>
                </a>
                <a href="responsables.php?delete=<?= $r['id'] ?>"
                   class="btn btn-ghost btn-icon btn-sm"
                   data-confirm="Supprimer le compte de <?= h($r['prenom'] . ' ' . $r['nom']) ?> ?"
                   title="Supprimer">
                  <i class="fas fa-trash" style="color:var(--c-danger)"></i>
                </a>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal ajout responsable -->
<div class="modal-overlay" id="modal-add">
  <div class="modal" style="max-width:520px">
    <div class="modal-header">
      <i class="fas fa-user-plus" style="color:var(--c-primary-600)"></i>
      <h4>Ajouter un responsable</h4>
      <button class="modal-close"><i class="fas fa-times"></i></button>
    </div>
    <form method="post">
      <input type="hidden" name="action" value="add">
      <?= csrf_field() ?>
      <div class="modal-body">
        <?php if (!empty($errors)): ?>
          <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i>
            <div><?php foreach ($errors as $e) echo '<div>' . h($e) . '</div>'; ?></div>
          </div>
        <?php endif; ?>
        <div class="form-grid">
          <div class="form-group">
            <label class="form-label">Prénom <span class="req">*</span></label>
            <input type="text" name="prenom" class="form-input" value="<?= h($_POST['prenom'] ?? '') ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label">Nom <span class="req">*</span></label>
            <input type="text" name="nom" class="form-input" value="<?= h($_POST['nom'] ?? '') ?>" required>
          </div>
          <div class="form-group" style="grid-column:1/-1">
            <label class="form-label">Email <span class="req">*</span></label>
            <input type="email" name="email" class="form-input" value="<?= h($_POST['email'] ?? '') ?>" required>
          </div>
          <div class="form-group" style="grid-column:1/-1">
            <label class="form-label">Mot de passe <span class="req">*</span></label>
            <input type="password" name="password" class="form-input" minlength="8" placeholder="8 caractères minimum" required>
          </div>
          <div class="form-group" style="grid-column:1/-1">
            <label class="form-label">Département <span class="req">*</span></label>
            <select name="departement_id" id="add-dept" class="form-select" required onchange="filterFil('add')">
              <option value="">Choisir...</option>
              <?php foreach ($depts as $d): ?>
                <option value="<?= $d['id'] ?>" <?= (($_POST['departement_id'] ?? 0) == $d['id']) ? 'selected' : '' ?>><?= h($d['nom']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group" style="grid-column:1/-1">
            <label class="form-label">Filières gérées</label>
            <div id="add-fil"><?php foreach ($allFilieres as $f): ?>
              <label class="fil-opt" data-dept="<?= (int)$f['departement_id'] ?>" style="display:none;gap:8px;align-items:center;font-size:.86rem;padding:3px 0">
                <input type="checkbox" name="filiere_ids[]" value="<?= $f['id'] ?>"> <?= h($f['nom']) ?>
              </label>
            <?php endforeach; ?>
            <small id="add-fil-hint" style="color:var(--c-text-2)">Choisissez d'abord un département. Aucune case cochée = toutes les filières du département.</small></div>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost modal-close">Annuler</button>
        <button type="submit" class="btn btn-primary"><i class="fas fa-user-plus"></i> Créer</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal filières d'un responsable -->
<div class="modal-overlay" id="modal-fil">
  <div class="modal" style="max-width:460px">
    <div class="modal-header">
      <i class="fas fa-sitemap" style="color:var(--c-primary-600)"></i>
      <h4 id="fil-title">Filières</h4>
      <button class="modal-close"><i class="fas fa-times"></i></button>
    </div>
    <form method="post">
      <input type="hidden" name="action" value="filieres">
      <input type="hidden" name="responsable_id" id="fil-rid" value="0">
      <?= csrf_field() ?>
      <div class="modal-body">
        <div id="edit-fil"><?php foreach ($allFilieres as $f): ?>
          <label class="fil-opt" data-dept="<?= (int)$f['departement_id'] ?>" style="display:none;gap:8px;align-items:center;font-size:.86rem;padding:3px 0">
            <input type="checkbox" name="filiere_ids[]" value="<?= $f['id'] ?>"> <?= h($f['nom']) ?>
          </label>
        <?php endforeach; ?></div>
        <small style="color:var(--c-text-2)">Aucune case cochée = toutes les filières du département.</small>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost modal-close">Annuler</button>
        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Enregistrer</button>
      </div>
    </form>
  </div>
</div>
<script>
function filterFil(which, dept) {
  if (dept === undefined) dept = document.getElementById('add-dept').value;
  document.querySelectorAll('#' + which + '-fil .fil-opt').forEach(l => {
    const show = l.dataset.dept === String(dept);
    l.style.display = show ? 'flex' : 'none';
    if (!show) l.querySelector('input').checked = false;
  });
  const hint = document.getElementById('add-fil-hint');
  if (hint && which === 'add') hint.style.display = dept ? 'none' : 'block';
}
function openFil(d) {
  document.getElementById('fil-title').textContent = 'Filières — ' + d.nom;
  document.getElementById('fil-rid').value = d.id;
  filterFil('edit', d.dept);
  document.querySelectorAll('#edit-fil input').forEach(c => c.checked = d.ids.includes(parseInt(c.value)));
}
filterFil('add');
</script>

<?php if (!empty($errors)): ?>
<script>document.getElementById('modal-add').classList.add('open');</script>
<?php endif; ?>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
