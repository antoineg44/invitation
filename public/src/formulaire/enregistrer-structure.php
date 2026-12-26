<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/lib/initialisation.php';
require_once __DIR__ . '/../../app/lib/formulaire.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function repondreJson(int $code, array $donnees): never
{
    http_response_code($code);

    echo json_encode(
        $donnees,
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    repondreJson(405, [
        'succes' => false,
        'message' => 'Méthode non autorisée.',
    ]);
}

$csrfToken = jetonCsrf();

$jetonEnvoye = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

if (
    !is_string($jetonEnvoye)
    || !hash_equals($csrfToken, $jetonEnvoye)
) {
    repondreJson(403, [
        'succes' => false,
        'message' => 'Jeton de sécurité invalide.',
    ]);
}


$contenu = file_get_contents('php://input');

try {
    $donnees = json_decode(
        $contenu,
        true,
        512,
        JSON_THROW_ON_ERROR
    );
} catch (JsonException $exception) {
    repondreJson(400, [
        'succes' => false,
        'message' => 'Données JSON invalides.',
    ]);
}

if (!is_array($donnees)) {
    repondreJson(400, [
        'succes' => false,
        'message' => 'Données invalides.',
    ]);
}

$id = filter_var(
    $donnees['formulaire_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

$champs = $donnees['champs'] ?? null;

if ($id === false || !is_array($champs) || !array_is_list($champs)) {
    repondreJson(400, [
        'succes' => false,
        'message' => 'Structure du formulaire invalide.',
    ]);
}

try {
    $baseFormulaires = connecterBaseFormulaires();

    enregistrerStructureFormulaire(
        $baseFormulaires,
        $id,
        $utilisateurId,
        $champs
    );

    repondreJson(200, [
        'succes' => true,
        'message' => 'Formulaire enregistré.',
    ]);

} catch (InvalidArgumentException $exception) {
    repondreJson(422, [
        'succes' => false,
        'message' => $exception->getMessage(),
    ]);

} catch (RuntimeException $exception) {
    repondreJson(403, [
        'succes' => false,
        'message' => $exception->getMessage(),
    ]);

} catch (Throwable $exception) {
    error_log(
        'Erreur de sauvegarde de structure : '
        . $exception->getMessage()
    );

    repondreJson(500, [
        'succes' => false,
        'message' => 'Impossible d’enregistrer le formulaire.',
    ]);
}
