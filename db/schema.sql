-- La Kompagnie — outil interne
-- Schéma MariaDB 11.4
-- Charset/collation par défaut : utf8mb4 / utf8mb4_unicode_ci (accents FR, emoji éventuels)

SET NAMES utf8mb4;

-- ============================================================
-- Comptes & permissions
-- ============================================================

CREATE TABLE utilisateurs (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email           VARCHAR(255) NOT NULL UNIQUE,
    mot_de_passe_hash VARCHAR(255) NOT NULL,
    nom_affiche     VARCHAR(100) NOT NULL,
    est_root        BOOLEAN NOT NULL DEFAULT FALSE,
    actif           BOOLEAN NOT NULL DEFAULT TRUE,
    cree_le         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    maj_le          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Max 5 comptes : contrainte applicative (vérifiée côté PHP avant INSERT), pas en SQL.
-- root : est_root = TRUE, permissions ignorées (tous droits, non configurable).

CREATE TABLE permissions_utilisateur (
    utilisateur_id  INT UNSIGNED NOT NULL,
    cle             ENUM(
        'ecrire_scripts',
        'commenter',
        'editer_charte',
        'gerer_planning',
        'editer_lien_frameio',
        'deposer_video',
        'consulter_blocs',
        'envoyer_message'
    ) NOT NULL,
    autorise        BOOLEAN NOT NULL DEFAULT FALSE,
    PRIMARY KEY (utilisateur_id, cle),
    FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Gestion des comptes et du catalogue de blocs : toujours réservées à root,
-- donc aucune clé de permission dédiée pour ces deux actions.

CREATE TABLE sessions (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    utilisateur_id  INT UNSIGNED NOT NULL,
    jeton_hash      VARCHAR(255) NOT NULL UNIQUE,
    expire_le       DATETIME NOT NULL,
    cree_le         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- Organisation des scripts (arborescence libre)
-- ============================================================

CREATE TABLE dossiers (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parent_id       INT UNSIGNED NULL,
    nom             VARCHAR(150) NOT NULL,
    cree_le         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (parent_id) REFERENCES dossiers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- Planning (module indépendant du catalogue de blocs)
-- ============================================================

CREATE TABLE cycles (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nom             VARCHAR(200) NOT NULL,
    cree_le         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Un cycle regroupe généralement une dizaine d'ateliers. cycle_id nullable
-- pour ne pas casser les ateliers déjà créés avant l'introduction des
-- cycles ; l'app encourage à en choisir un à la création sans l'imposer en SQL.
CREATE TABLE ateliers (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cycle_id        INT UNSIGNED NULL,
    nom             VARCHAR(200) NOT NULL,
    statut_planning ENUM('a_faire', 'en_cours', 'en_attente', 'termine') NOT NULL DEFAULT 'a_faire',
    date_butoir     DATE NULL,
    notes           TEXT NULL,
    cree_le         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    maj_le          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (cycle_id) REFERENCES cycles(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- date_butoir dépassée + statut != 'termine' => alerte calculée à la lecture,
-- pas de colonne "en_retard" stockée (évite une déssynchronisation).

-- ============================================================
-- Scripts
-- ============================================================

CREATE TABLE scripts (
    id                          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    atelier_id                  INT UNSIGNED NULL,
    dossier_id                  INT UNSIGNED NULL,
    titre                       VARCHAR(200) NOT NULL,
    contenu_markdown            MEDIUMTEXT NOT NULL DEFAULT '',
    contenu_brut_markdown       MEDIUMTEXT NULL,
    statut                      ENUM('brouillon', 'en_relecture', 'valide', 'envoye_monteur', 'monte')
                                    NOT NULL DEFAULT 'brouillon',
    lien_frameio                VARCHAR(500) NULL,
    lien_drive_contenu_video    VARCHAR(500) NULL,
    lien_statut_production      VARCHAR(500) NULL,
    lien_periodes_production    VARCHAR(500) NULL,
    archive                     BOOLEAN NOT NULL DEFAULT FALSE,
    archive_le                  DATETIME NULL,
    cree_par                    INT UNSIGNED NOT NULL,
    cree_le                     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    maj_le                      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (atelier_id) REFERENCES ateliers(id) ON DELETE SET NULL,
    FOREIGN KEY (dossier_id) REFERENCES dossiers(id) ON DELETE SET NULL,
    FOREIGN KEY (cree_par) REFERENCES utilisateurs(id)
) ENGINE=InnoDB;

-- atelier_id nullable : un script peut être écrit avant qu'une ligne de planning existe.
-- "envoye_monteur" déclenche la notification email (logique applicative, pas de trigger SQL).

CREATE TABLE commentaires_script (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    script_id       INT UNSIGNED NOT NULL,
    auteur_id       INT UNSIGNED NOT NULL,
    contenu         TEXT NOT NULL,
    resolu          BOOLEAN NOT NULL DEFAULT FALSE,
    cree_le         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (script_id) REFERENCES scripts(id) ON DELETE CASCADE,
    FOREIGN KEY (auteur_id) REFERENCES utilisateurs(id)
) ENGINE=InnoDB;

-- ============================================================
-- Dépôt vidéo
-- ============================================================

CREATE TABLE videos (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    script_id           INT UNSIGNED NOT NULL,
    upload_id           VARCHAR(64) NOT NULL,
    nom_fichier         VARCHAR(255) NOT NULL,
    taille_octets        BIGINT UNSIGNED NOT NULL,
    statut_transfert    ENUM('en_attente', 'transfere', 'echec') NOT NULL DEFAULT 'en_attente',
    chemin_stockage     VARCHAR(500) NULL,
    depose_par          INT UNSIGNED NOT NULL,
    depose_le           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    transfere_le        DATETIME NULL,
    FOREIGN KEY (script_id) REFERENCES scripts(id) ON DELETE CASCADE,
    FOREIGN KEY (depose_par) REFERENCES utilisateurs(id)
) ENGINE=InnoDB;

-- upload_id : identifiant tusd, permet de retrouver le fichier dans le tampon
-- partagé (/data/<upload_id>) — buffer et jobs montent le même volume.
-- chemin_stockage : chemin sur la VM de stockage, rempli une fois le transfert terminé.
-- Tant que statut_transfert = 'en_attente', le fichier vit dans le tampon tusd du VPS app.

-- ============================================================
-- Images
-- ============================================================

CREATE TABLE images (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nom_fichier     VARCHAR(255) NOT NULL,
    chemin          VARCHAR(500) NOT NULL,
    categorie       VARCHAR(100) NULL,
    description     TEXT NULL,
    depose_par      INT UNSIGNED NOT NULL,
    cree_le         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (depose_par) REFERENCES utilisateurs(id)
) ENGINE=InnoDB;

-- categorie : texte libre pour l'instant (pas de liste figée demandée pour les images,
-- contrairement au "Type" des blocs Scratch). À revoir si des incohérences apparaissent.

-- ============================================================
-- Charte DA (document unique)
-- ============================================================

CREATE TABLE charte (
    id              TINYINT UNSIGNED PRIMARY KEY DEFAULT 1,
    contenu_markdown MEDIUMTEXT NOT NULL DEFAULT '',
    maj_par         INT UNSIGNED NULL,
    maj_le          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (maj_par) REFERENCES utilisateurs(id),
    CONSTRAINT charte_singleton CHECK (id = 1)
) ENGINE=InnoDB;

INSERT INTO charte (id, contenu_markdown) VALUES (1, '');

-- ============================================================
-- Catalogue de blocs Scratch
-- ============================================================

CREATE TABLE types_bloc (
    id              TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nom             VARCHAR(50) NOT NULL UNIQUE,
    couleur_hex     CHAR(7) NOT NULL
) ENGINE=InnoDB;

-- Liste figée des 9 familles Scratch, couleurs alignées sur la charte DA existante.
INSERT INTO types_bloc (nom, couleur_hex) VALUES
    ('Mouvement',  '#4C97FF'),
    ('Apparence',  '#9966FF'),
    ('Stylo',      '#0FBD8C'),
    ('Événements', '#FFBF00'),
    ('Contrôle',   '#FFAB19'),
    ('Capteurs',   '#5CB1D6'),
    ('Opérateurs', '#59C059'),
    ('Variables',  '#FF8C1A'),
    ('Mes Blocs',  '#FF6680');
-- Couleurs indicatives : à ajuster avec les valeurs exactes de la charte DA.

CREATE TABLE blocs (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type_bloc_id    TINYINT UNSIGNED NOT NULL,
    texte_exact     VARCHAR(500) NOT NULL,
    description     TEXT NULL,
    image_id        INT UNSIGNED NULL,
    cree_le         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    maj_le          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (type_bloc_id) REFERENCES types_bloc(id),
    FOREIGN KEY (image_id) REFERENCES images(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- texte_exact : gabarit tel qu'écrit dans les scripts (ex. "quand [drapeau vert] est cliqué"),
-- transformé en regex à la volée par le bouton "Reconnaître les blocs" (pas de colonne regex stockée).

-- ============================================================
-- Catalogues additionnels (générique, évolutif)
-- ============================================================
-- Distinct du catalogue de blocs Scratch ci-dessus, qui reste figé tel que
-- défini (9 familles, couleurs). Ici, root peut créer librement de nouveaux
-- catalogues nommés (ex. "Icônes matériel") au fil des besoins ; chaque
-- catalogue contient des entrées avec le même mécanisme de reconnaissance
-- (texte_exact) que les blocs, mais sans notion de famille/couleur.

CREATE TABLE catalogues (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nom             VARCHAR(150) NOT NULL UNIQUE,
    description     TEXT NULL,
    cree_le         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE entrees_catalogue (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    catalogue_id    INT UNSIGNED NOT NULL,
    texte_exact     VARCHAR(500) NOT NULL,
    description     TEXT NULL,
    image_id        INT UNSIGNED NULL,
    cree_le         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    maj_le          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (catalogue_id) REFERENCES catalogues(id) ON DELETE CASCADE,
    FOREIGN KEY (image_id) REFERENCES images(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================================
-- Messages (destinataire = un compte existant de l'outil)
-- ============================================================
-- root voit tous les messages ; un autre compte (avec la permission
-- 'envoyer_message') ne voit que les messages où il est expéditeur ou
-- destinataire (logique appliquée côté PHP, pas en SQL).

CREATE TABLE messages (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    expediteur_id       INT UNSIGNED NOT NULL,
    destinataire_id     INT UNSIGNED NOT NULL,
    sujet               VARCHAR(200) NOT NULL,
    contenu             TEXT NOT NULL,
    email_envoye        BOOLEAN NOT NULL DEFAULT FALSE,
    cree_le             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (expediteur_id) REFERENCES utilisateurs(id),
    FOREIGN KEY (destinataire_id) REFERENCES utilisateurs(id)
) ENGINE=InnoDB;

-- email_envoye : reflète uniquement si l'appel à Brevo a réussi. Le message
-- reste enregistré même en cas d'échec d'envoi (Brevo indisponible,
-- expéditeur pas encore vérifié, etc.) — jamais perdu silencieusement.
