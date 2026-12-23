<?php
declare(strict_types=1);

function estCouleurHex(string $couleur): bool
{
    return preg_match('/\A#[0-9a-fA-F]{6}\z/', $couleur) === 1;
}

function couleurEvenement(string $couleur): string
{
    $anciennesCouleurs = [
        'vert' => '#183f31',
        'bleu' => '#203b5e',
        'bordeaux' => '#542c3c',
        'prune' => '#443451',
        'brun' => '#513a28',
    ];
    $couleur = $anciennesCouleurs[$couleur] ?? $couleur;
    if (!estCouleurHex($couleur)) {
        throw new UnexpectedValueException('Couleur d’événement invalide.');
    }

    return strtolower($couleur);
}

function couleurTextePourFond(string $fond): string
{
    if (!estCouleurHex($fond)) {
        throw new InvalidArgumentException('Couleur de fond invalide.');
    }

    $composantes = [];
    foreach ([1, 3, 5] as $position) {
        $valeur = hexdec(substr($fond, $position, 2)) / 255;
        $composantes[] = $valeur <= 0.04045 ? $valeur / 12.92 : (($valeur + 0.055) / 1.055) ** 2.4;
    }
    $luminance = 0.2126 * $composantes[0] + 0.7152 * $composantes[1] + 0.0722 * $composantes[2];

    return ($luminance + 0.05) / 0.05 >= 1.05 / ($luminance + 0.05) ? '#000000' : '#ffffff';
}
