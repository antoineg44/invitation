<?php
declare(strict_types=1);

require_once __DIR__ . '/../../lib/invitation.php';

$csrfToken = $_SESSION['csrf_token'] ?? '';
if (!is_string($csrfToken) || $csrfToken === '') {
    $csrfToken = bin2hex(random_bytes(32));
    $_SESSION['csrf_token'] = $csrfToken;
}

$nom = '';
$date = '';
$heure = '';
$lieu = '';
$erreurs = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tokenEnvoye = $_POST['csrf_token'] ?? '';
    if (!is_string($tokenEnvoye) || !hash_equals($csrfToken, $tokenEnvoye)) {
        http_response_code(403);
        exit('Le formulaire a expiré. Veuillez réessayer.');
    }

    $nom = is_string($_POST['nom'] ?? null) ? trim($_POST['nom']) : '';
    $date = is_string($_POST['date'] ?? null) ? $_POST['date'] : '';
    $heure = is_string($_POST['heure'] ?? null) ? $_POST['heure'] : '';
    $lieu = is_string($_POST['lieu'] ?? null) ? trim($_POST['lieu']) : '';

    if (preg_match('/\A.{1,255}\z/us', $nom) !== 1) {
        $erreurs[] = 'Le nom doit contenir entre 1 et 255 caractères.';
    }
    $dateValide = preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $date) === 1
        ? DateTimeImmutable::createFromFormat('!Y-m-d', $date)
        : false;
    if (!$dateValide || $dateValide->format('Y-m-d') !== $date || $date < '1000-01-01') {
        $erreurs[] = 'Veuillez saisir une date valide à partir du 01/01/1000.';
    }
    if (preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/', $heure) !== 1) {
        $erreurs[] = 'Veuillez saisir une heure valide.';
    }
    if (preg_match('/\A.{1,255}\z/us', $lieu) !== 1) {
        $erreurs[] = 'Le lieu doit contenir entre 1 et 255 caractères.';
    }

    if (!$erreurs) {
        try {
            $baseInvitation = connecterBaseInvitation();
            $requete = $baseInvitation->prepare(
                'INSERT INTO evenements (nom, date_evenement, heure_evenement, lieu)
                 VALUES (:nom, :date_evenement, :heure_evenement, :lieu)'
            );
            $requete->execute([
                'nom' => $nom,
                'date_evenement' => $date,
                'heure_evenement' => $heure,
                'lieu' => $lieu,
            ]);
        } catch (Throwable $exception) {
            error_log('Erreur de création d’un événement : ' . $exception->getMessage());
            http_response_code(500);
            $erreurs[] = 'Impossible d’ajouter l’événement. Veuillez réessayer.';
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
    <title>Ajouter un événement | Invitations</title>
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
        .erreurs { padding: 12px 32px; background: #fef2f2; color: #991b1b; border-radius: 8px; }
        a { color: #172033; }
    </style>
</head>
<body>
    <main>
        <h1>Ajouter un événement</h1>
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
                <input type="time" name="heure" required value="<?= e($heure) ?>">
            </label>
            <label>Lieu
                <input type="text" name="lieu" maxlength="255" required value="<?= e($lieu) ?>">
            </label>
            <button type="submit">Ajouter</button>
        </form>
        <p><a href="index.php">Retour aux événements</a></p>
    </main>
</body>
</html>
