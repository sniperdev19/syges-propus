<?php
/**
 * Layout — Espace Administrateur
 */

if (!isset($pageTitle))  $pageTitle  = 'Tableau de bord';
if (!isset($activeMenu)) $activeMenu = 'dashboard';
$user = $_SESSION['user'] ?? [];
$initiales = strtoupper(mb_substr($user['prenom'] ?? 'A', 0, 1) . mb_substr($user['nom'] ?? 'D', 0, 1));
$bp = '/PROJET ECOLE/SYGES PROPUS';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($pageTitle) ?> — SYGES PROPUS</title>
    <link rel="stylesheet" href="<?= $bp ?>/assets/css/main.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
<body>
<div class="app-shell">

  <div class="sidebar-overlay"></div>

  <aside class="sidebar">
    <div class="sidebar-logo">
      <div class="sidebar-logo-icon">🎓</div>
      <div class="sidebar-logo-text">
        <div class="sidebar-logo-title">SYGES PROPUS</div>
        <div class="sidebar-logo-sub">Université UIYA</div>
      </div>
    </div>

    <div class="sidebar-user">
      <div class="sidebar-avatar" style="background:linear-gradient(135deg,#7C3AED,#6D28D9)"><?= h($initiales) ?></div>
      <div class="sidebar-user-info">
        <div class="sidebar-user-name"><?= h(($user['prenom'] ?? '') . ' ' . ($user['nom'] ?? '')) ?></div>
        <div class="sidebar-user-role">
          <span class="badge badge-cyan" style="font-size:.65rem;padding:2px 8px">Administrateur</span>
        </div>
      </div>
    </div>

    <nav class="sidebar-nav">
      <div class="sidebar-section">Principal</div>
      <a href="<?= $bp ?>/admin/index.php" class="sidebar-link <?= $activeMenu === 'dashboard' ? 'active' : '' ?>">
        <i class="fas fa-chart-pie"></i> Tableau de bord
      </a>

      <div class="sidebar-section">Administration</div>
      <a href="<?= $bp ?>/admin/responsables.php" class="sidebar-link <?= $activeMenu === 'responsables' ? 'active' : '' ?>">
        <i class="fas fa-users-cog"></i> Responsables
      </a>
      <a href="<?= $bp ?>/admin/filieres.php" class="sidebar-link <?= $activeMenu === 'filieres' ? 'active' : '' ?>">
        <i class="fas fa-sitemap"></i> Filières
      </a>

      <div class="sidebar-section">Compte</div>
      <a href="<?= $bp ?>/admin/profil.php" class="sidebar-link <?= $activeMenu === 'profil' ? 'active' : '' ?>">
        <i class="fas fa-user-shield"></i> Mon profil
      </a>
    </nav>

    <div class="sidebar-footer">
      <a href="<?= $bp ?>/auth/logout.php" class="sidebar-logout">
        <i class="fas fa-sign-out-alt"></i> Déconnexion
      </a>
    </div>
  </aside>

  <div class="main-content">
    <header class="topbar">
      <button id="menuToggle" class="btn btn-ghost btn-icon">
        <i class="fas fa-bars"></i>
      </button>
      <div class="topbar-title">
        <?= h($pageTitle) ?>
        <span>Administration</span>
      </div>
      <div class="topbar-search">
        <i class="fas fa-search"></i>
        <input type="text" placeholder="Rechercher…">
      </div>
      <div class="topbar-actions">
        <a href="<?= $bp ?>/admin/profil.php" class="topbar-icon-btn" title="Mon profil">
          <i class="fas fa-user-shield"></i>
        </a>
        <a href="<?= $bp ?>/auth/logout.php" class="topbar-icon-btn" title="Déconnexion">
          <i class="fas fa-sign-out-alt"></i>
        </a>
      </div>
    </header>

    <div class="page-body">
      <?= render_flash() ?>
