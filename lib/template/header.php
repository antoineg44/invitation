<?php
declare(strict_types=1);

$titrePage = $titrePage ?? 'Tableau de bord';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title><?= e($titrePage) ?> | Formulaires</title>

    <link rel="stylesheet" href="/formulaires/assets/css/style.css">
</head>
<body>

<div class="application">

    <?php require __DIR__ . '/navigation.php'; ?>

    <main class="contenu-principal">
