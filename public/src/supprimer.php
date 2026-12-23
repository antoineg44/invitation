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
    if ($evenement !== false) {
        $couleur = couleurEvenement($evenement['couleur']);
        $couleurTexte = couleurTextePourFond($couleur);
    }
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
    <link rel="stylesheet" href="style.css">
</head>
<body class="theme-evenement" style="--couleur-evenement: <?= e($couleur) ?>; --couleur-texte: <?= e($couleurTexte) ?>">
    <main class="page-secondaire">
        <a class="retour" href="index.php">← Tous les événements</a>
        <header class="hero-secondaire">
            <span class="sur-titre">Votre événement</span>
            <h1>Supprimer un événement</h1>
        </header>
        <section class="panneau">
        <p>Voulez-vous vraiment supprimer « <?= e($evenement['nom']) ?> » ?</p>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <button class="danger" type="submit">Confirmer la suppression</button>
        </form>
        <p><a href="index.php">Annuler</a></p>
        </section>
    </main>
</body>
</html>
