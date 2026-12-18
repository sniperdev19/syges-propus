<?php
/**
 * Statistiques des associations parrain / filleul (périmètre du responsable).
 * Inclus par responsable/parrainages.php : utilise $pdo, $dept et $filieres.
 */

// ── Couverture : L1 et L2 (les niveaux parrainés), avec ou sans parrain actif ──
$stmt = $pdo->prepare(
    'SELECT e.niveau, e.filiere_id, COUNT(*) AS total, COUNT(p.id) AS avec
     FROM etudiants e
     LEFT JOIN parrainages p ON p.filleul_id = e.id AND p.actif = 1
     WHERE e.departement_id = ? AND e.niveau IN (\'L1\',\'L2\')' . resp_scope('e') . '
     GROUP BY e.niveau, e.filiere_id'
);
$stmt->execute([$dept]);

$parNiveau  = ['L1' => ['total' => 0, 'avec' => 0], 'L2' => ['total' => 0, 'avec' => 0]];
$parFiliere = [];
foreach ($stmt->fetchAll() as $r) {
    $fid = (int)$r['filiere_id'];
    $parNiveau[$r['niveau']]['total'] += $r['total'];
    $parNiveau[$r['niveau']]['avec']  += $r['avec'];
    $parFiliere[$fid]['total'] = ($parFiliere[$fid]['total'] ?? 0) + $r['total'];
    $parFiliere[$fid]['avec']  = ($parFiliere[$fid]['avec']  ?? 0) + $r['avec'];
}

// Sans L3, les L2 ne peuvent pas avoir de parrain : on ne les compte pas
$stmt = $pdo->prepare('SELECT COUNT(*) FROM etudiants e WHERE e.departement_id = ? AND e.niveau = \'L3\'' . resp_scope('e'));
$stmt->execute([$dept]);
if (!$stmt->fetchColumn()) {
    unset($parNiveau['L2']);
    // La couverture par filière ne porte alors que sur les L1
    $stmt = $pdo->prepare(
        'SELECT e.filiere_id, COUNT(*) AS total, COUNT(p.id) AS avec
         FROM etudiants e
         LEFT JOIN parrainages p ON p.filleul_id = e.id AND p.actif = 1
         WHERE e.departement_id = ? AND e.niveau = \'L1\'' . resp_scope('e') . '
         GROUP BY e.filiere_id'
    );
    $stmt->execute([$dept]);
    $parFiliere = [];
    foreach ($stmt->fetchAll() as $r) $parFiliere[(int)$r['filiere_id']] = ['total' => (int)$r['total'], 'avec' => (int)$r['avec']];
}

// ── L2 sans filleul ──
$stmt = $pdo->prepare(
    'SELECT COUNT(*) FROM etudiants e
     WHERE e.departement_id = ? AND e.niveau = \'L2\'
       AND e.id NOT IN (SELECT parrain_id FROM parrainages WHERE actif = 1)' . resp_scope('e')
);
$stmt->execute([$dept]);
$l2SansFilleul = (int)$stmt->fetchColumn();

// ── Associations : charge des parrains et composition par sexe ──
$stmt = $pdo->prepare(
    'SELECT p.parrain_id, p.actif, ep.sexe AS sp, ef.sexe AS sf
     FROM parrainages p
     JOIN etudiants ep ON ep.id = p.parrain_id
     JOIN etudiants ef ON ef.id = p.filleul_id
     WHERE ep.departement_id = ?' . resp_scope('ep')
);
$stmt->execute([$dept]);

$charges  = [];
$inactifs = 0;
$parSexe  = ['Garçon → garçon' => 0, 'Fille → fille' => 0, 'Mixte' => 0, 'Sexe non renseigné' => 0];
foreach ($stmt->fetchAll() as $r) {
    if (!$r['actif']) { $inactifs++; continue; }
    $charges[$r['parrain_id']] = ($charges[$r['parrain_id']] ?? 0) + 1;
    if (!$r['sp'] || !$r['sf'])  $parSexe['Sexe non renseigné']++;
    elseif ($r['sp'] !== $r['sf']) $parSexe['Mixte']++;
    else $parSexe[$r['sp'] === 'M' ? 'Garçon → garçon' : 'Fille → fille']++;
}

$nbActifs   = array_sum($charges);
$nbParrains = count($charges);
$moyenne    = $nbParrains ? number_format($nbActifs / $nbParrains, 1, ',', '') : '0';
$sansParrain = array_sum(array_column($parNiveau, 'total')) - array_sum(array_column($parNiveau, 'avec'));
$pct = fn(int $n, int $total): int => $total > 0 ? (int)round($n / $total * 100) : 0;

$barre = function (string $libelle, string $detail, int $p, string $couleur): void { ?>
  <div style="margin-bottom:14px">
    <div style="display:flex;justify-content:space-between;gap:8px;margin-bottom:6px">
      <span style="font-weight:700;font-size:.86rem"><?= h($libelle) ?></span>
      <span style="font-size:.82rem;color:var(--c-text-2)"><?= h($detail) ?> — <?= $p ?>%</span>
    </div>
    <div style="height:8px;background:var(--c-border);border-radius:9999px;overflow:hidden">
      <div style="height:100%;width:<?= $p ?>%;background:<?= $couleur ?>;border-radius:9999px"></div>
    </div>
  </div>
<?php };
?>

<!-- ── Statistiques des associations ── -->
<div class="stats-grid">
  <div class="stat-card gold-accent">
    <div class="stat-icon gold"><i class="fas fa-people-arrows"></i></div>
    <div class="stat-body">
      <div class="stat-value"><?= $nbActifs ?></div>
      <div class="stat-label">Associations actives<?= $inactifs ? " ($inactifs inactive(s))" : '' ?></div>
    </div>
  </div>
  <div class="stat-card blue-accent">
    <div class="stat-icon blue"><i class="fas fa-user-tie"></i></div>
    <div class="stat-body">
      <div class="stat-value"><?= $nbParrains ?></div>
      <div class="stat-label">Parrains engagés</div>
    </div>
  </div>
  <div class="stat-card green-accent">
    <div class="stat-icon green"><i class="fas fa-users"></i></div>
    <div class="stat-body">
      <div class="stat-value"><?= $moyenne ?></div>
      <div class="stat-label">Filleuls par parrain (max <?= $charges ? max($charges) : 0 ?>)</div>
    </div>
  </div>
  <div class="stat-card red-accent">
    <div class="stat-icon red"><i class="fas fa-user-slash"></i></div>
    <div class="stat-body">
      <div class="stat-value"><?= $sansParrain ?></div>
      <div class="stat-label"><?= implode(' / ', array_keys($parNiveau)) ?> sans parrain</div>
    </div>
  </div>
  <a href="etudiants.php?sans_filleul=1" class="stat-card gold-accent" style="text-decoration:none;color:inherit">
    <div class="stat-icon gold"><i class="fas fa-user-clock"></i></div>
    <div class="stat-body">
      <div class="stat-value"><?= $l2SansFilleul ?></div>
      <div class="stat-label">L2 sans filleul (voir la liste)</div>
    </div>
  </a>
</div>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:24px;margin-bottom:24px">
  <div class="card">
    <div class="card-header">
      <i class="fas fa-chart-bar" style="color:var(--c-primary-600)"></i>
      <h3>Couverture par niveau</h3>
    </div>
    <div class="card-body">
      <?php foreach ($parNiveau as $niv => $n) {
          $barre("Filleuls $niv", "{$n['avec']} / {$n['total']}", $pct($n['avec'], $n['total']),
                 $niv === 'L1' ? 'var(--c-success)' : 'var(--c-primary-600)');
      } ?>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <i class="fas fa-venus-mars" style="color:var(--c-accent)"></i>
      <h3>Associations par sexe</h3>
    </div>
    <div class="card-body">
      <?php foreach ($parSexe as $libelle => $n) {
          if ($libelle === 'Sexe non renseigné' && !$n) continue;
          $barre($libelle, (string)$n, $pct($n, $nbActifs), 'var(--c-accent)');
      } ?>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <i class="fas fa-graduation-cap" style="color:var(--c-success)"></i>
      <h3>Couverture par filière</h3>
    </div>
    <div class="card-body">
      <?php foreach ($filieres as $f) {
          $n = $parFiliere[(int)$f['id']] ?? ['total' => 0, 'avec' => 0];
          $barre($f['nom'], "{$n['avec']} / {$n['total']}", $pct($n['avec'], $n['total']), 'var(--c-success)');
      } ?>
    </div>
  </div>
</div>
