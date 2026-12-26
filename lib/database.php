<?php
declare(strict_types=1);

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

