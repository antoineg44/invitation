<?php
declare(strict_types=1);

require_once __DIR__ . '/../../lib/invitation.php';

session_write_close();

try {
    $baseInvitation = connecterBaseInvitation();
    $evenements = $baseInvitation->query(
        "SELECT id, createur_id, nom, latitude, longitude, DATE_FORMAT(date_evenement, '%d/%m/%Y') AS date_affichee,
                DATE_FORMAT(heure_evenement, '%H:%i') AS heure_affichee, lieu
         FROM evenements
         ORDER BY date_evenement, heure_evenement, id"
    )->fetchAll();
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
            position: relative;
            padding: 20px;
            background: white;
            border-radius: 12px;
        }
        h2 { margin: 0 0 16px; font-size: 20px; }
        h2 a { color: inherit; text-decoration: none; }
        h2 a:hover { text-decoration: underline; }
        h2 a::after { content: ''; position: absolute; inset: 0; }
        dl { display: grid; gap: 8px; margin: 0; }
        dl div { display: flex; flex-wrap: wrap; gap: 4px 8px; }
        dt { font-weight: bold; }
        dd { margin: 0; }
        .vide { color: #6b7280; }
        .bouton {
            display: inline-block;
            margin-bottom: 24px;
            padding: 11px 15px;
            border-radius: 8px;
            background: #172033;
            color: white;
            font-weight: bold;
            text-decoration: none;
        }
        .bouton:hover { background: #334155; }
        .actions { position: relative; z-index: 1; display: flex; flex-wrap: wrap; gap: 16px; margin-top: 16px; }
        .actions a { color: #172033; }
        .actions .supprimer { color: #b91c1c; }
    </style>
</head>
<body>
    <main>
        <h1>Événements</h1>
        <a class="bouton" href="ajouter.php">Ajouter un événement</a>
        <?php if (!$evenements): ?>
            <p class="vide">Aucun événement pour le moment.</p>
        <?php else: ?>
            <div class="liste">
                <?php foreach ($evenements as $evenement): ?>
                    <article>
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
