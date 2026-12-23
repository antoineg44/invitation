<?php
declare(strict_types=1);

require_once __DIR__ . '/invitation.php';
require_once __DIR__ . '/coordonnees.php';

$csrfToken = jetonCsrf();
$id = $modification ? idEvenement() : null;
$titre = $modification ? 'Modifier un événement' : 'Ajouter un événement';
$libelleBouton = $modification ? 'Enregistrer' : 'Ajouter';

$nom = '';
$date = '';
$heure = '';
$lieu = '';
$descriptionHtml = '';
$couleur = '#183f31';
$rubriques = [
    'afficher_messages' => 'Messages',
    'afficher_plats' => 'Plats et boissons',
    'afficher_jeux' => 'Jeux extérieurs',
    'afficher_materiel' => 'Matériel',
];
$affichages = array_fill_keys(array_keys($rubriques), true);
$latitude = '';
$longitude = '';
$erreurs = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifierJetonCsrf($csrfToken);
}

if ($modification) {
    try {
        $baseInvitation = connecterBaseInvitation();
        $evenement = chargerEvenement($baseInvitation, $id, $utilisateurId);
        if ($evenement !== false) {
            $couleur = couleurEvenement($evenement['couleur']);
            $couleurTheme = $couleur;
            $couleurTexteTheme = couleurTextePourFond($couleurTheme);
        }
    } catch (Throwable $exception) {
        error_log('Erreur de chargement d’un événement : ' . $exception->getMessage());
        http_response_code(500);
        exit('Impossible de charger l’événement.');
    }
    if ($evenement === false) {
        http_response_code(404);
        exit('Événement introuvable.');
    }
    $nom = $evenement['nom'];
    $date = $evenement['date_evenement'];
    $heure = $evenement['heure_evenement'];
    $lieu = $evenement['lieu'];
    $descriptionHtml = $evenement['description_html'] ?? '';
    foreach ($rubriques as $champ => $libelle) {
        $affichages[$champ] = (int) $evenement[$champ] === 1;
    }
    $latitude = $evenement['latitude'] === null ? '' : (string) $evenement['latitude'];
    $longitude = $evenement['longitude'] === null ? '' : (string) $evenement['longitude'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nom = is_string($_POST['nom'] ?? null) ? trim($_POST['nom']) : '';
    $date = is_string($_POST['date'] ?? null) ? $_POST['date'] : '';
    $heure = is_string($_POST['heure'] ?? null) ? $_POST['heure'] : '';
    $lieu = is_string($_POST['lieu'] ?? null) ? trim($_POST['lieu']) : '';
    $descriptionHtmlBrute = $_POST['description_html'] ?? '';
    $descriptionHtml = is_string($descriptionHtmlBrute) ? $descriptionHtmlBrute : '';
    $couleur = is_string($_POST['couleur'] ?? null) ? trim($_POST['couleur']) : '';
    $latitudeBrute = $_POST['latitude'] ?? '';
    $longitudeBrute = $_POST['longitude'] ?? '';
    $latitude = is_string($latitudeBrute) ? trim($latitudeBrute) : '';
    $longitude = is_string($longitudeBrute) ? trim($longitudeBrute) : '';

    foreach ($rubriques as $champ => $libelle) {
        $affichages[$champ] = array_key_exists($champ, $_POST);
        if ($affichages[$champ] && $_POST[$champ] !== '1') {
            $erreurs[] = 'Le réglage de la rubrique « ' . $libelle . ' » est invalide.';
        }
    }

    if (preg_match('/\A.{1,255}\z/us', $nom) !== 1) {
        $erreurs[] = 'Le nom doit contenir entre 1 et 255 caractères.';
    }
    $dateValide = preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $date) === 1
        ? DateTimeImmutable::createFromFormat('!Y-m-d', $date)
        : false;
    if (!$dateValide || $dateValide->format('Y-m-d') !== $date || $date < '1000-01-01') {
        $erreurs[] = 'Veuillez saisir une date valide à partir du 01/01/1000.';
    }
    if (preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?\z/', $heure) !== 1) {
        $erreurs[] = 'Veuillez saisir une heure valide.';
    }
    if (preg_match('/\A.{1,255}\z/us', $lieu) !== 1) {
        $erreurs[] = 'Le lieu doit contenir entre 1 et 255 caractères.';
    }
    if (!is_string($descriptionHtmlBrute) || strlen($descriptionHtml) > 65535
        || preg_match('//u', $descriptionHtml) !== 1) {
        $erreurs[] = 'La description HTML doit être un texte valide de 65 535 octets maximum.';
    }
    if (!estCouleurHex($couleur)) {
        $erreurs[] = 'Saisissez une couleur hexadécimale valide, par exemple #eeffee.';
    } else {
        $couleur = strtolower($couleur);
    }
    $coordonnees = is_string($latitudeBrute) && is_string($longitudeBrute)
        ? analyserCoordonnees($latitude, $longitude)
        : false;
    if ($coordonnees === false) {
        $erreurs[] = 'Saisissez les deux coordonnées valides : latitude entre -90 et 90, '
            . 'longitude entre -180 et 180, avec au plus 7 décimales.';
    }

    if (!$erreurs) {
        try {
            if (!$modification) {
                $baseInvitation = connecterBaseInvitation();
            }
            $sql = $modification
                ? 'UPDATE evenements SET nom = :nom, date_evenement = :date_evenement,
                   heure_evenement = :heure_evenement, lieu = :lieu, description_html = :description_html, couleur = :couleur,
                   latitude = :latitude, longitude = :longitude, afficher_messages = :afficher_messages,
                   afficher_plats = :afficher_plats, afficher_jeux = :afficher_jeux, afficher_materiel = :afficher_materiel
                   WHERE id = :id AND createur_id = :createur_id'
                : 'INSERT INTO evenements (nom, date_evenement, heure_evenement, lieu, description_html, couleur, latitude, longitude,
                   afficher_messages, afficher_plats, afficher_jeux, afficher_materiel, createur_id)
                   VALUES (:nom, :date_evenement, :heure_evenement, :lieu, :description_html, :couleur, :latitude, :longitude,
                   :afficher_messages, :afficher_plats, :afficher_jeux, :afficher_materiel, :createur_id)';
            $requete = $baseInvitation->prepare($sql);
            $parametres = [
                'nom' => $nom,
                'date_evenement' => $date,
                'heure_evenement' => $heure,
                'lieu' => $lieu,
                'description_html' => $descriptionHtml,
                'couleur' => $couleur,
                'latitude' => $coordonnees[0],
                'longitude' => $coordonnees[1],
                'afficher_messages' => (int) $affichages['afficher_messages'],
                'afficher_plats' => (int) $affichages['afficher_plats'],
                'afficher_jeux' => (int) $affichages['afficher_jeux'],
                'afficher_materiel' => (int) $affichages['afficher_materiel'],
                'createur_id' => $utilisateurId,
            ];
            if ($modification) {
                $parametres['id'] = $id;
            }
            $requete->execute($parametres);
            if ($modification && $requete->rowCount() === 0
                && chargerEvenement($baseInvitation, $id, $utilisateurId) === false) {
                http_response_code(404);
                exit('Événement introuvable.');
            }
        } catch (Throwable $exception) {
            error_log('Erreur d’enregistrement d’un événement : ' . $exception->getMessage());
            http_response_code(500);
            $erreurs[] = 'Impossible d’enregistrer l’événement. Veuillez réessayer.';
        }

        if (!$erreurs) {
            header('Location: index.php', true, 303);
            exit;
        }
    } else {
        http_response_code(422);
    }
}

session_write_close();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titre) ?> | Invitations</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
          integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="anonymous">
    <link rel="stylesheet" href="style.css">
</head>
<body<?php if ($modification): ?> class="theme-evenement" style="--couleur-evenement: <?= e($couleurTheme) ?>; --couleur-texte: <?= e($couleurTexteTheme) ?>"<?php endif; ?>>
    <main class="page-secondaire">
        <a class="retour" href="index.php">← Tous les événements</a>
        <header class="hero-secondaire">
            <span class="sur-titre">Les moments à partager</span>
            <h1><?= e($titre) ?></h1>
        </header>
        <section class="panneau">
        <?php if ($erreurs): ?>
            <ul class="erreurs" role="alert">
                <?php foreach ($erreurs as $erreur): ?>
                    <li><?= e($erreur) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <label>Nom
                <input type="text" name="nom" maxlength="255" required value="<?= e($nom) ?>">
            </label>
            <label>Date
                <input type="date" name="date" min="1000-01-01" max="9999-12-31" required value="<?= e($date) ?>">
            </label>
            <label>Heure
                <input type="time" name="heure" step="1" required value="<?= e($heure) ?>">
            </label>
            <label>Lieu
                <input type="text" name="lieu" maxlength="255" required value="<?= e($lieu) ?>">
            </label>
            <label>Couleur de l’événement (format #rrggbb)
                <input id="couleur" type="text" name="couleur" pattern="#[0-9a-fA-F]{6}"
                       maxlength="7" required value="<?= e($couleur) ?>" placeholder="#eeffee">
            </label>
            <label id="selecteur-couleur-label" hidden>Choisir une couleur
                <input id="selecteur-couleur" type="color" value="<?= e(estCouleurHex($couleur) ? $couleur : '#183f31') ?>">
            </label>
            <label>Description HTML (facultative)
                <textarea name="description_html" rows="8"><?= e($descriptionHtml) ?></textarea>
            </label>
            <p class="aide">La description s’affiche dans un cadre isolé : scripts, formulaires, ressources et liens externes sont désactivés.</p>
            <fieldset class="rubriques">
                <legend>Rubriques de l’événement</legend>
                <p class="aide">Les rubriques désactivées ne sont pas accessibles, mais leurs données sont conservées.</p>
                <?php foreach ($rubriques as $champ => $libelle): ?>
                    <label>
                        <input type="checkbox" name="<?= e($champ) ?>" value="1"<?= $affichages[$champ] ? ' checked' : '' ?>>
                        <?= e($libelle) ?>
                    </label>
                <?php endforeach; ?>
            </fieldset>
            <fieldset class="coordonnees">
                <legend>Coordonnées GPS (facultatives)</legend>
                <p class="aide">Cliquez sur la carte ou saisissez les deux coordonnées en degrés décimaux.</p>
                <div id="carte" aria-label="Carte pour choisir les coordonnées GPS"></div>
                <p id="carte-etat" class="aide" role="status">Carte indisponible : vous pouvez saisir les coordonnées manuellement.</p>
                <label>Latitude (-90 à 90)
                    <input id="latitude" type="text" name="latitude" inputmode="decimal" value="<?= e($latitude) ?>">
                </label>
                <label>Longitude (-180 à 180)
                    <input id="longitude" type="text" name="longitude" inputmode="decimal" value="<?= e($longitude) ?>">
                </label>
                <button id="effacer-coordonnees" type="button" hidden>Effacer les coordonnées</button>
            </fieldset>
            <button type="submit"><?= e($libelleBouton) ?></button>
        </form>
        </section>
    </main>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
            integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin="anonymous"></script>
    <script src="carte-evenement.js"></script>
    <script>
        const champCouleur = document.getElementById('couleur');
        const selecteurCouleur = document.getElementById('selecteur-couleur');
        if (selecteurCouleur.type === 'color') {
            document.getElementById('selecteur-couleur-label').hidden = false;
            selecteurCouleur.addEventListener('input', () => {
                champCouleur.value = selecteurCouleur.value;
            });
            champCouleur.addEventListener('input', () => {
                if (/^#[0-9a-f]{6}$/i.test(champCouleur.value)) {
                    selecteurCouleur.value = champCouleur.value;
                }
            });
        }
    </script>
</body>
</html>
