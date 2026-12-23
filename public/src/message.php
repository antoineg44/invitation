<?php
declare(strict_types=1);

require_once __DIR__ . '/../../lib/invitation.php';

$id = idEvenement();
$csrfToken = jetonCsrf();
$action = '';
$messageId = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifierJetonCsrf($csrfToken);
    $action = $_POST['action'] ?? '';
    if (!is_string($action) || !in_array($action, ['ajouter', 'modifier', 'supprimer'], true)) {
        http_response_code(400);
        exit('Action invalide.');
    }
    if ($action !== 'ajouter') {
        $messageId = filter_var(
            $_POST['message_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 4294967295]]
        );
    }
} elseif (isset($_GET['modifier']) || isset($_GET['supprimer'])) {
    if (isset($_GET['modifier'], $_GET['supprimer'])) {
        http_response_code(400);
        exit('Action invalide.');
    }
    $action = isset($_GET['modifier']) ? 'modifier' : 'supprimer';
    $messageId = filter_var(
        $_GET[$action],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => 4294967295]]
    );
}
if ($messageId === false) {
    http_response_code(404);
    exit('Message introuvable.');
}
session_write_close();

$contenu = '';
$erreurs = [];
$messageSelectionne = null;

try {
    $baseInvitation = connecterBaseInvitation();
    $requete = $baseInvitation->prepare('SELECT nom FROM evenements WHERE id = :id');
    $requete->execute(['id' => $id]);
    $evenement = $requete->fetch();
    if ($evenement === false) {
        http_response_code(404);
        exit('Événement introuvable.');
    }

    if ($messageId !== null) {
        $requete = $baseInvitation->prepare(
            'SELECT contenu FROM messages
             WHERE id = :message_id AND evenement_id = :evenement_id AND utilisateur_id = :utilisateur_id'
        );
        $requete->execute([
            'message_id' => $messageId,
            'evenement_id' => $id,
            'utilisateur_id' => $utilisateurId,
        ]);
        $messageSelectionne = $requete->fetch();
        if ($messageSelectionne === false) {
            http_response_code(404);
            exit('Message introuvable.');
        }
        $contenu = $messageSelectionne['contenu'];
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($action === 'supprimer') {
            $requete = $baseInvitation->prepare(
                'DELETE FROM messages
                 WHERE id = :message_id AND evenement_id = :evenement_id AND utilisateur_id = :utilisateur_id'
            );
            $requete->execute([
                'message_id' => $messageId,
                'evenement_id' => $id,
                'utilisateur_id' => $utilisateurId,
            ]);
            if ($requete->rowCount() === 0) {
                http_response_code(404);
                exit('Message introuvable.');
            }
            header('Location: message.php?id=' . $id . '#formulaire', true, 303);
            exit;
        }

        $contenu = is_string($_POST['contenu'] ?? null) ? trim($_POST['contenu']) : '';
        if (strlen($contenu) > 65535 || preg_match('/[^\s\p{Z}\p{C}]/u', $contenu) !== 1) {
            $erreurs[] = 'Le message doit être un texte valide non vide de 65 535 octets maximum.';
        }

        if ($erreurs) {
            http_response_code(422);
        } else {
            $parametres = [
                'contenu' => $contenu,
                'evenement_id' => $id,
                'utilisateur_id' => $utilisateurId,
            ];
            if ($action === 'modifier') {
                $requete = $baseInvitation->prepare(
                    'UPDATE messages SET contenu = :contenu, modifie_le = CURRENT_TIMESTAMP
                     WHERE id = :message_id AND evenement_id = :evenement_id AND utilisateur_id = :utilisateur_id'
                );
                $parametres['message_id'] = $messageId;
            } else {
                $requete = $baseInvitation->prepare(
                    'INSERT INTO messages (contenu, evenement_id, utilisateur_id)
                     VALUES (:contenu, :evenement_id, :utilisateur_id)'
                );
            }
            $requete->execute($parametres);
            if ($action === 'modifier' && $requete->rowCount() === 0) {
                $verification = $baseInvitation->prepare(
                    'SELECT id FROM messages
                     WHERE id = :message_id AND evenement_id = :evenement_id AND utilisateur_id = :utilisateur_id'
                );
                $verification->execute([
                    'message_id' => $messageId,
                    'evenement_id' => $id,
                    'utilisateur_id' => $utilisateurId,
                ]);
                if ($verification->fetch() === false) {
                    http_response_code(404);
                    exit('Message introuvable.');
                }
            }
            header('Location: message.php?id=' . $id . '#formulaire', true, 303);
            exit;
        }
    }

    $requete = $baseInvitation->prepare(
        "SELECT id, utilisateur_id, contenu, cree_le, modifie_le,
                DATE_FORMAT(cree_le, '%d/%m/%Y à %H:%i') AS date_affichee
         FROM messages WHERE evenement_id = :evenement_id ORDER BY cree_le, id"
    );
    $requete->execute(['evenement_id' => $id]);
    $messages = $requete->fetchAll();
    $nomsUtilisateurs = chargerNomsUtilisateurs($pdo, array_column($messages, 'utilisateur_id'));
} catch (Throwable $exception) {
    error_log('Erreur de gestion des messages : ' . $exception->getMessage());
    http_response_code(500);
    exit('Impossible de charger ou d’enregistrer les messages.');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Discussion | Invitations</title>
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
        section, article { margin: 20px 0; padding: 20px; background: white; border-radius: 12px; }
        h1, h2 { margin-top: 0; }
        ol { list-style: none; margin: 0; padding: 0; }
        .contenu { overflow-wrap: anywhere; }
        .meta, .vide { color: #6b7280; }
        .actions { display: flex; flex-wrap: wrap; gap: 16px; }
        form { display: grid; gap: 12px; }
        label { display: grid; gap: 6px; font-weight: bold; }
        textarea {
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
        .danger { background: #b91c1c; }
        .erreurs { padding: 12px 32px; background: #fef2f2; color: #991b1b; border-radius: 8px; }
        a { color: #172033; }
    </style>
</head>
<body>
    <main>
        <h1>Discussion : <?= e($evenement['nom']) ?></h1>
        <p><a href="overview.php?id=<?= $id ?>">Retour à l’événement</a></p>

        <section>
            <h2>Messages</h2>
            <?php if (!$messages): ?>
                <p class="vide">Aucun message pour le moment.</p>
            <?php else: ?>
                <ol>
                    <?php foreach ($messages as $message): ?>
                        <li>
                            <article>
                                <p>
                                    <strong><?= e($nomsUtilisateurs[(int) $message['utilisateur_id']] ?? 'Compte indisponible') ?></strong>
                                    <span class="meta">
                                        — <time datetime="<?= e(str_replace(' ', 'T', $message['cree_le'])) ?>"><?= e($message['date_affichee']) ?></time>
                                        <?= $message['modifie_le'] !== null ? '(modifié)' : '' ?>
                                    </span>
                                </p>
                                <p class="contenu"><?= nl2br(e($message['contenu'])) ?></p>
                                <?php if ((int) $message['utilisateur_id'] === $utilisateurId): ?>
                                    <div class="actions">
                                        <a href="message.php?id=<?= $id ?>&amp;modifier=<?= (int) $message['id'] ?>#formulaire">Modifier</a>
                                        <a href="message.php?id=<?= $id ?>&amp;supprimer=<?= (int) $message['id'] ?>#formulaire">Supprimer</a>
                                    </div>
                                <?php endif; ?>
                            </article>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </section>

        <section id="formulaire">
            <?php if ($action === 'supprimer' && $messageSelectionne !== null): ?>
                <h2>Supprimer le message</h2>
                <p>Voulez-vous vraiment supprimer ce message ?</p>
                <p class="contenu"><?= nl2br(e($messageSelectionne['contenu'])) ?></p>
                <form method="post" action="message.php?id=<?= $id ?>">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="action" value="supprimer">
                    <input type="hidden" name="message_id" value="<?= $messageId ?>">
                    <button class="danger" type="submit">Confirmer la suppression</button>
                </form>
                <p><a href="message.php?id=<?= $id ?>#formulaire">Annuler</a></p>
            <?php else: ?>
                <h2><?= $action === 'modifier' ? 'Modifier le message' : 'Ajouter un message' ?></h2>
                <?php if ($erreurs): ?>
                    <ul class="erreurs" role="alert">
                        <?php foreach ($erreurs as $erreur): ?>
                            <li><?= e($erreur) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <form method="post" action="message.php?id=<?= $id ?>#formulaire">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="action" value="<?= $action === 'modifier' ? 'modifier' : 'ajouter' ?>">
                    <?php if ($action === 'modifier'): ?>
                        <input type="hidden" name="message_id" value="<?= $messageId ?>">
                    <?php endif; ?>
                    <label>Message
                        <textarea name="contenu" rows="4" required><?= e($contenu) ?></textarea>
                    </label>
                    <button type="submit"><?= $action === 'modifier' ? 'Enregistrer' : 'Envoyer' ?></button>
                </form>
                <?php if ($action === 'modifier'): ?>
                    <p><a href="message.php?id=<?= $id ?>#formulaire">Annuler</a></p>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
