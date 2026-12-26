<aside class="navigation">

    <div class="logo">
        <span class="logo-icone">F</span>
        <span>Formulaires</span>
    </div>

    <nav>
        <span class="navigation-titre">ESPACE DE TRAVAIL</span>

        <a href="/formulaires/public/index.php"
           class="<?= ($_SERVER['SCRIPT_NAME'] ?? '') === '/formulaires/public/index.php' ? 'actif' : '' ?>">
            <span>⌂</span>
            Tableau de bord
        </a>

        <a href="/formulaires/public/formulaires/index.php">
            <span>▤</span>
            Mes formulaires
        </a>

        <a href="/formulaires/public/formulaires/creer.php">
            <span>＋</span>
            Créer un formulaire
        </a>

        <span class="navigation-titre navigation-secondaire">
            GESTION
        </span>

        <a href="/formulaires/public/reponses/index.php">
            <span>☷</span>
            Réponses
        </a>
    </nav>

    <div class="navigation-bas">
        <div class="profil">
            <div class="profil-avatar">U</div>

            <div>
                <strong>Mon compte</strong>
                <small>Administration</small>
            </div>
        </div>
    </div>

</aside>
