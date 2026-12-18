<?php
/**
 * Génère et télécharge le template Excel (.xlsx) pour l'import d'étudiants.
 * Utilise ZipArchive + OOXML natif — aucune dépendance externe.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_auth('responsable');

$user     = $_SESSION['user'];
$pdo      = getPDO();
$dept     = (int)$user['departement_id'];
$filieres = resp_filieres();

if (!class_exists('ZipArchive')) {
    die('ZipArchive non disponible sur ce serveur.');
}

// ── Helpers ──────────────────────────────────────────────────────────────

/** Convertit un numéro de colonne (base 1) en lettre(s) Excel. */
function xl_col(int $n): string {
    $s = '';
    while ($n > 0) { $m = ($n - 1) % 26; $s = chr(65 + $m) . $s; $n = (int)(($n - $m) / 26); }
    return $s;
}

/** Échappe une valeur pour XML. */
function xl_esc(string $s): string {
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

/** Construit une cellule XML référençant les shared strings (type "s") ou vide. */
function xl_cell(string $ref, string $val, array &$ssMap, int $style): string {
    if ($val === '') return '<c r="' . $ref . '" s="' . $style . '"/>';
    $idx = $ssMap[$val] ?? 0;
    return '<c r="' . $ref . '" t="s" s="' . $style . '"><v>' . $idx . '</v></c>';
}

// ── Données ──────────────────────────────────────────────────────────────

$headers = ['Identifiant *', 'Nom *', 'Prénom *', 'Niveau *', 'Filière *', 'Numéro', 'Sexe'];
$instrNote = '⚠  Ne pas modifier les lignes 1 et 2. Saisir les données à partir de la ligne 3.  '
           . '|  Identifiant : libre, unique, 2 à 50 caractères  (ex: INFO0000000001)  '
           . '|  Sexe : M ou F  '
           . '|  Choisir la filière dans la liste déroulante (onglet "Filières").';

// Feuille 2 — liste des filières
$sh2Headers = ['Filière'];
$nbFilieres = count($filieres);

// ── Shared strings — uniquement en-têtes + filières (plus d'exemples) ────

$allStr = [$instrNote];
foreach ($headers    as $h) $allStr[] = $h;
foreach ($sh2Headers as $h) $allStr[] = $h;
foreach ($filieres as $f) { $allStr[] = (string)$f['nom']; }
$allStr = array_values(array_unique($allStr));

$ssMap = [];
$ssXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
       . '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
       . ' count="' . count($allStr) . '" uniqueCount="' . count($allStr) . '">';
foreach ($allStr as $i => $s) { $ssMap[$s] = $i; $ssXml .= '<si><t xml:space="preserve">' . xl_esc($s) . '</t></si>'; }
$ssXml .= '</sst>';

// ── Styles ────────────────────────────────────────────────────────────────
// Style 0 : défaut
// Style 1 : en-tête bleu marine (blanc gras)
// Style 2 : ligne exemple (bleu clair, bordures)
// Style 3 : ligne données vide (bordures légères)
// Style 4 : note instruction (jaune pâle, italique gris)
// Style 5 : en-tête feuille 2 (vert foncé, blanc gras)
// Style 6 : ligne feuille 2 (vert clair, bordures)
$stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <fonts count="4">
    <font><sz val="11"/><name val="Calibri"/></font>
    <font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
    <font><sz val="10"/><color rgb="FF374151"/><name val="Calibri"/><i/></font>
    <font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
  </fonts>
  <fills count="7">
    <fill><patternFill patternType="none"/></fill>
    <fill><patternFill patternType="gray125"/></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FF1E3A8A"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFDBEAFE"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFFFF3CD"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FF065F46"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFD1FAE5"/></patternFill></fill>
  </fills>
  <borders count="3">
    <border><left/><right/><top/><bottom/><diagonal/></border>
    <border>
      <left style="thin"><color rgb="FFB0B7C3"/></left>
      <right style="thin"><color rgb="FFB0B7C3"/></right>
      <top style="thin"><color rgb="FFB0B7C3"/></top>
      <bottom style="thin"><color rgb="FFB0B7C3"/></bottom>
      <diagonal/>
    </border>
    <border>
      <left style="medium"><color rgb="FFCA8A04"/></left>
      <right style="medium"><color rgb="FFCA8A04"/></right>
      <top style="medium"><color rgb="FFCA8A04"/></top>
      <bottom style="medium"><color rgb="FFCA8A04"/></bottom>
      <diagonal/>
    </border>
  </borders>
  <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
  <cellXfs count="7">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
    <xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>
    <xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>
    <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>
    <xf numFmtId="0" fontId="2" fillId="4" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>
    <xf numFmtId="0" fontId="3" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>
    <xf numFmtId="0" fontId="0" fillId="6" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>
  </cellXfs>
</styleSheet>';

// ── Feuille 1 — Etudiants ─────────────────────────────────────────────────
$nbDataRows = 100; // lignes vides pour saisie

$sh1  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
$sh1 .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
      . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
$sh1 .= '<sheetViews><sheetView workbookViewId="0" tabSelected="1">'
      . '<selection activeCell="A3" sqref="A3"/></sheetView></sheetViews>';
$sh1 .= '<sheetFormatPr defaultRowHeight="18"/>';

// Largeurs colonnes
$sh1 .= '<cols>'
      . '<col min="1" max="1" width="24" customWidth="1"/>'   // A: identifiant
      . '<col min="2" max="3" width="20" customWidth="1"/>'   // B,C: nom, prenom
      . '<col min="4" max="4" width="11" customWidth="1"/>'   // D: niveau
      . '<col min="5" max="5" width="20" customWidth="1"/>'   // E: filiere
      . '<col min="6" max="6" width="30" customWidth="1"/>'   // F: numéro
      . '<col min="7" max="7" width="11" customWidth="1"/>'   // G: sexe
      . '</cols>';

$sh1 .= '<sheetData>';

// Ligne 1 — note instruction (hauteur plus grande)
$sh1 .= '<row r="1" ht="36" customHeight="1">';
$sh1 .= xl_cell('A1', $instrNote, $ssMap, 4);
$sh1 .= '</row>';

// Ligne 2 — en-têtes
$sh1 .= '<row r="2" ht="22" customHeight="1">';
foreach ($headers as $i => $h) {
    $sh1 .= xl_cell(xl_col($i + 1) . '2', $h, $ssMap, 1);
}
$sh1 .= '</row>';

// Lignes 3 → (2 + $nbDataRows) — lignes vides avec bordures
$lastDataRow = 2 + $nbDataRows;
for ($r = 3; $r <= $lastDataRow; $r++) {
    $sh1 .= '<row r="' . $r . '" ht="18" customHeight="1">';
    for ($c = 1; $c <= 7; $c++) {
        $sh1 .= '<c r="' . xl_col($c) . $r . '" s="3"/>';
    }
    $sh1 .= '</row>';
}

$sh1 .= '</sheetData>';

// Validation liste déroulante — Niveau (D3:D...)
$sh1 .= '<dataValidations count="3">';

// Dropdown Niveau
$sh1 .= '<dataValidation type="list" allowBlank="1" showInputMessage="1" showErrorMessage="1"'
      . ' promptTitle="Niveau" prompt="Choisissez L1, L2 ou L3"'
      . ' errorTitle="Valeur invalide" error="Utilisez L1, L2 ou L3 uniquement."'
      . ' sqref="D3:D' . $lastDataRow . '">'
      . '<formula1>&quot;L1,L2,L3&quot;</formula1></dataValidation>';

// Dropdown Filière depuis feuille 2
$nbFil = max(1, $nbFilieres);
$sh1 .= '<dataValidation type="list" allowBlank="1" showInputMessage="1" showErrorMessage="1"'
      . ' promptTitle="Filière" prompt="Sélectionnez la filière."'
      . ' errorTitle="Filière invalide" error="Choisissez une filière dans la liste."'
      . ' sqref="E3:E' . $lastDataRow . '">'
      . '<formula1>\'Fili&#232;res\'!$A$2:$A$' . ($nbFil + 1) . '</formula1></dataValidation>';

// Dropdown Sexe
$sh1 .= '<dataValidation type="list" allowBlank="1" showInputMessage="1" showErrorMessage="1"'
      . ' promptTitle="Sexe" prompt="Choisissez M ou F"'
      . ' errorTitle="Valeur invalide" error="Utilisez M ou F uniquement."'
      . ' sqref="G3:G' . $lastDataRow . '">'
      . '<formula1>&quot;M,F&quot;</formula1></dataValidation>';

$sh1 .= '</dataValidations>';
$sh1 .= '</worksheet>';

// ── Feuille 2 — Filières ─────────────────────────────────────────────────
$sh2  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
$sh2 .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
$sh2 .= '<cols>'
      . '<col min="1" max="1" width="38" customWidth="1"/>'
      . '</cols>';
$sh2 .= '<sheetData>';

// En-tête
$sh2 .= '<row r="1" ht="22" customHeight="1">';
$sh2 .= xl_cell('A1', 'Filière', $ssMap, 5);
$sh2 .= '</row>';

// Données filières
foreach ($filieres as $ri => $f) {
    $r = $ri + 2;
    $sh2 .= '<row r="' . $r . '" ht="18" customHeight="1">';
    $sh2 .= xl_cell('A' . $r, (string)$f['nom'], $ssMap, 6);
    $sh2 .= '</row>';
}

$sh2 .= '</sheetData></worksheet>';

// ── Package ZIP → XLSX ────────────────────────────────────────────────────
$tmp = tempnam(sys_get_temp_dir(), 'syges_');
$za  = new ZipArchive();
$za->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);

$za->addFromString('[Content_Types].xml',
'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
  <Default Extension="xml"  ContentType="application/xml"/>
  <Override PartName="/xl/workbook.xml"           ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
  <Override PartName="/xl/worksheets/sheet1.xml"  ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
  <Override PartName="/xl/worksheets/sheet2.xml"  ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
  <Override PartName="/xl/sharedStrings.xml"      ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>
  <Override PartName="/xl/styles.xml"             ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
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
  <sheets>
    <sheet name="Etudiants"         sheetId="1" r:id="rId1"/>
    <sheet name="Filières"          sheetId="2" r:id="rId2"/>
  </sheets>
</workbook>');

$za->addFromString('xl/_rels/workbook.xml.rels',
'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet"     Target="worksheets/sheet1.xml"/>
  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet"     Target="worksheets/sheet2.xml"/>
  <Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>
  <Relationship Id="rId4" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles"        Target="styles.xml"/>
</Relationships>');

$za->addFromString('xl/sharedStrings.xml', $ssXml);
$za->addFromString('xl/styles.xml',        $stylesXml);
$za->addFromString('xl/worksheets/sheet1.xml', $sh1);
$za->addFromString('xl/worksheets/sheet2.xml', $sh2);
$za->close();

$content = file_get_contents($tmp);
unlink($tmp);

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="template_etudiants_' . date('Ymd') . '.xlsx"');
header('Content-Length: ' . strlen($content));
header('Cache-Control: max-age=0');
echo $content;
exit;
