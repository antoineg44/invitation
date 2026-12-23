# Problème de génération de certificat :
sudo certbot certonly --manual --preferred-challenges dns -d invitation.partitions.ovh

Dans la zone DNS de ton domaine OVH, ajoute un enregistrement :
Champ               Valeur
Type	            TXT
Sous-domaine	    _acme-challenge.invitation
Zone text           xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx

relancer ensuite le script

## Base de données des événements

Sur le serveur MySQL/MariaDB, exécuter le script avec un compte administrateur
autorisé à créer une base et une table :

```sh
sudo mysql < init/database.sql
```

Le script crée la base `invitation` et la table `evenements` sans supprimer
les données existantes. Créer un compte MySQL dédié et lui accorder uniquement
le droit `SELECT` sur `invitation.evenements` pour l'affichage. Utiliser un
compte d'administration séparé pour ajouter ou modifier les événements.

Installer la configuration hors du répertoire public, puis renseigner le DSN,
le nom du compte dédié et son mot de passe :

```sh
sudo install -d -o root -g www-data -m 0750 /etc/invitation
sudo install -o root -g www-data -m 0640 init/database.example.php /etc/invitation/database.php
sudo editor /etc/invitation/database.php
```


sudo -u www-data php -r 'try { $f="/etc/invitation/database.php"; if (!is_readable($f)) throw new RuntimeException("Configuration inaccessible"); $c=require $f; $db=new PDO($c["dsn"], $c["utilisateur"], $c["mot_de_passe"], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); $db->query("SELECT nom, date_evenement, heure_evenement, lieu FROM evenements ORDER BY date_evenement, heure_evenement, id LIMIT 1"); echo "Connexion et table OK\n"; } catch (Throwable $e) { fwrite(STDERR, get_class($e).": ".$e->getMessage()."\n"); exit(1); }'

PHP doit disposer de l'extension PDO MySQL. Le serveur web doit pouvoir lire
la configuration ; ne pas déposer de mot de passe dans le dépôt Git.
La liste affiche tous les événements, triés par date puis par heure. Elle est
vide tant qu'aucun événement n'a été ajouté à la table.
