-- ============================================================
--  SYGES PROPUS — Base de données
--  Université UIYA
-- ============================================================

CREATE DATABASE IF NOT EXISTS syges_propus
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE syges_propus;

-- ─────────────────────────────────────────
--  1. Départements
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS departements (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    nom        VARCHAR(100) NOT NULL,
    code       VARCHAR(20)  NOT NULL UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ─────────────────────────────────────────
--  2. Filières
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS filieres (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    nom            VARCHAR(100) NOT NULL,
    code           VARCHAR(20)  NOT NULL,
    departement_id INT          NOT NULL,
    created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (departement_id) REFERENCES departements(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ─────────────────────────────────────────
--  3. Administrateurs
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS admins (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    nom           VARCHAR(100) NOT NULL,
    prenom        VARCHAR(100) NOT NULL,
    email         VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ─────────────────────────────────────────
--  4. Responsables
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS responsables (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    nom            VARCHAR(100) NOT NULL,
    prenom         VARCHAR(100) NOT NULL,
    email          VARCHAR(150) NOT NULL UNIQUE,
    password_hash  VARCHAR(255) NOT NULL,
    departement_id INT          NOT NULL,
    actif          TINYINT(1)   NOT NULL DEFAULT 1,
    created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (departement_id) REFERENCES departements(id)
) ENGINE=InnoDB;

-- ─────────────────────────────────────────
--  5. Étudiants
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS etudiants (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    identifiant    VARCHAR(50)  NOT NULL UNIQUE COMMENT 'Identifiant libre (2 à 50 caractères)',
    nom            VARCHAR(100) NOT NULL,
    prenom         VARCHAR(100) NOT NULL,
    sexe           ENUM('M','F') NULL,
    numero         VARCHAR(30),
    password_hash  VARCHAR(255) NOT NULL,
    filiere_id     INT          NOT NULL,
    departement_id INT          NOT NULL,
    niveau         ENUM('L1','L2','L3') NOT NULL,
    first_connect  TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '0 = première connexion, 1 = déjà connecté',
    created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (filiere_id)     REFERENCES filieres(id),
    FOREIGN KEY (departement_id) REFERENCES departements(id)
) ENGINE=InnoDB;

-- ─────────────────────────────────────────
--  6. Parrainages
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS parrainages (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    parrain_id INT       NOT NULL,
    filleul_id INT       NOT NULL,
    actif      TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_filleul (filleul_id),
    FOREIGN KEY (parrain_id) REFERENCES etudiants(id) ON DELETE CASCADE,
    FOREIGN KEY (filleul_id) REFERENCES etudiants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ─────────────────────────────────────────
--  7. Rencontres
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS rencontres (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    parrainage_id   INT          NOT NULL,
    enregistre_par  INT          NOT NULL,
    date_rencontre  DATE         NOT NULL,
    lieu            VARCHAR(200) NOT NULL,
    commentaire     TEXT,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (parrainage_id)  REFERENCES parrainages(id) ON DELETE CASCADE,
    FOREIGN KEY (enregistre_par) REFERENCES etudiants(id)
) ENGINE=InnoDB;

-- ─────────────────────────────────────────
--  8. Activités
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS activites (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    etudiant_id INT          NOT NULL,
    titre       VARCHAR(200) NOT NULL,
    description TEXT,
    lieu        VARCHAR(200),
    type        ENUM('académique','culturel','sportif','social','autre') NOT NULL DEFAULT 'autre',
    date_debut  DATE         NOT NULL,
    date_fin    DATE,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (etudiant_id) REFERENCES etudiants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
--  Données initiales
-- ============================================================

-- Admin par défaut  (mot de passe : Admin@2024)
INSERT IGNORE INTO admins (nom, prenom, email, password_hash) VALUES
('Admin', 'UIYA', 'admin@uiya.edu', '$2y$10$TKh8H1.PfusE7p6v.RR5l.u/xmJ4TUa3.u/1pRyNVlhNqkfEHvey2');

-- Départements
INSERT IGNORE INTO departements (nom, code) VALUES
('Sciences et Technologie',         'ST'),
('Sciences Économiques et Gestion',  'SEG'),
('Lettres et Sciences Humaines',     'LSH'),
('Droit et Sciences Politiques',     'DSP');

-- Filières
INSERT IGNORE INTO filieres (nom, code, departement_id) VALUES
('Informatique',             'INFO',   1),
('Mathématiques',            'MATH',   1),
('Physique',                 'PHYS',   1),
('Gestion des Entreprises',  'GEST',   2),
('Économie',                 'ECO',    2),
('Comptabilité',             'COMPTA', 2),
('Philosophie',              'PHILO',  3),
('Histoire',                 'HIST',   3),
('Droit Privé',              'DPRIV',  4),
('Droit Public',             'DPUB',   4);

-- ─────────────────────────────────────────
--  Migration : colonne first_connect
--  (à exécuter si la DB existe déjà)
-- ─────────────────────────────────────────
ALTER TABLE etudiants
    ADD COLUMN IF NOT EXISTS first_connect TINYINT(1) NOT NULL DEFAULT 0
    COMMENT '0 = première connexion en attente, 1 = mot de passe configuré'
    AFTER niveau;


-- ─────────────────────────────────────────
--  Règles d'attribution des parrainages (filières mixables)
--  (créées aussi automatiquement par l'application)
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS regles_parrainage (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    departement_id   INT          NOT NULL,
    nom              VARCHAR(150) NOT NULL,
    niveau_parrain   ENUM('L2','L3') NOT NULL,
    niveau_filleul   ENUM('L1','L2') NOT NULL,
    max_filleuls     INT          NOT NULL DEFAULT 0 COMMENT '0 = illimité',
    priorite_filiere TINYINT(1)   NOT NULL DEFAULT 1 COMMENT '1 = privilégier la même filière',
    created_by       INT          NULL,
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (departement_id) REFERENCES departements(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS regle_filieres (
    regle_id   INT NOT NULL,
    filiere_id INT NOT NULL,
    role       ENUM('parrain','filleul') NOT NULL,
    PRIMARY KEY (regle_id, filiere_id, role),
    FOREIGN KEY (regle_id)   REFERENCES regles_parrainage(id) ON DELETE CASCADE,
    FOREIGN KEY (filiere_id) REFERENCES filieres(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ─────────────────────────────────────────
--  Rattachement d'un responsable à plusieurs filières
--  (créée aussi automatiquement par l'application ;
--   sans rattachement : toutes les filières du département)
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS responsable_filieres (
    responsable_id INT NOT NULL,
    filiere_id     INT NOT NULL,
    PRIMARY KEY (responsable_id, filiere_id),
    FOREIGN KEY (responsable_id) REFERENCES responsables(id) ON DELETE CASCADE,
    FOREIGN KEY (filiere_id)     REFERENCES filieres(id)     ON DELETE CASCADE
) ENGINE=InnoDB;

-- ─────────────────────────────────────────
--  Migration : email étudiant -> numéro (téléphone)
--  (à exécuter si la DB existe déjà ; les anciennes adresses email sont supprimées)
-- ─────────────────────────────────────────
UPDATE etudiants SET email = NULL WHERE email LIKE '%@%';
ALTER TABLE etudiants CHANGE COLUMN IF EXISTS email numero VARCHAR(30) NULL;

-- ─────────────────────────────────────────
--  Migration : identifiant étudiant de format libre
-- ─────────────────────────────────────────
ALTER TABLE etudiants MODIFY identifiant VARCHAR(50) NOT NULL;

-- ─────────────────────────────────────────
--  Sexe des étudiants + règle absolue de parrainage
--  (créés aussi automatiquement par l'application)
-- ─────────────────────────────────────────
ALTER TABLE etudiants ADD COLUMN IF NOT EXISTS sexe ENUM('M','F') NULL AFTER prenom;

CREATE TABLE IF NOT EXISTS parametres_parrainage (
    departement_id INT        NOT NULL PRIMARY KEY,
    meme_sexe      TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = parrain et filleul de même sexe obligatoire',
    FOREIGN KEY (departement_id) REFERENCES departements(id) ON DELETE CASCADE
) ENGINE=InnoDB;
