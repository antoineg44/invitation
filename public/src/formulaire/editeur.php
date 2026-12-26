<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/lib/initialisation.php';
require_once __DIR__ . '/../../app/lib/formulaire.php';

$id = filter_var(
    $_GET['id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if ($id === false) {
    http_response_code(404);
    exit('Formulaire introuvable.');
}

$baseFormulaires = connecterBaseFormulaires();

$formulaire = chargerFormulaire(
    $baseFormulaires,
    $id,
    $utilisateurId
);

if ($formulaire === null) {
    http_response_code(404);
    exit('Formulaire introuvable.');
}

if ($formulaire['statut'] !== 'brouillon') {
    http_response_code(403);
    exit('Ce formulaire ne peut plus être modifié dans cette version.');
}

$champs = chargerStructureFormulaire(
    $baseFormulaires,
    $id,
    $utilisateurId
);

$csrfToken = jetonCsrf();

$titrePage = 'Éditeur - ' . $formulaire['nom'];

require __DIR__ . '/../../templates/header.php';
?>

<link rel="stylesheet"
      href="../assets/css/editeur.css">

<div class="editeur">

    <header class="editeur-barre">

        <div class="editeur-identite">
            <a href="index.php" class="editeur-retour">
                ← Retour
            </a>

            <div>
                <strong><?= e($formulaire['nom']) ?></strong>
                <span>Brouillon</span>
            </div>
        </div>

        <div class="editeur-actions">

            <span id="etat-sauvegarde" role="status">
                Modifications non enregistrées
            </span>

            <button type="button"
                    id="bouton-sauvegarder"
                    class="bouton">
                Enregistrer
            </button>

        </div>

    </header>

    <div class="editeur-grille">

        <!-- BIBLIOTHEQUE DES CHAMPS -->

        <aside class="editeur-panneau bibliotheque">

            <div class="panneau-titre">
                <h2>Champs disponibles</h2>
                <p>Ajoutez des éléments à votre formulaire.</p>
            </div>

            <div class="bibliotheque-categorie">
                <span>Champs de saisie</span>

                <button type="button" class="element-disponible"
                        data-type="texte">
                    <span> T </span> Texte court
                </button>

                <button type="button" class="element-disponible"
                        data-type="textarea">
                    <span> ≡ </span> Texte long
                </button>

                <button type="button" class="element-disponible"
                        data-type="email">
                    <span> @ </span> Adresse e-mail
                </button>

                <button type="button" class="element-disponible"
                        data-type="nombre">
                    <span> # </span> Nombre
                </button>

                <button type="button" class="element-disponible"
                        data-type="date">
                    <span> ◷ </span> Date
                </button>
            </div>

            <div class="bibliotheque-categorie">
                <span>Choix et sélections</span>

                <button type="button" class="element-disponible"
                        data-type="liste">
                    <span> ▾ </span> Liste déroulante
                </button>

                <button type="button" class="element-disponible"
                        data-type="radio">
                    <span> ◉ </span> Choix unique
                </button>

                <button type="button" class="element-disponible"
                        data-type="checkbox">
                    <span> ☑ </span> Cases à cocher
                </button>

                <button type="button" class="element-disponible"
                        data-type="oui_non">
                    <span> ✓ </span> Oui / Non
                </button>
            </div>

        </aside>

        <!-- APERCU DU FORMULAIRE -->

        <main class="editeur-zone">

            <div class="apercu-formulaire">

                <div class="apercu-entete">

                    <span class="apercu-etiquette">
                        APERÇU DU FORMULAIRE
                    </span>

                    <h1><?= e($formulaire['nom']) ?></h1>

                    <?php if (!empty($formulaire['description'])): ?>
                        <p><?= e($formulaire['description']) ?></p>
                    <?php endif; ?>

                </div>

                <div id="liste-champs" class="liste-champs">

                    <div class="message-vide" id="message-vide">
                        <span>＋</span>
                        <strong>Commencez votre formulaire</strong>
                        <p>
                            Sélectionnez un champ dans la bibliothèque
                            pour l'ajouter ici.
                        </p>
                    </div>

                </div>

            </div>

        </main>

        <!-- PROPRIETES -->

        <aside class="editeur-panneau proprietes">

            <div class="panneau-titre">
                <h2>Propriétés</h2>
                <p>Configurez le champ sélectionné.</p>
            </div>

            <div id="proprietes-contenu" class="proprietes-contenu">

                <div class="proprietes-vides">
                    Sélectionnez un champ pour modifier ses propriétés.
                </div>

            </div>

        </aside>

    </div>

</div>

<script>
window.EDITEUR_FORMULAIRE = {
    id: <?= (int) $id ?>,
    csrf: <?= json_encode($csrfToken, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>,
    champs: <?= json_encode(
        $champs,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
    ) ?>
};
</script>

<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.6/Sortable.min.js"></script>

<script src="../assets/js/editeur.js"></script>

<?php require __DIR__ . '/../../templates/footer.php'; ?>
