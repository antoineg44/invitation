<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/lib/initialisation.php';
require_once __DIR__ . '/../../app/lib/formulaire.php';

$baseFormulaires = connecterBaseFormulaires();
$csrfToken = jetonCsrf();

$erreurs = [];
$nom = '';
$description = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifierJetonCsrf($csrfToken);

    $nomPost = $_POST['nom'] ?? '';
    $descriptionPost = $_POST['description'] ?? '';

    $nom = is_string($nomPost) ? trim($nomPost) : '';
    $description = is_string($descriptionPost)
        ? trim($descriptionPost)
        : '';

    if ($nom === '') {
        $erreurs[] = 'Le nom du formulaire est obligatoire.';
    } elseif (mb_strlen($nom) > 150) {
        $erreurs[] = 'Le nom ne doit pas dépasser 150 caractères.';
    }

    if (mb_strlen($description) > 2000) {
        $erreurs[] = 'La description ne doit pas dépasser 2000 caractères.';
    }

    if (!$erreurs) {
        try {
            $id = creerFormulaire(
                $baseFormulaires,
                $utilisateurId,
                $nom,
                $description
            );

            header(
                'Location: editeur.php?id=' . $id,
                true,
                303
            );

            exit;

        } catch (Throwable $exception) {
            error_log(
                'Erreur de création du formulaire : '
                . $exception->getMessage()
            );

            $erreurs[] = 'Impossible de créer le formulaire.';
        }
    }
}

$titrePage = 'Créer un formulaire';

require __DIR__ . '/../../templates/header.php';
?>

<header class="entete-page">
    <div>
        <h1>Créer un formulaire</h1>
        <p>Commencez par définir les informations générales.</p>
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
                placeholder="Exemple : Inscription à un événement"
                required
                autofocus
            >

            <small>
                Choisissez un nom facilement identifiable.
            </small>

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
                placeholder="Présentez brièvement votre formulaire..."
            ><?= e($description) ?></textarea>

            <small>
                Cette description pourra être affichée aux personnes
                qui rempliront le formulaire.
            </small>

        </div>

        <div class="actions-formulaire">

            <a href="index.php" class="bouton bouton-secondaire">
                Annuler
            </a>

            <button type="submit" class="bouton">
                Créer et continuer →
            </button>

        </div>

    </form>

</section>

<?php require __DIR__ . '/../../templates/footer.php'; ?>
