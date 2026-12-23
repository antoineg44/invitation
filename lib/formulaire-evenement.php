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
    $latitude = $evenement['latitude'] === null ? '' : (string) $evenement['latitude'];
    $longitude = $evenement['longitude'] === null ? '' : (string) $evenement['longitude'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nom = is_string($_POST['nom'] ?? null) ? trim($_POST['nom']) : '';
    $date = is_string($_POST['date'] ?? null) ? $_POST['date'] : '';
    $heure = is_string($_POST['heure'] ?? null) ? $_POST['heure'] : '';
    $lieu = is_string($_POST['lieu'] ?? null) ? trim($_POST['lieu']) : '';
    $latitudeBrute = $_POST['latitude'] ?? '';
    $longitudeBrute = $_POST['longitude'] ?? '';
    $latitude = is_string($latitudeBrute) ? trim($latitudeBrute) : '';
    $longitude = is_string($longitudeBrute) ? trim($longitudeBrute) : '';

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
                   heure_evenement = :heure_evenement, lieu = :lieu,
                   latitude = :latitude, longitude = :longitude
                   WHERE id = :id AND createur_id = :createur_id'
                : 'INSERT INTO evenements (nom, date_evenement, heure_evenement, lieu, latitude, longitude, createur_id)
                   VALUES (:nom, :date_evenement, :heure_evenement, :lieu, :latitude, :longitude, :createur_id)';
            $requete = $baseInvitation->prepare($sql);
            $parametres = [
                'nom' => $nom,
                'date_evenement' => $date,
                'heure_evenement' => $heure,
                'lieu' => $lieu,
                'latitude' => $coordonnees[0],
                'longitude' => $coordonnees[1],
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
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 24px;
            background: #f3f5f9;
            color: #172033;
            font-family: Arial, Helvetica, sans-serif;
        }
        main { max-width: 600px; }
        form { display: grid; gap: 16px; }
        label { display: grid; gap: 6px; font-weight: bold; }
        input {
            width: 100%;
            padding: 10px;
            border: 1px solid #d9deea;
            border-radius: 8px;
            font: inherit;
        }
        button {
            justify-self: start;
            padding: 11px 15px;
            border: 0;
            border-radius: 8px;
            background: #172033;
            color: white;
            font: inherit;
            font-weight: bold;
            cursor: pointer;
        }
        button:hover { background: #334155; }
        #carte { height: 300px; border-radius: 8px; }
        .coordonnees { display: grid; gap: 12px; }
        .aide { color: #6b7280; font-size: 14px; }
        .erreurs { padding: 12px 32px; background: #fef2f2; color: #991b1b; border-radius: 8px; }
        a { color: #172033; }
    </style>
</head>
<body>
    <main>
        <h1><?= e($titre) ?></h1>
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
        <p><a href="index.php">Retour aux événements</a></p>
    </main>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
            integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin="anonymous"></script>
    <script src="carte-evenement.js"></script>
</body>
</html>
