<?php
declare(strict_types=1);

const LISTE_ELEMENTS_MAX = 100;

function typesChampsInvitation(): array
{
    return [
        'texte_libre' => 'Texte libre (sans réponse)',
        'texte' => 'Texte court',
        'texte_long' => 'Texte long',
        'nombre' => 'Nombre',
        'date' => 'Date',
        'oui_non' => 'Oui/non',
        'choix' => 'Choix unique',
        'choix_multiples' => 'Choix multiples',
        'liste' => 'Liste libre',
        'email' => 'Adresse mail',
    ];
}

function titreChampApercu(array $champ): string
{
    $titre = trim($champ['titre_apercu'] ?? '');
    return $titre !== '' ? $titre : ($champ['type'] === 'texte_libre' ? 'Information' : $champ['libelle']);
}

function reordonnerChampsFormulaire(array $champs, mixed $ordre): array|false
{
    if (!is_array($ordre) || count($ordre) !== count($champs)) {
        return false;
    }
    $parId = array_column($champs, null, 'id');
    $resultat = [];
    foreach ($ordre as $id) {
        if (!is_string($id) || !isset($parId[$id])) {
            return false;
        }
        $resultat[] = $parId[$id];
        unset($parId[$id]);
    }
    return $parId ? false : $resultat;
}

function validerValeursFormulaire(array $champs, array $donnees, array &$erreurs): array
{
    $valeurs = [];
    foreach ($champs as $champ) {
        $id = $champ['id'];
        $type = $champ['type'];
        if ($type === 'texte_libre') {
            continue;
        }
        $brut = $donnees[$id] ?? ($type === 'choix_multiples' ? [] : '');
        $valide = true;
        if ($type === 'liste') {
            if (is_string($brut)) {
                $brut = preg_split('/\R/u', $brut);
            }
            $valide = is_array($brut) && count($brut) <= LISTE_ELEMENTS_MAX;
            $valeur = [];
            if (is_array($brut)) {
                foreach ($brut as $element) {
                    if (!is_string($element) || preg_match('//u', $element) !== 1) {
                        $valide = false;
                        continue;
                    }
                    if (preg_match('/\A.{0,255}\z/us', $element) !== 1 || preg_match('/\R/u', $element) !== 0) {
                        $valide = false;
                    }
                    $element = trim($element);
                    if ($element !== '') {
                        $valeur[] = $element;
                    }
                }
            }
        } elseif ($type === 'choix_multiples') {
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
        if ($champ['type'] === 'texte_libre'
            || !isset($anciens[$id], $anciennesValeurs[$id]) || $anciens[$id]['type'] !== $champ['type']) {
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

function preparerChampsApercu(array $champs, array $reponses): array
{
    $resultat = [];
    $indexes = [];
    foreach ($champs as $champ) {
        if (empty($champ['afficher_apercu'])) {
            continue;
        }
        $indexes[$champ['id']] = count($resultat);
        $resultat[] = ['champ' => $champ, 'reponses' => []];
    }

    $champsVisibles = array_column($resultat, 'champ');
    foreach ($reponses as $reponse) {
        $valeurs = reprendreValeursFormulaire($champsVisibles, $reponse['champs'], $reponse['valeurs']);
        foreach ($indexes as $id => $index) {
            if (!array_key_exists($id, $valeurs) || $valeurs[$id] === '' || $valeurs[$id] === []) {
                continue;
            }
            $resultat[$index]['reponses'][] = [
                'utilisateur_id' => $reponse['utilisateur_id'],
                'valeur' => $valeurs[$id],
            ];
        }
    }
    return $resultat;
}

function limiterReponsesApercu(array $reponses, int $utilisateurId): array
{
    $selection = array_slice($reponses, 0, 10);
    if (count($reponses) <= 10) {
        return $selection;
    }

    $position = 0;
    foreach ($reponses as $reponse) {
        if ((int) $reponse['utilisateur_id'] === $utilisateurId) {
            if ($position >= 10) {
                $selection[9] = $reponse;
            }
            break;
        }
        $position++;
    }
    return $selection;
}
