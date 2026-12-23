<?php
declare(strict_types=1);

$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

session_set_cookie_params([
    'lifetime' => 0,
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

require_once '/var/www/compte/config/database.php';
require_once '/var/www/compte/config/services.php';

try {
    $autorise = utilisateurAAccesService(
        $pdo,
        (int) $_SESSION['utilisateur_id'],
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
