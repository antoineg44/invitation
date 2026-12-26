<?php
declare(strict_types=1);

require_once __DIR__ . '/securite.php';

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
        'formulaires'
    );
} catch (Throwable $exception) {
    error_log(
        'Erreur de vérification des droits formulaires : '
        . $exception->getMessage()
    );

    http_response_code(500);
    exit('Impossible de vérifier vos autorisations.');
}

if (!$autorise) {
    http_response_code(403);
    exit('Accès non autorisé.');
}

function connecterBaseFormulaires(): PDO
{
    $cheminConfiguration = '/etc/formulaires/database.php';

    if (!is_readable($cheminConfiguration)) {
        throw new RuntimeException(
            'Configuration de la base formulaires inaccessible.'
        );
    }

    $configuration = require $cheminConfiguration;

    return new PDO(
        $configuration['dsn'],
        $configuration['utilisateur'],
        $configuration['mot_de_passe'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
}
