CREATE DATABASE IF NOT EXISTS invitation
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invitation.evenements (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nom VARCHAR(255) NOT NULL,
    date_evenement DATE NOT NULL,
    heure_evenement TIME NOT NULL,
    lieu VARCHAR(255) NOT NULL,
    description_html TEXT DEFAULT NULL,
    couleur VARCHAR(16) NOT NULL DEFAULT '#183f31',
    afficher_messages TINYINT(1) NOT NULL DEFAULT 1,
    afficher_plats TINYINT(1) NOT NULL DEFAULT 1,
    afficher_jeux TINYINT(1) NOT NULL DEFAULT 1,
    afficher_materiel TINYINT(1) NOT NULL DEFAULT 1,
    latitude DECIMAL(10,7) DEFAULT NULL,
    longitude DECIMAL(10,7) DEFAULT NULL,
    createur_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    INDEX evenements_date_heure (date_evenement, heure_evenement)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS invitation.participants (
    evenement_id INT UNSIGNED NOT NULL,
    utilisateur_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (evenement_id, utilisateur_id),
    INDEX participants_utilisateur (utilisateur_id),
    CONSTRAINT participants_evenement_fk FOREIGN KEY (evenement_id)
        REFERENCES invitation.evenements (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS invitation.plats (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    evenement_id INT UNSIGNED NOT NULL,
    utilisateur_id BIGINT UNSIGNED NOT NULL,
    nom VARCHAR(255) NOT NULL,
    type ENUM('apero', 'sale', 'sucre', 'boisson_sans_alcool', 'boisson_avec_alcool', 'autre') NOT NULL,
    description TEXT NOT NULL,
    PRIMARY KEY (id),
    INDEX plats_evenement_type (evenement_id, type),
    CONSTRAINT plats_evenement_fk FOREIGN KEY (evenement_id)
        REFERENCES invitation.evenements (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS invitation.jeux (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    evenement_id INT UNSIGNED NOT NULL,
    utilisateur_id BIGINT UNSIGNED NOT NULL,
    nom VARCHAR(255) NOT NULL,
    description TEXT NOT NULL,
    PRIMARY KEY (id),
    INDEX jeux_evenement (evenement_id),
    CONSTRAINT jeux_evenement_fk FOREIGN KEY (evenement_id)
        REFERENCES invitation.evenements (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS invitation.materiel (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    evenement_id INT UNSIGNED NOT NULL,
    utilisateur_id BIGINT UNSIGNED NOT NULL,
    nom VARCHAR(255) NOT NULL,
    quantite INT UNSIGNED NOT NULL,
    description TEXT NOT NULL,
    PRIMARY KEY (id),
    INDEX materiel_evenement (evenement_id),
    CONSTRAINT materiel_quantite_positive CHECK (quantite > 0),
    CONSTRAINT materiel_evenement_fk FOREIGN KEY (evenement_id)
        REFERENCES invitation.evenements (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS invitation.messages (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    evenement_id INT UNSIGNED NOT NULL,
    utilisateur_id BIGINT UNSIGNED NOT NULL,
    contenu TEXT NOT NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    modifie_le DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    INDEX messages_evenement_date (evenement_id, cree_le, id),
    CONSTRAINT messages_evenement_fk FOREIGN KEY (evenement_id)
        REFERENCES invitation.evenements (id) ON DELETE CASCADE
) ENGINE=InnoDB;



-- temp

ALTER TABLE invitation.evenements
    ADD COLUMN couleur VARCHAR(16) NOT NULL DEFAULT 'vert';

UPDATE invitation.evenements
SET couleur = CASE couleur
    WHEN 'vert' THEN '#183f31'
    WHEN 'bleu' THEN '#203b5e'
    WHEN 'bordeaux' THEN '#542c3c'
    WHEN 'prune' THEN '#443451'
    WHEN 'brun' THEN '#513a28'
    ELSE couleur
END
WHERE couleur IN ('vert', 'bleu', 'bordeaux', 'prune', 'brun');

ALTER TABLE invitation.evenements
    ALTER COLUMN couleur SET DEFAULT '#183f31';

ALTER TABLE invitation.evenements
    ADD COLUMN afficher_messages TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN afficher_plats TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN afficher_jeux TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN afficher_materiel TINYINT(1) NOT NULL DEFAULT 1;

