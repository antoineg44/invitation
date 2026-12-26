<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/lib/initialisation.php';
require_once __DIR__ . '/../../app/lib/formulaire.php';

$baseFormulaires = connecterBaseFormulaires();
$csrfToken = jetonCsrf();

$id = filter_var(
    $_GET['id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if ($id === false) {
    http_response_code(404);
    exit('Formulaire introuvable.');
}

$formulaire = chargerFormulaire(
    $baseFormulaires,
    $id,
    $utilisateurId
);

if ($formulaire === null) {
    http_response_code(404);
    exit('Formulaire introuvable.');
}

if ($formulaire['statut'] === 'archive') {
    http_response_code(403);
    exit('Ce formulaire est archivé.');
}

$erreurs = [];

$nom = $formulaire['nom'];
$description = $formulaire['description'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifierJetonCsrf($csrfToken);

    $nomPost = $_POST['nom'] ?? '';
    $descriptionPost = $_POST['description'] ?? '';

    $nom = is_string($nomPost) ? trim($nomPost) : '';
    $description = is_string($descriptionPost)
        ? trim($descriptionPost)
        : '';

    if ($nom === '') {
        $erreurs[] = 'Le nom est obligatoire.';
    } elseif (mb_strlen($nom) > 150) {
        $erreurs[] = 'Le nom ne doit pas dépasser 150 caractères.';
    }

    if (mb_strlen($description) > 2000) {
        $erreurs[] = 'La description est trop longue.';
    }

    if (!$erreurs) {
        try {
            $modifie = modifierFormulaire(
                $baseFormulaires,
                $id,
                $utilisateurId,
                $nom,
                $description
            );

            if (!$modifie) {
                $erreurs[] = 'Aucune modification effectuée ou formulaire indisponible.';
            } else {
                header(
                    'Location: index.php?modification=ok',
                    true,
                    303
                );
                exit;
            }

        } catch (Throwable $exception) {
            error_log(
                'Erreur de modification du formulaire : '
                . $exception->getMessage()
            );

            $erreurs[] = 'Impossible de modifier le formulaire.';
        }
    }
}

$titrePage = 'Modifier un formulaire';

require __DIR__ . '/../../templates/header.php';
?>

<header class="entete-page">
    <div>
        <h1>Modifier le formulaire</h1>
        <p>Modifiez les informations générales.</p>
    </div>

    <a href="index.php" class="bouton bouton-secondaire">
        Retour
    </a>
</header>

<section class="carte formulaire-creation">

    <div class="carte-entete">
        <h2>Informations générales</h2>
    </div>

    <?php if ($erreurs): ?>
        <div class="erreurs" role="alert">
            <?php foreach ($erreurs as $erreur): ?>
                <p><?= e($erreur) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post">

        <input type="hidden"
               name="csrf_token"
               value="<?= e($csrfToken) ?>">

        <div class="champ-formulaire">

            <label for="nom">
                Nom du formulaire
                <span class="obligatoire">*</span>
            </label>

            <input
                type="text"
                id="nom"
                name="nom"
                maxlength="150"
                value="<?= e($nom) ?>"
                required
            >

        </div>

        <div class="champ-formulaire">

            <label for="description">
                Description
            </label>

            <textarea
                id="description"
                name="description"
                rows="5"
                maxlength="2000"
            ><?= e($description) ?></textarea>

        </div>

        <div class="actions-formulaire">

            <a href="index.php" class="bouton bouton-secondaire">
                Annuler
            </a>

            <button type="submit" class="bouton">
                Enregistrer les modifications
            </button>

        </div>

    </form>

</section>

<?php require __DIR__ . '/../../templates/footer.php'; ?>
