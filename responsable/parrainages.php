<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_auth('responsable');

$user = $_SESSION['user'];
$pdo  = getPDO();
$dept = (int)$user['departement_id'];
ensure_sexe_schema();

// ── Règle absolue : même sexe ou non (POST) ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_settings') {
    csrf_check();
    $actif = ($_POST['meme_sexe'] ?? '0') === '1';
    set_parrainage_meme_sexe($dept, $actif);
    flash('success', $actif
        ? 'Règle absolue activée : les nouveaux parrainages se font entre étudiants de même sexe.'
        : 'Règle absolue désactivée : les nouveaux parrainages sont mixtes.');
    header('Location: parrainages.php');
    exit;
}

// ── Associer ou modifier à la main (POST) ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_pair') {
    csrf_check();
    $id  = (int)($_POST['parrainage_id'] ?? 0);
    $err = enregistrer_parrainage($id, (int)($_POST['parrain_id'] ?? 0), (int)($_POST['filleul_id'] ?? 0), $dept);
    if ($err) flash('error', $err);
    else flash('success', $id ? 'Parrainage modifié.' : 'Parrainage créé.');
    // Conserver les filtres actifs
    $qs = http_build_query(array_intersect_key($_GET, array_flip(['filiere','sexe','nb'])));
    header('Location: parrainages.php' . ($qs ? '?' . $qs : ''));
    exit;
}

// ── Génération automatique des parrainages (POST) ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'generate') {
    csrf_check();
    $filiere_id = (int)($_POST['filiere'] ?? 0);
    if (!in_array($filiere_id, resp_filiere_ids(), true)) $filiere_id = 0;
    $niveau_sup = $_POST['niveau_sup'] ?? '';
    $niveau_inf = $_POST['niveau_inf'] ?? '';

    $valid = in_array($niveau_sup, ['L2','L3']) && in_array($niveau_inf, ['L1','L2']) && $niveau_sup !== $niveau_inf;

    if ($valid && $filiere_id) {
        // Parrains disponibles (niveau supérieur, pas encore parrains pour ce niveau)
        $stmt = $pdo->prepare(
            'SELECT e.id, e.sexe FROM etudiants e
             WHERE e.departement_id = ? AND e.niveau = ? AND e.filiere_id = ?
             AND e.id NOT IN (SELECT parrain_id FROM parrainages WHERE actif=1)'
        );
        $stmt->execute([$dept, $niveau_sup, $filiere_id]);
        $parrains = $stmt->fetchAll();

        // Filleuls disponibles (niveau inférieur, pas encore associés)
        $stmt = $pdo->prepare(
            'SELECT e.id, e.sexe FROM etudiants e
             WHERE e.departement_id = ? AND e.niveau = ? AND e.filiere_id = ?
             AND e.id NOT IN (SELECT filleul_id FROM parrainages)'
        );
        $stmt->execute([$dept, $niveau_inf, $filiere_id]);
        $filleuls = $stmt->fetchAll();

        if (empty($parrains) || empty($filleuls)) {
            flash('warning', 'Pas assez d\'étudiants disponibles pour créer des parrainages.');
        } else {
            shuffle($filleuls);
            $created = 0;
            $stmt = $pdo->prepare('INSERT INTO parrainages (parrain_id, filleul_id) VALUES (?, ?)');

            // Règle absolue « même sexe » : un groupe de parrains par sexe, sinon un seul groupe
            $memeSexe = parrainage_meme_sexe($dept);
            $groupes  = [];
            foreach ($parrains as $p) {
                $cle = $memeSexe ? ($p['sexe'] ?? '') : '';
                $groupes[$cle][] = (int)$p['id'];
            }

            // Distribuer les filleuls aux parrains de façon circulaire
            $tour = [];
            $sansSexe = 0;
            $sansParrain = 0;
            foreach ($filleuls as $f) {
                if ($memeSexe && !$f['sexe']) { $sansSexe++; continue; }
                $cle = $memeSexe ? $f['sexe'] : '';
                if (empty($groupes[$cle])) { $sansParrain++; continue; }
                $i = $tour[$cle] ?? 0;
                $stmt->execute([$groupes[$cle][$i % count($groupes[$cle])], $f['id']]);
                $tour[$cle] = $i + 1;
                $created++;
            }
            flash($created ? 'success' : 'warning',
                "$created parrainage(s) créé(s)." . detail_exclus_sexe($sansSexe, $sansParrain));
        }
    } else {
        flash('error', 'Paramètres invalides pour la génération.');
    }
    header('Location: parrainages.php');
    exit;
}

// ── Règles d'attribution (POST) ──
ensure_regles_tables();
$dept_fil_ids = resp_filiere_ids();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['save_rule', 'delete_rule', 'apply_rule'], true)) {
    csrf_check();
    $action  = $_POST['action'];
    $regleId = (int)($_POST['regle_id'] ?? 0);

    if ($action === 'save_rule') {
        $nom    = trim($_POST['nom'] ?? '');
        $nivP   = $_POST['niveau_parrain'] ?? '';
        $nivF   = $_POST['niveau_filleul'] ?? '';
        $max    = max(0, (int)($_POST['max_filleuls'] ?? 0));
        $prio   = isset($_POST['priorite_filiere']) ? 1 : 0;
        $fp     = array_values(array_intersect(array_map('intval', (array)($_POST['filieres_parrain'] ?? [])), $dept_fil_ids));
        $ff     = array_values(array_intersect(array_map('intval', (array)($_POST['filieres_filleul'] ?? [])), $dept_fil_ids));
        $okNiv  = ($nivP === 'L2' && $nivF === 'L1') || ($nivP === 'L3' && $nivF === 'L2');

        if ($nom === '' || !$okNiv || !$fp || !$ff) {
            flash('error', 'Règle invalide : nom, niveaux cohérents et au moins une filière de chaque côté sont requis.');
        } else {
            if ($regleId) {
                $chk = $pdo->prepare('SELECT id FROM regles_parrainage WHERE id = ? AND departement_id = ?');
                $chk->execute([$regleId, $dept]);
                if (!$chk->fetchColumn()) { flash('error', 'Règle introuvable.'); header('Location: parrainages.php'); exit; }
                $pdo->prepare('UPDATE regles_parrainage SET nom=?, niveau_parrain=?, niveau_filleul=?, max_filleuls=?, priorite_filiere=? WHERE id=?')
                    ->execute([$nom, $nivP, $nivF, $max, $prio, $regleId]);
                $pdo->prepare('DELETE FROM regle_filieres WHERE regle_id = ?')->execute([$regleId]);
            } else {
                $pdo->prepare('INSERT INTO regles_parrainage (departement_id, nom, niveau_parrain, niveau_filleul, max_filleuls, priorite_filiere, created_by) VALUES (?,?,?,?,?,?,?)')
                    ->execute([$dept, $nom, $nivP, $nivF, $max, $prio, $user['id']]);
                $regleId = (int)$pdo->lastInsertId();
            }
            $ins = $pdo->prepare('INSERT INTO regle_filieres (regle_id, filiere_id, role) VALUES (?,?,?)');
            foreach ($fp as $fid) $ins->execute([$regleId, $fid, 'parrain']);
            foreach ($ff as $fid) $ins->execute([$regleId, $fid, 'filleul']);
            flash('success', 'Règle enregistrée.');
        }
    } elseif ($action === 'delete_rule') {
        $pdo->prepare('DELETE FROM regles_parrainage WHERE id = ? AND departement_id = ?')->execute([$regleId, $dept]);
        flash('success', 'Règle supprimée.');
    } else { // apply_rule
        $found = null;
        foreach (resp_regles($dept) as $r) if ((int)$r['id'] === $regleId) $found = $r;
        if (!$found) {
            flash('error', 'Règle introuvable.');
        } else {
            [$created, $detail, $err] = appliquer_regle($found, $dept);
            if ($err) flash('warning', $err);
            else flash($created ? 'success' : 'warning', "$created parrainage(s) créé(s)." . $detail);
        }
    }
    header('Location: parrainages.php');
    exit;
}

// ── Supprimer un parrainage ──
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $pdo->prepare(
        'DELETE p FROM parrainages p
         JOIN etudiants e ON e.id = p.parrain_id
         WHERE p.id = ? AND e.departement_id = ?' . resp_scope('e')
    )->execute([(int)$_GET['delete'], $dept]);
    flash('success', 'Parrainage supprimé.');
    header('Location: parrainages.php');
    exit;
}

// ── Activer/Désactiver ──
if (isset($_GET['toggle']) && is_numeric($_GET['toggle'])) {
    $pdo->prepare(
        'UPDATE parrainages p JOIN etudiants e ON e.id=p.parrain_id
         SET p.actif = 1 - p.actif WHERE p.id = ? AND e.departement_id = ?' . resp_scope('e')
    )->execute([(int)$_GET['toggle'], $dept]);
    header('Location: parrainages.php');
    exit;
}

// ── Filtres (communs à la liste et à l'export) ──
$filFil = (int)($_GET['filiere'] ?? 0);
$where  = 'ep.departement_id = ?' . resp_scope('ep');
$params = [$dept];
if ($filFil) { $where .= ' AND (ep.filiere_id = ? OR ef.filiere_id = ?)'; $params[] = $filFil; $params[] = $filFil; }

// Filtre par nombre de filleuls (actifs) du parrain
$filNb  = max(0, (int)($_GET['nb'] ?? 0));
$nbSql  = '(SELECT COUNT(*) FROM parrainages x WHERE x.parrain_id = ep.id AND x.actif = 1)';
if ($filNb) { $where .= " AND $nbSql = ?"; $params[] = $filNb; }

// Filtre par sexe de l'association (conditions fixes, choisies par clé)
$choixSexe = [
    'MM'    => ['Garçon → garçon', "ep.sexe = 'M' AND ef.sexe = 'M'", " AND ep.sexe = 'M'"],
    'FF'    => ['Fille → fille',   "ep.sexe = 'F' AND ef.sexe = 'F'", " AND ep.sexe = 'F'"],
    'mixte' => ['Mixte',           'ep.sexe <> ef.sexe',              ''],
];
$filSexe = $_GET['sexe'] ?? '';
if (!isset($choixSexe[$filSexe])) $filSexe = '';
if ($filSexe) $where .= ' AND ' . $choixSexe[$filSexe][1];

// ── Export Excel (.xlsx) ──
if (isset($_GET['export'])) {
    $stmt = $pdo->prepare(
        'SELECT ep.identifiant AS parrain_id, ep.prenom AS parrain_p, ep.nom AS parrain_n, ep.niveau AS parrain_niv,
                ef.identifiant AS filleul_id, ef.prenom AS filleul_p, ef.nom AS filleul_n, ef.niveau AS filleul_niv,
                f.nom AS filiere, ff.nom AS filiere_filleul, p.actif, p.created_at
         FROM parrainages p
         JOIN etudiants ep ON ep.id = p.parrain_id
         JOIN etudiants ef ON ef.id = p.filleul_id
         JOIN filieres f  ON f.id  = ep.filiere_id
         JOIN filieres ff ON ff.id = ef.filiere_id
         WHERE ' . $where . '
         ORDER BY f.nom, ep.nom'
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    // ── Helpers OOXML ──────────────────────────────────────────────────────
    function xp_col(int $n): string {
        $s = '';
        while ($n > 0) { $m = ($n-1)%26; $s = chr(65+$m).$s; $n = (int)(($n-$m)/26); }
        return $s;
    }
    function xp_esc(string $s): string {
        return htmlspecialchars($s, ENT_XML1|ENT_QUOTES, 'UTF-8');
    }

    // ── Shared strings ─────────────────────────────────────────────────────
    $headers = ['Parrain — Identifiant','Parrain — Prénom','Parrain — Nom','Niveau Parrain','Filière Parrain',
                'Filleul — Identifiant','Filleul — Prénom','Filleul — Nom','Niveau Filleul','Filière Filleul'];

    $allStr = $headers;
    foreach ($rows as $r) {
        $allStr[] = (string)$r['parrain_id']; $allStr[] = (string)$r['parrain_p']; $allStr[] = (string)$r['parrain_n']; $allStr[] = (string)$r['parrain_niv'];
        $allStr[] = (string)$r['filiere'];
        $allStr[] = (string)$r['filleul_id']; $allStr[] = (string)$r['filleul_p']; $allStr[] = (string)$r['filleul_n']; $allStr[] = (string)$r['filleul_niv'];
        $allStr[] = (string)$r['filiere_filleul'];
    }
    $allStr = array_values(array_unique($allStr));
    $ssMap  = array_flip($allStr);

    $ssXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
           . '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
           . ' count="'.count($allStr).'" uniqueCount="'.count($allStr).'">';
    foreach ($allStr as $s) $ssXml .= '<si><t xml:space="preserve">'.xp_esc($s).'</t></si>';
    $ssXml .= '</sst>';

    // ── Styles ─────────────────────────────────────────────────────────────
    // s=0 défaut | s=1 en-tête | s=2 données | s=3 actif | s=4 inactif | s=5 titre doc
    $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <fonts count="4">
    <font><sz val="11"/><name val="Calibri"/></font>
    <font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
    <font><sz val="11"/><name val="Calibri"/></font>
    <font><b/><sz val="14"/><color rgb="FF1E3A8A"/><name val="Calibri"/></font>
  </fonts>
  <fills count="7">
    <fill><patternFill patternType="none"/></fill>
    <fill><patternFill patternType="gray125"/></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FF1E3A8A"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFF8FAFC"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFD1FAE5"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFFEE2E2"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFEFF6FF"/></patternFill></fill>
  </fills>
  <borders count="2">
    <border><left/><right/><top/><bottom/><diagonal/></border>
    <border>
      <left style="thin"><color rgb="FFE2E8F0"/></left>
      <right style="thin"><color rgb="FFE2E8F0"/></right>
      <top style="thin"><color rgb="FFE2E8F0"/></top>
      <bottom style="thin"><color rgb="FFE2E8F0"/></bottom>
      <diagonal/>
    </border>
  </borders>
  <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
  <cellXfs count="6">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
    <xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" horizontal="center"/></xf>
    <xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>
    <xf numFmtId="0" fontId="0" fillId="4" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" horizontal="center"/></xf>
    <xf numFmtId="0" fontId="0" fillId="5" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" horizontal="center"/></xf>
    <xf numFmtId="0" fontId="3" fillId="6" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>
  </cellXfs>
</styleSheet>';

    // ── Feuille ─────────────────────────────────────────────────────────────
    $dept_info = $pdo->prepare('SELECT nom FROM departements WHERE id=?');
    $dept_info->execute([$dept]);
    $dept_nom = $dept_info->fetchColumn() ?: 'Département';

    $sh  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $sh .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
    // Ordre OOXML obligatoire : sheetViews, sheetFormatPr, cols, sheetData, autoFilter
    $sh .= '<sheetViews><sheetView workbookViewId="0"><pane ySplit="2" topLeftCell="A3" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
    $sh .= '<sheetFormatPr defaultRowHeight="18"/>';
    $sh .= '<cols>'
         . '<col min="1"  max="1"  width="20" customWidth="1"/>'
         . '<col min="2"  max="2"  width="18" customWidth="1"/>'
         . '<col min="3"  max="3"  width="18" customWidth="1"/>'
         . '<col min="4"  max="4"  width="14" customWidth="1"/>'
         . '<col min="5"  max="5"  width="22" customWidth="1"/>'
         . '<col min="6"  max="6"  width="20" customWidth="1"/>'
         . '<col min="7"  max="8"  width="18" customWidth="1"/>'
         . '<col min="9"  max="9"  width="14" customWidth="1"/>'
         . '<col min="10" max="10" width="22" customWidth="1"/>'
         . '</cols>';
    $sh .= '<sheetData>';

    // Ligne 1 — titre
    $nb = count($rows);
    // Nom de la filière filtrée (limitée aux filières du responsable)
    $filNom = '';
    foreach (resp_filieres() as $fil) if ((int)$fil['id'] === $filFil) $filNom = $fil['nom'];
    $titleStr = 'Liste des parrainages — ' . $dept_nom . ($filNom !== '' ? ' — Filière ' . $filNom : '') . ' — ' . date('d/m/Y') . '   (' . $nb . ' enregistrement' . ($nb > 1 ? 's' : '') . ')';
    if (!isset($ssMap[$titleStr])) { $ssMap[$titleStr] = count($allStr); $allStr[] = $titleStr; }
    $sh .= '<row r="1" ht="30" customHeight="1"><c r="A1" t="s" s="5"><v>' . $ssMap[$titleStr] . '</v></c>'
 . '</row>';

    // Ligne 2 — en-têtes
    $sh .= '<row r="2" ht="22" customHeight="1">';
    foreach ($headers as $hi => $hv) {
        $sh .= '<c r="' . xp_col($hi+1) . '2" t="s" s="1"><v>' . $ssMap[$hv] . '</v></c>';
    }
    $sh .= '</row>';

    // Lignes données
    foreach ($rows as $ri => $r) {
        $rn   = $ri + 3;
        $vals = [
            $r['parrain_id'], $r['parrain_p'], $r['parrain_n'], $r['parrain_niv'], $r['filiere'],
            $r['filleul_id'], $r['filleul_p'], $r['filleul_n'], $r['filleul_niv'], $r['filiere_filleul']
        ];
        $sh .= '<row r="' . $rn . '" ht="18" customHeight="1">';
        foreach ($vals as $ci => $v) {
            $col = xp_col($ci+1);
            $style = 2;
            $sh .= '<c r="' . $col . $rn . '" t="s" s="' . $style . '"><v>' . ($ssMap[$v] ?? 0) . '</v></c>';
        }
        $sh .= '</row>';
    }

    $sh .= '</sheetData>';
    // Auto-filter sur ligne 2
    $sh .= '<autoFilter ref="A2:J2"/>';
    // Titre fusionné sur toute la largeur (évite que le texte soit coupé par les colonnes)
    $sh .= '<mergeCells count="1"><mergeCell ref="A1:J1"/></mergeCells>';
    $sh .= '</worksheet>';

    // Reconstruire sharedStrings avec le titre ajouté
    $ssXml2 = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' count="'.count($allStr).'" uniqueCount="'.count($allStr).'">';
    foreach ($allStr as $s) $ssXml2 .= '<si><t xml:space="preserve">'.xp_esc($s).'</t></si>';
    $ssXml2 .= '</sst>';

    // ── Package ZIP → XLSX ─────────────────────────────────────────────────
    $tmp = tempnam(sys_get_temp_dir(), 'syges_par_');
    $za  = new ZipArchive();
    $za->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);

    $za->addFromString('[Content_Types].xml',
'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
  <Default Extension="xml"  ContentType="application/xml"/>
  <Override PartName="/xl/workbook.xml"          ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
  <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
  <Override PartName="/xl/sharedStrings.xml"     ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>
  <Override PartName="/xl/styles.xml"            ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
</Types>');

    $za->addFromString('_rels/.rels',
'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>');

    $za->addFromString('xl/workbook.xml',
'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"
          xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
  <sheets><sheet name="Parrainages" sheetId="1" r:id="rId1"/></sheets>
</workbook>');

    $za->addFromString('xl/_rels/workbook.xml.rels',
'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet"     Target="worksheets/sheet1.xml"/>
  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>
  <Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles"        Target="styles.xml"/>
</Relationships>');

    $za->addFromString('xl/sharedStrings.xml',     $ssXml2);
    $za->addFromString('xl/styles.xml',            $stylesXml);
    $za->addFromString('xl/worksheets/sheet1.xml', $sh);
    $za->close();

    $content = file_get_contents($tmp);
    unlink($tmp);

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    $slug = trim(preg_replace('/[^A-Za-z0-9_-]+/', '_', $filNom), '_');
    header('Content-Disposition: attachment; filename="parrainages_' . ($slug !== '' ? $slug . '_' : '') . date('Ymd') . '.xlsx"');
    header('Content-Length: ' . strlen($content));
    header('Cache-Control: max-age=0');
    echo $content;
    exit;
}

// ── Liste des parrainages ──
// Choix proposés : les nombres réellement présents, avec le nombre de parrains concernés
$stmt = $pdo->prepare(
    'SELECT nb, COUNT(*) AS parrains FROM (
        SELECT COUNT(*) AS nb FROM parrainages p
        JOIN etudiants ep ON ep.id = p.parrain_id
        WHERE p.actif = 1 AND ep.departement_id = ?' . resp_scope('ep') . ($filSexe ? $choixSexe[$filSexe][2] : '') . '
        GROUP BY p.parrain_id
     ) t GROUP BY nb ORDER BY nb'
);
$stmt->execute([$dept]);
$choixNb = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

$stmt = $pdo->prepare(
    "SELECT p.id, p.actif, p.created_at,
            ep.id AS parrain_id, ep.nom AS pn, ep.prenom AS pp, ep.niveau AS p_niv, ep.identifiant AS p_ident,
            ef.id AS filleul_id, ef.nom AS fn, ef.prenom AS fp, ef.niveau AS f_niv, ef.identifiant AS f_ident,
            fil.nom AS filiere_nom, filf.nom AS filiere_filleul_nom,
            $nbSql AS nb_filleuls
     FROM parrainages p
     JOIN etudiants ep ON ep.id = p.parrain_id
     JOIN etudiants ef ON ef.id = p.filleul_id
     JOIN filieres fil ON fil.id = ep.filiere_id
     JOIN filieres filf ON filf.id = ef.filiere_id
     WHERE $where
     ORDER BY fil.nom, ep.nom"
);
$stmt->execute($params);
$parrainages = $stmt->fetchAll();

$filieres = resp_filieres();
$regles   = resp_regles($dept);
$memeSexe = parrainage_meme_sexe($dept);

$stmt = $pdo->prepare('SELECT COUNT(*) FROM etudiants e WHERE e.departement_id = ? AND e.sexe IS NULL' . resp_scope('e'));
$stmt->execute([$dept]);
$nbSansSexe = (int)$stmt->fetchColumn();

$pageTitle  = 'Parrainages';
$activeMenu = 'parrainages';
include __DIR__ . '/../includes/layout_responsable.php';
?>

<div class="page-header">
  <div class="page-header-text">
    <h1>Parrainages</h1>
    <p>Créez et gérez les parrainages de votre département.</p>
  </div>
  <div class="page-header-actions">
    <button class="btn btn-white" data-modal="modal-rule" onclick="openRule()"><i class="fas fa-sliders-h"></i> Nouvelle règle</button>
    <button class="btn btn-white" data-modal="modal-pair" onclick="openPair()"><i class="fas fa-user-plus"></i> Associer</button>
    <button class="btn btn-primary" data-modal="modal-generate"><i class="fas fa-magic"></i> Générer</button>
  </div>
</div>

<?php include __DIR__ . '/../includes/stats_associations.php'; ?>

<!-- ── Règles d'attribution ── -->
<div class="card" style="margin-bottom:24px">
  <div class="card-header" style="padding:16px 20px;display:flex;align-items:center;gap:10px">
    <i class="fas fa-sliders-h" style="color:var(--c-primary-600)"></i>
    <h4 style="margin:0">Règles d'attribution</h4>
    <span style="margin-left:auto;font-size:.8rem;color:var(--c-text-2)">Mélangez plusieurs filières dans un même parrainage</span>
  </div>
  <div style="padding:0 20px 18px">
    <!-- Règle absolue -->
    <form method="post" style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;padding:12px 14px;margin-bottom:8px;border:1px solid var(--c-border,#E2E8F0);border-radius:10px">
      <?= csrf_field() ?><input type="hidden" name="action" value="save_settings">
      <div style="flex:1;min-width:260px">
        <div style="font-weight:600"><i class="fas fa-lock" style="margin-right:6px;color:var(--c-primary-600)"></i>Règle absolue : parrainage par sexe</div>
        <div style="font-size:.76rem;color:var(--c-text-2);margin-top:4px">
          S'impose à tous les nouveaux parrainages du département (génération et règles).
          Les parrainages existants ne sont pas modifiés.
        </div>
        <?php if ($memeSexe && $nbSansSexe): ?>
          <div style="font-size:.76rem;color:var(--c-warning);margin-top:4px">
            <i class="fas fa-exclamation-triangle"></i>
            <?= $nbSansSexe ?> étudiant(s) sans sexe renseigné ne pourront pas être affectés.
            <a href="etudiants.php?sexe=none">Les compléter</a>
          </div>
        <?php endif; ?>
      </div>
      <select name="meme_sexe" class="form-select" style="width:260px;padding:7px 10px;font-size:.84rem">
        <option value="0" <?= $memeSexe ? '' : 'selected' ?>>Non : parrainage mixte</option>
        <option value="1" <?= $memeSexe ? 'selected' : '' ?>>Oui : même sexe obligatoire</option>
      </select>
      <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-save"></i> Enregistrer</button>
    </form>

    <?php if (empty($regles)): ?>
      <div class="table-empty" style="padding:18px 0"><i class="fas fa-sliders-h"></i> Aucune règle. Cliquez sur "Nouvelle règle".</div>
    <?php else: foreach ($regles as $r): ?>
      <div style="display:flex;flex-wrap:wrap;align-items:center;gap:12px;padding:12px 0;border-top:1px solid var(--c-border,#E2E8F0)">
        <div style="flex:1;min-width:260px">
          <div style="font-weight:600"><?= h($r['nom']) ?></div>
          <div style="font-size:.8rem;color:var(--c-text-2);margin-top:4px;display:flex;flex-wrap:wrap;gap:4px;align-items:center">
            Parrains <?= niveau_badge($r['niveau_parrain']) ?>
            <?php foreach ($r['parrains'] as $n): ?><span class="badge badge-gray"><?= h($n) ?></span><?php endforeach; ?>
            <i class="fas fa-arrow-right" style="margin:0 4px"></i>
            Filleuls <?= niveau_badge($r['niveau_filleul']) ?>
            <?php foreach ($r['filleuls'] as $n): ?><span class="badge badge-gray"><?= h($n) ?></span><?php endforeach; ?>
          </div>
          <div style="font-size:.74rem;color:var(--c-text-2);margin-top:4px">
            <?php $dispo = regle_filleuls_disponibles($r, $dept); ?>
            <strong style="color:<?= $dispo ? 'var(--c-success)' : 'var(--c-text-2)' ?>"><?= $dispo ?> filleul(s) sans parrain</strong> ·
            <?= $r['max_filleuls'] ? 'Max ' . (int)$r['max_filleuls'] . ' filleul(s) par parrain' : 'Nombre de filleuls illimité' ?>
            · <?= $r['priorite_filiere'] ? 'même filière privilégiée' : 'mélange libre' ?>
          </div>
        </div>
        <div style="display:flex;gap:6px">
          <form method="post" data-confirm="Appliquer cette règle aux étudiants sans parrain ?">
            <?= csrf_field() ?><input type="hidden" name="action" value="apply_rule"><input type="hidden" name="regle_id" value="<?= $r['id'] ?>">
            <button class="btn btn-primary btn-sm"><i class="fas fa-play"></i> Appliquer</button>
          </form>
          <button type="button" class="btn btn-ghost btn-icon btn-sm" title="Modifier" data-modal="modal-rule"
                  onclick='openRule(<?= h(json_encode([
                    "id" => (int)$r["id"], "nom" => $r["nom"], "np" => $r["niveau_parrain"], "nf" => $r["niveau_filleul"],
                    "max" => (int)$r["max_filleuls"], "prio" => (int)$r["priorite_filiere"],
                    "fp" => array_keys($r["parrains"]), "ff" => array_keys($r["filleuls"]),
                  ])) ?>)'><i class="fas fa-pen"></i></button>
          <form method="post" data-confirm="Supprimer cette règle ?">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete_rule"><input type="hidden" name="regle_id" value="<?= $r['id'] ?>">
            <button class="btn btn-ghost btn-icon btn-sm" title="Supprimer"><i class="fas fa-trash" style="color:var(--c-danger)"></i></button>
          </form>
        </div>
      </div>
    <?php endforeach; endif; ?>
  </div>
</div>

<!-- Filtres -->
<div class="card" style="margin-bottom:24px">
  <div class="toolbar">
    <form method="get" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;width:100%">
      <div class="search-wrap">
        <i class="fas fa-search"></i>
        <input type="text" class="search-input" placeholder="Rechercher..." data-search-table="table-parrainages">
      </div>
      <select name="filiere" class="form-select" style="width:160px;padding:7px 10px;font-size:.84rem">
        <option value="">Toutes les filières</option>
        <?php foreach ($filieres as $f): ?>
          <option value="<?= $f['id'] ?>" <?= $filFil === (int)$f['id'] ? 'selected' : '' ?>><?= h($f['nom']) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="sexe" class="form-select" aria-label="Sexe" style="width:190px;padding:7px 10px;font-size:.84rem">
        <option value="">Sexe : tous</option>
        <?php foreach ($choixSexe as $cle => $c): ?>
          <option value="<?= $cle ?>" <?= $filSexe === $cle ? 'selected' : '' ?>><?= h($c[0]) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="nb" class="form-select" aria-label="Nombre de filleuls" style="width:240px;padding:7px 10px;font-size:.84rem">
        <option value="">Nombre de filleuls : tous</option>
        <?php foreach ($choixNb as $nb => $nbP): ?>
          <option value="<?= $nb ?>" <?= $filNb === (int)$nb ? 'selected' : '' ?>><?= $nb ?> filleul(s) — <?= $nbP ?> parrain(s)</option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter"></i> Filtrer</button>
      <button type="submit" name="export" value="1" class="btn btn-white btn-sm" title="Exporter les parrainages selon les filtres choisis">
        <i class="fas fa-file-excel" style="color:#1D6F42"></i> Exporter Excel
      </button>
      <?php if ($filFil || $filNb || $filSexe): ?>
        <a href="parrainages.php" class="btn btn-ghost btn-sm">Effacer</a>
      <?php endif; ?>
      <span style="margin-left:auto;font-size:.84rem;color:var(--c-text-2)"><?= count($parrainages) ?> parrainage(s)</span>
    </form>
  </div>

  <div class="table-wrap">
    <table class="table" id="table-parrainages">
      <thead>
        <tr>
          <th>Parrain</th>
          <th>Niveau</th>
          <th>Filleul</th>
          <th>Niveau</th>
          <th>Filière</th>
          <th>Date</th>
          <th>Statut</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($parrainages)): ?>
          <tr><td colspan="8" class="table-empty">
            <i class="fas fa-people-arrows"></i>
            Aucun parrainage. Cliquez sur "Générer" pour créer des associations.
          </td></tr>
        <?php else: ?>
          <?php foreach ($parrainages as $p): ?>
          <tr>
            <td>
              <div style="display:flex;align-items:center;gap:8px">
                <div style="width:30px;height:30px;border-radius:50%;background:var(--c-accent-100);color:var(--c-accent);display:flex;align-items:center;justify-content:center;font-size:.72rem;font-weight:700">
                  <?= h(initiales($p['pn'], $p['pp'])) ?>
                </div>
                <div>
                  <div style="font-weight:600;font-size:.875rem"><?= h($p['pp'] . ' ' . $p['pn']) ?></div>
                  <div style="font-size:.72rem;color:var(--c-text-2);font-family:monospace"><?= h($p['p_ident']) ?> · <?= (int)$p['nb_filleuls'] ?> filleul(s)</div>
                </div>
              </div>
            </td>
            <td><?= niveau_badge($p['p_niv']) ?></td>
            <td>
              <div style="display:flex;align-items:center;gap:8px">
                <div style="width:30px;height:30px;border-radius:50%;background:var(--c-primary-100);color:var(--c-primary-700);display:flex;align-items:center;justify-content:center;font-size:.72rem;font-weight:700">
                  <?= h(initiales($p['fn'], $p['fp'])) ?>
                </div>
                <div>
                  <div style="font-weight:600;font-size:.875rem"><?= h($p['fp'] . ' ' . $p['fn']) ?></div>
                  <div style="font-size:.72rem;color:var(--c-text-2);font-family:monospace"><?= h($p['f_ident']) ?></div>
                </div>
              </div>
            </td>
            <td><?= niveau_badge($p['f_niv']) ?></td>
            <td>
              <span class="badge badge-gray"><?= h($p['filiere_nom']) ?></span>
              <?php if ($p['filiere_filleul_nom'] !== $p['filiere_nom']): ?>
                <i class="fas fa-arrow-right" style="font-size:.65rem;margin:0 2px;color:var(--c-text-2)"></i>
                <span class="badge badge-gray"><?= h($p['filiere_filleul_nom']) ?></span>
              <?php endif; ?>
            </td>
            <td><?= h(fmt_date($p['created_at'])) ?></td>
            <td>
              <?php if ($p['actif']): ?>
                <span class="badge badge-green"><i class="fas fa-circle" style="font-size:.5rem"></i> Actif</span>
              <?php else: ?>
                <span class="badge badge-red"><i class="fas fa-circle" style="font-size:.5rem"></i> Inactif</span>
              <?php endif; ?>
            </td>
            <td>
              <div style="display:flex;gap:4px">
                <button type="button" class="btn btn-ghost btn-icon btn-sm" title="Modifier" data-modal="modal-pair"
                        onclick="openPair(<?= (int)$p['id'] ?>, <?= (int)$p['parrain_id'] ?>, <?= (int)$p['filleul_id'] ?>)">
                  <i class="fas fa-pen" style="color:var(--c-primary-600)"></i>
                </button>
                <a href="parrainages.php?toggle=<?= $p['id'] ?>" class="btn btn-ghost btn-icon btn-sm"
                   title="<?= $p['actif'] ? 'Désactiver' : 'Activer' ?>">
                  <i class="fas fa-<?= $p['actif'] ? 'pause' : 'play' ?>" style="color:var(--c-warning)"></i>
                </a>
                <a href="parrainages.php?delete=<?= $p['id'] ?>"
                   class="btn btn-ghost btn-icon btn-sm"
                   data-confirm="Supprimer ce parrainage définitivement ?"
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

<?php include __DIR__ . '/../includes/modal_association.php'; ?>

<!-- ── Modal règle ── -->
<div class="modal-overlay" id="modal-rule">
  <div class="modal" style="max-width:560px">
    <div class="modal-header">
      <i class="fas fa-sliders-h" style="color:var(--c-primary-600)"></i>
      <h4 id="rule-title">Nouvelle règle d'attribution</h4>
      <button class="modal-close"><i class="fas fa-times"></i></button>
    </div>
    <form method="post" id="rule-form">
      <input type="hidden" name="action" value="save_rule">
      <input type="hidden" name="regle_id" id="rule-id" value="0">
      <?= csrf_field() ?>
      <div class="modal-body">
        <div class="form-grid" style="grid-template-columns:1fr 1fr">
          <div class="form-group" style="grid-column:1/-1">
            <label class="form-label">Nom de la règle <span class="req">*</span></label>
            <input type="text" name="nom" id="rule-nom" class="form-input" maxlength="150" required placeholder="Ex : Sciences mixtes L2 → L1">
          </div>
          <div class="form-group">
            <label class="form-label">Niveau des parrains</label>
            <select name="niveau_parrain" id="rule-np" class="form-select" onchange="syncRuleLevels('p')">
              <option value="L2">L2</option><option value="L3">L3</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Niveau des filleuls</label>
            <select name="niveau_filleul" id="rule-nf" class="form-select" onchange="syncRuleLevels('f')">
              <option value="L1">L1</option><option value="L2">L2</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Filières des parrains <span class="req">*</span></label>
            <?php foreach ($filieres as $f): ?>
              <label style="display:flex;gap:8px;align-items:center;font-size:.86rem;padding:3px 0">
                <input type="checkbox" name="filieres_parrain[]" value="<?= $f['id'] ?>" class="rule-fp"> <?= h($f['nom']) ?>
              </label>
            <?php endforeach; ?>
          </div>
          <div class="form-group">
            <label class="form-label">Filières des filleuls <span class="req">*</span></label>
            <?php foreach ($filieres as $f): ?>
              <label style="display:flex;gap:8px;align-items:center;font-size:.86rem;padding:3px 0">
                <input type="checkbox" name="filieres_filleul[]" value="<?= $f['id'] ?>" class="rule-ff"> <?= h($f['nom']) ?>
              </label>
            <?php endforeach; ?>
          </div>
          <div class="form-group">
            <label class="form-label">Max filleuls par parrain</label>
            <input type="number" name="max_filleuls" id="rule-max" class="form-input" min="0" value="0">
            <small style="color:var(--c-text-2)">0 = illimité</small>
          </div>
          <div class="form-group" style="align-self:center">
            <label style="display:flex;gap:8px;align-items:center;font-size:.86rem">
              <input type="checkbox" name="priorite_filiere" id="rule-prio" checked> Privilégier la même filière
            </label>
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
function syncRuleLevels(from) {
  const np = document.getElementById('rule-np'), nf = document.getElementById('rule-nf');
  if (from === 'p') nf.value = np.value === 'L2' ? 'L1' : 'L2';
  else np.value = nf.value === 'L1' ? 'L2' : 'L3';
}
function openRule(d) {
  d = d || {id: 0, nom: '', np: 'L2', nf: 'L1', max: 0, prio: 1, fp: [], ff: []};
  document.getElementById('rule-title').textContent = d.id ? 'Modifier la règle' : "Nouvelle règle d'attribution";
  document.getElementById('rule-id').value = d.id;
  document.getElementById('rule-nom').value = d.nom;
  document.getElementById('rule-np').value = d.np;
  document.getElementById('rule-nf').value = d.nf;
  document.getElementById('rule-max').value = d.max;
  document.getElementById('rule-prio').checked = !!d.prio;
  document.querySelectorAll('.rule-fp').forEach(c => c.checked = d.fp.includes(parseInt(c.value)));
  document.querySelectorAll('.rule-ff').forEach(c => c.checked = d.ff.includes(parseInt(c.value)));
}
</script>

<!-- ── Modal génération ── -->
<div class="modal-overlay" id="modal-generate">
  <div class="modal" style="max-width:480px">
    <div class="modal-header">
      <i class="fas fa-magic" style="color:var(--c-primary-600)"></i>
      <h4>Générer les parrainages</h4>
      <button class="modal-close"><i class="fas fa-times"></i></button>
    </div>
    <form method="post">
      <input type="hidden" name="action" value="generate">
      <?= csrf_field() ?>
      <div class="modal-body">
        <div class="alert alert-info" style="margin-bottom:18px">
          <i class="fas fa-info-circle"></i>
          <div>Les associations sont créées <strong>aléatoirement</strong>. Seuls les étudiants sans parrainage sont concernés.
            <?php if ($memeSexe): ?><br><strong>Règle absolue active :</strong> parrain et filleul de même sexe.<?php endif; ?></div>
        </div>
        <div class="form-grid" style="grid-template-columns:1fr">
          <div class="form-group">
            <label class="form-label">Filière <span class="req">*</span></label>
            <select name="filiere" class="form-select" required>
              <option value="">Choisir une filière...</option>
              <?php foreach ($filieres as $f): ?>
                <option value="<?= $f['id'] ?>"><?= h($f['nom']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Niveau des parrains <span class="req">*</span></label>
            <select name="niveau_sup" class="form-select" required>
              <option value="L2">L2 (parrains des L1)</option>
              <option value="L3">L3 (parrains des L2)</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Niveau des filleuls <span class="req">*</span></label>
            <select name="niveau_inf" class="form-select" required>
              <option value="L1">L1 (filleuls des L2)</option>
              <option value="L2">L2 (filleuls des L3)</option>
            </select>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost modal-close">Annuler</button>
        <button type="submit" class="btn btn-primary"><i class="fas fa-magic"></i> Générer</button>
      </div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
