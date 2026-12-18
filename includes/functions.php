<?php
/**
 * SYGES PROPUS — Fonctions utilitaires
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/config.php';

// ─── Sécurité ────────────────────────────────────────────────────

function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

function csrf_check(): void {
    if (!isset($_POST['csrf_token']) || !hash_equals(csrf_token(), $_POST['csrf_token'])) {
        http_response_code(403);
        die('Jeton CSRF invalide.');
    }
}

// ─── Session helpers ─────────────────────────────────────────────

function flash(string $key, string $msg): void {
    $_SESSION['flash'][$key] = $msg;
}

function get_flash(string $key): ?string {
    $msg = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $msg;
}

function render_flash(): string {
    $html = '';
    foreach (['success', 'error', 'warning', 'info'] as $type) {
        $msg = get_flash($type);
        if (!$msg) continue;
        $icon = match($type) {
            'success' => 'fa-check-circle',
            'error'   => 'fa-exclamation-circle',
            'warning' => 'fa-exclamation-triangle',
            'info'    => 'fa-info-circle',
        };
        $html .= '<div class="alert alert-' . $type . '" data-auto-dismiss="5000">'
               . '<i class="fas ' . $icon . '"></i><span>' . h($msg) . '</span></div>';
    }
    return $html;
}

// ─── Auth helpers ─────────────────────────────────────────────────

function require_auth(string $role): void {
    if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== $role) {
        header('Location: ' . base_path('/auth/login.php'));
        exit;
    }
    // Bloquer l'accès à l'espace étudiant si la configuration du mot de passe est en attente
    if (!empty($_SESSION['first_connect_pending'])) {
        header('Location: ' . base_path('/auth/setup_password.php'));
        exit;
    }
}

function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}

function base_path(string $path = ''): string {
    return '/PROJET ECOLE/SYGES PROPUS' . $path;
}

// ─── Formatage ───────────────────────────────────────────────────

function fmt_date(string $date, string $format = 'd/m/Y'): string {
    if (!$date) return '—';
    return (new DateTime($date))->format($format);
}

function fmt_datetime(string $dt): string {
    if (!$dt) return '—';
    return (new DateTime($dt))->format('d/m/Y à H:i');
}

function initiales(string $nom, string $prenom): string {
    return strtoupper(mb_substr($prenom, 0, 1) . mb_substr($nom, 0, 1));
}

function niveau_badge(string $niveau): string {
    $class = match($niveau) {
        'L1' => 'badge-green',
        'L2' => 'badge-blue',
        'L3' => 'badge-gold',
        default => 'badge-gray'
    };
    return '<span class="badge ' . $class . '">' . h($niveau) . '</span>';
}

function statut_badge(int $actif): string {
    if ($actif) {
        return '<span class="badge badge-green"><i class="fas fa-circle" style="font-size:.5rem"></i> Actif</span>';
    }
    return '<span class="badge badge-red"><i class="fas fa-circle" style="font-size:.5rem"></i> Bloqué</span>';
}

// ─── Queries courantes ────────────────────────────────────────────

function get_departements(): array {
    $pdo = getPDO();
    return $pdo->query('SELECT * FROM departements ORDER BY nom')->fetchAll();
}

function get_filieres(int $dept_id = 0): array {
    $pdo = getPDO();
    if ($dept_id) {
        $stmt = $pdo->prepare('SELECT * FROM filieres WHERE departement_id = ? ORDER BY nom');
        $stmt->execute([$dept_id]);
        return $stmt->fetchAll();
    }
    return $pdo->query('SELECT f.*, d.nom AS dept_nom FROM filieres f JOIN departements d ON d.id=f.departement_id ORDER BY f.nom')->fetchAll();
}

function get_etudiant_by_id(int $id): ?array {
    $pdo  = getPDO();
    $stmt = $pdo->prepare(
        'SELECT e.*, f.nom AS filiere_nom, f.code AS filiere_code, d.nom AS dept_nom
         FROM etudiants e
         JOIN filieres f ON f.id = e.filiere_id
         JOIN departements d ON d.id = e.departement_id
         WHERE e.id = ?'
    );
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function get_parrainage_parrain(int $etudiant_id): array {
    $pdo  = getPDO();
    $stmt = $pdo->prepare(
        'SELECT p.*, e.nom, e.prenom, e.identifiant, e.niveau,
                f.nom AS filiere_nom
         FROM parrainages p
         JOIN etudiants e ON e.id = p.parrain_id
         JOIN filieres f ON f.id = e.filiere_id
         WHERE p.filleul_id = ? AND p.actif = 1'
    );
    $stmt->execute([$etudiant_id]);
    return $stmt->fetchAll();
}

function get_parrainages_filleuls(int $parrain_id): array {
    $pdo  = getPDO();
    $stmt = $pdo->prepare(
        'SELECT p.*, e.nom, e.prenom, e.identifiant, e.niveau,
                f.nom AS filiere_nom
         FROM parrainages p
         JOIN etudiants e ON e.id = p.filleul_id
         JOIN filieres f ON f.id = e.filiere_id
         WHERE p.parrain_id = ? AND p.actif = 1'
    );
    $stmt->execute([$parrain_id]);
    return $stmt->fetchAll();
}

// ─── Sexe des étudiants et règle absolue de parrainage ────────────

/**
 * Ajoute la colonne « sexe » et la table des paramètres si elles n'existent pas.
 */
function ensure_sexe_schema(): void {
    static $done = false;
    if ($done) return;
    $pdo = getPDO();
    // SHOW COLUMNS plutôt que « ADD COLUMN IF NOT EXISTS » (non supporté par MySQL)
    if (!$pdo->query("SHOW COLUMNS FROM etudiants LIKE 'sexe'")->fetch()) {
        $pdo->exec('ALTER TABLE etudiants ADD COLUMN sexe ENUM("M","F") NULL AFTER prenom');
    }
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS parametres_parrainage (
            departement_id INT        NOT NULL PRIMARY KEY,
            meme_sexe      TINYINT(1) NOT NULL DEFAULT 0 COMMENT "1 = parrain et filleul de même sexe obligatoire",
            FOREIGN KEY (departement_id) REFERENCES departements(id) ON DELETE CASCADE
        ) ENGINE=InnoDB'
    );
    $done = true;
}

/** Convertit une saisie libre (M, F, H, Homme, Fille...) en « M », « F » ou null. */
function normalize_sexe(string $v): ?string {
    $v = mb_strtolower(trim($v), 'UTF-8');
    if (in_array($v, ['m', 'h', 'homme', 'masculin', 'garçon', 'garcon'], true)) return 'M';
    if (in_array($v, ['f', 'femme', 'féminin', 'feminin', 'fille'], true)) return 'F';
    return null;
}

/** Règle absolue du département : parrainage entre étudiants de même sexe uniquement. */
function parrainage_meme_sexe(int $dept_id): bool {
    ensure_sexe_schema();
    $stmt = getPDO()->prepare('SELECT meme_sexe FROM parametres_parrainage WHERE departement_id = ?');
    $stmt->execute([$dept_id]);
    return (bool)$stmt->fetchColumn();
}

function set_parrainage_meme_sexe(int $dept_id, bool $actif): void {
    ensure_sexe_schema();
    getPDO()->prepare(
        'INSERT INTO parametres_parrainage (departement_id, meme_sexe) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE meme_sexe = VALUES(meme_sexe)'
    )->execute([$dept_id, $actif ? 1 : 0]);
}

/** Phrase expliquant les filleuls écartés par la règle « même sexe ». */
function detail_exclus_sexe(int $sans_sexe, int $sans_parrain): string {
    $msg = '';
    if ($sans_sexe)    $msg .= " $sans_sexe filleul(s) non affecté(s) : sexe non renseigné.";
    if ($sans_parrain) $msg .= " $sans_parrain filleul(s) non affecté(s) : aucun parrain du même sexe.";
    return $msg;
}

// ─── Association manuelle ─────────────────────────────────────────

/**
 * Crée (id = 0) ou modifie un parrainage choisi à la main, dans le périmètre
 * du responsable. Retourne un message d'erreur, ou null si tout s'est bien passé.
 */
function enregistrer_parrainage(int $id, int $parrain_id, int $filleul_id, int $dept_id): ?string {
    $pdo  = getPDO();
    $stmt = $pdo->prepare(
        'SELECT e.id, e.niveau, e.sexe FROM etudiants e
         WHERE e.id IN (?, ?) AND e.departement_id = ?' . resp_scope('e')
    );
    $stmt->execute([$parrain_id, $filleul_id, $dept_id]);
    $et = array_column($stmt->fetchAll(), null, 'id');
    $p  = $et[$parrain_id] ?? null;
    $f  = $et[$filleul_id] ?? null;
    if (!$p || !$f) return 'Choisissez un parrain et un filleul.';

    if (!(($p['niveau'] === 'L2' && $f['niveau'] === 'L1') || ($p['niveau'] === 'L3' && $f['niveau'] === 'L2'))) {
        return 'Niveaux incohérents : un L2 parraine un L1, un L3 parraine un L2.';
    }
    if (parrainage_meme_sexe($dept_id) && (!$p['sexe'] || $p['sexe'] !== $f['sexe'])) {
        return 'Règle absolue : le parrain et le filleul doivent être de même sexe.';
    }

    if ($id) {
        $stmt = $pdo->prepare(
            'SELECT p.parrain_id, p.filleul_id,
                    (SELECT COUNT(*) FROM rencontres r WHERE r.parrainage_id = p.id) AS nb_rencontres
             FROM parrainages p JOIN etudiants e ON e.id = p.parrain_id
             WHERE p.id = ? AND e.departement_id = ?' . resp_scope('e')
        );
        $stmt->execute([$id, $dept_id]);
        $ancien = $stmt->fetch();
        if (!$ancien) return 'Parrainage introuvable.';
        $change = (int)$ancien['parrain_id'] !== $parrain_id || (int)$ancien['filleul_id'] !== $filleul_id;
        if ($change && $ancien['nb_rencontres']) {
            return 'Ce parrainage a déjà des rencontres enregistrées : elles seraient attribuées à un autre binôme.';
        }
    }

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM parrainages WHERE filleul_id = ? AND id <> ?');
    $stmt->execute([$filleul_id, $id]);
    if ($stmt->fetchColumn()) return 'Ce filleul a déjà un parrain.';

    if ($id) {
        $pdo->prepare('UPDATE parrainages SET parrain_id = ?, filleul_id = ? WHERE id = ?')->execute([$parrain_id, $filleul_id, $id]);
    } else {
        $pdo->prepare('INSERT INTO parrainages (parrain_id, filleul_id) VALUES (?, ?)')->execute([$parrain_id, $filleul_id]);
    }
    return null;
}

// ─── Règles d'attribution des parrainages ─────────────────────────

/**
 * Crée les tables des règles si elles n'existent pas (migration automatique).
 */
function ensure_regles_tables(): void {
    static $done = false;
    if ($done) return;
    $pdo = getPDO();
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS regles_parrainage (
            id               INT AUTO_INCREMENT PRIMARY KEY,
            departement_id   INT          NOT NULL,
            nom              VARCHAR(150) NOT NULL,
            niveau_parrain   ENUM("L2","L3") NOT NULL,
            niveau_filleul   ENUM("L1","L2") NOT NULL,
            max_filleuls     INT          NOT NULL DEFAULT 0 COMMENT "0 = illimité",
            priorite_filiere TINYINT(1)   NOT NULL DEFAULT 1 COMMENT "1 = privilégier la même filière",
            created_by       INT          NULL,
            created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (departement_id) REFERENCES departements(id) ON DELETE CASCADE
        ) ENGINE=InnoDB'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS regle_filieres (
            regle_id   INT NOT NULL,
            filiere_id INT NOT NULL,
            role       ENUM("parrain","filleul") NOT NULL,
            PRIMARY KEY (regle_id, filiere_id, role),
            FOREIGN KEY (regle_id)   REFERENCES regles_parrainage(id) ON DELETE CASCADE,
            FOREIGN KEY (filiere_id) REFERENCES filieres(id) ON DELETE CASCADE
        ) ENGINE=InnoDB'
    );
    $done = true;
}

/**
 * Retourne les règles d'un département avec leurs filières (parrains / filleuls).
 */
function get_regles(int $dept_id): array {
    ensure_regles_tables();
    $pdo  = getPDO();
    $stmt = $pdo->prepare('SELECT * FROM regles_parrainage WHERE departement_id = ? ORDER BY nom');
    $stmt->execute([$dept_id]);
    $regles = $stmt->fetchAll();
    if (!$regles) return [];

    $ids  = array_column($regles, 'id');
    $in   = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(
        "SELECT rf.regle_id, rf.role, rf.filiere_id, f.nom
         FROM regle_filieres rf JOIN filieres f ON f.id = rf.filiere_id
         WHERE rf.regle_id IN ($in) ORDER BY f.nom"
    );
    $stmt->execute($ids);
    $map = [];
    foreach ($stmt->fetchAll() as $r) {
        $map[$r['regle_id']][$r['role']][(int)$r['filiere_id']] = $r['nom'];
    }
    foreach ($regles as &$g) {
        $g['parrains'] = $map[$g['id']]['parrain'] ?? [];
        $g['filleuls'] = $map[$g['id']]['filleul'] ?? [];
    }
    return $regles;
}

/**
 * Applique une règle : associe les filleuls disponibles aux parrains
 * (filières mélangées selon la règle). La règle absolue « même sexe » du
 * département s'impose. Retourne [créés, détail_des_non_affectés, message_erreur|null].
 */
function appliquer_regle(array $regle, int $dept_id): array {
    $pdo = getPDO();
    $fp  = array_keys($regle['parrains']);
    $ff  = array_keys($regle['filleuls']);
    if (!$fp || !$ff) return [0, '', 'La règle ne contient pas de filières.'];
    $memeSexe = parrainage_meme_sexe($dept_id); // crée aussi la colonne « sexe » au besoin

    // Parrains : tous ceux du niveau/filières, avec leur charge actuelle
    $in  = implode(',', array_fill(0, count($fp), '?'));
    $stmt = $pdo->prepare(
        "SELECT e.id, e.filiere_id, e.sexe,
                (SELECT COUNT(*) FROM parrainages p WHERE p.parrain_id = e.id AND p.actif = 1) AS charge
         FROM etudiants e
         WHERE e.departement_id = ? AND e.niveau = ? AND e.filiere_id IN ($in)"
    );
    $stmt->execute(array_merge([$dept_id, $regle['niveau_parrain']], $fp));
    $parrains = $stmt->fetchAll();

    // Filleuls : pas encore rattachés à un parrain
    $in  = implode(',', array_fill(0, count($ff), '?'));
    $stmt = $pdo->prepare(
        "SELECT e.id, e.filiere_id, e.sexe FROM etudiants e
         WHERE e.departement_id = ? AND e.niveau = ? AND e.filiere_id IN ($in)
           AND e.id NOT IN (SELECT filleul_id FROM parrainages)"
    );
    $stmt->execute(array_merge([$dept_id, $regle['niveau_filleul']], $ff));
    $filleuls = $stmt->fetchAll();

    if (!$parrains) return [0, '', 'Aucun parrain (' . $regle['niveau_parrain'] . ') trouvé dans les filières de parrains de cette règle.'];
    if (!$filleuls) return [0, '','Aucun filleul à affecter : tous les étudiants ' . $regle['niveau_filleul'] . ' des filières choisies ont déjà un parrain.'];

    $max = (int)$regle['max_filleuls'];
    shuffle($filleuls);
    shuffle($parrains);

    $ins     = $pdo->prepare('INSERT INTO parrainages (parrain_id, filleul_id) VALUES (?, ?)');
    $created = 0;
    $skipped = 0;
    $sansSexe = 0;
    $sansParrain = 0;
    $sexesParrains = array_column($parrains, 'sexe');

    foreach ($filleuls as $f) {
        if ($memeSexe) {
            if (!$f['sexe']) { $sansSexe++; continue; }
            if (!in_array($f['sexe'], $sexesParrains, true)) { $sansParrain++; continue; }
        }
        // Candidats ayant encore de la place
        $best = null;
        foreach ($parrains as $i => $p) {
            if ($memeSexe && $p['sexe'] !== $f['sexe']) continue;
            if ($max > 0 && $p['charge'] >= $max) continue;
            $same = ((int)$p['filiere_id'] === (int)$f['filiere_id']) ? 0 : 1;
            $key  = $regle['priorite_filiere'] ? [$same, $p['charge']] : [0, $p['charge']];
            if ($best === null || $key < $best[1]) $best = [$i, $key];
        }
        if ($best === null) { $skipped++; continue; }
        $ins->execute([$parrains[$best[0]]['id'], $f['id']]);
        $parrains[$best[0]]['charge']++;
        $created++;
    }
    $detail = $skipped ? " $skipped filleul(s) non affecté(s) : capacité max atteinte." : '';
    return [$created, $detail . detail_exclus_sexe($sansSexe, $sansParrain), null];
}

/** Nombre d'étudiants du niveau filleul (filières de la règle) qui n'ont pas encore de parrain. */
function regle_filleuls_disponibles(array $regle, int $dept_id): int {
    $ff = array_keys($regle['filleuls']);
    if (!$ff) return 0;
    $in   = implode(',', array_fill(0, count($ff), '?'));
    $stmt = getPDO()->prepare(
        "SELECT COUNT(*) FROM etudiants e
         WHERE e.departement_id = ? AND e.niveau = ? AND e.filiere_id IN ($in)
           AND e.id NOT IN (SELECT filleul_id FROM parrainages)"
    );
    $stmt->execute(array_merge([$dept_id, $regle['niveau_filleul']], $ff));
    return (int)$stmt->fetchColumn();
}

// ─── Filières d'un responsable (rattachement multiple) ────────────

function ensure_resp_filieres_table(): void {
    static $done = false;
    if ($done) return;
    getPDO()->exec(
        'CREATE TABLE IF NOT EXISTS responsable_filieres (
            responsable_id INT NOT NULL,
            filiere_id     INT NOT NULL,
            PRIMARY KEY (responsable_id, filiere_id),
            FOREIGN KEY (responsable_id) REFERENCES responsables(id) ON DELETE CASCADE,
            FOREIGN KEY (filiere_id)     REFERENCES filieres(id)     ON DELETE CASCADE
        ) ENGINE=InnoDB'
    );
    $done = true;
}

/**
 * Filières gérées par le responsable connecté (lues en base à chaque requête).
 * Sans rattachement explicite : toutes les filières de son département.
 */
function resp_filieres(): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    ensure_resp_filieres_table();
    $pdo  = getPDO();
    $user = $_SESSION['user'] ?? [];
    $stmt = $pdo->prepare(
        'SELECT f.* FROM filieres f
         JOIN responsable_filieres rf ON rf.filiere_id = f.id
         WHERE rf.responsable_id = ? AND f.departement_id = ?
         ORDER BY f.nom'
    );
    $stmt->execute([(int)($_SESSION['user_id'] ?? 0), (int)($user['departement_id'] ?? 0)]);
    $cache = $stmt->fetchAll();
    if (!$cache) $cache = get_filieres((int)($user['departement_id'] ?? 0));
    return $cache;
}

function resp_filiere_ids(): array {
    return array_map('intval', array_column(resp_filieres(), 'id'));
}

/** Fragment SQL « AND alias.filiere_id IN (...) » limité aux filières du responsable. */
function resp_scope(string $alias): string {
    $ids = resp_filiere_ids();
    return ' AND ' . $alias . '.filiere_id IN (' . ($ids ? implode(',', $ids) : '0') . ')';
}

/** Règles du département dont toutes les filières sont gérées par le responsable connecté. */
function resp_regles(int $dept_id): array {
    $ids = resp_filiere_ids();
    return array_values(array_filter(get_regles($dept_id), function ($r) use ($ids) {
        return !array_diff(array_keys($r['parrains'] + $r['filleuls']), $ids);
    }));
}
