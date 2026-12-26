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
        "SELECT nom, createur_id, description_html, couleur, latitude, longitude,
                afficher_messages, afficher_plats, afficher_jeux, afficher_materiel,
                DATE_FORMAT(date_evenement, '%d/%m/%Y') AS date_affichee,
                DATE_FORMAT(heure_evenement, '%H:%i') AS heure_affichee, lieu
         FROM evenements WHERE id = :id"
    );
    $requete->execute(['id' => $id]);
    $evenement = $requete->fetch();
    if ($evenement === false) {
        http_response_code(404);
        exit('Événement introuvable.');
    }
    $couleur = couleurEvenement($evenement['couleur']);
    $couleurTexte = couleurTextePourFond($couleur);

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

    $messages = [];
    if ((int) $evenement['afficher_messages'] === 1) {
        $requete = $baseInvitation->prepare(
            "SELECT utilisateur_id, contenu, cree_le,
                    DATE_FORMAT(cree_le, '%d/%m/%Y à %H:%i') AS date_affichee
             FROM messages WHERE evenement_id = :id ORDER BY cree_le DESC, id DESC LIMIT 3"
        );
        $requete->execute(['id' => $id]);
        $messages = $requete->fetchAll();
    }

    $plats = [];
    if ((int) $evenement['afficher_plats'] === 1) {
        $requete = $baseInvitation->prepare(
            'SELECT nom, type, utilisateur_id FROM plats WHERE evenement_id = :id ORDER BY id DESC LIMIT 3'
        );
        $requete->execute(['id' => $id]);
        $plats = $requete->fetchAll();
    }

    $jeux = [];
    if ((int) $evenement['afficher_jeux'] === 1) {
        $requete = $baseInvitation->prepare(
            'SELECT nom, utilisateur_id FROM jeux WHERE evenement_id = :id ORDER BY id DESC LIMIT 3'
        );
        $requete->execute(['id' => $id]);
        $jeux = $requete->fetchAll();
    }

    $materiels = [];
    if ((int) $evenement['afficher_materiel'] === 1) {
        $requete = $baseInvitation->prepare(
            'SELECT nom, quantite, utilisateur_id FROM materiel WHERE evenement_id = :id ORDER BY id DESC LIMIT 3'
        );
        $requete->execute(['id' => $id]);
        $materiels = $requete->fetchAll();
    }

    $noms = chargerNomsUtilisateurs($pdo, array_merge(
        $participants,
        [$evenement['createur_id']],
        array_column($messages, 'utilisateur_id'),
        array_column($plats, 'utilisateur_id'),
        array_column($jeux, 'utilisateur_id'),
        array_column($materiels, 'utilisateur_id')
    ));
    $types = typesPlats();
    foreach ($plats as $plat) {
        if (!isset($types[$plat['type']])) {
            error_log('Type de plat inconnu dans l’aperçu de l’événement ' . $id . '.');
        }
    }
} catch (Throwable $exception) {
    error_log('Erreur de chargement de l’événement : ' . $exception->getMessage());
    http_response_code(500);
    exit('Impossible de charger l’événement ou de modifier votre participation.');
}

function initialeApercu(string $nom): string
{
    return preg_match('/\A./us', $nom, $caractere) === 1 ? strtoupper($caractere[0]) : '?';
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="Content-Security-Policy" content="frame-src 'none'">
    <title><?= e($evenement['nom']) ?> | Invitations</title>
    <?php if ($evenement['latitude'] !== null && $evenement['longitude'] !== null): ?>
        <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
              integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="anonymous">
    <?php endif; ?>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: #f4f3ed;
            color: #20342c;
            font-family: Arial, Helvetica, sans-serif;
            line-height: 1.5;
        }
        a { color: inherit; }
        .page a:not(.hero a, #carte-lieu a) {
            color: var(--couleur-evenement);
        }
        a:focus-visible, button:focus-visible { outline: 3px solid #d27b50; outline-offset: 3px; }
        .page { max-width: 1180px; margin: 0 auto; padding: 32px 28px 64px; }
        .retour {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 20px;
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
        }
        .retour:hover, .lien:hover { text-decoration: underline; }
        .hero {
            position: relative;
            overflow: hidden;
            padding: 38px 42px 32px;
            border-radius: 24px;
            background: #183f31;
            color: #fffdf6;
        }
        .hero a:focus-visible { outline: 3px solid currentColor; }
        .hero-contenu { position: relative; z-index: 1; }
        .hero-entete { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; }
        .sur-titre {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: inherit;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .14em;
            text-transform: uppercase;
        }
        .sur-titre::before { content: ''; width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
        .modifier-evenement { color: inherit; font-size: 13px; font-weight: 700; }
        h1, h2, p { margin-top: 0; }
        h1 {
            max-width: 800px;
            margin: 20px 0 8px;
            font-family: Georgia, 'Times New Roman', serif;
            font-size: clamp(32px, 5vw, 56px);
            font-weight: 400;
            letter-spacing: -.035em;
            line-height: 1.08;
            overflow-wrap: anywhere;
        }
        .organisateur { margin-bottom: 30px; color: inherit; font-size: 15px; overflow-wrap: anywhere; }
        .infos {
            display: grid;
            grid-template-columns: 1fr 1fr 1.6fr;
            gap: 20px;
            margin: 0;
            padding-top: 23px;
            border-top: 1px solid currentColor;
        }
        .infos div { min-width: 0; }
        .infos dt { margin-bottom: 6px; color: inherit; font-size: 11px; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; }
        .infos dd { margin: 0; font-size: 15px; font-weight: 700; overflow-wrap: anywhere; }
        .lien-carte { display: inline-block; margin-top: 7px; color: inherit; font-size: 12px; font-weight: 400; }
        .contenu { display: grid; grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr); gap: 22px; margin-top: 24px; align-items: start; }
        .colonne { display: grid; gap: 22px; min-width: 0; }
        .carte {
            min-width: 0;
            padding: 26px;
            border: 1px solid #e6e9df;
            border-radius: 20px;
            background: #fffefa;
            box-shadow: 0 8px 26px rgba(27, 55, 37, .04);
        }
        .carte-entete { display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; margin-bottom: 20px; }
        .description-html { display: block; width: 100%; height: 260px; border: 0; border-radius: 12px; background: #fffefa; }
        .description-note { margin: 12px 0 0; color: #637368; font-size: 12px; }
        .etiquette { display: block; margin-bottom: 5px; color: #a76b4a; font-size: 10px; font-weight: 700; letter-spacing: .13em; text-transform: uppercase; }
        h2 { margin: 0; font-family: Georgia, 'Times New Roman', serif; font-size: 25px; font-weight: 400; letter-spacing: -.02em; line-height: 1.2; }
        .lien { flex-shrink: 0; font-size: 13px; font-weight: 700; text-decoration: none; }
        .lien span { margin-left: 3px; }
        #carte-lieu { height: 260px; border-radius: 12px; }
        .carte-etat { margin: 12px 0 0; color: #637368; font-size: 13px; }
        .vide { margin: 0; padding: 18px; border: 1px dashed #dbe2d7; border-radius: 12px; color: #637368; font-size: 14px; }
        .vide a { font-weight: 700; }
        .liste { display: grid; gap: 0; margin: 0; padding: 0; list-style: none; }
        .message, .apport { min-width: 0; padding: 16px 0; border-top: 1px solid #eef0e9; }
        .message:first-child, .apport:first-child { padding-top: 0; border-top: 0; }
        .message:last-child, .apport:last-child { padding-bottom: 0; }
        .message { display: flex; gap: 12px; }
        .avatar {
            display: grid;
            flex: 0 0 36px;
            width: 36px;
            height: 36px;
            place-items: center;
            border-radius: 12px;
            background: #e5eee3;
            color: #245c43;
            font-size: 14px;
            font-weight: 700;
        }
        .message-corps { min-width: 0; flex: 1; }
        .message-entete { display: flex; justify-content: space-between; flex-wrap: wrap; gap: 2px 12px; }
        .auteur { font-size: 14px; font-weight: 700; overflow-wrap: anywhere; }
        .date { color: #78867b; font-size: 12px; }
        .extrait {
            display: -webkit-box;
            overflow: hidden;
            margin: 7px 0 0;
            color: #53645a;
            font-size: 14px;
            overflow-wrap: anywhere;
            -webkit-box-orient: vertical;
            -webkit-line-clamp: 3;
        }
        .apport { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; }
        .apport-info { min-width: 0; }
        .apport-nom { display: block; font-size: 14px; font-weight: 700; overflow-wrap: anywhere; }
        .apport-auteur { display: block; margin-top: 3px; color: #7a887d; font-size: 12px; overflow-wrap: anywhere; }
        .badge { display: inline-block; flex-shrink: 0; max-width: 48%; padding: 5px 9px; border-radius: 8px; background: #f6eee5; color: #915e40; font-size: 11px; font-weight: 700; text-align: center; }
        .presence { background: #edf4e9; border-color: #e1ecdc; }
        .presence .carte-entete { margin-bottom: 12px; }
        .presence p { margin-bottom: 16px; color: #526b59; font-size: 14px; }
        .bouton {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            min-height: 42px;
            padding: 10px 16px;
            border: 1px solid var(--couleur-evenement);
            border-radius: 10px;
            background: var(--couleur-evenement);
            color: var(--couleur-texte);
            font: inherit;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
        }
        .bouton:hover { box-shadow: 0 0 0 3px var(--couleur-evenement); }
        .participants { margin-top: 20px; padding-top: 18px; border-top: 1px solid #d8e6d5; }
        .participants-titre { margin-bottom: 10px; color: var(--couleur-evenement); font-size: 11px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
        .personnes { display: flex; flex-wrap: wrap; gap: 7px; max-height: 200px; overflow-y: auto; margin: 0; padding: 0; list-style: none; }
        .personnes li { max-width: 100%; padding: 5px 10px; border-radius: 8px; background: rgba(255, 255, 255, .75); color: #385b46; font-size: 12px; overflow-wrap: anywhere; }
        .sans-participant { margin: 0 !important; color: #637a68 !important; font-size: 13px !important; }
        @media (max-width: 760px) {
            .page { padding: 22px 18px 48px; }
            .hero { padding: 28px; }
            .contenu { grid-template-columns: 1fr; }
        }
        @media (max-width: 480px) {
            .hero { padding: 24px; border-radius: 18px; }
            .infos { grid-template-columns: 1fr 1fr; }
            .infos div:last-child { grid-column: 1 / -1; }
            .carte { padding: 21px; }
        }
    </style>
</head>
<body style="--couleur-evenement: <?= e($couleur) ?>; --couleur-texte: <?= e($couleurTexte) ?>">
    <main class="page">
        <a class="retour" href="index.php"><span aria-hidden="true">←</span> Tous les événements</a>

        <header class="hero" style="background-color: <?= e($couleur) ?>; color: <?= e($couleurTexte) ?>">
            <div class="hero-contenu">
                <div class="hero-entete">
                    <span class="sur-titre">Votre événement</span>
                    <?php if ((int) $evenement['createur_id'] === $utilisateurId): ?>
                        <a class="modifier-evenement" href="modifier.php?id=<?= $id ?>">Modifier l’événement</a>
                    <?php endif; ?>
                </div>
                <h1><?= e($evenement['nom']) ?></h1>
                <p class="organisateur">Organisé par <strong><?= e($noms[(int) $evenement['createur_id']] ?? 'Compte indisponible') ?></strong></p>
                <dl class="infos">
                    <div><dt>Date</dt><dd><?= e($evenement['date_affichee']) ?></dd></div>
                    <div><dt>Heure</dt><dd><?= e($evenement['heure_affichee']) ?></dd></div>
                    <div>
                        <dt>Lieu</dt>
                        <dd><?= e($evenement['lieu']) ?></dd>
                        <?php if ($evenement['latitude'] !== null && $evenement['longitude'] !== null): ?>
                            <dd>
                                <a class="lien-carte" href="https://www.openstreetmap.org/?mlat=<?= rawurlencode((string) $evenement['latitude']) ?>&amp;mlon=<?= rawurlencode((string) $evenement['longitude']) ?>#map=16/<?= rawurlencode((string) $evenement['latitude']) ?>/<?= rawurlencode((string) $evenement['longitude']) ?>" target="_blank" rel="noopener noreferrer">
                                    <?= e((string) $evenement['latitude']) ?>, <?= e((string) $evenement['longitude']) ?> · Voir sur OpenStreetMap ↗
                                </a>
                            </dd>
                        <?php endif; ?>
                    </div>
                </dl>
            </div>
        </header>

        <div class="contenu">
            <div class="colonne">
                <?php if (trim($evenement['description_html'] ?? '') !== ''): ?>
                    <?php
                    $descriptionIsolee = '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8">'
                        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
                        . '<meta name="referrer" content="no-referrer">'
                        . '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; base-uri \'none\'; form-action \'none\'">'
                        . '<style>body{margin:0;color:#20342c;font:15px/1.5 Arial,Helvetica,sans-serif;overflow-wrap:anywhere}img{max-width:100%;height:auto}</style>'
                        . '</head><body>' . $evenement['description_html'] . '</body></html>';
                    ?>
                    <section class="carte" aria-labelledby="titre-description">
                        <div class="carte-entete">
                            <div>
                                <span class="etiquette">À propos</span>
                            </div>
                        </div>
                        <iframe class="description-html" title="Description de l’événement"
                                sandbox referrerpolicy="no-referrer" srcdoc="<?= e($descriptionIsolee) ?>"></iframe>
                    </section>
                <?php endif; ?>
                <?php if ((int) $evenement['afficher_messages'] === 1): ?>
                <section class="carte" aria-labelledby="titre-discussion">
                    <div class="carte-entete">
                        <div>
                            <span class="etiquette">Derniers échanges</span>
                            <h2 id="titre-discussion">Discussion</h2>
                        </div>
                        <a class="lien" href="message.php?id=<?= $id ?>">Tous les messages <span aria-hidden="true">↗</span></a>
                    </div>
                    <?php if (!$messages): ?>
                        <p class="vide">Pas encore de message. <a href="message.php?id=<?= $id ?>#formulaire">Lancez la discussion</a>.</p>
                    <?php else: ?>
                        <ul class="liste">
                            <?php foreach ($messages as $message): ?>
                                <?php $auteur = $noms[(int) $message['utilisateur_id']] ?? 'Compte indisponible'; ?>
                                <li class="message">
                                    <span class="avatar" aria-hidden="true"><?= e(initialeApercu($auteur)) ?></span>
                                    <div class="message-corps">
                                        <div class="message-entete">
                                            <span class="auteur"><?= e($auteur) ?></span>
                                            <time class="date" datetime="<?= e(str_replace(' ', 'T', $message['cree_le'])) ?>"><?= e($message['date_affichee']) ?></time>
                                        </div>
                                        <p class="extrait"><?= nl2br(e($message['contenu'])) ?></p>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
                <?php endif; ?>

                <section class="carte presence" aria-labelledby="titre-presence">
                    <div class="carte-entete">
                        <div>
                            <span class="etiquette">On se retrouve ?</span>
                            <h2 id="titre-presence">Votre présence</h2>
                        </div>
                    </div>
                    <p><?= $participe ? 'Vous participez à cet événement.' : 'Vous ne participez pas encore à cet événement.' ?></p>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="action" value="<?= $participe ? 'desister' : 'participer' ?>">
                        <button class="bouton<?= $participe ? ' bouton-secondaire' : '' ?>" type="submit"><?= $participe ? 'Je ne participe plus' : 'Je participe' ?></button>
                    </form>
                    <div class="participants">
                        <div class="participants-titre"><?= count($participants) ?> participant<?= count($participants) > 1 ? 's' : '' ?></div>
                        <?php if (!$participants): ?>
                            <p class="sans-participant">Personne pour le moment.</p>
                        <?php else: ?>
                            <ul class="personnes">
                                <?php foreach ($participants as $participantId): ?>
                                    <li><?= e($noms[(int) $participantId] ?? 'Compte indisponible') ?><?= (int) $participantId === $utilisateurId ? ' (vous)' : '' ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </section>
            </div>

            <div class="colonne">
                <section class="carte" aria-labelledby="titre-formulaires">
                    <div class="carte-entete">
                        <div>
                            <span class="etiquette">Votre avis compte</span>
                            <h2 id="titre-formulaires">Formulaires</h2>
                        </div>
                        <a class="lien" href="formulaires.php?id=<?= $id ?>">Voir les formulaires <span aria-hidden="true">↗</span></a>
                    </div>
                    <p>Consultez les formulaires associés à cet événement et répondez aux questions.</p>
                </section>
                <?php if ($evenement['latitude'] !== null && $evenement['longitude'] !== null): ?>
                    <section class="carte" aria-labelledby="titre-lieu">
                        <div class="carte-entete">
                            <div>
                                <span class="etiquette">Pour vous retrouver</span>
                                <h2 id="titre-lieu">Lieu de l’événement</h2>
                            </div>
                        </div>
                        <div id="carte-lieu" role="region" aria-label="Carte du lieu de l’événement"
                             data-latitude="<?= e((string) $evenement['latitude']) ?>"
                             data-longitude="<?= e((string) $evenement['longitude']) ?>"></div>
                        <p id="carte-etat" class="carte-etat" role="status">Carte indisponible : consultez le lien OpenStreetMap ci-dessus.</p>
                    </section>
                <?php endif; ?>

                <?php if ((int) $evenement['afficher_plats'] === 1): ?>
                <section class="carte" aria-labelledby="titre-plats">
                    <div class="carte-entete">
                        <div>
                            <span class="etiquette">Derniers ajouts</span>
                            <h2 id="titre-plats">Plats &amp; boissons</h2>
                        </div>
                        <a class="lien" href="Plat.php?id=<?= $id ?>" aria-label="Voir tous les plats et boissons">Tout voir <span aria-hidden="true">↗</span></a>
                    </div>
                    <?php if (!$plats): ?>
                        <p class="vide">Rien de prévu pour le moment. <a href="Plat.php?id=<?= $id ?>">Ajouter un plat ou une boisson</a>.</p>
                    <?php else: ?>
                        <ul class="liste">
                            <?php foreach ($plats as $plat): ?>
                                <li class="apport">
                                    <div class="apport-info">
                                        <span class="apport-nom"><?= e($plat['nom']) ?></span>
                                        <span class="apport-auteur">Apporté par <?= e($noms[(int) $plat['utilisateur_id']] ?? 'Compte indisponible') ?></span>
                                    </div>
                                    <span class="badge"><?= e($types[$plat['type']] ?? 'Type inconnu') ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
                <?php endif; ?>

                <?php if ((int) $evenement['afficher_jeux'] === 1): ?>
                <section class="carte" aria-labelledby="titre-jeux">
                    <div class="carte-entete">
                        <div>
                            <span class="etiquette">Derniers ajouts</span>
                            <h2 id="titre-jeux">Jeux extérieurs</h2>
                        </div>
                        <a class="lien" href="jeu.php?id=<?= $id ?>" aria-label="Voir tous les jeux extérieurs">Tout voir <span aria-hidden="true">↗</span></a>
                    </div>
                    <?php if (!$jeux): ?>
                        <p class="vide">Aucun jeu pour le moment. <a href="jeu.php?id=<?= $id ?>">Proposer un jeu</a>.</p>
                    <?php else: ?>
                        <ul class="liste">
                            <?php foreach ($jeux as $jeu): ?>
                                <li class="apport">
                                    <div class="apport-info">
                                        <span class="apport-nom"><?= e($jeu['nom']) ?></span>
                                        <span class="apport-auteur">Apporté par <?= e($noms[(int) $jeu['utilisateur_id']] ?? 'Compte indisponible') ?></span>
                                    </div>
                                    <span class="badge">Jeu</span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
                <?php endif; ?>

                <?php if ((int) $evenement['afficher_materiel'] === 1): ?>
                <section class="carte" aria-labelledby="titre-materiel">
                    <div class="carte-entete">
                        <div>
                            <span class="etiquette">Derniers ajouts</span>
                            <h2 id="titre-materiel">Matériel</h2>
                        </div>
                        <a class="lien" href="materiel.php?id=<?= $id ?>" aria-label="Voir tout le matériel">Tout voir <span aria-hidden="true">↗</span></a>
                    </div>
                    <?php if (!$materiels): ?>
                        <p class="vide">Aucun matériel pour le moment. <a href="materiel.php?id=<?= $id ?>">Ajouter du matériel</a>.</p>
                    <?php else: ?>
                        <ul class="liste">
                            <?php foreach ($materiels as $materiel): ?>
                                <li class="apport">
                                    <div class="apport-info">
                                        <span class="apport-nom"><?= e($materiel['nom']) ?></span>
                                        <span class="apport-auteur">Apporté par <?= e($noms[(int) $materiel['utilisateur_id']] ?? 'Compte indisponible') ?></span>
                                    </div>
                                    <span class="badge">Quantité : <?= (int) $materiel['quantite'] ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
                <?php endif; ?>
            </div>
        </div>
    </main>
    <?php if ($evenement['latitude'] !== null && $evenement['longitude'] !== null): ?>
        <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
                integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin="anonymous"></script>
        <script>
            const elementCarte = document.getElementById('carte-lieu');
            const etatCarte = document.getElementById('carte-etat');
            if (window.L) {
                const latitude = Number(elementCarte.dataset.latitude);
                const longitude = Number(elementCarte.dataset.longitude);
                const carte = L.map(elementCarte, { scrollWheelZoom: false }).setView([latitude, longitude], 16);
                const tuiles = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 19,
                    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
                });
                let erreurTuile = false;
                tuiles.on('loading', () => {
                    erreurTuile = false;
                });
                tuiles.on('tileerror', () => {
                    erreurTuile = true;
                    etatCarte.hidden = false;
                });
                tuiles.on('load', () => {
                    if (!erreurTuile) {
                        etatCarte.hidden = true;
                    }
                });
                tuiles.addTo(carte);
                L.marker([latitude, longitude], { alt: 'Lieu de l’événement' }).addTo(carte);
            }
        </script>
    <?php endif; ?>
</body>
</html>
