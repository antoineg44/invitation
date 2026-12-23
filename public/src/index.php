<?php
declare(strict_types=1);

require_once __DIR__ . '/../../lib/invitation.php';

session_write_close();

try {
    $baseInvitation = connecterBaseInvitation();
    $evenements = $baseInvitation->query(
        "SELECT id, createur_id, nom, couleur, latitude, longitude, DATE_FORMAT(date_evenement, '%d/%m/%Y') AS date_affichee,
                DATE_FORMAT(heure_evenement, '%H:%i') AS heure_affichee, lieu
         FROM evenements
         ORDER BY date_evenement, heure_evenement, id"
    )->fetchAll();
    foreach ($evenements as &$evenement) {
        $evenement['couleur'] = couleurEvenement($evenement['couleur']);
    }
    unset($evenement);
    $nomsOrganisateurs = chargerNomsUtilisateurs($pdo, array_column($evenements, 'createur_id'));
} catch (Throwable $exception) {
    error_log('Erreur de chargement des événements : ' . $exception->getMessage());
    http_response_code(500);
    exit('Impossible de charger les événements.');
}

?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Événements | Invitations</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <main class="page-secondaire">
        <header class="hero-secondaire">
            <span class="sur-titre">Les moments à partager</span>
            <h1>Événements</h1>
            <p>Retrouvez tous les événements et préparez les prochains moments ensemble.</p>
        </header>
        <p><a class="bouton-principal" href="ajouter.php">Ajouter un événement</a></p>
        <?php if (!$evenements): ?>
            <p class="vide">Aucun événement pour le moment.</p>
        <?php else: ?>
            <div class="liste-evenements">
                <?php foreach ($evenements as $evenement): ?>
                    <article class="element evenement" style="--couleur-evenement: <?= e($evenement['couleur']) ?>">
                        <h2><a href="overview.php?id=<?= (int) $evenement['id'] ?>"><?= e($evenement['nom']) ?></a></h2>
                        <dl>
                            <div><dt>Date :</dt><dd><?= e($evenement['date_affichee']) ?></dd></div>
                            <div><dt>Heure :</dt><dd><?= e($evenement['heure_affichee']) ?></dd></div>
                            <div><dt>Lieu :</dt><dd><?= e($evenement['lieu']) ?></dd></div>
                            <?php if ($evenement['latitude'] !== null && $evenement['longitude'] !== null): ?>
                                <div><dt>GPS :</dt><dd><?= e((string) $evenement['latitude']) ?>, <?= e((string) $evenement['longitude']) ?></dd></div>
                            <?php endif; ?>
                            <div><dt>Organisateur :</dt><dd><?= e($nomsOrganisateurs[(int) $evenement['createur_id']] ?? 'Compte indisponible') ?></dd></div>
                        </dl>
                        <?php if ((int) $evenement['createur_id'] === $utilisateurId): ?>
                            <div class="actions">
                                <a href="modifier.php?id=<?= (int) $evenement['id'] ?>">Modifier</a>
                                <a class="supprimer" href="supprimer.php?id=<?= (int) $evenement['id'] ?>">Supprimer</a>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>
</body>
</html>
