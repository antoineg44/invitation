<?php
declare(strict_types=1);

require_once __DIR__ . '/../../lib/invitation.php';

$id = idEvenement();
$csrfToken = jetonCsrf();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifierJetonCsrf($csrfToken);
    $action = $_POST['action'] ?? '';
    if ($action !== 'participer' && $action !== 'desister') {
        http_response_code(400);
        exit('Action de participation invalide.');
    }
}
session_write_close();

try {
    $baseInvitation = connecterBaseInvitation();
    $requete = $baseInvitation->prepare(
        "SELECT nom, DATE_FORMAT(date_evenement, '%d/%m/%Y') AS date_affichee,
                DATE_FORMAT(heure_evenement, '%H:%i') AS heure_affichee, lieu
         FROM evenements WHERE id = :id"
    );
    $requete->execute(['id' => $id]);
    $evenement = $requete->fetch();
    if ($evenement === false) {
        http_response_code(404);
        exit('Événement introuvable.');
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($action === 'participer') {
            $requete = $baseInvitation->prepare(
                'INSERT INTO participants (evenement_id, utilisateur_id) VALUES (:id, :utilisateur_id)'
            );
            try {
                $requete->execute(['id' => $id, 'utilisateur_id' => $utilisateurId]);
            } catch (PDOException $exception) {
                // Une inscription déjà présente correspond au résultat demandé.
                if (($exception->errorInfo[1] ?? null) !== 1062) {
                    throw $exception;
                }
            }
        } else {
            $requete = $baseInvitation->prepare(
                'DELETE FROM participants WHERE evenement_id = :id AND utilisateur_id = :utilisateur_id'
            );
            $requete->execute(['id' => $id, 'utilisateur_id' => $utilisateurId]);
        }
        header('Location: overview.php?id=' . $id, true, 303);
        exit;
    }

    $requete = $baseInvitation->prepare(
        'SELECT utilisateur_id FROM participants WHERE evenement_id = :id ORDER BY utilisateur_id'
    );
    $requete->execute(['id' => $id]);
    $participants = $requete->fetchAll(PDO::FETCH_COLUMN);
    $participe = in_array($utilisateurId, array_map('intval', $participants), true);

    $noms = [];
    foreach (array_chunk($participants, 500) as $groupe) {
        $parametres = implode(',', array_fill(0, count($groupe), '?'));
        $requeteComptes = $pdo->prepare(
            "SELECT id, identifiant FROM utilisateurs WHERE id IN ($parametres)"
        );
        $requeteComptes->execute($groupe);
        while ($compte = $requeteComptes->fetch(PDO::FETCH_ASSOC)) {
            $noms[(int) $compte['id']] = $compte['identifiant'];
        }
    }
    if (count($noms) !== count($participants)) {
        error_log('Certains comptes des participants de l’événement ' . $id . ' sont introuvables.');
    }
} catch (Throwable $exception) {
    error_log('Erreur de gestion des participants : ' . $exception->getMessage());
    http_response_code(500);
    exit('Impossible de charger ou de modifier la participation à cet événement.');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($evenement['nom']) ?> | Invitations</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 24px;
            background: #f3f5f9;
            color: #172033;
            font-family: Arial, Helvetica, sans-serif;
        }
        main { max-width: 700px; }
        section { margin: 24px 0; padding: 20px; background: white; border-radius: 12px; }
        h1, h2 { margin-top: 0; }
        dl { display: grid; gap: 8px; margin: 0; }
        dl div { display: flex; flex-wrap: wrap; gap: 4px 8px; }
        dt { font-weight: bold; }
        dd { margin: 0; }
        .vide { color: #6b7280; }
        a { color: #172033; }
        button {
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
    </style>
</head>
<body>
    <main>
        <h1><?= e($evenement['nom']) ?></h1>
        <section>
            <dl>
                <div><dt>Date :</dt><dd><?= e($evenement['date_affichee']) ?></dd></div>
                <div><dt>Heure :</dt><dd><?= e($evenement['heure_affichee']) ?></dd></div>
                <div><dt>Lieu :</dt><dd><?= e($evenement['lieu']) ?></dd></div>
            </dl>
        </section>
        <section>
            <h2>Participants</h2>
            <p><?= $participe ? 'Vous participez à cet événement.' : 'Vous ne participez pas à cet événement.' ?></p>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="action" value="<?= $participe ? 'desister' : 'participer' ?>">
                <button type="submit"><?= $participe ? 'Je ne participe plus' : 'Je participe' ?></button>
            </form>
            <?php if (!$participants): ?>
                <p class="vide">Aucun participant pour le moment.</p>
            <?php else: ?>
                <ul>
                    <?php foreach ($participants as $participantId): ?>
                        <li><?= e($noms[(int) $participantId] ?? 'Compte indisponible') ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <p><a href="index.php">Retour aux événements</a></p>
    </main>
</body>
</html>
