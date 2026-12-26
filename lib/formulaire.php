<?php
declare(strict_types=1);

/**
 * Charge un formulaire appartenant à un utilisateur.
 */
function chargerFormulaire(
    PDO $base,
    int $id,
    int $utilisateurId
): ?array {
    $requete = $base->prepare(
        'SELECT *
         FROM formulaires
         WHERE id = :id
           AND createur_id = :utilisateur_id
         LIMIT 1'
    );

    $requete->execute([
        'id' => $id,
        'utilisateur_id' => $utilisateurId,
    ]);

    $formulaire = $requete->fetch();

    return $formulaire ?: null;
}

/**
 * Charge les formulaires d'un utilisateur.
 */
function chargerFormulaires(
    PDO $base,
    int $utilisateurId,
    ?string $statut = null
): array {
    $sql = '
        SELECT
            f.id,
            f.nom,
            f.description,
            f.statut,
            f.cree_le,
            f.modifie_le,
            COUNT(DISTINCT r.id) AS nombre_reponses
        FROM formulaires f
        LEFT JOIN reponses r
            ON r.formulaire_id = f.id
        WHERE f.createur_id = :utilisateur_id
    ';

    $parametres = [
        'utilisateur_id' => $utilisateurId,
    ];

    if ($statut !== null) {
        $sql .= ' AND f.statut = :statut';
        $parametres['statut'] = $statut;
    }

    $sql .= '
        GROUP BY
            f.id,
            f.nom,
            f.description,
            f.statut,
            f.cree_le,
            f.modifie_le
        ORDER BY f.modifie_le DESC, f.id DESC
    ';

    $requete = $base->prepare($sql);
    $requete->execute($parametres);

    return $requete->fetchAll();
}

/**
 * Crée un nouveau formulaire.
 */
function creerFormulaire(
    PDO $base,
    int $utilisateurId,
    string $nom,
    string $description
): int {
    $requete = $base->prepare(
        "INSERT INTO formulaires (
            createur_id,
            nom,
            description,
            jeton_public,
            statut,
            cree_le,
            modifie_le
        ) VALUES (
            :createur_id,
            :nom,
            :description,
            :jeton_public,
            'brouillon',
            NOW(),
            NOW()
        )"
    );

    $requete->execute([
        'createur_id' => $utilisateurId,
        'nom' => $nom,
        'description' => $description,
        'jeton_public' => genererJetonPublic(),
    ]);

    return (int) $base->lastInsertId();
}

/**
 * Modifie les informations générales d'un formulaire.
 */
function modifierFormulaire(
    PDO $base,
    int $id,
    int $utilisateurId,
    string $nom,
    string $description
): bool {
    $requete = $base->prepare(
        "UPDATE formulaires
         SET nom = :nom,
             description = :description,
             modifie_le = NOW()
         WHERE id = :id
           AND createur_id = :utilisateur_id
           AND statut <> 'archive'"
    );

    $requete->execute([
        'nom' => $nom,
        'description' => $description,
        'id' => $id,
        'utilisateur_id' => $utilisateurId,
    ]);

    return $requete->rowCount() > 0;
}

/**
 * Archive un formulaire.
 */
function archiverFormulaire(
    PDO $base,
    int $id,
    int $utilisateurId
): bool {
    $requete = $base->prepare(
        "UPDATE formulaires
         SET statut = 'archive',
             modifie_le = NOW()
         WHERE id = :id
           AND createur_id = :utilisateur_id
           AND statut <> 'archive'"
    );

    $requete->execute([
        'id' => $id,
        'utilisateur_id' => $utilisateurId,
    ]);

    return $requete->rowCount() > 0;
}

/**
 * Charge les statistiques du tableau de bord.
 */
function chargerStatistiques(
    PDO $base,
    int $utilisateurId
): array {
    $requete = $base->prepare(
        "SELECT
            COUNT(DISTINCT f.id) AS total_formulaires,

            COUNT(DISTINCT CASE
                WHEN f.statut = 'publie'
                THEN f.id
            END) AS formulaires_publies,

            COUNT(DISTINCT r.id) AS total_reponses,

            COUNT(DISTINCT CASE
                WHEN r.statut = 'nouvelle'
                THEN r.id
            END) AS reponses_nouvelles

        FROM formulaires f

        LEFT JOIN reponses r
            ON r.formulaire_id = f.id

        WHERE f.createur_id = :utilisateur_id"
    );

    $requete->execute([
        'utilisateur_id' => $utilisateurId,
    ]);

    return $requete->fetch() ?: [];
}

/**
 * Charge les champs actifs d'un formulaire.
 */
function chargerChampsFormulaire(
    PDO $base,
    int $formulaireId
): array {
    $requete = $base->prepare(
        'SELECT *
         FROM formulaire_champs
         WHERE formulaire_id = :formulaire_id
           AND actif = 1
         ORDER BY ordre ASC, id ASC'
    );

    $requete->execute([
        'formulaire_id' => $formulaireId,
    ]);

    return $requete->fetchAll();
}


/**
 * Types de champs autorisés.
 */
function typesChampsFormulaire(): array
{
    return [
        'texte' => 'Texte court',
        'textarea' => 'Texte long',
        'email' => 'Adresse e-mail',
        'nombre' => 'Nombre',
        'date' => 'Date',
        'liste' => 'Liste déroulante',
        'radio' => 'Choix unique',
        'checkbox' => 'Cases à cocher',
        'oui_non' => 'Oui / Non',
    ];
}

/**
 * Vérifie les propriétés d'un champ.
 */
function validerChampFormulaire(array $champ): array
{
    $erreurs = [];
    $types = typesChampsFormulaire();

    $type = $champ['type'] ?? '';
    $libelle = trim((string) ($champ['libelle'] ?? ''));
    $description = trim((string) ($champ['description'] ?? ''));

    if (!is_string($type) || !isset($types[$type])) {
        $erreurs[] = 'Type de champ invalide.';
    }

    if ($libelle === '' || mb_strlen($libelle) > 255) {
        $erreurs[] = 'Le libellé est obligatoire et limité à 255 caractères.';
    }

    if (mb_strlen($description) > 2000) {
        $erreurs[] = 'La description est trop longue.';
    }

    $options = $champ['options'] ?? [];

    if (in_array($type, ['liste', 'radio', 'checkbox'], true)) {
        if (!is_array($options) || count($options) < 1 || count($options) > 100) {
            $erreurs[] = 'Ce champ doit posséder entre 1 et 100 options.';
        } else {
            foreach ($options as $option) {
                if (!is_string($option)
                    || trim($option) === ''
                    || mb_strlen($option) > 255
                ) {
                    $erreurs[] = 'Une option est invalide.';
                    break;
                }
            }
        }
    }

    return $erreurs;
}

/**
 * Enregistre la structure complète d'un formulaire brouillon.
 *
 * Les identifiants des champs sont régénérés à chaque sauvegarde.
 * Cette opération est réservée aux formulaires sans réponses.
 */
function enregistrerStructureFormulaire(
    PDO $base,
    int $formulaireId,
    int $utilisateurId,
    array $champs
): void {
    if (count($champs) > 100) {
        throw new InvalidArgumentException(
            'Un formulaire ne peut pas contenir plus de 100 champs.'
        );
    }

    $formulaire = chargerFormulaire(
        $base,
        $formulaireId,
        $utilisateurId
    );

    if ($formulaire === null) {
        throw new RuntimeException('Formulaire introuvable.');
    }

    if ($formulaire['statut'] !== 'brouillon') {
        throw new RuntimeException(
            'Seuls les formulaires brouillons peuvent être modifiés.'
        );
    }

    foreach ($champs as $champ) {
        if (!is_array($champ)) {
            throw new InvalidArgumentException('Champ invalide.');
        }

        $erreurs = validerChampFormulaire($champ);

        if ($erreurs) {
            throw new InvalidArgumentException(implode(' ', $erreurs));
        }
    }

    $base->beginTransaction();

    try {
        // Verrouillage du formulaire pendant la sauvegarde.
        $verrou = $base->prepare(
            'SELECT id, statut
             FROM formulaires
             WHERE id = :id
               AND createur_id = :utilisateur_id
             FOR UPDATE'
        );

        $verrou->execute([
            'id' => $formulaireId,
            'utilisateur_id' => $utilisateurId,
        ]);

        $verification = $verrou->fetch();

        if (!$verification || $verification['statut'] !== 'brouillon') {
            throw new RuntimeException(
                'Le formulaire ne peut plus être modifié.'
            );
        }

        // Suppression de l'ancienne structure.
        $suppression = $base->prepare(
            'DELETE FROM formulaire_champs
             WHERE formulaire_id = :formulaire_id'
        );

        $suppression->execute([
            'formulaire_id' => $formulaireId,
        ]);

        $insertion = $base->prepare(
            'INSERT INTO formulaire_champs (
                formulaire_id,
                type,
                libelle,
                description,
                obligatoire,
                options_json,
                ordre,
                actif
            ) VALUES (
                :formulaire_id,
                :type,
                :libelle,
                :description,
                :obligatoire,
                :options_json,
                :ordre,
                1
            )'
        );

        foreach (array_values($champs) as $ordre => $champ) {
            $options = $champ['options'] ?? [];

            $insertion->execute([
                'formulaire_id' => $formulaireId,
                'type' => $champ['type'],
                'libelle' => trim($champ['libelle']),
                'description' => trim($champ['description'] ?? ''),
                'obligatoire' => !empty($champ['obligatoire']) ? 1 : 0,
                'options_json' => $options
                    ? json_encode(
                        array_values($options),
                        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
                    )
                    : null,
                'ordre' => $ordre,
            ]);
        }

        $modification = $base->prepare(
            'UPDATE formulaires
             SET modifie_le = NOW()
             WHERE id = :id'
        );

        $modification->execute(['id' => $formulaireId]);

        $base->commit();

    } catch (Throwable $exception) {
        if ($base->inTransaction()) {
            $base->rollBack();
        }

        throw $exception;
    }
}

/**
 * Charge la structure complète d'un formulaire.
 */
function chargerStructureFormulaire(
    PDO $base,
    int $formulaireId,
    int $utilisateurId
): array {
    $formulaire = chargerFormulaire(
        $base,
        $formulaireId,
        $utilisateurId
    );

    if ($formulaire === null) {
        throw new RuntimeException('Formulaire introuvable.');
    }

    $requete = $base->prepare(
        'SELECT id, type, libelle, description,
                obligatoire, options_json, ordre
         FROM formulaire_champs
         WHERE formulaire_id = :formulaire_id
           AND actif = 1
         ORDER BY ordre ASC, id ASC'
    );

    $requete->execute([
        'formulaire_id' => $formulaireId,
    ]);

    $champs = $requete->fetchAll();

    foreach ($champs as &$champ) {
        $champ['options'] = $champ['options_json']
            ? json_decode(
                $champ['options_json'],
                true,
                512,
                JSON_THROW_ON_ERROR
            )
            : [];

        unset($champ['options_json']);

        $champ['obligatoire'] = (bool) $champ['obligatoire'];
    }

    unset($champ);

    return $champs;
}
