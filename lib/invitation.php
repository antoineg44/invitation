<?php
declare(strict_types=1);

require_once __DIR__ . '/couleur.php';

$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

const SESSION_DUREE = 60 * 60 * 24 * 2;

ini_set('session.gc_maxlifetime', (string) SESSION_DUREE);

session_set_cookie_params([
    'lifetime' => SESSION_DUREE,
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

$utilisateurId = (int) $_SESSION['utilisateur_id'];

require_once '/var/www/compte/config/database.php';
require_once '/var/www/compte/config/services.php';

try {
    $autorise = utilisateurAAccesService(
        $pdo,
        $utilisateurId,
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

function connecterBaseInvitation(): PDO
{
    $cheminConfiguration = '/etc/invitation/database.php';
    if (!is_readable($cheminConfiguration)) {
        throw new RuntimeException('Configuration de la base invitation inaccessible.');
    }

    $configuration = require $cheminConfiguration;
    return new PDO(
        $configuration['dsn'],
        $configuration['utilisateur'],
        $configuration['mot_de_passe'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
}

function e(string $valeur): string
{
    return htmlspecialchars($valeur, ENT_QUOTES, 'UTF-8');
}

function typesPlats(): array
{
    return [
        'apero' => 'Apéro',
        'sale' => 'Salé',
        'sucre' => 'Sucré',
        'boisson_sans_alcool' => 'Boisson sans alcool',
        'boisson_avec_alcool' => 'Boisson avec alcool',
        'autre' => 'Autre',
    ];
}

function chargerNomsUtilisateurs(PDO $baseComptes, array $identifiants): array
{
    $identifiants = array_values(array_unique(array_map('intval', $identifiants)));
    $noms = [];

    foreach (array_chunk($identifiants, 500) as $groupe) {
        $parametres = implode(',', array_fill(0, count($groupe), '?'));
        $requete = $baseComptes->prepare(
            "SELECT id, identifiant FROM utilisateurs WHERE id IN ($parametres)"
        );
        $requete->execute($groupe);
        while ($compte = $requete->fetch(PDO::FETCH_ASSOC)) {
            $noms[(int) $compte['id']] = $compte['identifiant'];
        }
    }

    if (count($noms) !== count($identifiants)) {
        error_log('Certains comptes associés aux événements sont introuvables.');
    }

    return $noms;
}

function jetonCsrf(): string
{
    $jeton = $_SESSION['csrf_token'] ?? '';
    if (!is_string($jeton) || $jeton === '') {
        $jeton = bin2hex(random_bytes(32));
        $_SESSION['csrf_token'] = $jeton;
    }

    return $jeton;
}

function verifierJetonCsrf(string $jeton): void
{
    $jetonEnvoye = $_POST['csrf_token'] ?? '';
    if (!is_string($jetonEnvoye) || !hash_equals($jeton, $jetonEnvoye)) {
        http_response_code(403);
        exit('Le formulaire a expiré. Veuillez réessayer.');
    }
}

function idEvenement(): int
{
    $id = filter_var(
        $_GET['id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => 4294967295]]
    );
    if ($id === false) {
        http_response_code(404);
        exit('Événement introuvable.');
    }

    return $id;
}

function chargerEvenement(PDO $baseInvitation, int $id, int $createurId): array|false
{
    $requete = $baseInvitation->prepare(
        'SELECT nom, date_evenement, heure_evenement, lieu, description_html, couleur, latitude, longitude,
                afficher_messages, afficher_plats, afficher_jeux, afficher_materiel
         FROM evenements WHERE id = :id AND createur_id = :createur_id'
    );
    $requete->execute(['id' => $id, 'createur_id' => $createurId]);
    return $requete->fetch();
}

function chargerEvenementRubrique(PDO $baseInvitation, int $id, string $rubrique, bool $verrouiller): array
{
    if (!in_array($rubrique, ['afficher_messages', 'afficher_plats', 'afficher_jeux', 'afficher_materiel'], true)) {
        throw new InvalidArgumentException('Rubrique inconnue.');
    }
    if ($verrouiller) {
        // Empêche une modification après désactivation concurrente de la rubrique.
        $baseInvitation->beginTransaction();
    }
    $requete = $baseInvitation->prepare(
        'SELECT nom, couleur, ' . $rubrique . ' FROM evenements WHERE id = :id' . ($verrouiller ? ' FOR UPDATE' : '')
    );
    $requete->execute(['id' => $id]);
    $evenement = $requete->fetch();
    if ($evenement === false || (int) $evenement[$rubrique] !== 1) {
        if ($verrouiller) {
            $baseInvitation->rollBack();
        }
        if ($evenement === false) {
            http_response_code(404);
            exit('Événement introuvable.');
        }
        http_response_code(403);
        exit('Cette rubrique est désactivée pour cet événement.');
    }
    return $evenement;
}
