<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_auth('responsable');

$user   = $_SESSION['user'];
$pdo    = getPDO();
$dept   = (int)$user['departement_id'];
$errors = [];
ensure_sexe_schema();

// ── Helpers pour lire un fichier .xlsx sans librairie externe ──

function xl_col_to_num(string $col): int {
    $col = strtoupper($col);
    $n = 0;
    for ($i = 0; $i < strlen($col); $i++) {
        $n = $n * 26 + ord($col[$i]) - 64;
    }
    return $n;
}

function parse_xlsx_rows(string $filepath): array {
    if (!class_exists('ZipArchive')) return [];
    $za = new ZipArchive();
    if ($za->open($filepath) !== true) return [];

    // ── Shared strings ──
    $strings = [];
    $ssXml = $za->getFromName('xl/sharedStrings.xml');
    if ($ssXml) {
        $ss = @simplexml_load_string($ssXml);
        if ($ss) {
            foreach ($ss->si as $si) {
                if (isset($si->t)) {
                    $strings[] = (string)$si->t;
                } else {
                    // rich text : concaténer tous les <r><t>
                    $txt = '';
                    foreach ($si->r as $r) $txt .= (string)$r->t;
                    $strings[] = $txt;
                }
            }
        }
    }

    // ── Sheet 1 ──
    $shXml = $za->getFromName('xl/worksheets/sheet1.xml');
    $za->close();
    if (!$shXml) return [];

    $sh = @simplexml_load_string($shXml);
    if (!$sh) return [];

    $rows = [];
    foreach ($sh->sheetData->row as $row) {
        $ri = (int)$row['r'];
        $cells = [];
        foreach ($row->c as $c) {
            preg_match('/^([A-Z]+)(\d+)$/', (string)$c['r'], $m);
            $ci  = xl_col_to_num($m[1]); // 1-based
            $typ = (string)$c['t'];

            if ($typ === 's') {
                // Shared string → index dans la table
                $val = $strings[(int)(string)$c->v] ?? '';
            } elseif ($typ === 'inlineStr') {
                // Inline string → <is><t>...</t></is>
                $val = isset($c->is->t) ? (string)$c->is->t : '';
            } elseif ($typ === 'str') {
                // Résultat de formule texte → valeur directe dans <v>
                $val = isset($c->v) ? (string)$c->v : '';
            } else {
                // Numérique / vide → <v> directement (converti en string)
                $val = isset($c->v) ? (string)$c->v : '';
            }

            $cells[$ci] = trim($val);
        }

        // Normalise à 7 colonnes (clés 1-based → tableau séquentiel)
        $norm = [];
        for ($i = 1; $i <= 7; $i++) $norm[] = $cells[$i] ?? '';
        $rows[$ri] = $norm;
    }

    ksort($rows);
    return array_values($rows);
}

// ── Import Excel / CSV ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_import'])) {
    csrf_check();
    $tmpPath = $_FILES['import_file']['tmp_name'] ?? '';
    $origName = strtolower($_FILES['import_file']['name'] ?? '');

    if (!$tmpPath || !file_exists($tmpPath)) {
        flash('error', 'Aucun fichier reçu.');
        header('Location: etudiants.php?import=1');
        exit;
    }

    // Lire les lignes selon le format
    $allRows = [];
    if (str_ends_with($origName, '.xlsx')) {
        $allRows = parse_xlsx_rows($tmpPath);
    } else {
        // CSV fallback
        $fh = fopen($tmpPath, 'r');
        fgets($fh); // skip header
        while (($row = fgetcsv($fh, 0, ',')) !== false) $allRows[] = array_map('trim', $row);
        fclose($fh);
    }

    $imported = 0; $updated = 0; $skipped = 0; $errors_import = [];
    foreach ($allRows as $lineNo => $row) {
        // Sauter la ligne d'en-tête (identifiant = "identifiant*" ou similaire)
        if (count($row) < 5) { $skipped++; continue; }
        [$identifiant, $nom, $prenom, $niveau, $filiere_nom, $numero, $sexe] = array_pad($row, 7, '');
        $sexe = normalize_sexe($sexe);

        $identifiant  = strtoupper(trim($identifiant));
        $nom          = mb_strtoupper(trim($nom), 'UTF-8');
        $prenom       = trim($prenom);
        $prenom       = mb_strtoupper(mb_substr($prenom, 0, 1, 'UTF-8'), 'UTF-8') . mb_strtolower(mb_substr($prenom, 1, null, 'UTF-8'), 'UTF-8');
        $niveau       = strtoupper(trim($niveau));
        $filiere_nom  = trim($filiere_nom);
        $numero       = trim($numero) ?: null;

        // Sauter les lignes d'en-tête ou d'instruction
        if (preg_match('/^(identifiant|instruction|ne pas|⚠)/ui', $identifiant)) { continue; }
        if (!preg_match('/^[^\x00-\x1F\x7F]{2,50}$/u', $identifiant)) { $skipped++; continue; }
        if (!in_array($niveau, ['L1','L2','L3'])) { $skipped++; continue; }
        if (!$nom || !$prenom || !$filiere_nom) { $skipped++; continue; }

        $stmt = $pdo->prepare('SELECT id FROM filieres WHERE (LOWER(nom) = LOWER(?) OR LOWER(code) = LOWER(?)) AND departement_id = ? AND id IN (' . implode(',', resp_filiere_ids() ?: [0]) . ')');
        $stmt->execute([$filiere_nom, $filiere_nom, $dept]);
        $fil = $stmt->fetch();
        if (!$fil) { $skipped++; $errors_import[] = "Ligne $lineNo : filière « $filiere_nom » introuvable."; continue; }

        try {
            $ins = $pdo->prepare(
                'INSERT IGNORE INTO etudiants (identifiant,nom,prenom,sexe,numero,password_hash,filiere_id,departement_id,niveau)
                 VALUES (?,?,?,?,?,?,?,?,?)'
            );
            $ins->execute([$identifiant, $nom, $prenom, $sexe, $numero, password_hash($identifiant, PASSWORD_BCRYPT), $fil['id'], $dept, $niveau]);
            if ($ins->rowCount()) { $imported++; continue; }

            // Étudiant déjà inscrit : on complète seulement son sexe s'il manquait
            if ($sexe) {
                $maj = $pdo->prepare('UPDATE etudiants SET sexe = ? WHERE identifiant = ? AND departement_id = ? AND sexe IS NULL' . resp_scope('etudiants'));
                $maj->execute([$sexe, $identifiant, $dept]);
                if ($maj->rowCount()) { $updated++; continue; }
            }
            $skipped++;
        } catch (PDOException $e) { $skipped++; }
    }

    $maj_msg = $updated ? " $updated étudiant(s) existant(s) complété(s) (sexe)." : '';
    if ($imported > 0) flash('success', "$imported étudiant(s) importé(s) avec succès.$maj_msg $skipped ligne(s) ignorée(s). Mot de passe initial = identifiant.");
    elseif ($updated > 0) flash('success', trim($maj_msg) . " $skipped ligne(s) ignorée(s).");
    else flash('warning', "Aucun étudiant importé. $skipped ligne(s) ignorée(s)." . ($errors_import ? ' ' . implode(' ', array_slice($errors_import, 0, 3)) : ''));
    header('Location: etudiants.php');
    exit;
}

// ── Ajouter un étudiant ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_add'])) {
    csrf_check();
    $identifiant = strtoupper(trim($_POST['identifiant'] ?? ''));
    $nom         = mb_strtoupper(trim($_POST['nom']         ?? ''), 'UTF-8');
    $prenom      = trim($_POST['prenom']  ?? '');
    $prenom      = mb_strtoupper(mb_substr($prenom, 0, 1, 'UTF-8'), 'UTF-8') . mb_strtolower(mb_substr($prenom, 1, null, 'UTF-8'), 'UTF-8');
    $numero      = trim($_POST['numero']                 ?? '') ?: null;
    $niveau      = $_POST['niveau']                      ?? '';
    $sexe        = $_POST['sexe']                        ?? '';
    $filiere_id  = (int)($_POST['filiere_id']            ?? 0);

    if (!$identifiant || !preg_match('/^[^\x00-\x1F\x7F]{2,50}$/u', $identifiant))
        $errors[] = 'Identifiant invalide (2 à 50 caractères).';
    if (!$nom)     $errors[] = 'Le nom est requis.';
    if (!$prenom)  $errors[] = 'Le prénom est requis.';
    if (!in_array($niveau, ['L1','L2','L3'])) $errors[] = 'Niveau invalide.';
    if (!in_array($sexe, ['M','F'], true))    $errors[] = 'Le sexe est requis.';
    if (!$filiere_id || !in_array($filiere_id, resp_filiere_ids(), true)) $errors[] = 'Filière requise.';

    if (empty($errors)) {
        $hash = password_hash($identifiant, PASSWORD_BCRYPT);
        try {
            $pdo->prepare(
                'INSERT INTO etudiants (identifiant, nom, prenom, sexe, numero, password_hash, filiere_id, departement_id, niveau)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$identifiant, $nom, $prenom, $sexe, $numero, $hash, $filiere_id, $dept, $niveau]);
            flash('success', 'Étudiant ajouté. Mot de passe initial : ' . $identifiant);
            header('Location: etudiants.php');
            exit;
        } catch (PDOException $e) {
            $errors[] = 'Identifiant déjà utilisé.';
        }
    }
}

// ── Renseigner le sexe depuis la liste ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_sexe'])) {
    csrf_check();
    $sexe = $_POST['sexe'] ?? '';
    if (in_array($sexe, ['M','F'], true)) {
        $pdo->prepare('UPDATE etudiants SET sexe = ? WHERE id = ? AND departement_id = ?' . resp_scope('etudiants'))
            ->execute([$sexe, (int)($_POST['etudiant_id'] ?? 0), $dept]);
        flash('success', 'Sexe enregistré.');
    }
    // Conserver les filtres actifs
    $qs = http_build_query(array_intersect_key($_GET, array_flip(['q','niveau','filiere','sexe','sans_filleul'])));
    header('Location: etudiants.php' . ($qs ? '?' . $qs : ''));
    exit;
}

// ── Supprimer ──
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $pdo->prepare('DELETE FROM etudiants WHERE id = ? AND departement_id = ?' . resp_scope('etudiants'))
        ->execute([(int)$_GET['delete'], $dept]);
    flash('success', 'Étudiant supprimé.');
    header('Location: etudiants.php');
    exit;
}

// ── Liste étudiants ──
$search = trim($_GET['q'] ?? '');
$filNiv = $_GET['niveau'] ?? '';
$filFil = (int)($_GET['filiere'] ?? 0);
$filSex = $_GET['sexe'] ?? '';
if (!in_array($filSex, ['M','F','none'], true)) $filSex = '';
$sansFilleul = !empty($_GET['sans_filleul']);

$where  = 'WHERE e.departement_id = ?' . resp_scope('e');
$params = [$dept];
if ($search) { $where .= ' AND (e.nom LIKE ? OR e.prenom LIKE ? OR e.identifiant LIKE ?)'; $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%"; }
if ($filNiv) { $where .= ' AND e.niveau = ?'; $params[] = $filNiv; }
if ($filFil) { $where .= ' AND e.filiere_id = ?'; $params[] = $filFil; }
if ($filSex === 'none') { $where .= ' AND e.sexe IS NULL'; }
elseif ($filSex) { $where .= ' AND e.sexe = ?'; $params[] = $filSex; }
if ($sansFilleul) { $where .= " AND e.niveau = 'L2' AND e.id NOT IN (SELECT parrain_id FROM parrainages WHERE actif=1)"; }

$stmt = $pdo->prepare(
    "SELECT e.*, f.nom AS filiere_nom,
            (SELECT COUNT(*) FROM parrainages p WHERE (p.parrain_id=e.id OR p.filleul_id=e.id) AND p.actif=1) AS a_parrainage,
            (SELECT COUNT(*) FROM parrainages p WHERE p.parrain_id=e.id AND p.actif=1) AS nb_filleuls
     FROM etudiants e JOIN filieres f ON f.id=e.filiere_id
     $where ORDER BY e.nom, e.prenom"
);
$stmt->execute($params);
$etudiants = $stmt->fetchAll();

$filieres = resp_filieres();

$pageTitle  = 'Gestion des étudiants';
$activeMenu = 'etudiants';
include __DIR__ . '/../includes/layout_responsable.php';
?>

<div class="page-header">
  <div class="page-header-text">
    <h1>Étudiants</h1>
    <p>Gérez les étudiants de votre département.</p>
  </div>
  <div class="page-header-actions">
    <button class="btn btn-white" data-modal="modal-import"><i class="fas fa-file-excel" style="color:#1D6F42"></i> Importer Excel</button>
    <button class="btn btn-primary" data-modal="modal-add"><i class="fas fa-user-plus"></i> Ajouter</button>
  </div>
</div>

<?php if (!empty($errors)): ?>
  <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i>
    <div><?php foreach ($errors as $e) echo '<div>' . h($e) . '</div>'; ?></div>
  </div>
<?php endif; ?>

<!-- Filtres + liste -->
<div class="card">
  <div class="toolbar">
    <form method="get" style="display:flex;gap:10px;flex-wrap:wrap;width:100%;align-items:center">
      <?php if ($sansFilleul): ?>
        <input type="hidden" name="sans_filleul" value="1">
        <span class="badge badge-gold">L2 sans filleul</span>
      <?php endif; ?>
      <div class="search-wrap">
        <i class="fas fa-search"></i>
        <input type="text" name="q" class="search-input" placeholder="Rechercher..." value="<?= h($search) ?>">
      </div>
      <select name="niveau" class="form-select" style="width:110px;padding:7px 10px;font-size:.84rem">
        <option value="">Niveau</option>
        <?php foreach (['L1','L2','L3'] as $niv): ?>
          <option value="<?= $niv ?>" <?= $filNiv === $niv ? 'selected' : '' ?>><?= $niv ?></option>
        <?php endforeach; ?>
      </select>
      <select name="filiere" class="form-select" style="width:150px;padding:7px 10px;font-size:.84rem">
        <option value="">Filière</option>
        <?php foreach ($filieres as $f): ?>
          <option value="<?= $f['id'] ?>" <?= $filFil === (int)$f['id'] ? 'selected' : '' ?>><?= h($f['nom']) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="sexe" class="form-select" style="width:150px;padding:7px 10px;font-size:.84rem">
        <option value="">Sexe</option>
        <option value="M" <?= $filSex === 'M' ? 'selected' : '' ?>>Masculin</option>
        <option value="F" <?= $filSex === 'F' ? 'selected' : '' ?>>Féminin</option>
        <option value="none" <?= $filSex === 'none' ? 'selected' : '' ?>>Non renseigné</option>
      </select>
      <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter"></i> Filtrer</button>
      <?php if ($search || $filNiv || $filFil || $filSex || $sansFilleul): ?>
        <a href="etudiants.php" class="btn btn-ghost btn-sm">Effacer</a>
      <?php endif; ?>
      <span style="margin-left:auto;font-size:.84rem;color:var(--c-text-2)"><?= count($etudiants) ?> étudiant(s)</span>
    </form>
  </div>

  <div class="table-wrap">
    <table class="table" id="table-etudiants">
      <thead>
        <tr>
          <th>Identifiant</th>
          <th>Nom complet</th>
          <th>Sexe</th>
          <th>Filière</th>
          <th>Niveau</th>
          <th>Numéro</th>
          <th>Parrainage</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($etudiants)): ?>
          <tr><td colspan="8" class="table-empty">
            <i class="fas fa-user-graduate"></i>
            Aucun étudiant trouvé.
          </td></tr>
        <?php else: ?>
          <?php foreach ($etudiants as $e): ?>
          <tr>
            <td><code style="font-size:.82rem;background:#F1F5F9;padding:2px 8px;border-radius:4px"><?= h($e['identifiant']) ?></code></td>
            <td>
              <div style="display:flex;align-items:center;gap:9px">
                <div style="width:32px;height:32px;border-radius:50%;background:var(--c-primary-100);color:var(--c-primary-700);display:flex;align-items:center;justify-content:center;font-size:.75rem;font-weight:700;flex-shrink:0">
                  <?= h(initiales($e['nom'], $e['prenom'])) ?>
                </div>
                <div>
                  <div style="font-weight:600"><?= h($e['prenom'] . ' ' . $e['nom']) ?></div>
                </div>
              </div>
            </td>
            <td>
              <form method="post" style="margin:0">
                <?= csrf_field() ?>
                <input type="hidden" name="action_sexe" value="1">
                <input type="hidden" name="etudiant_id" value="<?= $e['id'] ?>">
                <select name="sexe" class="form-select" aria-label="Sexe" onchange="this.form.submit()"
                        style="width:80px;padding:4px 8px;font-size:.82rem">
                  <?php if (!$e['sexe']): ?><option value="" selected>—</option><?php endif; ?>
                  <option value="M" <?= $e['sexe'] === 'M' ? 'selected' : '' ?>>M</option>
                  <option value="F" <?= $e['sexe'] === 'F' ? 'selected' : '' ?>>F</option>
                </select>
              </form>
            </td>
            <td><?= h($e['filiere_nom']) ?></td>
            <td><?= niveau_badge($e['niveau']) ?></td>
            <td><?= h($e['numero'] ?? '—') ?></td>
            <td>
              <?php if ($e['niveau'] === 'L2' && !$e['nb_filleuls']): ?>
                <span class="badge badge-gold"><i class="fas fa-exclamation"></i> Sans filleul</span>
              <?php elseif ($e['a_parrainage']): ?>
                <span class="badge badge-green"><i class="fas fa-check"></i> Oui</span>
              <?php else: ?>
                <span class="badge badge-red"><i class="fas fa-times"></i> Non</span>
              <?php endif; ?>
            </td>
            <td>
              <a href="etudiants.php?delete=<?= $e['id'] ?>"
                 class="btn btn-ghost btn-icon btn-sm"
                 data-confirm="Supprimer cet étudiant ? Toutes ses données seront perdues."
                 title="Supprimer">
                <i class="fas fa-trash" style="color:var(--c-danger)"></i>
              </a>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ── Modal import Excel ── -->
<div class="modal-overlay" id="modal-import">
  <div class="modal" style="max-width:560px">
    <div class="modal-header">
      <i class="fas fa-file-excel" style="color:#1D6F42;font-size:1.2rem"></i>
      <h4>Importer des étudiants via Excel</h4>
      <button class="modal-close"><i class="fas fa-times"></i></button>
    </div>
    <div class="modal-body">

      <!-- Étape 1 — Télécharger le template -->
      <div style="display:flex;gap:14px;padding:16px;background:#F0FDF4;border:1px solid #A7F3D0;border-radius:10px;margin-bottom:20px;align-items:flex-start">
        <div style="width:40px;height:40px;background:#D1FAE5;border-radius:8px;display:flex;align-items:center;justify-content:center;flex-shrink:0">
          <i class="fas fa-download" style="color:#059669;font-size:1.1rem"></i>
        </div>
        <div>
          <div style="font-weight:700;font-size:.9rem;color:#065F46;margin-bottom:4px">Étape 1 — Télécharger le modèle</div>
          <div style="font-size:.82rem;color:#374151;margin-bottom:10px">
            Le fichier contient les colonnes requises, des listes déroulantes pour le niveau et la filière,
            et l'onglet <strong>Filières</strong> avec toutes les filières disponibles.
          </div>
          <a href="template_excel.php" class="btn btn-sm" style="background:#059669;color:#fff;border:none">
            <i class="fas fa-file-excel"></i> Télécharger le template Excel
          </a>
        </div>
      </div>

      <!-- Étape 2 — Consignes -->
      <div style="background:#FEF9EC;border:1px solid #FDE68A;border-radius:10px;padding:14px 16px;margin-bottom:20px;font-size:.82rem">
        <div style="font-weight:700;color:#92400E;margin-bottom:8px"><i class="fas fa-pencil-alt"></i> Étape 2 — Remplir le fichier</div>
        <ul style="margin:0;padding-left:18px;color:#374151;line-height:1.8">
          <li>Remplir à partir de la <strong>ligne 3</strong> (ne pas toucher les en-têtes).</li>
          <li><strong>Identifiant</strong> : libre, 2 à 50 caractères (ex: <code>INFO0000000001</code>, <code>2024-0042</code>), unique.</li>
          <li><strong>Niveau</strong> : choisir <code>L1</code>, <code>L2</code> ou <code>L3</code> dans le menu déroulant.</li>
          <li><strong>Filière</strong> : choisir la filière dans le menu déroulant (liste de l'onglet <em>Filières</em>).</li>
          <li><strong>Numéro</strong> : numéro de téléphone, facultatif.</li>
          <li><strong>Sexe</strong> (dernière colonne) : <code>M</code> ou <code>F</code>. Réimporter un étudiant déjà inscrit complète son sexe s'il manquait.</li>
          <li>Le mot de passe initial de chaque étudiant sera son identifiant.</li>
        </ul>
      </div>

      <!-- Étape 3 — Upload -->
      <div style="font-weight:700;font-size:.9rem;color:#1E3A8A;margin-bottom:10px">
        <i class="fas fa-upload"></i> Étape 3 — Envoyer le fichier
      </div>
      <form method="post" enctype="multipart/form-data" id="form-import">
        <?= csrf_field() ?>
        <input type="hidden" name="action_import" value="1">
        <div class="form-group">
          <label class="form-label">Fichier (.xlsx ou .csv) <span class="req">*</span></label>
          <div style="border:2px dashed #CBD5E1;border-radius:10px;padding:24px;text-align:center;transition:border-color .2s;cursor:pointer" id="drop-zone">
            <i class="fas fa-cloud-upload-alt" style="font-size:2rem;color:#94A3B8;margin-bottom:8px;display:block"></i>
            <div style="font-size:.88rem;color:#64748B;margin-bottom:10px">Glissez votre fichier ici ou</div>
            <label for="import_file" class="btn btn-white btn-sm" style="cursor:pointer">
              <i class="fas fa-folder-open"></i> Parcourir
            </label>
            <input type="file" id="import_file" name="import_file" accept=".xlsx,.csv" required
                   style="display:none" onchange="updateDropZone(this)">
            <div id="drop-file-name" style="margin-top:10px;font-size:.8rem;color:#059669;font-weight:600"></div>
          </div>
        </div>
      </form>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-ghost modal-close">Annuler</button>
      <button type="submit" form="form-import" class="btn btn-primary">
        <i class="fas fa-upload"></i> Importer
      </button>
    </div>
  </div>
</div>

<script>
function updateDropZone(input) {
  const name = input.files[0]?.name || '';
  document.getElementById('drop-file-name').textContent = name ? '✓  ' + name : '';
  const dz = document.getElementById('drop-zone');
  dz.style.borderColor = name ? '#059669' : '#CBD5E1';
}
// Drag & drop
const dz = document.getElementById('drop-zone');
if (dz) {
  dz.addEventListener('dragover', e => { e.preventDefault(); dz.style.borderColor = '#1E3A8A'; });
  dz.addEventListener('dragleave', () => { dz.style.borderColor = '#CBD5E1'; });
  dz.addEventListener('drop', e => {
    e.preventDefault();
    const fi = document.getElementById('import_file');
    const dt = new DataTransfer();
    if (e.dataTransfer.files[0]) { dt.items.add(e.dataTransfer.files[0]); fi.files = dt.files; updateDropZone(fi); }
  });
}
</script>

<!-- ── Modal ajout étudiant ── -->
<div class="modal-overlay" id="modal-add">
  <div class="modal" style="max-width:560px">
    <div class="modal-header">
      <i class="fas fa-user-plus" style="color:var(--c-primary-600)"></i>
      <h4>Ajouter un étudiant</h4>
      <button class="modal-close"><i class="fas fa-times"></i></button>
    </div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action_add" value="1">
      <div class="modal-body">
        <div class="form-grid">
          <div class="form-group full">
            <label class="form-label">Identifiant <span class="req">*</span></label>
            <input type="text" name="identifiant" class="form-input" placeholder="Identifiant de l'étudiant" maxlength="50" required>
            <span class="form-hint">Tout format accepté (2 à 50 caractères). Le mot de passe initial sera cet identifiant.</span>
          </div>
          <div class="form-group">
            <label class="form-label">Nom <span class="req">*</span></label>
            <input type="text" name="nom" class="form-input" required>
          </div>
          <div class="form-group">
            <label class="form-label">Prénom <span class="req">*</span></label>
            <input type="text" name="prenom" class="form-input" required>
          </div>
          <div class="form-group">
            <label class="form-label">Niveau <span class="req">*</span></label>
            <select name="niveau" class="form-select" required>
              <option value="">Choisir...</option>
              <?php foreach (['L1','L2','L3'] as $niv): ?>
                <option value="<?= $niv ?>"><?= $niv ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Filière <span class="req">*</span></label>
            <select name="filiere_id" class="form-select" required>
              <option value="">Choisir...</option>
              <?php foreach ($filieres as $f): ?>
                <option value="<?= $f['id'] ?>"><?= h($f['nom']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group full">
            <label class="form-label">Sexe <span class="req">*</span></label>
            <select name="sexe" class="form-select" required>
              <option value="">Choisir...</option>
              <option value="M">Masculin</option>
              <option value="F">Féminin</option>
            </select>
          </div>
          <div class="form-group full">
            <label class="form-label">Numéro</label>
            <input type="tel" name="numero" class="form-input" maxlength="30" placeholder="Ex : 07 00 00 00 00">
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost modal-close">Annuler</button>
        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Ajouter</button>
      </div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
