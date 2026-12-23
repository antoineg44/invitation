<?php
declare(strict_types=1);

require_once __DIR__ . '/invitation.php';

$id = idEvenement();
$csrfToken = jetonCsrf();
$gestionMateriel = $gestionMateriel ?? false;
$gestionPlats = !$gestionJeux && !$gestionMateriel;
$page = $gestionMateriel ? 'materiel.php' : ($gestionJeux ? 'jeu.php' : 'Plat.php');
$table = $gestionMateriel ? 'materiel' : ($gestionJeux ? 'jeux' : 'plats');
$rubrique = $gestionMateriel ? 'afficher_materiel' : ($gestionJeux ? 'afficher_jeux' : 'afficher_plats');
$titrePage = $gestionMateriel ? 'Matériel' : ($gestionJeux ? 'Jeux extérieurs' : 'Plats et boissons');
$objet = $gestionMateriel ? 'du matériel' : ($gestionJeux ? 'un jeu' : 'un plat ou une boisson');
$introuvable = $gestionMateriel ? 'Matériel introuvable.' : ($gestionJeux ? 'Jeu introuvable.' : 'Plat introuvable.');
$types = typesPlats();
$filtre = $gestionPlats ? ($_GET['type'] ?? '') : '';
if (!is_string($filtre) || ($filtre !== '' && !isset($types[$filtre]))) {
    http_response_code(400);
    exit('Type de plat invalide.');
}

$action = '';
$elementId = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifierJetonCsrf($csrfToken);
    $action = $_POST['action'] ?? '';
    if (!is_string($action) || !in_array($action, ['ajouter', 'modifier', 'supprimer'], true)) {
        http_response_code(400);
        exit('Action invalide.');
    }
    if ($action !== 'ajouter') {
        $elementId = filter_var(
            $_POST['element_id'] ?? $_POST['plat_id'] ?? null,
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
    $elementId = filter_var(
        $_GET[$action],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => 4294967295]]
    );
}
if ($elementId === false) {
    http_response_code(404);
    exit($introuvable);
}
session_write_close();

$nom = '';
$type = '';
$description = '';
$quantite = '1';
$erreurs = [];
$elementSelectionne = null;

try {
    $baseInvitation = connecterBaseInvitation();
    $evenement = chargerEvenementRubrique($baseInvitation, $id, $rubrique, $_SERVER['REQUEST_METHOD'] === 'POST');
    $couleur = couleurEvenement($evenement['couleur']);
    $couleurTexte = couleurTextePourFond($couleur);

    if ($elementId !== null) {
        $requete = $baseInvitation->prepare(
            'SELECT nom, description' . ($gestionPlats ? ', type' : '') . ($gestionMateriel ? ', quantite' : '') . ' FROM ' . $table . '
             WHERE id = :element_id AND evenement_id = :evenement_id AND utilisateur_id = :utilisateur_id'
        );
        $requete->execute([
            'element_id' => $elementId,
            'evenement_id' => $id,
            'utilisateur_id' => $utilisateurId,
        ]);
        $elementSelectionne = $requete->fetch();
        if ($elementSelectionne === false) {
            if ($baseInvitation->inTransaction()) {
                $baseInvitation->rollBack();
            }
            http_response_code(404);
            exit($introuvable);
        }
        $nom = $elementSelectionne['nom'];
        if ($gestionPlats) {
            $type = $elementSelectionne['type'];
        }
        if ($gestionMateriel) {
            $quantite = (string) $elementSelectionne['quantite'];
        }
        $description = $elementSelectionne['description'];
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($action === 'supprimer') {
            $requete = $baseInvitation->prepare(
                'DELETE FROM ' . $table . '
                 WHERE id = :element_id AND evenement_id = :evenement_id AND utilisateur_id = :utilisateur_id'
            );
            $requete->execute([
                'element_id' => $elementId,
                'evenement_id' => $id,
                'utilisateur_id' => $utilisateurId,
            ]);
            if ($requete->rowCount() === 0) {
                $baseInvitation->rollBack();
                http_response_code(404);
                exit($introuvable);
            }
            $baseInvitation->commit();
            header('Location: ' . $page . '?id=' . $id, true, 303);
            exit;
        }

        $nom = is_string($_POST['nom'] ?? null) ? trim($_POST['nom']) : '';
        $type = is_string($_POST['type'] ?? null) ? $_POST['type'] : '';
        $description = is_string($_POST['description'] ?? null) ? trim($_POST['description']) : '';
        $quantiteBrute = $_POST['quantite'] ?? '';
        $quantite = is_string($quantiteBrute) ? trim($quantiteBrute) : '';
        if (preg_match('/\A.{1,255}\z/us', $nom) !== 1) {
            $erreurs[] = 'Le nom doit contenir entre 1 et 255 caractères.';
        }
        if ($gestionPlats && !isset($types[$type])) {
            $erreurs[] = 'Veuillez choisir un type valide.';
        }
        if ($gestionMateriel) {
            $quantiteValide = filter_var(
                $quantite,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1, 'max_range' => 4294967295]]
            );
            if ($quantiteValide === false) {
                $erreurs[] = 'La quantité doit être un nombre entier entre 1 et 4 294 967 295.';
            }
        }
        if ((isset($_POST['description']) && !is_string($_POST['description']))
            || strlen($description) > 65535 || preg_match('//u', $description) !== 1) {
            $erreurs[] = 'La description doit être un texte valide de 65 535 octets maximum.';
        }
        if ($erreurs) {
            $baseInvitation->rollBack();
            http_response_code(422);
        } else {
            $parametres = [
                'nom' => $nom,
                'description' => $description,
                'evenement_id' => $id,
                'utilisateur_id' => $utilisateurId,
            ];
            if ($gestionPlats) {
                $parametres['type'] = $type;
            }
            if ($gestionMateriel) {
                $parametres['quantite'] = $quantiteValide;
            }
            if ($action === 'modifier') {
                $requete = $baseInvitation->prepare(
                    'UPDATE ' . $table . ' SET nom = :nom, description = :description'
                    . ($gestionPlats ? ', type = :type' : '') . ($gestionMateriel ? ', quantite = :quantite' : '') . '
                     WHERE id = :element_id AND evenement_id = :evenement_id AND utilisateur_id = :utilisateur_id'
                );
                $parametres['element_id'] = $elementId;
            } else {
                $requete = $baseInvitation->prepare(
                    'INSERT INTO ' . $table . ' (nom, description, evenement_id, utilisateur_id'
                    . ($gestionPlats ? ', type' : '') . ($gestionMateriel ? ', quantite' : '') . ')
                     VALUES (:nom, :description, :evenement_id, :utilisateur_id'
                    . ($gestionPlats ? ', :type' : '') . ($gestionMateriel ? ', :quantite' : '') . ')'
                );
            }
            $requete->execute($parametres);
            if ($action === 'modifier' && $requete->rowCount() === 0) {
                $verification = $baseInvitation->prepare(
                    'SELECT id FROM ' . $table . '
                     WHERE id = :element_id AND evenement_id = :evenement_id AND utilisateur_id = :utilisateur_id'
                );
                $verification->execute([
                    'element_id' => $elementId,
                    'evenement_id' => $id,
                    'utilisateur_id' => $utilisateurId,
                ]);
                if ($verification->fetch() === false) {
                    $baseInvitation->rollBack();
                    http_response_code(404);
                    exit($introuvable);
                }
            }
            $baseInvitation->commit();
            header('Location: ' . $page . '?id=' . $id, true, 303);
            exit;
        }
    }

    $sql = 'SELECT id, nom, description, utilisateur_id'
        . ($gestionPlats ? ', type' : '') . ($gestionMateriel ? ', quantite' : '') . ' FROM ' . $table . ' WHERE evenement_id = :evenement_id';
    $parametres = ['evenement_id' => $id];
    if ($filtre !== '') {
        $sql .= ' AND type = :type';
        $parametres['type'] = $filtre;
    }
    $requete = $baseInvitation->prepare($sql . ($gestionPlats ? ' ORDER BY type, nom, id' : ' ORDER BY nom, id'));
    $requete->execute($parametres);
    $elements = $requete->fetchAll();
    $nomsUtilisateurs = chargerNomsUtilisateurs($pdo, array_column($elements, 'utilisateur_id'));
} catch (Throwable $exception) {
    if (isset($baseInvitation) && $baseInvitation->inTransaction()) {
        $baseInvitation->rollBack();
    }
    error_log('Erreur de gestion des ' . $table . ' : ' . $exception->getMessage());
    http_response_code(500);
    exit($gestionMateriel
        ? 'Impossible de charger ou d’enregistrer le matériel.'
        : ($gestionJeux ? 'Impossible de charger ou d’enregistrer les jeux.' : 'Impossible de charger ou d’enregistrer les plats et boissons.'));
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titrePage) ?> | Invitations</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="theme-evenement" style="--couleur-evenement: <?= e($couleur) ?>; --couleur-texte: <?= e($couleurTexte) ?>">
    <main class="page-secondaire">
        <a class="retour" href="overview.php?id=<?= $id ?>">← Retour à l’événement</a>
        <header class="hero-secondaire">
            <span class="sur-titre">Pour se retrouver</span>
            <h1><?= e($titrePage) ?></h1>
            <p><?= e($evenement['nom']) ?></p>
        </header>

        <?php if ($action === 'supprimer' && $elementSelectionne !== null): ?>
            <section class="panneau">
                <h2>Supprimer <?= e($objet) ?></h2>
                <p>Voulez-vous vraiment supprimer « <?= e($elementSelectionne['nom']) ?> » ?</p>
                <form method="post" action="<?= e($page) ?>?id=<?= $id ?>">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="action" value="supprimer">
                    <input type="hidden" name="element_id" value="<?= $elementId ?>">
                    <button class="danger" type="submit">Confirmer la suppression</button>
                </form>
                <p><a href="<?= e($page) ?>?id=<?= $id ?>">Annuler</a></p>
            </section>
        <?php else: ?>
            <?php if ($action === 'modifier'): ?>
                <section class="panneau">
                    <h2>Modifier <?= e($objet) ?></h2>
            <?php else: ?>
                <form id="ouvrir-ajout" method="get" action="<?= e($page) ?>">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <button type="submit" name="ajouter" value="1">Ajouter <?= e($objet) ?></button>
                </form>
                <dialog id="popup-ajout" aria-labelledby="titre-ajout"<?= isset($_GET['ajouter']) || ($action === 'ajouter' && $erreurs) ? ' open' : '' ?>>
                    <h2 id="titre-ajout">Ajouter <?= e($objet) ?></h2>
            <?php endif; ?>
                <?php if ($erreurs): ?>
                    <ul class="erreurs" role="alert">
                        <?php foreach ($erreurs as $erreur): ?>
                            <li><?= e($erreur) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <form method="post" action="<?= e($page) ?>?id=<?= $id ?>">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="action" value="<?= $action === 'modifier' ? 'modifier' : 'ajouter' ?>">
                    <?php if ($action === 'modifier'): ?>
                        <input type="hidden" name="element_id" value="<?= $elementId ?>">
                    <?php endif; ?>
                    <label>Nom
                        <input type="text" name="nom" maxlength="255" required value="<?= e($nom) ?>">
                    </label>
                    <?php if ($gestionPlats): ?>
                        <label>Type
                            <select name="type" required>
                                <option value="">Choisir un type</option>
                                <?php foreach ($types as $valeur => $libelle): ?>
                                    <option value="<?= e($valeur) ?>"<?= $type === $valeur ? ' selected' : '' ?>><?= e($libelle) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    <?php endif; ?>
                    <?php if ($gestionMateriel): ?>
                        <label>Quantité
                            <input type="number" name="quantite" min="1" max="4294967295" step="1" required value="<?= e($quantite) ?>">
                        </label>
                    <?php endif; ?>
                    <label>Description
                        <textarea name="description" rows="4"><?= e($description) ?></textarea>
                    </label>
                    <button type="submit"><?= $action === 'modifier' ? 'Enregistrer' : 'Ajouter' ?></button>
                </form>
                <?php if ($action === 'modifier'): ?>
                    <p><a href="<?= e($page) ?>?id=<?= $id ?>">Annuler</a></p>
                </section>
            <?php else: ?>
                    <p><a id="fermer-ajout" href="<?= e($page) ?>?id=<?= $id ?>">Annuler</a></p>
                </dialog>
            <?php endif; ?>
        <?php endif; ?>

        <section class="panneau">
            <h2><?= $gestionMateriel ? 'Matériel à apporter' : ($gestionJeux ? 'Jeux extérieurs' : 'Plats et boissons à apporter') ?></h2>
            <?php if ($gestionPlats): ?>
                <form method="get" action="<?= e($page) ?>">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <label>Filtrer par type
                        <select name="type">
                            <option value="">Tous les types</option>
                            <?php foreach ($types as $valeur => $libelle): ?>
                                <option value="<?= e($valeur) ?>"<?= $filtre === $valeur ? ' selected' : '' ?>><?= e($libelle) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <button type="submit">Filtrer</button>
                </form>
                <p>Les plats et boissons sont triés par type.</p>
            <?php endif; ?>
            <?php if (!$elements): ?>
                <p class="vide"><?= $gestionMateriel ? 'Aucun matériel pour le moment.' : ($gestionJeux ? 'Aucun jeu pour le moment.' : 'Aucun plat ou boisson pour ce type.') ?></p>
            <?php else: ?>
                <?php foreach ($elements as $element): ?>
                    <article class="element">
                        <h3><?= e($element['nom']) ?></h3>
                        <?php if ($gestionPlats): ?>
                            <p>Type : <?= e($types[$element['type']]) ?></p>
                        <?php endif; ?>
                        <?php if ($gestionMateriel): ?>
                            <p>Quantité : <?= (int) $element['quantite'] ?></p>
                        <?php endif; ?>
                        <p>Apporté par : <?= e($nomsUtilisateurs[(int) $element['utilisateur_id']] ?? 'Compte indisponible') ?></p>
                        <?php if ($element['description'] !== ''): ?>
                            <p><?= nl2br(e($element['description'])) ?></p>
                        <?php endif; ?>
                        <?php if ((int) $element['utilisateur_id'] === $utilisateurId): ?>
                            <div class="actions">
                                <a href="<?= e($page) ?>?id=<?= $id ?>&amp;modifier=<?= (int) $element['id'] ?>">Modifier</a>
                                <a href="<?= e($page) ?>?id=<?= $id ?>&amp;supprimer=<?= (int) $element['id'] ?>">Supprimer</a>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    </main>
    <script>
        const popupAjout = document.getElementById('popup-ajout');
        const ouvrirAjout = document.getElementById('ouvrir-ajout');
        const fermerAjout = document.getElementById('fermer-ajout');

        if (popupAjout && ouvrirAjout && fermerAjout && typeof popupAjout.showModal === 'function') {
            if (popupAjout.open) {
                popupAjout.close();
                popupAjout.showModal();
            }
            ouvrirAjout.addEventListener('submit', function (event) {
                event.preventDefault();
                if (!popupAjout.open) {
                    popupAjout.showModal();
                }
            });
            fermerAjout.addEventListener('click', function (event) {
                event.preventDefault();
                popupAjout.close();
            });
        }
    </script>
</body>
</html>
