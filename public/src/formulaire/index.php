<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/lib/initialisation.php';
require_once __DIR__ . '/../app/lib/formulaire.php';

try {
    $baseFormulaires = connecterBaseFormulaires();

    $statistiques = chargerStatistiques(
        $baseFormulaires,
        $utilisateurId
    );

    $formulaires = chargerFormulaires(
        $baseFormulaires,
        $utilisateurId
    );

} catch (Throwable $exception) {
    error_log(
        'Erreur de chargement du tableau de bord : '
        . $exception->getMessage()
    );

    http_response_code(500);
    exit('Impossible de charger le tableau de bord.');
}

$titrePage = 'Tableau de bord';

require __DIR__ . '/../templates/header.php';
?>

<header class="entete-page">
    <div>
        <h1>Tableau de bord</h1>
        <p>Bienvenue dans votre espace de gestion des formulaires.</p>
    </div>

    <a class="bouton" href="formulaires/creer.php">
        + Créer un formulaire
    </a>
</header>

<section class="statistiques">

    <article class="statistique">
        <span class="statistique-label">Formulaires créés</span>

        <strong class="statistique-valeur">
            <?= (int) ($statistiques['total_formulaires'] ?? 0) ?>
        </strong>

        <div class="statistique-description">
            Tous vos formulaires
        </div>
    </article>

    <article class="statistique">
        <span class="statistique-label">Formulaires publiés</span>

        <strong class="statistique-valeur">
            <?= (int) ($statistiques['formulaires_publies'] ?? 0) ?>
        </strong>

        <div class="statistique-description">
            Accessibles publiquement
        </div>
    </article>

    <article class="statistique">
        <span class="statistique-label">Réponses reçues</span>

        <strong class="statistique-valeur">
            <?= (int) ($statistiques['total_reponses'] ?? 0) ?>
        </strong>

        <div class="statistique-description">
            Toutes les soumissions
        </div>
    </article>

    <article class="statistique">
        <span class="statistique-label">Nouvelles réponses</span>

        <strong class="statistique-valeur">
            <?= (int) ($statistiques['reponses_nouvelles'] ?? 0) ?>
        </strong>

        <div class="statistique-description">
            À consulter
        </div>
    </article>

</section>

<section class="carte">

    <div class="carte-entete">
        <h2>Mes derniers formulaires</h2>

        <a href="formulaires/index.php" class="bouton bouton-secondaire">
            Voir tous les formulaires
        </a>
    </div>

    <?php if (!$formulaires): ?>

        <div class="etat-vide">
            <h3>Aucun formulaire pour le moment</h3>

            <p>
                Commencez par créer votre premier formulaire.
            </p>

            <a href="formulaires/creer.php" class="bouton">
                Créer mon premier formulaire
            </a>
        </div>

    <?php else: ?>

        <div class="tableau-conteneur">

            <table>
                <thead>
                    <tr>
                        <th>Nom du formulaire</th>
                        <th>Statut</th>
                        <th>Réponses</th>
                        <th>Dernière modification</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach (array_slice($formulaires, 0, 5) as $formulaire): ?>

                        <tr>
                            <td>
                                <strong>
                                    <?= e($formulaire['nom']) ?>
                                </strong>
                            </td>

                            <td>
                                <?php
                                $classeStatut = match ($formulaire['statut']) {
                                    'publie' => '',
                                    'brouillon' => 'badge-brouillon',
                                    default => 'badge-archive',
                                };
                                ?>

                                <span class="badge <?= $classeStatut ?>">
                                    <?= e(ucfirst($formulaire['statut'])) ?>
                                </span>
                            </td>

                            <td>
                                <?= (int) $formulaire['nombre_reponses'] ?>
                            </td>

                            <td>
                                <?= e(
                                    date(
                                        'd/m/Y à H:i',
                                        strtotime($formulaire['modifie_le'])
                                    )
                                ) ?>
                            </td>

                            <td>
                                <a href="formulaires/index.php">
                                    Consulter →
                                </a>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                </tbody>
            </table>

        </div>

    <?php endif; ?>

</section>

<?php require __DIR__ . '/../templates/footer.php'; ?>
