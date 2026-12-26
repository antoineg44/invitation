-- Nouvelle architecture des formulaires d'invitation.
-- Ce script est indépendant de l'ancienne base gestion_formulaires.
CREATE TABLE IF NOT EXISTS invitation.invitation_formulaires (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    evenement_id INT UNSIGNED NOT NULL,
    nom VARCHAR(255) NOT NULL,
    INDEX (evenement_id),
    CONSTRAINT inv_form_evenement_fk FOREIGN KEY (evenement_id)
        REFERENCES invitation.evenements (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invitation.invitation_formulaire_versions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    formulaire_id INT UNSIGNED NOT NULL,
    structure_json LONGTEXT NOT NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (formulaire_id, id),
    CONSTRAINT inv_version_formulaire_fk FOREIGN KEY (formulaire_id)
        REFERENCES invitation.invitation_formulaires (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invitation.invitation_formulaire_reponses (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    version_id INT UNSIGNED NOT NULL,
    utilisateur_id BIGINT UNSIGNED NOT NULL,
    valeurs_json LONGTEXT NOT NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (version_id, utilisateur_id, id),
    CONSTRAINT inv_reponse_version_fk FOREIGN KEY (version_id)
        REFERENCES invitation.invitation_formulaire_versions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
