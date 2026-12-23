CREATE DATABASE IF NOT EXISTS invitation
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invitation.evenements (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nom VARCHAR(255) NOT NULL,
    date_evenement DATE NOT NULL,
    heure_evenement TIME NOT NULL,
    lieu VARCHAR(255) NOT NULL,
    PRIMARY KEY (id),
    INDEX evenements_date_heure (date_evenement, heure_evenement)
) ENGINE=InnoDB;
