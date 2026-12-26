<?php
declare(strict_types=1);

require_once __DIR__ . '/../../lib/invitation.php';
require_once __DIR__ . '/../../lib/champs-formulaire.php';

$id = idEvenement();
$csrfToken = jetonCsrf();
$formulaireId = null;
if (isset($_GET['formulaire'])) {
    $formulaireId = filter_var($_GET['formulaire'], FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 4294967295],
    ]);
    if ($formulaireId === false) {
        http_response_code(404);
        exit('Formulaire introuvable.');
    }
}
$mode = $_GET['mode'] ?? 'repondre';
if (!is_string($mode) || !in_array($mode, ['repondre', 'modifier', 'reponses', 'informations'], true)) {
    http_response_code(400);
    exit('Page invalide.');
}
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post) {
    verifierJetonCsrf($csrfToken);
}
session_write_close();

$erreurs = [];
$valeurs = [];
$edition = null;
$types = typesChampsInvitation();

try {
    $baseInvitation = connecterBaseInvitation();
    if ($post) {
        $baseInvitation->beginTransaction();
    }
    $requete = $baseInvitation->prepare(
        'SELECT nom, couleur, createur_id FROM evenements WHERE id = :id' . ($post ? ' FOR UPDATE' : '')
    );
    $requete->execute(['id' => $id]);
    $evenement = $requete->fetch();
    if (!$evenement) {
        http_response_code(404);
        exit('Événement introuvable.');
    }
    $createur = (int) $evenement['createur_id'] === $utilisateurId;
    $couleur = couleurEvenement($evenement['couleur']);
    $couleurTexte = couleurTextePourFond($couleur);

    $formulaire = null;
    $version = null;
    $champs = [];
    if ($formulaireId !== null) {
        $requete = $baseInvitation->prepare(
            'SELECT id, nom FROM invitation_formulaires WHERE id = :formulaire AND evenement_id = :evenement'
            . ($post ? ' FOR UPDATE' : '')
        );
        $requete->execute(['formulaire' => $formulaireId, 'evenement' => $id]);
        $formulaire = $requete->fetch();
        if (!$formulaire) {
            http_response_code(404);
            exit('Formulaire introuvable.');
        }
        $requete = $baseInvitation->prepare(
            'SELECT id, structure_json FROM invitation_formulaire_versions WHERE formulaire_id = :id ORDER BY id DESC LIMIT 1'
        );
        $requete->execute(['id' => $formulaireId]);
        $version = $requete->fetch();
        if (!$version) {
            throw new RuntimeException('Version du formulaire manquante.');
        }
        $champs = json_decode($version['structure_json'], true, 512, JSON_THROW_ON_ERROR);
    }

    if (($mode === 'modifier' || $mode === 'reponses') && !$createur) {
        http_response_code(403);
        exit('Accès réservé à l’organisateur.');
    }

    $champInformations = null;
    if ($mode === 'informations') {
        $champId = $_GET['champ'] ?? null;
        foreach ($champs as $champ) {
            if (is_string($champId) && $champ['id'] === $champId && !empty($champ['afficher_apercu'])) {
                $champInformations = $champ;
                break;
            }
        }
        if ($champInformations === null) {
            http_response_code(404);
            exit('Question introuvable ou non visible dans l’aperçu.');
        }
    }

    if ($post) {
        $action = $_POST['action'] ?? '';
        if (!is_string($action)) {
            http_response_code(400);
            exit('Action invalide.');
        }
        if ($action === 'creer' && $formulaireId === null && $createur) {
            $nom = is_string($_POST['nom'] ?? null) ? trim($_POST['nom']) : '';
            if (preg_match('/\A.{1,255}\z/us', $nom) !== 1) {
                $erreurs[] = 'Le titre doit contenir entre 1 et 255 caractères.';
            } else {
                $requete = $baseInvitation->prepare(
                    'INSERT INTO invitation_formulaires (evenement_id, nom) VALUES (:id, :nom)'
                );
                $requete->execute(['id' => $id, 'nom' => $nom]);
                $nouvelId = (int) $baseInvitation->lastInsertId();
                $requete = $baseInvitation->prepare(
                    'INSERT INTO invitation_formulaire_versions (formulaire_id, structure_json) VALUES (:id, :structure)'
                );
                $requete->execute(['id' => $nouvelId, 'structure' => '[]']);
                $baseInvitation->commit();
                header('Location: formulaires.php?id=' . $id . '&formulaire=' . $nouvelId . '&mode=modifier', true, 303);
                exit;
            }
        } elseif (in_array($action, ['champ', 'supprimer_champ', 'titre', 'deplacer_champ', 'reordonner'], true) && $formulaire && $createur && $mode === 'modifier') {
            if (!is_string($_POST['version'] ?? null) || $_POST['version'] !== (string) $version['id']) {
                $erreurs[] = 'Le formulaire a été modifié entre-temps. Rechargez la page avant de continuer.';
            } elseif ($action === 'titre') {
                $nom = is_string($_POST['nom'] ?? null) ? trim($_POST['nom']) : '';
                if (preg_match('/\A.{1,255}\z/us', $nom) !== 1) {
                    $erreurs[] = 'Le titre doit contenir entre 1 et 255 caractères.';
                } else {
                    $requete = $baseInvitation->prepare('UPDATE invitation_formulaires SET nom = :nom WHERE id = :id');
                    $requete->execute(['nom' => $nom, 'id' => $formulaireId]);
                }
            } elseif ($action === 'reordonner') {
                $nouvelOrdre = reordonnerChampsFormulaire($champs, $_POST['ordre'] ?? null);
                if ($nouvelOrdre === false) {
                    $erreurs[] = 'L’ordre des questions est invalide. Rechargez la page.';
                } else {
                    $champs = $nouvelOrdre;
                }
            } elseif ($action === 'deplacer_champ') {
                $champId = $_POST['champ_id'] ?? null;
                $direction = $_POST['direction'] ?? null;
                $index = is_string($champId) ? array_search($champId, array_column($champs, 'id'), true) : false;
                if ($index === false || !in_array($direction, ['monter', 'descendre'], true)) {
                    $erreurs[] = 'Déplacement invalide. Rechargez la page.';
                } else {
                    $destination = $direction === 'monter' ? $index - 1 : $index + 1;
                    if ($destination < 0 || $destination >= count($champs)) {
                        $erreurs[] = 'Cette question ne peut pas être déplacée dans cette direction.';
                    } else {
                        [$champs[$index], $champs[$destination]] = [$champs[$destination], $champs[$index]];
                    }
                }
            } else {
                $champId = is_string($_POST['champ_id'] ?? null) ? $_POST['champ_id'] : '';
                $index = null;
                foreach ($champs as $i => $champ) {
                    if ($champ['id'] === $champId) {
                        $index = $i;
                        break;
                    }
                }
                if (($action === 'supprimer_champ' || $champId !== '') && $index === null) {
                    $erreurs[] = 'Question introuvable. Rechargez la page.';
                } elseif ($action === 'supprimer_champ') {
                    array_splice($champs, $index, 1);
                } else {
                    $libelle = is_string($_POST['libelle'] ?? null) ? trim($_POST['libelle']) : '';
                    $titreApercuBrut = $_POST['titre_apercu'] ?? '';
                    $titreApercu = is_string($titreApercuBrut) ? trim($titreApercuBrut) : '';
                    if (!is_string($titreApercuBrut) || preg_match('/\A.{0,255}\z/us', $titreApercu) !== 1) {
                        $erreurs[] = 'Le titre de la rubrique doit contenir au maximum 255 caractères.';
                    }
                    $type = is_string($_POST['type'] ?? null) ? $_POST['type'] : '';
                    $optionsBrutes = is_string($_POST['options'] ?? null) ? trim($_POST['options']) : '';
                    $options = $optionsBrutes === '' ? [] : array_map('trim', preg_split('/\R/u', $optionsBrutes) ?: []);
                    $libelleValide = $type === 'texte_libre'
                        ? $libelle !== '' && strlen($libelle) <= 65535 && preg_match('//u', $libelle) === 1
                        : preg_match('/\A.{1,255}\z/us', $libelle) === 1;
                    if (!$libelleValide || !isset($types[$type])) {
                        $erreurs[] = 'Saisissez un texte valide (255 caractères maximum pour une question, 65 535 octets pour un texte libre) et choisissez un type.';
                    }
                    if (in_array($type, ['choix', 'choix_multiples'], true)
                        && (count($options) < 2 || count($options) > 100 || count($options) !== count(array_unique($options))
                            || array_filter($options, static fn($option) => preg_match('/\A.{1,255}\z/us', $option) !== 1))) {
                        $erreurs[] = 'Saisissez entre 2 et 100 choix différents, un par ligne (255 caractères maximum).';
                    }
                    if (isset($_POST['afficher_apercu']) && $_POST['afficher_apercu'] !== '1') {
                        $erreurs[] = 'Le réglage d’affichage dans l’aperçu est invalide.';
                    }
                    $edition = ['id' => $champId, 'libelle' => $libelle, 'type' => $type,
                        'obligatoire' => $type !== 'texte_libre' && isset($_POST['obligatoire']), 'options' => $options,
                        'afficher_apercu' => isset($_POST['afficher_apercu']), 'titre_apercu' => $titreApercu];
                    if (!$erreurs) {
                        $edition['id'] = $champId !== '' ? $champId : bin2hex(random_bytes(16));
                        if (!in_array($type, ['choix', 'choix_multiples'], true)) {
                            $edition['options'] = [];
                        }
                        if ($index === null) {
                            $champs[] = $edition;
                        } else {
                            $champs[$index] = $edition;
                        }
                    }
                }
            }
            if ($action !== 'titre' && !$erreurs) {
                $requete = $baseInvitation->prepare(
                    'INSERT INTO invitation_formulaire_versions (formulaire_id, structure_json) VALUES (:id, :structure)'
                );
                $requete->execute([
                    'id' => $formulaireId,
                    'structure' => json_encode($champs, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ]);
            }
            if (!$erreurs) {
                $baseInvitation->commit();
                header('Location: formulaires.php?id=' . $id . '&formulaire=' . $formulaireId . '&mode=modifier', true, 303);
                exit;
            }
        } elseif ($action === 'repondre' && $formulaire && $mode === 'repondre') {
            if (!is_string($_POST['version'] ?? null) || $_POST['version'] !== (string) $version['id']) {
                $erreurs[] = 'Les questions ont changé. Rechargez la page avant de répondre.';
            } elseif (!$champs) {
                $erreurs[] = 'Ce formulaire ne contient pas encore de questions.';
            } else {
                $donnees = $_POST['valeurs'] ?? [];
                if (!is_array($donnees)) {
                    $erreurs[] = 'Réponses invalides.';
                    $donnees = [];
                }
                $valeurs = validerValeursFormulaire($champs, $donnees, $erreurs);
                if (!$erreurs) {
                    $requete = $baseInvitation->prepare(
                        'INSERT INTO invitation_formulaire_reponses (version_id, utilisateur_id, valeurs_json)
                         VALUES (:version, :utilisateur, :valeurs)'
                    );
                    $requete->execute([
                        'version' => $version['id'], 'utilisateur' => $utilisateurId,
                        'valeurs' => json_encode($valeurs, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    ]);
                    $baseInvitation->commit();
                    header('Location: formulaires.php?id=' . $id . '&formulaire=' . $formulaireId . '&enregistre=1', true, 303);
                    exit;
                }
            }
        } else {
            http_response_code(403);
            exit('Action non autorisée.');
        }
        $baseInvitation->rollBack();
        http_response_code(422);
    }

    $requete = $baseInvitation->prepare('SELECT id, nom FROM invitation_formulaires WHERE evenement_id = :id ORDER BY id');
    $requete->execute(['id' => $id]);
    $formulaires = $requete->fetchAll();

    if ($formulaire && $mode === 'modifier' && !$post && isset($_GET['champ'])) {
        foreach ($champs as $champ) {
            if (is_string($_GET['champ']) && $champ['id'] === $_GET['champ']) {
                $edition = $champ;
                break;
            }
        }
        if ($edition === null) {
            http_response_code(404);
            exit('Question introuvable.');
        }
    }
    if ($formulaire && $mode === 'repondre' && !$post) {
        $requete = $baseInvitation->prepare(
            'SELECT r.valeurs_json, v.structure_json FROM invitation_formulaire_reponses r
             JOIN invitation_formulaire_versions v ON v.id = r.version_id
             WHERE v.formulaire_id = :id AND r.utilisateur_id = :utilisateur ORDER BY r.id DESC LIMIT 1'
        );
        $requete->execute(['id' => $formulaireId, 'utilisateur' => $utilisateurId]);
        $ancienneReponse = $requete->fetch();
        if ($ancienneReponse) {
            $valeurs = reprendreValeursFormulaire($champs,
                json_decode($ancienneReponse['structure_json'], true, 512, JSON_THROW_ON_ERROR),
                json_decode($ancienneReponse['valeurs_json'], true, 512, JSON_THROW_ON_ERROR));
        }
    }
    $reponses = [];
    $noms = [];
    if ($mode === 'informations' && $champInformations['type'] !== 'texte_libre') {
        $requete = $baseInvitation->prepare(
            'SELECT r.utilisateur_id, r.valeurs_json, v.structure_json
             FROM invitation_formulaire_reponses r
             JOIN invitation_formulaire_versions v ON v.id = r.version_id
             JOIN (
                 SELECT r2.utilisateur_id, MAX(r2.id) AS reponse_id
                 FROM invitation_formulaire_reponses r2
                 JOIN invitation_formulaire_versions v2 ON v2.id = r2.version_id
                 WHERE v2.formulaire_id = :id GROUP BY r2.utilisateur_id
             ) derniere ON derniere.reponse_id = r.id
             ORDER BY r.id DESC'
        );
        $requete->execute(['id' => $formulaireId]);
        $reponsesInformations = [];
        foreach ($requete->fetchAll() as $reponse) {
            $reponsesInformations[] = [
                'utilisateur_id' => $reponse['utilisateur_id'],
                'champs' => json_decode($reponse['structure_json'], true, 512, JSON_THROW_ON_ERROR),
                'valeurs' => json_decode($reponse['valeurs_json'], true, 512, JSON_THROW_ON_ERROR),
            ];
        }
        $carteInformations = preparerChampsApercu([$champInformations], $reponsesInformations)[0];
        $reponses = $carteInformations['reponses'];
        $noms = chargerNomsUtilisateurs($pdo, array_column($reponses, 'utilisateur_id'));
    }
    if ($formulaire && $mode === 'reponses') {
        $requete = $baseInvitation->prepare(
            'SELECT r.utilisateur_id, r.valeurs_json, r.cree_le, v.structure_json
             FROM invitation_formulaire_reponses r JOIN invitation_formulaire_versions v ON v.id = r.version_id
             WHERE v.formulaire_id = :id ORDER BY r.id DESC'
        );
        $requete->execute(['id' => $formulaireId]);
        $reponses = $requete->fetchAll();
        $noms = chargerNomsUtilisateurs($pdo, array_column($reponses, 'utilisateur_id'));
    }
} catch (Throwable $exception) {
    if (isset($baseInvitation) && $baseInvitation->inTransaction()) {
        $baseInvitation->rollBack();
    }
    error_log('Erreur de gestion des formulaires : ' . $exception->getMessage());
    http_response_code(500);
    exit('Impossible de charger ou enregistrer le formulaire.');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Formulaires | Invitations</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="theme-evenement" style="--couleur-evenement: <?= e($couleur) ?>; --couleur-texte: <?= e($couleurTexte) ?>">
<main class="page-secondaire">
    <a class="retour" href="overview.php?id=<?= $id ?>">← Retour à l’événement</a>
    <header class="hero-secondaire"><span class="sur-titre">Invitation</span><h1>Formulaires</h1><p><?= e($evenement['nom']) ?></p></header>
    <?php if ($erreurs): ?><ul class="erreurs" role="alert"><?php foreach ($erreurs as $erreur): ?><li><?= e($erreur) ?></li><?php endforeach; ?></ul><?php endif; ?>
    <?php if ($formulaire === null): ?>
        <section class="panneau">
            <h2>Formulaires de l’événement</h2>
            <?php if (!$formulaires): ?><p class="vide">Aucun formulaire pour le moment.</p><?php endif; ?>
            <?php foreach ($formulaires as $item): ?>
                <article class="element"><h3><a href="formulaires.php?id=<?= $id ?>&amp;formulaire=<?= (int) $item['id'] ?>"><?= e($item['nom']) ?></a></h3>
                    <?php if ($createur): ?><div class="actions">
                        <a href="formulaires.php?id=<?= $id ?>&amp;formulaire=<?= (int) $item['id'] ?>&amp;mode=modifier">Modifier</a>
                        <a href="formulaires.php?id=<?= $id ?>&amp;formulaire=<?= (int) $item['id'] ?>&amp;mode=reponses">Réponses</a>
                    </div><?php endif; ?>
                </article>
            <?php endforeach; ?>
        </section>
        <?php if ($createur): ?><section class="panneau"><h2>Créer un formulaire</h2>
            <form method="post"><input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="creer">
                <label>Titre <input name="nom" maxlength="255" required></label><button>Créer</button>
            </form>
        </section><?php endif; ?>
    <?php else: ?>
        <p><a href="formulaires.php?id=<?= $id ?>">Tous les formulaires</a></p>
        <section class="panneau"><h2><?= e($formulaire['nom']) ?></h2>
        <?php if ($createur): ?><div class="actions">
            <a href="formulaires.php?id=<?= $id ?>&amp;formulaire=<?= $formulaireId ?>">Répondre</a>
            <a href="formulaires.php?id=<?= $id ?>&amp;formulaire=<?= $formulaireId ?>&amp;mode=modifier">Modifier</a>
            <a href="formulaires.php?id=<?= $id ?>&amp;formulaire=<?= $formulaireId ?>&amp;mode=reponses">Réponses</a>
        </div><?php endif; ?>
        <?php if ($mode === 'modifier'): ?>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="titre"><input type="hidden" name="version" value="<?= (int) $version['id'] ?>">
                <label>Titre <input name="nom" maxlength="255" value="<?= e($formulaire['nom']) ?>" required></label><button>Enregistrer le titre</button>
            </form>
            <h3>Questions</h3>
            <?php if (!$champs): ?><p class="vide">Ajoutez une première question.</p><?php endif; ?>
            <?php if (count($champs) > 1): ?><p class="aide">Déplacez les questions par glisser-déposer ou utilisez les boutons Monter et Descendre.</p><?php endif; ?>
            <div id="liste-questions">
            <?php foreach ($champs as $position => $champ): ?>
                <article class="element question-ordonnable" data-champ-id="<?= e($champ['id']) ?>">
                    <?php if (count($champs) > 1): ?><span class="poignee-question" draggable="true" aria-hidden="true" hidden>↕ Déplacer</span><?php endif; ?>
                    <strong><?= nl2br(e($champ['libelle'])) ?></strong> — <?= e($types[$champ['type']]) ?><?= $champ['obligatoire'] ? ' · obligatoire' : '' ?><?= !empty($champ['afficher_apercu']) ? ' · visible dans l’aperçu' : '' ?>
                    <p class="aide">Titre de la rubrique : <?= e(titreChampApercu($champ)) ?></p>
                    <div class="actions"><a href="formulaires.php?id=<?= $id ?>&amp;formulaire=<?= $formulaireId ?>&amp;mode=modifier&amp;champ=<?= e($champ['id']) ?>#question">Modifier</a></div>
                    <?php if (count($champs) > 1): ?>
                    <form method="post" class="deplacer-question">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="deplacer_champ"><input type="hidden" name="version" value="<?= (int) $version['id'] ?>"><input type="hidden" name="champ_id" value="<?= e($champ['id']) ?>">
                        <button name="direction" value="monter"<?= $position === 0 ? ' disabled' : '' ?> aria-label="Monter la question <?= $position + 1 ?>">Monter</button>
                        <button name="direction" value="descendre"<?= $position === count($champs) - 1 ? ' disabled' : '' ?> aria-label="Descendre la question <?= $position + 1 ?>">Descendre</button>
                    </form>
                    <?php endif; ?>
                    <form method="post" onsubmit="return confirm('Supprimer cette question ? Les anciennes réponses seront conservées.')">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="supprimer_champ"><input type="hidden" name="version" value="<?= (int) $version['id'] ?>"><input type="hidden" name="champ_id" value="<?= e($champ['id']) ?>"><button class="danger">Supprimer la question</button>
                    </form>
                </article>
            <?php endforeach; ?>
            </div>
            <?php if (count($champs) > 1): ?>
            <form method="post" id="enregistrer-ordre" hidden>
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="reordonner"><input type="hidden" name="version" value="<?= (int) $version['id'] ?>">
            </form>
            <?php endif; ?>
            <h3 id="question"><?= $edition ? 'Modifier la question' : 'Ajouter une question' ?></h3>
            <p class="aide">Pour les choix, saisissez une option par ligne. Le texte libre est affiché sans demander de réponse : le réglage « obligatoire » est ignoré. Les réponses précédentes restent consultables après modification.</p>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="champ"><input type="hidden" name="version" value="<?= (int) $version['id'] ?>"><input type="hidden" name="champ_id" value="<?= e($edition['id'] ?? '') ?>">
                <label>Question ou texte libre dans le formulaire <textarea name="libelle" rows="3" required><?= e($edition['libelle'] ?? '') ?></textarea></label>
                <label>Titre de la rubrique (aperçu et Plus d’informations)
                    <input type="text" name="titre_apercu" maxlength="255" value="<?= e($edition['titre_apercu'] ?? '') ?>">
                </label>
                <p class="aide">Si le titre est vide, la question est utilisée comme titre, ou « Information » pour un texte libre.</p>
                <label>Type <select name="type"><?php foreach ($types as $cle => $libelle): ?><option value="<?= e($cle) ?>"<?= ($edition['type'] ?? 'texte') === $cle ? ' selected' : '' ?>><?= e($libelle) ?></option><?php endforeach; ?></select></label>
                <label>Choix possibles <textarea name="options" rows="4"><?= e(implode("\n", $edition['options'] ?? [])) ?></textarea></label>
                <label class="choix-formulaire"><input type="checkbox" name="obligatoire" value="1"<?= !empty($edition['obligatoire']) ? ' checked' : '' ?>> Réponse obligatoire</label>
                <label class="choix-formulaire"><input type="checkbox" name="afficher_apercu" value="1"<?= !empty($edition['afficher_apercu']) ? ' checked' : '' ?>> Afficher dans l’aperçu de l’événement</label>
                <p class="aide">Les réponses, y compris celles déjà enregistrées, seront visibles avec leur auteur par tous les utilisateurs ayant accès à l’événement.</p>
                <button>Enregistrer la question</button>
            </form>
        <?php elseif ($mode === 'informations'): ?>
            <h3><?= nl2br(e(titreChampApercu($champInformations))) ?></h3>
            <?php if ($champInformations['type'] === 'texte_libre'): ?>
                <p><?= nl2br(e($champInformations['libelle'])) ?></p>
            <?php else: ?>
                <p class="aide">Toutes les réponses actuelles à cette question, de la plus récente à la plus ancienne.</p>
                <p><a class="bouton-principal" href="formulaires.php?id=<?= $id ?>&amp;formulaire=<?= $formulaireId ?>#ma-reponse">Répondre ou modifier ma réponse</a></p>
                <?php if (!$reponses): ?><p class="vide">Aucune réponse pour le moment.</p><?php endif; ?>
                <?php foreach ($reponses as $reponse): ?>
                    <article class="element<?= (int) $reponse['utilisateur_id'] === $utilisateurId ? ' reponse-personnelle' : '' ?>">
                        <strong><?= e($noms[(int) $reponse['utilisateur_id']] ?? 'Compte indisponible') ?><?= (int) $reponse['utilisateur_id'] === $utilisateurId ? ' (vous)' : '' ?></strong>
                        <?php if (is_array($reponse['valeur'])): ?>
                            <ul><?php foreach ($reponse['valeur'] as $element): ?><li><?= e($element) ?></li><?php endforeach; ?></ul>
                        <?php else: ?><p><?= nl2br(e($reponse['valeur'])) ?></p><?php endif; ?>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        <?php elseif ($mode === 'reponses'): ?>
            <h3>Historique des réponses</h3>
            <p class="aide">Chaque enregistrement est conservé avec les questions qui étaient affichées.</p>
            <?php if (!$reponses): ?><p class="vide">Aucune réponse pour le moment.</p><?php endif; ?>
            <?php foreach ($reponses as $reponse): ?>
                <?php $questionsReponse = json_decode($reponse['structure_json'], true, 512, JSON_THROW_ON_ERROR); $valeursReponse = json_decode($reponse['valeurs_json'], true, 512, JSON_THROW_ON_ERROR); ?>
                <article class="element"><strong><?= e($noms[(int) $reponse['utilisateur_id']] ?? 'Compte indisponible') ?></strong> — <?= e($reponse['cree_le']) ?>
                    <dl><?php foreach ($questionsReponse as $question): $valeur = $valeursReponse[$question['id']] ?? ''; ?>
                        <dt><?= nl2br(e($question['libelle'])) ?></dt>
                        <?php if ($question['type'] !== 'texte_libre'): ?>
                            <?php if ($question['type'] === 'liste' && is_array($valeur) && $valeur): ?>
                                <dd><ul><?php foreach ($valeur as $element): ?><li><?= e($element) ?></li><?php endforeach; ?></ul></dd>
                            <?php else: ?><dd><?= nl2br(e(is_array($valeur) ? implode(', ', $valeur) : (string) $valeur)) ?></dd><?php endif; ?>
                        <?php endif; ?>
                    <?php endforeach; ?></dl>
                </article>
            <?php endforeach; ?>
        <?php else: ?>
            <?php if (isset($_GET['enregistre'])): ?><p role="status">Votre réponse a été enregistrée.</p><?php endif; ?>
            <?php if (!$champs): ?><p class="vide">Ce formulaire ne contient pas encore de questions.</p><?php else: ?>
            <?php if (array_filter($champs, static fn($champ) => !empty($champ['afficher_apercu']) && $champ['type'] !== 'texte_libre')): ?>
                <p class="aide">Les réponses indiquées comme visibles dans l’aperçu sont affichées avec votre nom à tous les utilisateurs ayant accès à l’événement.</p>
            <?php endif; ?>
            <form method="post" id="ma-reponse">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="repondre"><input type="hidden" name="version" value="<?= (int) $version['id'] ?>">
                <?php foreach ($champs as $champ): $valeur = $valeurs[$champ['id']] ?? (in_array($champ['type'], ['choix_multiples', 'liste'], true) ? [] : ''); $nomChamp = 'valeurs[' . $champ['id'] . ']'; ?>
                    <?php if (!empty($champ['afficher_apercu']) && $champ['type'] !== 'texte_libre'): ?><p class="aide">Réponse visible dans l’aperçu de l’événement.</p><?php endif; ?>
                    <?php if ($champ['type'] === 'texte_libre'): ?>
                        <p class="texte-formulaire"><?= nl2br(e($champ['libelle'])) ?></p>
                    <?php elseif ($champ['type'] === 'liste'): ?>
                        <fieldset class="coordonnees liste-libre" data-maximum="<?= LISTE_ELEMENTS_MAX ?>">
                            <legend><?= e($champ['libelle']) ?><?= $champ['obligatoire'] ? ' *' : '' ?></legend>
                            <p class="aide">Jusqu’à <?= LISTE_ELEMENTS_MAX ?> éléments de 255 caractères maximum. <?= $champ['obligatoire'] ? 'Au moins un élément est requis.' : '' ?></p>
                            <label class="saisie-liste">Un élément par ligne
                                <textarea name="<?= e($nomChamp) ?>" rows="3"><?= e(is_array($valeur) ? implode("\n", $valeur) : '') ?></textarea>
                            </label>
                            <div class="elements-liste" hidden></div>
                            <button type="button" class="ajouter-element-liste" hidden>Ajouter un élément</button>
                            <p class="aide etat-liste" role="status" hidden></p>
                        </fieldset>
                    <?php elseif ($champ['type'] === 'choix_multiples'): ?>
                        <fieldset class="coordonnees"><legend><?= e($champ['libelle']) ?><?= $champ['obligatoire'] ? ' *' : '' ?></legend>
                        <?php foreach ($champ['options'] as $option): ?><label class="choix-formulaire"><input type="checkbox" name="<?= e($nomChamp) ?>[]" value="<?= e($option) ?>"<?= is_array($valeur) && in_array($option, $valeur, true) ? ' checked' : '' ?>> <?= e($option) ?></label><?php endforeach; ?></fieldset>
                    <?php else: ?>
                        <label><?= e($champ['libelle']) ?><?= $champ['obligatoire'] ? ' *' : '' ?>
                        <?php if ($champ['type'] === 'texte_long'): ?><textarea name="<?= e($nomChamp) ?>" rows="4"<?= $champ['obligatoire'] ? ' required' : '' ?>><?= e((string) $valeur) ?></textarea>
                        <?php elseif (in_array($champ['type'], ['choix', 'oui_non'], true)): ?><select name="<?= e($nomChamp) ?>"<?= $champ['obligatoire'] ? ' required' : '' ?>><option value="">Choisir…</option><?php foreach ($champ['type'] === 'oui_non' ? ['Oui', 'Non'] : $champ['options'] as $option): ?><option value="<?= e($option) ?>"<?= $valeur === $option ? ' selected' : '' ?>><?= e($option) ?></option><?php endforeach; ?></select>
                        <?php else: $typeHtml = ['texte' => 'text', 'nombre' => 'number', 'date' => 'date', 'email' => 'email'][$champ['type']]; ?><input type="<?= $typeHtml ?>" name="<?= e($nomChamp) ?>" value="<?= e((string) $valeur) ?>"<?= $champ['type'] === 'nombre' ? ' step="any"' : '' ?><?= $champ['type'] === 'texte' ? ' maxlength="255"' : '' ?><?= $champ['obligatoire'] ? ' required' : '' ?>>
                        <?php endif; ?></label>
                    <?php endif; ?>
                <?php endforeach; ?>
                <button>Enregistrer ma réponse</button>
            </form><?php endif; ?>
        <?php endif; ?>
        </section>
    <?php endif; ?>
</main>
<?php if ($formulaire && $mode === 'repondre'): ?><script src="formulaires-listes.js"></script><?php endif; ?>
<?php if ($formulaire && $mode === 'modifier' && count($champs) > 1): ?><script src="formulaires-ordre.js"></script><?php endif; ?>
</body>
</html>
