<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$error  = '';
$bp     = '/PROJET ECOLE/SYGES PROPUS';

// ── Endpoint AJAX : vérifie si première connexion ──
if (isset($_GET['check_fc']) && $_GET['check_fc']) {
    header('Content-Type: application/json');
    $id  = strtoupper(trim($_GET['check_fc']));
    $out = ['first_connect' => null];
    if (preg_match('/^[^\x00-\x1F\x7F]{2,50}$/u', $id)) {
        $pdo  = getPDO();
        $stmt = $pdo->prepare('SELECT first_connect FROM etudiants WHERE LOWER(identifiant) = LOWER(?)');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if ($row) $out['first_connect'] = (int)$row['first_connect'];
    }
    echo json_encode($out);
    exit;
}

// Rediriger si déjà connecté
if (isset($_SESSION['user_role'])) {
    header('Location: ' . $bp . '/' . $_SESSION['user_role'] . '/index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $role = $_POST['role'] ?? '';

    if ($role === 'etudiant') {
        // ── Connexion étudiant ──
        $identifiant = strtoupper(trim($_POST['identifiant'] ?? ''));
        $password    = $_POST['password_e'] ?? '';

        if (!$identifiant) {
            $error = 'Veuillez saisir votre identifiant.';
        } elseif (!preg_match('/^[^\x00-\x1F\x7F]{2,50}$/u', $identifiant)) {
            $error = 'Identifiant invalide.';
        } else {
            $pdo  = getPDO();
            $stmt = $pdo->prepare(
                'SELECT e.*, f.nom AS filiere_nom, f.code AS filiere_code, d.nom AS dept_nom
                 FROM etudiants e
                 JOIN filieres f ON f.id = e.filiere_id
                 JOIN departements d ON d.id = e.departement_id
                 WHERE LOWER(e.identifiant) = LOWER(?)'
            );
            $stmt->execute([$identifiant]);
            $user = $stmt->fetch();

            if (!$user) {
                $error = 'Identifiant introuvable.';
            } elseif ((int)$user['first_connect'] === 0) {
                // ── Première connexion : pas de mot de passe requis ──
                session_regenerate_id(true);
                $_SESSION['user_id']               = $user['id'];
                $_SESSION['user_role']             = 'etudiant';
                $_SESSION['user']                  = $user;
                $_SESSION['first_connect_pending'] = true;
                header('Location: ' . $bp . '/auth/setup_password.php');
                exit;
            } else {
                // ── Connexion normale ──
                if (!$password) {
                    $error = 'Veuillez saisir votre mot de passe.';
                } elseif (password_verify($password, $user['password_hash'])) {
                    session_regenerate_id(true);
                    $_SESSION['user_id']   = $user['id'];
                    $_SESSION['user_role'] = 'etudiant';
                    $_SESSION['user']      = $user;
                    header('Location: ' . $bp . '/etudiant/index.php');
                    exit;
                } else {
                    $error = 'Identifiant ou mot de passe incorrect.';
                }
            }
        }

    } elseif ($role === 'responsable') {
        // ── Connexion responsable ──
        $email    = trim($_POST['email_r'] ?? '');
        $password = $_POST['password_r'] ?? '';

        if (!$email || !$password) {
            $error = 'Veuillez remplir tous les champs.';
        } else {
            $pdo  = getPDO();
            $stmt = $pdo->prepare(
                'SELECT r.*, d.nom AS dept_nom FROM responsables r
                 JOIN departements d ON d.id = r.departement_id
                 WHERE r.email = ?'
            );
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                if (!$user['actif']) {
                    $error = 'Votre compte est bloqué. Contactez l\'administrateur.';
                } else {
                    session_regenerate_id(true);
                    $_SESSION['user_id']   = $user['id'];
                    $_SESSION['user_role'] = 'responsable';
                    $_SESSION['user']      = $user;
                    header('Location: ' . $bp . '/responsable/index.php');
                    exit;
                }
            } else {
                $error = 'Email ou mot de passe incorrect.';
            }
        }

    } elseif ($role === 'admin') {
        // ── Connexion administrateur ──
        $email    = trim($_POST['email_a'] ?? '');
        $password = $_POST['password_a'] ?? '';

        if (!$email || !$password) {
            $error = 'Veuillez remplir tous les champs.';
        } else {
            $pdo  = getPDO();
            $stmt = $pdo->prepare('SELECT * FROM admins WHERE email = ?');
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['user_id']   = $user['id'];
                $_SESSION['user_role'] = 'admin';
                $_SESSION['user']      = $user;
                header('Location: ' . $bp . '/admin/index.php');
                exit;
            } else {
                $error = 'Email ou mot de passe incorrect.';
            }
        }
    }
}

$defaultTab = $_GET['role'] ?? 'etudiant';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Connexion — SYGES PROPUS</title>
    <link rel="stylesheet" href="<?= $bp ?>/assets/css/auth.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
<body>
<div class="auth-shell">

  <!-- ── Branding ── -->
  <div class="auth-brand">
    <div class="brand-logo">
      <div class="brand-logo-icon">🎓</div>
      <div class="brand-logo-text">
        <div class="brand-logo-title">SYGES PROPUS</div>
        <div class="brand-logo-sub">Université UIYA</div>
      </div>
    </div>

    <div class="brand-main">
      <div class="brand-tagline">
        Le parrainage étudiant,<br>
        <em>réinventé</em>.
      </div>
      <p class="brand-desc">
        SYGES PROPUS facilite les liens entre étudiants expérimentés et nouveaux arrivants au sein de chaque filière de l'Université UIYA.
      </p>
      <div class="brand-features">
        <div class="brand-feature">
          <div class="brand-feature-dot"><i class="fas fa-link"></i></div>
          Associations automatiques L2→L1 et L3→L2
        </div>
        <div class="brand-feature">
          <div class="brand-feature-dot"><i class="fas fa-calendar-check"></i></div>
          Suivi des rencontres et activités
        </div>
        <div class="brand-feature">
          <div class="brand-feature-dot"><i class="fas fa-chart-bar"></i></div>
          Statistiques et rapports en temps réel
        </div>
        <div class="brand-feature">
          <div class="brand-feature-dot"><i class="fas fa-shield-alt"></i></div>
          Accès sécurisé par rôle
        </div>
      </div>
    </div>

    <div class="brand-footer">© <?= date('Y') ?> Université UIYA — SYGES PROPUS v1.0</div>
  </div>

  <!-- ── Form panel ── -->
  <div class="auth-form-panel">
    <div class="auth-form-box">
      <div class="auth-form-title">Connexion</div>
      <p class="auth-form-sub">Sélectionnez votre rôle puis renseignez vos identifiants.</p>

      <?php if ($error): ?>
        <div class="auth-error"><i class="fas fa-exclamation-circle"></i><?= h($error) ?></div>
      <?php endif; ?>

      <!-- Role tabs -->
      <div class="auth-tabs">
        <button class="auth-tab-btn <?= $defaultTab === 'etudiant' ? 'active' : '' ?>" data-tab="tab-etudiant">
          <i class="fas fa-user-graduate"></i> Étudiant
        </button>
        <button class="auth-tab-btn <?= $defaultTab === 'responsable' ? 'active' : '' ?>" data-tab="tab-responsable">
          <i class="fas fa-user-tie"></i> Responsable
        </button>
        <button class="auth-tab-btn <?= $defaultTab === 'admin' ? 'active' : '' ?>" data-tab="tab-admin">
          <i class="fas fa-user-shield"></i> Admin
        </button>
      </div>

      <!-- ─ Étudiant ─ -->
      <div class="auth-tab-pane <?= $defaultTab === 'etudiant' ? 'active' : '' ?>" id="tab-etudiant">
        <form method="post" action="" id="form-etudiant">
          <?= csrf_field() ?>
          <input type="hidden" name="role" value="etudiant">

          <div class="auth-field">
            <label class="auth-label" for="identifiant">Identifiant étudiant</label>
            <div class="auth-input-wrap">
              <i class="fas fa-id-badge field-icon"></i>
              <input type="text" id="identifiant" name="identifiant" class="auth-input"
                     placeholder="Votre identifiant" maxlength="50" autocomplete="username"
                     value="<?= h($_POST['identifiant'] ?? '') ?>">
            </div>
            <div class="auth-hint" id="hint-fc">Saisissez votre identifiant étudiant</div>
          </div>

          <!-- Champ mot de passe — masqué si première connexion -->
          <div class="auth-field" id="field-password" style="display:none">
            <label class="auth-label" for="password_e">Mot de passe</label>
            <div class="auth-input-wrap">
              <i class="fas fa-lock field-icon"></i>
              <input type="password" id="password_e" name="password_e" class="auth-input"
                     placeholder="••••••••" autocomplete="current-password">
              <button type="button" class="eye-toggle"><i class="fas fa-eye"></i></button>
            </div>
          </div>

          <!-- Bannière première connexion -->
          <div id="banner-fc" style="display:none;background:#EFF6FF;border:1px solid #BFDBFE;border-radius:10px;padding:12px 14px;margin-bottom:16px;font-size:.84rem;color:#1E40AF">
            <i class="fas fa-info-circle" style="margin-right:6px"></i>
            <strong>Première connexion</strong> — Aucun mot de passe requis. Vous configurerez votre mot de passe juste après.
          </div>

          <button type="submit" class="auth-submit" id="btn-submit-etudiant" disabled>
            <i class="fas fa-sign-in-alt"></i> <span id="btn-submit-label">Continuer</span>
          </button>
          <div id="checking-indicator" style="display:none;text-align:center;font-size:.8rem;color:#64748B;margin-top:8px">
            <i class="fas fa-circle-notch fa-spin"></i> Vérification…
          </div>
        </form>
      </div>

      <!-- ─ Responsable ─ -->
      <div class="auth-tab-pane <?= $defaultTab === 'responsable' ? 'active' : '' ?>" id="tab-responsable">
        <form method="post" action="">
          <?= csrf_field() ?>
          <input type="hidden" name="role" value="responsable">

          <div class="auth-field">
            <label class="auth-label" for="email_r">Adresse email</label>
            <div class="auth-input-wrap">
              <i class="fas fa-envelope field-icon"></i>
              <input type="email" id="email_r" name="email_r" class="auth-input"
                     placeholder="responsable@uiya.edu" autocomplete="email"
                     value="<?= h($_POST['email_r'] ?? '') ?>">
            </div>
          </div>

          <div class="auth-field">
            <label class="auth-label" for="password_r">Mot de passe</label>
            <div class="auth-input-wrap">
              <i class="fas fa-lock field-icon"></i>
              <input type="password" id="password_r" name="password_r" class="auth-input"
                     placeholder="••••••••" autocomplete="current-password">
              <button type="button" class="eye-toggle"><i class="fas fa-eye"></i></button>
            </div>
          </div>

          <button type="submit" class="auth-submit">
            <i class="fas fa-sign-in-alt"></i> Se connecter
          </button>
        </form>
      </div>

      <!-- ─ Admin ─ -->
      <div class="auth-tab-pane <?= $defaultTab === 'admin' ? 'active' : '' ?>" id="tab-admin">
        <form method="post" action="">
          <?= csrf_field() ?>
          <input type="hidden" name="role" value="admin">

          <div class="auth-field">
            <label class="auth-label" for="email_a">Adresse email</label>
            <div class="auth-input-wrap">
              <i class="fas fa-envelope field-icon"></i>
              <input type="email" id="email_a" name="email_a" class="auth-input"
                     placeholder="admin@uiya.edu" autocomplete="email"
                     value="<?= h($_POST['email_a'] ?? '') ?>">
            </div>
          </div>

          <div class="auth-field">
            <label class="auth-label" for="password_a">Mot de passe</label>
            <div class="auth-input-wrap">
              <i class="fas fa-lock field-icon"></i>
              <input type="password" id="password_a" name="password_a" class="auth-input"
                     placeholder="••••••••" autocomplete="current-password">
              <button type="button" class="eye-toggle"><i class="fas fa-eye"></i></button>
            </div>
          </div>

          <button type="submit" class="auth-submit">
            <i class="fas fa-sign-in-alt"></i> Se connecter
          </button>
        </form>
      </div>

      <div class="auth-footer">
        <a href="<?= $bp ?>/auth/forgot_password.php">Mot de passe oublié ?</a>
      </div>
    </div>
  </div>

</div>
<script src="<?= $bp ?>/assets/js/main.js"></script>
<script>
(function () {
  const input     = document.getElementById('identifiant');
  const fieldPwd  = document.getElementById('field-password');
  const bannerFc  = document.getElementById('banner-fc');
  const btnSubmit = document.getElementById('btn-submit-etudiant');
  const btnLabel  = document.getElementById('btn-submit-label');
  const checking  = document.getElementById('checking-indicator');
  const hintFc    = document.getElementById('hint-fc');
  const pwdInput  = document.getElementById('password_e');

  let debounceTimer = null;
  let currentState  = 'idle'; // 'idle' | 'first' | 'normal'

  function setIdle() {
    currentState = 'idle';
    fieldPwd.style.display  = 'none';
    bannerFc.style.display  = 'none';
    btnSubmit.disabled      = true;
    btnLabel.textContent    = 'Continuer';
    pwdInput.required       = false;
    hintFc.style.color      = '';
  }

  function setFirstConnect() {
    currentState = 'first';
    fieldPwd.style.display  = 'none';
    bannerFc.style.display  = 'block';
    btnSubmit.disabled      = false;
    btnLabel.textContent    = 'Première connexion →';
    pwdInput.required       = false;
    pwdInput.value          = '';
    hintFc.textContent      = 'Identifiant reconnu ✓';
    hintFc.style.color      = '#059669';
  }

  function setNormal() {
    currentState = 'normal';
    fieldPwd.style.display  = 'block';
    bannerFc.style.display  = 'none';
    btnSubmit.disabled      = false;
    btnLabel.textContent    = 'Se connecter';
    pwdInput.required       = true;
    hintFc.textContent      = 'Identifiant reconnu ✓';
    hintFc.style.color      = '#059669';
    pwdInput.focus();
  }

  function setNotFound() {
    currentState = 'idle';
    fieldPwd.style.display  = 'none';
    bannerFc.style.display  = 'none';
    btnSubmit.disabled      = true;
    hintFc.textContent      = 'Identifiant introuvable.';
    hintFc.style.color      = '#DC2626';
  }

  function checkIdentifiant(val) {
    val = val.trim();
    if (val.length < 2) { setIdle(); return; }

    checking.style.display = 'block';
    btnSubmit.disabled     = true;

    fetch('login.php?check_fc=' + encodeURIComponent(val.toUpperCase()))
      .then(r => r.json())
      .then(data => {
        checking.style.display = 'none';
        if (data.first_connect === null) {
          setNotFound();
        } else if (data.first_connect === 0) {
          setFirstConnect();
        } else {
          setNormal();
        }
      })
      .catch(() => { checking.style.display = 'none'; setIdle(); });
  }

  if (input) {
    // Si la page est rechargée avec une valeur (erreur serveur)
    if (input.value.trim().length >= 2) checkIdentifiant(input.value);

    input.addEventListener('input', function () {
      hintFc.textContent  = 'Saisissez votre identifiant étudiant';
      hintFc.style.color  = '';
      clearTimeout(debounceTimer);
      setIdle();
      if (this.value.trim().length >= 2) {
        debounceTimer = setTimeout(() => checkIdentifiant(this.value), 350);
      }
    });
  }
})();
</script>
</body>
</html>
