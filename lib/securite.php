<?php
declare(strict_types=1);

function e(?string $valeur): string
{
    return htmlspecialchars(
        $valeur ?? '',
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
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

    if (
        !is_string($jetonEnvoye)
        || !hash_equals($jeton, $jetonEnvoye)
    ) {
        http_response_code(403);
        exit('Le formulaire a expiré. Veuillez réessayer.');
    }
}

function genererJetonPublic(): string
{
    return bin2hex(random_bytes(32));
}
