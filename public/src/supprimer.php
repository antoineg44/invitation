<?php
declare(strict_types=1);

require_once __DIR__ . '/../../lib/invitation.php';

$id = idEvenement();
$csrfToken = jetonCsrf();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifierJetonCsrf($csrfToken);
}

try {
    $baseInvitation = connecterBaseInvitation();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $requete = $baseInvitation->prepare(
            'DELETE FROM evenements WHERE id = :id AND createur_id = :createur_id'
        );
        $requete->execute(['id' => $id, 'createur_id' => $utilisateurId]);
        if ($requete->rowCount() === 0) {
            http_response_code(404);
            exit('Événement introuvable.');
        }
        header('Location: index.php', true, 303);
        exit;
    }
    $evenement = chargerEvenement($baseInvitation, $id, $utilisateurId);
} catch (Throwable $exception) {
    error_log('Erreur de suppression d’un événement : ' . $exception->getMessage());
    http_response_code(500);
    exit('Impossible de supprimer l’événement. Veuillez réessayer.');
}

if ($evenement === false) {
    http_response_code(404);
    exit('Événement introuvable.');
}
session_write_close();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Supprimer un événement | Invitations</title>
    <style>
        body {
            margin: 0;
            padding: 24px;
            background: #f3f5f9;
            color: #172033;
            font-family: Arial, Helvetica, sans-serif;
        }
        button {
            padding: 11px 15px;
            border: 0;
            border-radius: 8px;
            background: #b91c1c;
            color: white;
            font: inherit;
            font-weight: bold;
            cursor: pointer;
        }
        button:hover { background: #991b1b; }
        a { color: #172033; }
    </style>
</head>
<body>
    <main>
        <h1>Supprimer un événement</h1>
        <p>Voulez-vous vraiment supprimer « <?= e($evenement['nom']) ?> » ?</p>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <button type="submit">Confirmer la suppression</button>
        </form>
        <p><a href="index.php">Annuler</a></p>
    </main>
</body>
</html>
