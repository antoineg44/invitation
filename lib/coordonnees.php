<?php
declare(strict_types=1);

function analyserCoordonnees(string $latitude, string $longitude): array|false
{
    $latitude = str_replace(',', '.', trim($latitude));
    $longitude = str_replace(',', '.', trim($longitude));

    if ($latitude === '' && $longitude === '') {
        return [null, null];
    }

    $format = '/\A[+-]?[0-9]{1,3}(?:\.[0-9]{1,7})?\z/';
    if (preg_match($format, $latitude) !== 1 || preg_match($format, $longitude) !== 1
        || (float) $latitude < -90 || (float) $latitude > 90
        || (float) $longitude < -180 || (float) $longitude > 180) {
        return false;
    }

    return [$latitude, $longitude];
}
