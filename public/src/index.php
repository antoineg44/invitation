<?php
declare(strict_types=1);

$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

if (!isset($_SESSION['utilisateur_id'])) {
    header('Location: ../connexion.php');
    exit;
}

require_once '/var/www/compte/config/database.php';
require_once '/var/www/compte/config/services.php';

try {
    $autorise = utilisateurAAccesService(
        $pdo,
        (int) $_SESSION['utilisateur_id'],
        'invitation'
    );
} catch (Throwable $exception) {
    error_log('Erreur de vérification des droits invitation : ' . $exception->getMessage());
    http_response_code(500);
    exit('Impossible de vérifier vos autorisations.');
}

if (!$autorise) {
    http_response_code(403);
    exit('Accès non autorisé.');
}

session_write_close();

try {
    $cheminConfiguration = '/etc/invitation/database.php';
    if (!is_readable($cheminConfiguration)) {
        throw new RuntimeException('Configuration de la base invitation inaccessible.');
    }

    $configuration = require $cheminConfiguration;
    $baseInvitation = new PDO(
        $configuration['dsn'],
        $configuration['utilisateur'],
        $configuration['mot_de_passe'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
    $evenements = $baseInvitation->query(
        "SELECT nom, DATE_FORMAT(date_evenement, '%d/%m/%Y') AS date_affichee,
                DATE_FORMAT(heure_evenement, '%H:%i') AS heure_affichee, lieu
         FROM evenements
         ORDER BY date_evenement, heure_evenement, id"
    )->fetchAll();
} catch (Throwable $exception) {
    error_log('Erreur de chargement des événements : ' . $exception->getMessage());
    http_response_code(500);
    exit('Impossible de charger les événements.');
}

function e(string $valeur): string
{
    return htmlspecialchars($valeur, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Événements | Invitations</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 24px;
            background: #f3f5f9;
            color: #172033;
            font-family: Arial, Helvetica, sans-serif;
        }
        h1 { margin: 0 0 24px; }
        .liste { display: grid; gap: 16px; }
        article {
            padding: 20px;
            background: white;
            border-radius: 12px;
        }
        h2 { margin: 0 0 16px; font-size: 20px; }
        dl { display: grid; gap: 8px; margin: 0; }
        dl div { display: flex; flex-wrap: wrap; gap: 4px 8px; }
        dt { font-weight: bold; }
        dd { margin: 0; }
        .vide { color: #6b7280; }
    </style>
</head>
<body>
    <main>
        <h1>Événements</h1>
        <?php if (!$evenements): ?>
            <p class="vide">Aucun événement pour le moment.</p>
        <?php else: ?>
            <div class="liste">
                <?php foreach ($evenements as $evenement): ?>
                    <article>
                        <h2><?= e($evenement['nom']) ?></h2>
                        <dl>
                            <div><dt>Date :</dt><dd><?= e($evenement['date_affichee']) ?></dd></div>
                            <div><dt>Heure :</dt><dd><?= e($evenement['heure_affichee']) ?></dd></div>
                            <div><dt>Lieu :</dt><dd><?= e($evenement['lieu']) ?></dd></div>
                        </dl>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>
</body>
</html>
