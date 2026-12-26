<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/lib/initialisation.php';
require_once __DIR__ . '/../../app/lib/formulaire.php';

$baseFormulaires = connecterBaseFormulaires();
$csrfToken = jetonCsrf();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifierJetonCsrf($csrfToken);

    $action = $_POST['action'] ?? '';

    if ($action !== 'archiver') {
        http_response_code(400);
        exit('Action invalide.');
    }

    $id = filter_var(
        $_POST['id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($id === false) {
        http_response_code(400);
        exit('Formulaire invalide.');
    }

    try {
        archiverFormulaire(
            $baseFormulaires,
            $id,
            $utilisateurId
        );

        header('Location: index.php?archive=ok', true, 303);
        exit;

    } catch (Throwable $exception) {
        error_log(
            'Erreur d’archivage du formulaire : '
            . $exception->getMessage()
        );

        http_response_code(500);
        exit('Impossible d’archiver ce formulaire.');
    }
}

$statut = $_GET['statut'] ?? '';

$statutsAutorises = [
    '',
    'brouillon',
    'publie',
    'archive',
];

if (!in_array($statut, $statutsAutorises, true)) {
    $statut = '';
}

try {
    $formulaires = chargerFormulaires(
        $baseFormulaires,
        $utilisateurId,
        $statut !== '' ? $statut : null
    );
} catch (Throwable $exception) {
    error_log(
        'Erreur de chargement des formulaires : '
        . $exception->getMessage()
    );

    http_response_code(500);
    exit('Impossible de charger les formulaires.');
}

$titrePage = 'Mes formulaires';

require __DIR__ . '/../../templates/header.php';
?>

<header class="entete-page">
    <div>
        <h1>Mes formulaires</h1>
        <p>Créez et gérez vos formulaires.</p>
    </div>

    <a href="creer.php" class="bouton">
        + Nouveau formulaire
    </a>
</header>

<?php if (isset($_GET['archive'])): ?>
    <div class="notification">
        Le formulaire a été archivé.
    </div>
<?php endif; ?>

<section class="carte">

    <div class="carte-entete">
        <h2>Liste des formulaires</h2>
    </div>

    <div class="filtres">
        <a href="index.php"
           class="<?= $statut === '' ? 'filtre-actif' : '' ?>">
            Tous
        </a>

        <a href="?statut=brouillon"
           class="<?= $statut === 'brouillon' ? 'filtre-actif' : '' ?>">
            Brouillons
        </a>

        <a href="?statut=publie"
           class="<?= $statut === 'publie' ? 'filtre-actif' : '' ?>">
            Publiés
        </a>

        <a href="?statut=archive"
           class="<?= $statut === 'archive' ? 'filtre-actif' : '' ?>">
            Archivés
        </a>
    </div>

    <?php if (!$formulaires): ?>

        <div class="etat-vide">
            <h3>Aucun formulaire trouvé</h3>

            <p>
                Vous n'avez pas encore créé de formulaire
                correspondant à ce filtre.
            </p>

            <?php if ($statut !== 'archive'): ?>
                <a href="creer.php" class="bouton">
                    Créer un formulaire
                </a>
            <?php endif; ?>
        </div>

    <?php else: ?>

        <div class="tableau-conteneur">

            <table>
                <thead>
                    <tr>
                        <th>Nom</th>
                        <th>Statut</th>
                        <th>Réponses</th>
                        <th>Création</th>
                        <th>Modification</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($formulaires as $formulaire): ?>

                        <?php
                        $classeStatut = match ($formulaire['statut']) {
                            'publie' => '',
                            'brouillon' => 'badge-brouillon',
                            default => 'badge-archive',
                        };

                        $libelleStatut = match ($formulaire['statut']) {
                            'publie' => 'Publié',
                            'brouillon' => 'Brouillon',
                            'archive' => 'Archivé',
                            default => 'Inconnu',
                        };
                        ?>

                        <tr>

                            <td>
                                <strong>
                                    <?= e($formulaire['nom']) ?>
                                </strong>

                                <?php if ($formulaire['description']): ?>
                                    <small class="description-tableau">
                                        <?= e($formulaire['description']) ?>
                                    </small>
                                <?php endif; ?>
                            </td>

                            <td>
                                <span class="badge <?= $classeStatut ?>">
                                    <?= e($libelleStatut) ?>
                                </span>
                            </td>

                            <td>
                                <?= (int) $formulaire['nombre_reponses'] ?>
                            </td>

                            <td>
                                <?= e(date(
                                    'd/m/Y',
                                    strtotime($formulaire['cree_le'])
                                )) ?>
                            </td>

                            <td>
                                <?= e(date(
                                    'd/m/Y à H:i',
                                    strtotime($formulaire['modifie_le'])
                                )) ?>
                            </td>

                            <td>
                                <div class="actions-tableau">

                                    <?php if ($formulaire['statut'] !== 'archive'): ?>

                                        <a href="modifier.php?id=<?= (int) $formulaire['id'] ?>">
                                            Modifier
                                        </a>

                                        <form method="post"
                                              onsubmit="return confirm('Archiver ce formulaire ?');">

                                            <input type="hidden"
                                                   name="csrf_token"
                                                   value="<?= e($csrfToken) ?>">

                                            <input type="hidden"
                                                   name="action"
                                                   value="archiver">

                                            <input type="hidden"
                                                   name="id"
                                                   value="<?= (int) $formulaire['id'] ?>">

                                            <button type="submit" class="lien-action">
                                                Archiver
                                            </button>

                                        </form>

                                    <?php else: ?>

                                        <span class="texte-secondaire">
                                            Archivé
                                        </span>

                                    <?php endif; ?>

                                </div>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>
            </table>

        </div>

    <?php endif; ?>

</section>

<?php require __DIR__ . '/../../templates/footer.php'; ?>
