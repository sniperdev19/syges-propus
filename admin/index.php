<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_auth('admin');

$pdo = getPDO();

// ── Stats globales ──
$stats = [
    'etudiants'    => $pdo->query('SELECT COUNT(*) FROM etudiants')->fetchColumn(),
    'responsables' => $pdo->query('SELECT COUNT(*) FROM responsables')->fetchColumn(),
    'parrainages'  => $pdo->query('SELECT COUNT(*) FROM parrainages WHERE actif=1')->fetchColumn(),
    'rencontres'   => $pdo->query('SELECT COUNT(*) FROM rencontres')->fetchColumn(),
    'activites'    => $pdo->query('SELECT COUNT(*) FROM activites')->fetchColumn(),
    'departements' => $pdo->query('SELECT COUNT(*) FROM departements')->fetchColumn(),
];

// ── Stats par département ──
$deptStats = $pdo->query(
    'SELECT d.nom AS dept,
            COUNT(DISTINCT e.id)   AS etudiants,
            COUNT(DISTINCT p.id)   AS parrainages,
            COUNT(DISTINCT r.id)   AS responsables
     FROM departements d
     LEFT JOIN etudiants e   ON e.departement_id = d.id
     LEFT JOIN responsables r ON r.departement_id = d.id
     LEFT JOIN (SELECT ep.departement_id, pa.id FROM parrainages pa JOIN etudiants ep ON ep.id=pa.parrain_id WHERE pa.actif=1) p ON p.departement_id=d.id
     GROUP BY d.id, d.nom ORDER BY d.nom'
)->fetchAll();

$maxEtu = max(1, max(array_column($deptStats, 'etudiants')));

$pageTitle  = 'Tableau de bord';
$activeMenu = 'dashboard';
include __DIR__ . '/../includes/layout_admin.php';
?>

<div class="page-header">
  <div class="page-header-text">
    <h1>Tableau de bord</h1>
    <p>Vue d'ensemble du système SYGES PROPUS.</p>
  </div>
</div>

<!-- Cartes stats -->
<div class="stats-grid">
  <div class="stat-card blue-accent">
    <div class="stat-icon blue"><i class="fas fa-user-graduate"></i></div>
    <div class="stat-body">
      <div class="stat-label">Étudiants inscrits</div>
      <div class="stat-value"><?= number_format($stats['etudiants']) ?></div>
    </div>
  </div>
  <div class="stat-card green-accent">
    <div class="stat-icon green"><i class="fas fa-chalkboard-teacher"></i></div>
    <div class="stat-body">
      <div class="stat-label">Responsables</div>
      <div class="stat-value"><?= number_format($stats['responsables']) ?></div>
    </div>
  </div>
  <div class="stat-card gold-accent">
    <div class="stat-icon gold"><i class="fas fa-people-arrows"></i></div>
    <div class="stat-body">
      <div class="stat-label">Parrainages actifs</div>
      <div class="stat-value"><?= number_format($stats['parrainages']) ?></div>
    </div>
  </div>
  <div class="stat-card cyan-accent">
    <div class="stat-icon cyan"><i class="fas fa-calendar-check"></i></div>
    <div class="stat-body">
      <div class="stat-label">Rencontres</div>
      <div class="stat-value"><?= number_format($stats['rencontres']) ?></div>
    </div>
  </div>
  <div class="stat-card red-accent">
    <div class="stat-icon red"><i class="fas fa-star"></i></div>
    <div class="stat-body">
      <div class="stat-label">Activités</div>
      <div class="stat-value"><?= number_format($stats['activites']) ?></div>
    </div>
  </div>
  <div class="stat-card green-accent">
    <div class="stat-icon green"><i class="fas fa-building"></i></div>
    <div class="stat-body">
      <div class="stat-label">Départements</div>
      <div class="stat-value"><?= number_format($stats['departements']) ?></div>
    </div>
  </div>
</div>

<!-- Stats par département -->
<div class="card" style="margin-top:32px">
  <div class="card-header">
    <h3 class="card-title"><i class="fas fa-chart-bar" style="color:var(--c-accent)"></i> Répartition par département</h3>
  </div>
  <div class="card-body">
    <?php foreach ($deptStats as $d): ?>
    <div style="margin-bottom:22px">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">
        <span style="font-weight:600;font-size:.9rem"><?= h($d['dept']) ?></span>
        <div style="display:flex;gap:10px;font-size:.8rem;color:var(--c-text-2)">
          <span><i class="fas fa-user-graduate" style="color:var(--c-primary-600)"></i> <?= $d['etudiants'] ?> étud.</span>
          <span><i class="fas fa-people-arrows" style="color:var(--c-accent)"></i> <?= $d['parrainages'] ?> parrain.</span>
          <span><i class="fas fa-chalkboard-teacher" style="color:#059669"></i> <?= $d['responsables'] ?> resp.</span>
        </div>
      </div>
      <div style="height:8px;background:#F1F5F9;border-radius:4px;overflow:hidden">
        <div style="height:100%;width:<?= round($d['etudiants']/$maxEtu*100) ?>%;background:linear-gradient(90deg,var(--c-primary-600),var(--c-accent));border-radius:4px;transition:width .6s"></div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</div>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
