-- =====================================================
-- APPLICATION DE GESTION DE FORMULAIRES
-- Base de données : MySQL / MariaDB
-- Encodage : UTF8MB4
-- =====================================================

CREATE DATABASE IF NOT EXISTS gestion_formulaires
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE gestion_formulaires;


-- =====================================================
-- 1. FORMULAIRES
-- =====================================================

CREATE TABLE formulaires (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    createur_id INT UNSIGNED NOT NULL,

    nom VARCHAR(255) NOT NULL,
    description TEXT DEFAULT NULL,

    statut ENUM(
        'brouillon',
        'publie',
        'archive'
    ) NOT NULL DEFAULT 'brouillon',

    jeton_public CHAR(64) DEFAULT NULL,

    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY uk_formulaire_jeton (jeton_public),
    INDEX idx_formulaire_createur (createur_id),
    INDEX idx_formulaire_statut (statut)

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =====================================================
-- 2. CHAMPS DES FORMULAIRES
-- =====================================================

CREATE TABLE formulaire_champs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    formulaire_id INT UNSIGNED NOT NULL,

    nom VARCHAR(100) NOT NULL,
    libelle VARCHAR(255) NOT NULL,

    type VARCHAR(50) NOT NULL,

    obligatoire TINYINT(1) NOT NULL DEFAULT 0,

    configuration JSON DEFAULT NULL,

    ordre INT NOT NULL DEFAULT 0,

    actif TINYINT(1) NOT NULL DEFAULT 1,

    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY uk_champ_nom (formulaire_id, nom),
    INDEX idx_champ_formulaire (formulaire_id, ordre),

    CONSTRAINT fk_champ_formulaire
        FOREIGN KEY (formulaire_id)
        REFERENCES formulaires(id)
        ON DELETE RESTRICT

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =====================================================
-- 3. VERSIONS DES FORMULAIRES
-- =====================================================

CREATE TABLE formulaire_versions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    formulaire_id INT UNSIGNED NOT NULL,

    numero_version INT UNSIGNED NOT NULL,

    structure JSON NOT NULL,

    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uk_formulaire_version (
        formulaire_id,
        numero_version
    ),

    INDEX idx_version_formulaire (formulaire_id),

    CONSTRAINT fk_version_formulaire
        FOREIGN KEY (formulaire_id)
        REFERENCES formulaires(id)
        ON DELETE RESTRICT

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =====================================================
-- 4. REPONSES AUX FORMULAIRES
-- =====================================================

CREATE TABLE reponses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    formulaire_id INT UNSIGNED NOT NULL,

    version_id INT UNSIGNED NOT NULL,

    utilisateur_id INT UNSIGNED DEFAULT NULL,

    statut ENUM(
        'nouvelle',
        'en_cours',
        'traitee'
    ) NOT NULL DEFAULT 'nouvelle',

    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_reponse_formulaire (formulaire_id),
    INDEX idx_reponse_version (version_id),
    INDEX idx_reponse_statut (statut),
    INDEX idx_reponse_date (cree_le),

    CONSTRAINT fk_reponse_formulaire
        FOREIGN KEY (formulaire_id)
        REFERENCES formulaires(id)
        ON DELETE RESTRICT,

    CONSTRAINT fk_reponse_version
        FOREIGN KEY (version_id)
        REFERENCES formulaire_versions(id)
        ON DELETE RESTRICT

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =====================================================
-- 5. VALEURS DES REPONSES
-- =====================================================

CREATE TABLE reponse_valeurs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    reponse_id INT UNSIGNED NOT NULL,

    champ_id INT UNSIGNED NOT NULL,

    valeur LONGTEXT DEFAULT NULL,

    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY uk_reponse_champ (
        reponse_id,
        champ_id
    ),

    INDEX idx_valeur_champ (champ_id),

    CONSTRAINT fk_valeur_reponse
        FOREIGN KEY (reponse_id)
        REFERENCES reponses(id)
        ON DELETE CASCADE,

    CONSTRAINT fk_valeur_champ
        FOREIGN KEY (champ_id)
        REFERENCES formulaire_champs(id)
        ON DELETE RESTRICT

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- verficiation 
CREATE TABLE IF NOT EXISTS formulaire_champs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    formulaire_id BIGINT UNSIGNED NOT NULL,

    type VARCHAR(30) NOT NULL,

    libelle VARCHAR(255) NOT NULL,

    description TEXT NULL,

    obligatoire TINYINT(1) NOT NULL DEFAULT 0,

    options_json JSON NULL,

    ordre INT UNSIGNED NOT NULL DEFAULT 0,

    actif TINYINT(1) NOT NULL DEFAULT 1,

    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_formulaire_ordre (formulaire_id, ordre),

    CONSTRAINT fk_champs_formulaire
        FOREIGN KEY (formulaire_id)
        REFERENCES formulaires(id)
        ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
