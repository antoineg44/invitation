<?php
declare(strict_types=1);

function typesChampsInvitation(): array
{
    return [
        'texte' => 'Texte court',
        'texte_long' => 'Texte long',
        'nombre' => 'Nombre',
        'date' => 'Date',
        'oui_non' => 'Oui/non',
        'choix' => 'Choix unique',
        'choix_multiples' => 'Choix multiples',
        'email' => 'Adresse mail',
    ];
}

function validerValeursFormulaire(array $champs, array $donnees, array &$erreurs): array
{
    $valeurs = [];
    foreach ($champs as $champ) {
        $id = $champ['id'];
        $type = $champ['type'];
        $brut = $donnees[$id] ?? ($type === 'choix_multiples' ? [] : '');
        $valide = true;
        if ($type === 'choix_multiples') {
            $valide = is_array($brut) && count($brut) <= count($champ['options']);
            $valeur = [];
            if ($valide) {
                foreach ($brut as $option) {
                    if (!is_string($option) || !in_array($option, $champ['options'], true)
                        || in_array($option, $valeur, true)) {
                        $valide = false;
                        break;
                    }
                    $valeur[] = $option;
                }
            }
        } else {
            $valide = is_string($brut);
            $valeur = $valide ? trim($brut) : '';
            if ($valide && (strlen($valeur) > 65535 || preg_match('//u', $valeur) !== 1)) {
                $valide = false;
            }
            if ($valide && $valeur !== '') {
                if ($type === 'texte' && preg_match('/\A.{0,255}\z/us', $valeur) !== 1) {
                    $valide = false;
                } elseif ($type === 'nombre' && (!is_numeric($valeur) || !is_finite((float) $valeur))) {
                    $valide = false;
                } elseif ($type === 'email' && (strlen($valeur) > 254 || filter_var($valeur, FILTER_VALIDATE_EMAIL) === false)) {
                    $valide = false;
                } elseif ($type === 'date') {
                    $date = preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $valeur) === 1
                        ? DateTimeImmutable::createFromFormat('!Y-m-d', $valeur)
                        : false;
                    $valide = $date !== false && $date->format('Y-m-d') === $valeur && $valeur >= '1000-01-01';
                } elseif ($type === 'oui_non') {
                    $valide = in_array($valeur, ['Oui', 'Non'], true);
                } elseif ($type === 'choix') {
                    $valide = in_array($valeur, $champ['options'], true);
                }
            }
        }
        if (!$valide || ($champ['obligatoire'] && ($valeur === '' || $valeur === []))) {
            $erreurs[] = 'Réponse invalide ou manquante : ' . $champ['libelle'] . '.';
        }
        $valeurs[$id] = $valeur;
    }
    return $valeurs;
}

function reprendreValeursFormulaire(array $champs, array $anciensChamps, array $anciennesValeurs): array
{
    $anciens = array_column($anciensChamps, null, 'id');
    $resultat = [];
    foreach ($champs as $champ) {
        $id = $champ['id'];
        if (!isset($anciens[$id], $anciennesValeurs[$id]) || $anciens[$id]['type'] !== $champ['type']) {
            continue;
        }
        $valeur = $anciennesValeurs[$id];
        if ($champ['type'] === 'choix_multiples' && is_array($valeur)) {
            $valeur = array_values(array_intersect($valeur, $champ['options']));
        } elseif ($champ['type'] === 'choix' && !in_array($valeur, $champ['options'], true)) {
            $valeur = '';
        }
        $resultat[$id] = $valeur;
    }
    return $resultat;
}
