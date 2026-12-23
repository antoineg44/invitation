CREATE DATABASE IF NOT EXISTS invitation
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invitation.evenements (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nom VARCHAR(255) NOT NULL,
    date_evenement DATE NOT NULL,
    heure_evenement TIME NOT NULL,
    lieu VARCHAR(255) NOT NULL,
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
