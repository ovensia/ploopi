# Déployer Ploopi

Deux voies :

- **Docker** — le plus simple, pour essayer Ploopi ou pour une petite installation :
  guide pas à pas dans [`docker/LISEZMOI.md`](../docker/LISEZMOI.md) ;
- **installation manuelle** sur un serveur Debian / Ubuntu (Apache + PHP + MariaDB) :
  ce document.

Pour développer, voir plutôt [`developpement.md`](developpement.md).

---

## 1. Prérequis

| Composant | Version |
|---|---|
| PHP | **8.1 à 8.5** (éprouvé en CI sur chacune) |
| Extensions PHP | `mysqli`, `gd`, `zip`, `curl`, `xml`, `mbstring`, `openssl`, `memcached` ; `intl` et `exif` recommandées |
| Base de données | MariaDB 10.11 (version de la CI) ou MySQL |
| Serveur web | Apache 2.4 avec `mod_rewrite`, `mod_headers`, `mod_expires` et `AllowOverride All` |
| Outils | Composer, git |

Outils système facultatifs, utilisés par la GED (module `doc`) pour indexer et
prévisualiser les documents : `catdoc`, `poppler-utils` (`pdftotext`), `unrtf`,
`jhead`, `unoconv` / LibreOffice (conversions), `ffmpeg` (vignettes vidéo),
ImageMagick. En leur absence, les documents sont stockés normalement mais leur contenu
n'est pas indexé.

L'extension `memcached` n'est utile que si les sessions sont confiées à memcached
(`_PLOOPI_SESSION_HANDLER`). Sans elle, ajouter `--ignore-platform-req=ext-memcached`
aux commandes `composer install` ci-dessous.

## 2. Paquets (Debian / Ubuntu)

```sh
sudo apt update
sudo apt install --yes apache2 libapache2-mod-php mariadb-server composer git unzip \
    php php-cli php-mysql php-gd php-zip php-curl php-xml php-mbstring php-intl \
    php-memcached memcached \
    catdoc poppler-utils unrtf jhead unoconv ffmpeg imagemagick
sudo a2enmod rewrite headers expires
sudo systemctl restart apache2
```

## 3. Base de données

```sh
sudo mariadb -e "CREATE USER 'ploopi'@'localhost' IDENTIFIED BY 'un-vrai-mot-de-passe';
                 GRANT ALL PRIVILEGES ON ploopi.* TO 'ploopi'@'localhost';"
```

L'assistant d'installation supprime puis recrée la base (`utf8mb3`, collation
`utf8mb3_general_ci`) : inutile de la créer avant. Ploopi est en `utf8mb3` : tables
déclarées `utf8`, connexion en `utf8`. Ne pas convertir en `utf8mb4` la base d'un site
existant ou migré.

Le mode SQL par défaut de MariaDB (strict) convient au socle et aux modules livrés :
plus besoin de `sql-mode = NO_ENGINE_SUBSTITUTION`. Sur un site migré qui porte des
modules spécifiques, le garder tant qu'ils n'ont pas été éprouvés en mode strict
(une chaîne vide dans une colonne entière y fait échouer l'écriture).

## 4. Code et dépendances

```sh
sudo git clone -b STABLE-2.3 https://github.com/ovensia/ploopi.git /var/www/ploopi
cd /var/www/ploopi
sudo composer install --no-dev --no-interaction
sudo cp .htaccess_modele .htaccess
```

`STABLE-2.3` est la version stable, qui ne reçoit que des corrections ; `master` porte le
développement de la version suivante, à ne pas installer en production.

Le `.htaccess` refuse les chemins cachés (`.git/`…), les fichiers du dépôt (`*.md`,
`composer.*`, `*.yml`…) et les dossiers `tests/`, `docker/`, `screenshots/`. Mieux encore,
servir une copie sans historique : `git archive STABLE-2.3 | sudo tar -x -C /var/www/ploopi`
ou `rsync --exclude .git`.

`composer.lock` est versionné : l'installation est reproductible, avec les versions
éprouvées par la CI.

### Dossier des documents, hors de la racine web

L'assistant propose par défaut `../ploopi-data` : aucun document déposé ne peut y être
servi directement, même si la protection du `.htaccess` venait à sauter. Le créer
avant l'installation :

```sh
sudo mkdir /var/www/ploopi-data
sudo chown www-data:www-data /var/www/ploopi-data
```

### Droits des fichiers

Pendant l'installation, l'assistant écrit `config/config.php` :

```sh
sudo chown www-data:www-data /var/www/ploopi/config
```

Une fois l'assistant passé, le code appartient à root et n'est que lisible par Apache,
`config/` compris ; seuls `modules/` (installation des modules depuis le backoffice) et
le dossier des documents restent inscriptibles :

```sh
sudo tools/postinstall.sh www-data:www-data /var/www/ploopi-data
```

À relancer après chaque mise à jour du code.

## 5. Apache

`/etc/apache2/sites-available/ploopi.conf` :

```apacheconf
<VirtualHost *:80>
    ServerName ploopi.exemple.fr
    DocumentRoot /var/www/ploopi

    <Directory /var/www/ploopi>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

```sh
sudo a2dissite 000-default
sudo a2ensite ploopi
sudo systemctl reload apache2
```

Le `.htaccess` (copié de `.htaccess_modele`) porte les règles de réécriture du
frontoffice, interdit l'accès direct à `config/`, `bin/`, `data/`, `install/`… et sert
les versions `.gz` des JS/CSS.

En production, **servir le site en HTTPS** (Certbot :
`sudo apt install certbot python3-certbot-apache && sudo certbot --apache`), et
masquer la version d'Apache dans `/etc/apache2/conf-enabled/security.conf` :

```apacheconf
ServerTokens Prod
ServerSignature Off
```

et celle de PHP (`/etc/php/8.x/apache2/php.ini`) : `expose_php = Off`.

Passer `session.cookie_secure` à `On` en même temps que le HTTPS : le modèle livré le
laisse à `Off` (`.htaccess_modele`, bloc `mod_php.c`). Le certificat, délivré par une
autorité publique ou interne, se déclare ainsi :

```apacheconf
<VirtualHost *:443>
    ServerName ploopi.exemple.fr
    DocumentRoot /var/www/ploopi

    SSLEngine on
    SSLCertificateFile    /etc/ssl/certs/ploopi.exemple.fr.crt
    SSLCertificateKeyFile /etc/ssl/private/ploopi.exemple.fr.key

    <Directory /var/www/ploopi>
        AllowOverride All
        Require all granted
        php_flag session.cookie_secure On
    </Directory>
</VirtualHost>
```

Sous nginx et php-fpm, reporter les deux réglages de la même façon : `fastcgi_param
HTTPS on` et `session.cookie_secure = On` dans le pool.

### Terminaison TLS déléguée

Derrière un frontal qui termine le chiffrement (répartiteur, proxy inverse), PHP ne voit
pas le HTTPS : les URL absolues du socle (`_PLOOPI_BASEPATH` : redirections, liens
absolus) sont construites en `http://`. Faire voir le HTTPS à PHP sur le serveur que
joint le frontal :

```apacheconf
# Apache : le frontal pose X-Forwarded-Proto
SetEnvIf X-Forwarded-Proto "^https$" HTTPS=on
```

```nginx
# nginx + php-fpm, dans le bloc PHP (« nginx et php-fpm » ci-dessous)
fastcgi_param HTTPS on;
```

ou faire poser par le frontal l'en-tête `X-SSL-Request: 1`, que le socle reconnaît. À
défaut, fixer `define ('_PLOOPI_BASEPATH', 'https://ploopi.exemple.fr');` dans
`config/config.php`, chargé avant `include/constants.php` qui ne la définit que si elle
est absente. `_PLOOPI_PUBLIC_URL` (« Adresse publique », § 6) ne couvre que les liens des
courriels. Le drapeau `secure` du cookie, lui, est posé dès que le frontal envoie
`X-Forwarded-Proto: https`.

Derrière un répartiteur ou un proxy inverse, déclarer aussi son adresse dans
`_PLOOPI_TRUSTED_PROXIES` (`config/config.php`) : l'en-tête `X-Forwarded-For` n'est cru
que s'il vient de lui, et `Client-IP` jamais. Les règles d'IP des espaces et les adresses
des journaux reposent sur ce réglage.

### nginx et php-fpm

Le `.htaccess` ne vaut que pour Apache. Sous nginx, **ses refus doivent être repris** :
sans eux, `config/config.php` (et `_PLOOPI_SECRETKEY`) ou `data/` (documents, sessions,
journaux) sont servis en clair. `/etc/nginx/sites-available/ploopi` :

```nginx
server {
    listen 80;
    server_name ploopi.exemple.fr;
    root /var/www/ploopi;
    index index.php;
    charset utf-8;
    client_max_body_size 32m;

    # Versions .gz des JS et CSS (tools/compress.sh)
    gzip_static on;

    # Équivalent des refus du .htaccess : sans eux, config/config.php (clé secrète) et
    # data/ (documents, sessions, journaux) seraient servis
    location ~ (^|/)\.(?!well-known/)                                 { return 403; }
    location ~ ^/(config|bin|data|doc|docker|include|install|lang|screenshots|tests|tools)/ { return 403; }
    location ~ ^/vendor/.+/(samples|examples|tests?|docs?)/          { return 403; }
    location ~ \.(md|lock|ya?ml|model|dist|sh|log|sql|inc|bak)$      { return 403; }
    location ~ (^|/)(composer\.json|installed\.json|package\.json)$  { return 403; }
    location ~ ~$                                                    { return 403; }
    location ~ ^/[^/]+/.*\.txt$                                      { return 403; }
    location ~ ^/(cli|cron)$                                         { return 403; }

    # Frontoffice : URL réécrites (mêmes règles que le .htaccess)
    rewrite ^/(.*)-h([0-9]*)a([0-9]*)\.[a-z0-9]*(.*)$ /index.php?headingid=$2&articleid=$3$4 last;
    rewrite ^/(.*)-h([0-9]*)\.[a-zA-Z0-9]*(.*)$ /index.php?headingid=$2$3 last;
    rewrite ^/(.*)-a([0-9]*)\.[a-zA-Z0-9]*(.*)$ /index.php?articleid=$2$3 last;
    rewrite ^/tag-([a-zA-Z0-9]*)\.[a-zA-Z0-9]*(.*)$ /index.php?query_tag=$1$2 last;
    rewrite "^/(.*)-d([a-z0-9]{32})\.[a-zA-Z0-9]*(.*)$" /index-quick.php?ploopi_op=doc_file_download&docfile_md5id=$2 last;
    rewrite ^/unsubscribe-([a-zA-Z0-9].*)\.html$ /index.php?ploopi_op=webedit_unsubscribe&subscription_email=$1 last;

    # REDIRECT_STATUS : loader::_rewrite() ne reconnaît admin.php, les URL du frontoffice…
    # que sur une réécriture, comme sous Apache. fastcgi_params le pose sur toute requête :
    # on le retire pour un appel direct à « / » ou à index.php
    set $ploopi_redirect 200;
    if ($request_uri ~ "^/(index\.php)?(\?|$)") { set $ploopi_redirect ""; }

    # Tout script PHP est exécuté par index.php, qui reconnaît admin.php, admin-light.php,
    # index-quick.php… à l'URI demandée : aucun autre fichier PHP n'est jamais exécuté
    location ~ \.php[345]?$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
        fastcgi_param SCRIPT_NAME     /index.php;
        fastcgi_param REDIRECT_STATUS $ploopi_redirect;
        fastcgi_pass  unix:/run/php/php8.3-fpm.sock;
    }

    location / {
        try_files $uri $uri/ /index.php$is_args$args;
    }
}
```

Ce fichier a été éprouvé avec nginx 1.24 et php-fpm 8.3 : refus identiques à ceux
d'Apache, `admin.php`, `admin-light.php`, `index-quick.php` et `robots.txt` servis,
connexion et écrans d'administration. Les URL du
frontoffice reprennent les règles du `.htaccess` sans y avoir été éprouvées.

Les réglages PHP que le `.htaccess` pose par `php_value` (bloc `mod_php.c` de
`.htaccess_modele` : tailles d'envoi, `memory_limit`, `max_input_vars`, cookies de
session) sont à reporter dans le pool php-fpm (`php_admin_value[…]`) ou le `php.ini`.
Servir en HTTPS (`listen 443 ssl` et certificat, ou Certbot : `certbot --nginx`).

## 6. Assistant d'installation

Ouvrir le site dans un navigateur : sans `config/config.php`, l'assistant s'affiche. Il
présente cinq groupes, dans cet ordre, puis crée les tables et écrit `config/config.php`
(clés de chiffrement générées à cette occasion) :

| Groupe | Champs | À savoir |
|---|---|---|
| **Administrateur** | identifiant, mot de passe, identifiant SSO | l'identifiant SSO ne sert, et n'est exigé, qu'en mode SSO : le laisser vide sinon |
| **Authentification** | mode : Ploopi classique, SSO OpenID Connect, SSO Reverse Proxy | **laisser « Ploopi classique »** : le SSO est facultatif et se raccorde après l'installation (§ 12) |
| **Base de données** | serveur, utilisateur, mot de passe, nom de base | le nom de la base est recréé s'il existe déjà |
| **Système** | adresse publique, dossier des documents, adresse de destination des alertes, adresse d'émission des courriels | l'adresse publique sert aux liens envoyés par courriel ; l'adresse d'émission devient aussi celle du compte administrateur, seule voie du « mot de passe oublié » pour lui |
| **Sécurité** | chiffrement des URL, hachage des mots de passe, clé secrète | bcrypt est le seul hachage proposé |

L'assistant a l'habillage de `ploopi4` (feuilles et icônes du gabarit, thème clair ou
sombre). Il affiche ses prérequis (version de PHP, extensions, dossier de configuration
accessible en écriture, modèle de configuration et schéma présents) et vérifie chaque
champ à la saisie : serveur joignable, identifiants acceptés, nom de base valide,
dossier des documents accessible en écriture. Une tentative refusée n'écrit rien et
réaffiche le formulaire, champs en cause signalés. **Si la base existe déjà, elle est
supprimée puis recréée.**

![Assistant d'installation](../screenshots/ploopi4/43_installation.png)

Le backoffice est ensuite sur `/admin.php`.

Les modules (GED, site web, wiki, formulaires…) s'installent depuis
*Administration système → Installation des modules*, puis se rattachent aux espaces de
travail.

Pour découvrir Ploopi, tant qu'aucun module n'est installé, *Système → Modules* propose
**Générer le site de démonstration** : un clic installe le module Site web (webedit) et
publie un petit site fictif dans le premier espace de travail, frontoffice ouvert, avec
le gabarit `corporate` (`ploopi\system\demo`). Il installe aussi, quand leur paquet est
livré, un annuaire (directory : organigramme et contacts), un agenda (planning) et une
réservation de salles (booking) garnis de rendez-vous de la semaine courante, des
actualités (news2) et des rapports (dbreport : requêtes sur l'annuaire, dont un
graphique). Le bouton disparaît dès qu'un module est installé : il ne peut rien écraser.

### Adresse publique

Les liens envoyés par courriel (mot de passe oublié…) sont bâtis sur
`_PLOOPI_PUBLIC_URL`, que l'assistant renseigne, et jamais sur l'entête `Host` de la
requête, que n'importe qui choisit. Pour une installation antérieure à cette constante,
ajouter à `config/config.php` :

```php
define ('_PLOOPI_PUBLIC_URL', 'https://ploopi.exemple.fr');   // schéma, hôte, chemin
define ('_PLOOPI_LOSTPASSWORD_DELAY', 3600);                 // validité du lien, en secondes
```

Sans elle, seul un hôte déclaré en clair dans les domaines d'un espace reçoit un lien
(le joker `*` ne compte pas) ; ailleurs, la demande est refusée et journalisée.

**Hôtes acceptés.** Les liens absolus des pages, la politique CSP et les redirections
dérivent de l'entête `Host`. Une requête dont l'hôte n'est déclaré nulle part est donc
refusée (réponse 400, journalisée). Sont acceptés : `localhost`, l'hôte de
`_PLOOPI_PUBLIC_URL`, les domaines déclarés en clair dans un espace (backoffice ou
frontoffice, joker exclu) et ceux de `_PLOOPI_TRUSTED_HOSTS`, pour les accès qui ne
relèvent d'aucun espace (adresse IP du serveur, nom interne, supervision) :

```php
define ('_PLOOPI_TRUSTED_HOSTS', '192.168.1.10, ploopi.intranet');   // port ignoré
```

Tant qu'aucun hôte n'est déclaré en clair nulle part (installation antérieure à
l'assistant, sans `_PLOOPI_PUBLIC_URL`), le contrôle ne s'applique pas.

## 7. Tâches planifiées et ligne de commande

Le point d'entrée `cron` lance le traitement périodique de chaque module qui en déclare
un (entité `cron` de son contrôleur, ou `cron.php`). Celui du module `system` purge le
journal des accès (`ploopi_log`, 7 jours), celui des appels de l'API
(`ploopi_api_request`, 30 jours) et, si une durée est fixée, le journal des actions
(`ploopi_user_action_log`, connexions et refus d'authentification compris) : sans cette
ligne de crontab, ces tables grossissent sans limite.

Sa durée de conservation est le paramètre système `system_actionlog_retention`, en mois
(`0` par défaut : aucune purge). Ce journal porte la traçabilité des connexions, à garder
au moins un an (ANSSI AUTH.3) : fixer la valeur avec le responsable SSI.

```sh
# crontab de www-data : sudo crontab -u www-data -e
* * * * * php /var/www/ploopi/cron > /dev/null 2>&1
```

Opérations de maintenance ponctuelles, avec `cli` : par exemple la réindexation de la
GED, `sudo -u www-data php cli module=doc op=reindex`.

`cli` et `cron` ne sont pas joignables par le web (le `.htaccess` les interdit).

## 8. Réglages notables de `config/config.php`

La variable d'environnement `PLOOPI_CONFIG` désigne, si elle est renseignée, un autre
fichier de configuration (chemin complet), lu par Ploopi et écrit par l'assistant : par
exemple pour le garder hors de la racine web. Ploopi la lit par `getenv()` : elle doit être
visible de PHP pour le site comme pour les tâches planifiées (`cli`, `cron`). L'image
Docker s'en sert pour garder sa configuration dans un volume.

Le fichier, généré par l'assistant depuis `config/config.php.model`, est commenté. Les
constantes à revoir le plus souvent :

| Constante | Rôle |
|---|---|
| `_PLOOPI_PATHDATA` | dossier des documents (hors racine web) |
| `_PLOOPI_MAXFILESIZE` | taille maximale d'un dépôt (à accorder avec `upload_max_filesize` et `post_max_size` de PHP) |
| `_PLOOPI_SESSIONTIME`, `_PLOOPI_SESSION_HANDLER` | durée de session sans activité ; `php`, `db`, `file` ou `memcached` |
| `_PLOOPI_SESSION_MAXLIFETIME` | durée de vie absolue d'une session connectée, en secondes, même entretenue (défaut 43200, soit 12 h ; 0 : pas de limite) |
| `_PLOOPI_SESSION_REVALIDATE` | délai de relecture des droits et des espaces d'une session connectée, en secondes (défaut 60 ; 0 : à la connexion seulement). Le compte est relu à chaque requête : désactivé, supprimé, expiré ou dont le mot de passe a changé ailleurs, il perd ses sessions ouvertes |
| `_PLOOPI_DISPLAY_ERRORS` | **`false` en production** |
| `_PLOOPI_LOG_ERRORS_FILE` | journal des erreurs PHP (`_PLOOPI_PATHDATA/ploopi_error.log` pour les nouvelles installations, plus `/tmp`) |
| `_PLOOPI_ADMINMAIL`, `_PLOOPI_SYSMAIL` | destinataire des alertes, expéditeur des courriels |
| `_PLOOPI_FRONTOFFICE`, `_PLOOPI_FRONTOFFICE_REWRITERULE` | site public et URL réécrites |
| `_PLOOPI_COMPLEXE_PASSWORD_MIN_SIZE` | longueur minimale d'un mot de passe, **toujours exigée** côté serveur (12 pour les nouvelles installations ; 128 caractères au plus) |
| `_PLOOPI_USE_COMPLEXE_PASSWORD` | exige en plus minuscule, majuscule, chiffre et ponctuation (`true` pour les nouvelles installations) |
| `_PLOOPI_MAX_CONNECTION_ATTEMPS`, `_PLOOPI_JAILING_TIME` | échecs admis sur un compte avant sa suspension, et durée de la suspension en secondes |
| `_PLOOPI_MAX_CONNECTION_ATTEMPS_IP` | échecs de connexion admis depuis une même adresse, tous comptes confondus, pendant `_PLOOPI_JAILING_TIME` (défaut 30 ; 0 : pas de limite) |
| `_PLOOPI_TRUSTED_PROXIES` | adresses exactes (séparées par des virgules) des frontaux dont l'en-tête `X-Forwarded-For` est cru ; vide par défaut : l'adresse du client est celle de la connexion (ci-dessous) |
| `_PLOOPI_TRUSTED_HOSTS` | hôtes acceptés en plus de celui de `_PLOOPI_PUBLIC_URL` et des domaines des espaces (adresse IP, nom interne) ; vide par défaut, cf. « Hôtes acceptés » |
| `_PLOOPI_INTERNETPROXY_*` | mandataire HTTP sortant |
| `_PLOOPI_CSP` | Content-Security-Policy : `strict` (défaut), `base` ou `report` (ci-dessous) |
| `_PLOOPI_AUTH_*` | authentification déléguée à un SSO, **facultative** : sans ces constantes, mode `local` (§ 12) |

Un même code peut servir plusieurs configurations : le fichier est structuré par
`switch ($http_host)`.

### Réglages ajoutés le 5 novembre 2026

`_PLOOPI_SESSION_MAXLIFETIME`, `_PLOOPI_MAX_CONNECTION_ATTEMPS_IP` et
`_PLOOPI_TRUSTED_PROXIES` prennent leur valeur par défaut quand `config/config.php` ne les
définit pas : une installation existante fonctionne sans y toucher. Pour les régler, les
ajouter à côté des autres :

```php
define ('_PLOOPI_SESSION_MAXLIFETIME', 43200);          // durée absolue d'une session, en secondes
define ('_PLOOPI_SESSION_REVALIDATE', 60);             // relecture des droits d'une session (ajout du 9 novembre)
define ('_PLOOPI_MAX_CONNECTION_ATTEMPS_IP', 30);       // échecs admis par adresse pendant _PLOOPI_JAILING_TIME
define ('_PLOOPI_TRUSTED_PROXIES', '10.0.0.5');         // frontaux dont X-Forwarded-For est cru
define ('_PLOOPI_COMPLEXE_PASSWORD_MIN_SIZE', 12);      // valait 8 : désormais exigée même sans complexité
```

**Adresse du client.** Les règles d'IP des espaces et des clés d'API, la limite d'échecs
par adresse et les adresses des journaux reposent sur l'adresse de la connexion
(`REMOTE_ADDR`). `Client-IP` n'est jamais lu ; `X-Forwarded-For` ne l'est que si la
connexion vient d'un frontal listé dans `_PLOOPI_TRUSTED_PROXIES`, et l'adresse retenue est
la plus à droite qui n'en est pas un. Derrière un répartiteur ou un proxy inverse qui ne
réécrit pas `REMOTE_ADDR`, **renseigner son adresse** : sinon toutes les connexions
paraissent venir de lui, et la limite d'échecs par adresse les bloque ensemble. Inutile
derrière un Apache qui applique `mod_remoteip` (image Docker, `docker/remoteip.conf`, qui
ne croit que l'adresse fixée de Caddy dans `docker-compose.prod.yml`).

**Mot de passe.** `_PLOOPI_COMPLEXE_PASSWORD_MIN_SIZE` s'applique désormais même quand
`_PLOOPI_USE_COMPLEXE_PASSWORD` vaut `false`. Les mots de passe déjà enregistrés restent
valables ; la règle joue au prochain changement.

### Content-Security-Policy

Ploopi pose lui-même ses entêtes CSP (`ploopi\csp`) ; ne pas en ajouter une autre dans
la configuration d'Apache ou d'un mandataire inverse, qui se cumulerait avec elles (un
navigateur applique toutes les politiques reçues).

| Politique | Où | Effet |
|---|---|---|
| de base, appliquée | partout | ni plugin (`object-src`), ni `<base>` détourné, ni mise en cadre par un autre site ; en backoffice, ni script d'une autre origine, ni formulaire posté ailleurs |
| stricte, appliquée | page de connexion et écrans de `system` sous `ploopi4` | seuls les scripts du site et ceux du socle portant le nonce de la session s'exécutent : ni gestionnaire `onclick`, ni URL `javascript:`, ni `eval` |
| cible, Report-Only | partout | la politique stricte, mesurée : chaque écart est journalisé (`CSP Report-Only : …`) |

Une page déclarée prête qui contient malgré tout du script en ligne (composant historique
inséré, ou gestionnaire injecté) reçoit quand même la politique stricte : ce script-là est
bloqué, et l'écart journalisé (`CSP stricte appliquée malgré un script en ligne …`). Un blocage effectif est journalisé `CSP bloquante : …`.
Le frontoffice n'a que la politique de base sans `script-src` ni `form-action` : les
gabarits et les articles des sites peuvent appeler des services tiers.

En cas de doute après une mise à jour, `define('_PLOOPI_CSP', 'base');` retire la
politique stricte, `'report'` revient à la seule mesure.

**`'unsafe-inline'` dans la politique stricte.** La directive `script-src` de la politique
stricte porte `'unsafe-inline'` à côté du nonce. Ce n'est pas une ouverture : dès qu'un
nonce figure dans la directive, les navigateurs qui comprennent les nonces (CSP niveau 2 et
suivants, soit tous les navigateurs maintenus) ignorent `'unsafe-inline'`, comme le prévoit
la spécification. Seul un navigateur CSP 1, qui ne connaît pas les nonces, le lit : il
exécute alors les scripts en ligne au lieu de bloquer ceux du socle et de casser l'écran.
La suite 32 vérifie que les scripts en ligne sans nonce sont bien bloqués.

## 9. Mettre à jour

```sh
cd /var/www/ploopi
sudo git pull
sudo composer install --no-dev --no-interaction
sudo tools/postinstall.sh www-data:www-data /var/www/ploopi-data
```

`git pull` suit la branche installée. Une copie clonée sur `master` passe d'abord à la version
stable : `sudo git fetch origin`, puis `sudo git checkout STABLE-2.3`.

Puis, dans le backoffice, avec un compte administrateur système :

1. **le socle** : si la version de la base est antérieure à celle du code, la page
   *Administration système* propose la mise à jour, qui applique les scripts
   `install/system/update_ploopi_*.sql` manquants ;
2. **les modules** : *Administration système → Installation des modules → Mettre à
   jour* pour chaque module signalé ; la mise à jour copie les fichiers, applique les
   scripts SQL du module, retire ses fichiers obsolètes et recharge la métabase.

Faire une sauvegarde **avant** toute mise à jour.

**Mise à jour 2.3.0 et 2.3.1** : colonnes et paramètres de l'authentification déléguée
(SSO). L'instance reste en mode local ; détail dans [`sso/README.md`](sso/README.md) § 9.

**Mise à jour 2.3.2** : corrections de sécurité du socle et de tous les modules, à appliquer sans
attendre ; aucun changement de schéma du socle.

- Mettre à jour **le socle et chaque module** signalé par *Installation des modules* : une
  partie des corrections est dans les modules.
- `composer install` : dépendances mises à jour pour des avis de sécurité.
- Reporter `AcceptPathInfo Off` de `.htaccess_modele` dans le `.htaccess` en place (protection
  supplémentaire).
- `config/config.php` : `_PLOOPI_TOKENTIME` et `_PLOOPI_TOKENMAX` ne servent plus ;
  `_PLOOPI_SESSION_LOCKTIME` et `_PLOOPI_SESSION_RELEASE` sont facultatives (60 et `true` par
  défaut).
- Clients de `webservice.php` : le contrôleur d'un module exige une identification dans la
  requête (`ploopi_login`, `ploopi_password`), ou `entity=webservice` ; 403 sinon, ou si l'espace
  n'a pas d'instance du module.
- Droits plus stricts (rôles et espaces, publication dans `webedit`, validation dans `doc`, droits
  de `news2` et de `nanogallery`…) : relire les `changelog.txt` des modules installés et vérifier
  les rôles en place.

**Base issue d'une Ploopi 1.9.6** : la mise à jour du socle enchaîne les scripts
`update_ploopi_1.9.6.*` puis ceux de la branche 1.9.7 et suivants. Les requêtes qui visent
les tables d'un module jamais installé sur la base sont sans objet et écartées ; les
changements que les branches 1.9.6 et 1.9.7 ont portés en parallèle (colonne, index ou
ligne déjà présents) sont signalés comme déjà appliqués. Le compte rendu de la mise à jour
indique leur nombre ; toute autre erreur l'interrompt. Les tables MyISAM / latin1 sont
converties en InnoDB / UTF-8 au passage.

**Réindexer après la mise à jour d'octobre 2026** (remplacement de soundex-fr-bundle
par `ploopi\phonetique`, découpage des mots en UTF-8, racines calculées sur le mot
accentué) : les codes phonétiques, les mots contenant ç, ë, û, ã ou õ (auparavant
coupés en deux : « garçon » indexé « gar » et « on ») et les racines des mots accentués
(« abandonnée » indexé « abandonne », désormais « abandon ») ont changé. La recherche
ne retrouve les anciens contenus qu'une fois ceux-ci réindexés — menu *Réindexation* du
site web, menu *Réindexer* du wiki (administrateur système), et pour la GED
`sudo -u www-data php cli module=doc op=reindex`.

Les étiquettes d'articles déjà enregistrées gardent leur forme : une étiquette saisie
« garçon » a été enregistrée « gar on » et se corrige en la ressaisissant.

### Migrer le dossier des documents hors de la racine web

Une installation dont `_PLOOPI_PATHDATA` est sous la racine web (valeur historique
`./data`) se déplace sans perte :

```sh
# service arrêté
sudo mv /var/www/ploopi/data /var/www/ploopi-data
# puis, dans config/config.php :
#   define('_PLOOPI_PATHDATA', realpath('/var/www/ploopi-data'));
# et ajuster _PLOOPI_PATHSHARED / _PLOOPI_PATHCACHE si besoin
```

## 10. Sauvegarder

Trois éléments, à sauvegarder ensemble :

```sh
mariadb-dump --single-transaction ploopi > ploopi-$(date +%F).sql   # la base
tar czf ploopi-data-$(date +%F).tgz -C /var/www ploopi-data          # les documents
cp /var/www/ploopi/config/config.php config-$(date +%F).php          # la configuration
```

`config/config.php` contient les clés de chiffrement (`_PLOOPI_CIPHER`,
`_PLOOPI_SECRETKEY`…) : sans lui, les URL chiffrées et certaines données ne se
relisent plus. Le conserver avec la sauvegarde, en lieu sûr.

## 11. Check-list de mise en production

- [ ] HTTPS actif, HTTP redirigé, `session.cookie_secure` à `On`
- [ ] `.htaccess` en place (copie de `.htaccess_modele`)
- [ ] dossier des documents hors de la racine web, inscriptible par Apache seulement
- [ ] code en lecture seule pour Apache (`tools/postinstall.sh`)
- [ ] `_PLOOPI_DISPLAY_ERRORS` à `false`, journal des erreurs hors racine web
- [ ] `_PLOOPI_PUBLIC_URL` renseignée
- [ ] mot de passe administrateur fort ; mots de passe complexes activés si besoin
- [ ] sauvegardes planifiées et **restauration éprouvée**
- [ ] PHP de production (`php.ini-production`), `expose_php = Off`
- [ ] tâche `cron` en place, et `system_actionlog_retention` fixée avec le responsable SSI
- [ ] site raccordé à un SSO seulement : check-list du § 12

## 12. Raccorder un SSO (facultatif)

Sans SSO, rien à faire : Ploopi authentifie lui-même ses utilisateurs (mode `local`, par
défaut, constante absente comprise). Cette section ne concerne que les sites qui délèguent
l'authentification à un portail OpenID Connect (`oidc`) ou à un Reverse Proxy SSO
(`proxy`). Le principe, chaque constante et le diagnostic sont dans
[`sso/README.md`](sso/README.md).

### Ordre de mise en place

> [!WARNING]
> **Un site en mode SSO sans fournisseur est injoignable**
>
> L'assistant ne demande que le mode, pas le fournisseur. En mode `oidc` sans
> `_PLOOPI_AUTH_PROVIDERS` — ou `proxy` sans frontal déclaré —, plus personne n'ouvre de
> session (« Le service d'authentification est momentanément indisponible ») et le mot de
> passe est refusé : seule l'édition de `config/config.php` sur le serveur en sort.

1. installer en mode **Ploopi classique**, créer les comptes ;
2. renseigner leur identifiant SSO (formulaire de compte, ou import CSV : colonnes
   `sso_uid` et, avec plusieurs portails, `sso_provider`) ;
3. renseigner `_PLOOPI_AUTH_PROVIDERS` (ou `_PLOOPI_AUTH_PROXY`) et l'URL de retour, puis
   contrôler avec `php tools/test_oidc_live.php [fournisseur]` ;
4. basculer `_PLOOPI_AUTH_MODE` et éprouver une connexion réelle ;
5. régler les paramètres système de `system` (message d'absence de droits, URL de retour
   par rattachement, déconnexion).

Le site doit être en HTTPS (§ 5) : le portail refuse une URL de retour en `http://`.
Derrière un frontal qui termine le TLS, renseigner `_PLOOPI_AUTH_CALLBACK_URL`, qui doit
être **strictement** l'URL déclarée au portail. Les espaces raccordés utilisent `ploopi4`
ou `ploopi2` : `ploopi3` ne porte pas les écrans SSO.

### Choisir le cas de raccordement

| Cas | Mode | Ce que l'on déclare | Effet sur les comptes |
|---|---|---|---|
| **Un portail** | `oidc` | une entrée de `_PLOOPI_AUTH_PROVIDERS` | appariés sur `sso_uid` |
| **Deux portails, deux populations** (agents et partenaires, Internet et réseau interne) | `oidc` | deux entrées, un client par portail, **la même** URL de retour ; `?ploopi_sso_provider=<clé>` vise l'un ou l'autre | un compte par couple (portail, identifiant) |
| **Deux entrées, un même fournisseur** (mot de passe, carte agent, double authentification) | `oidc` | deux entrées déclarant la **même** option `'portail'` | mêmes comptes |
| **Reverse Proxy** | `proxy` | `_PLOOPI_AUTH_PROXY` : entêtes, adresses des frontaux, déconnexion | appariés sur `sso_uid`, portail `proxy` |
| **OIDC dehors, Reverse Proxy dedans** | — | un hôte n'a qu'un mode : un raccordement sur le portail fédérateur, ou deux hôtes du même code (`sso/README.md`, « Un hôte, un mode ») | deux hôtes : deux comptes par personne |

Avec un frontoffice, le site public n'est jamais renvoyé au portail : seul le backoffice
l'est. Les exemples de configuration sont dans `config/config.php.model`.

### Ce qu'il faut obtenir des administrateurs SSO

| Élément | Où il sert |
|---|---|
| URL de découverte (`.well-known/openid-configuration`) | `discovery` de chaque entrée |
| `client_id` et `client_secret` (client privé, secret de 50 caractères au moins) | idem |
| URL de retour exacte, et URL de déconnexion | `_PLOOPI_AUTH_CALLBACK_URL` |
| Algorithme de signature `RS256` | Ploopi ne traite ni `ES256` ni `HS256` |
| PKCE (S256) et, si exigée, requête d'autorisation signée | `use_pkce`, `request_object` (`sso/README.md` § 4) |
| Entêtes d'identité et adresses des frontaux (mode Reverse Proxy) | `_PLOOPI_AUTH_PROXY` |
| Autorité de certification interne, le cas échéant | `_PLOOPI_AUTH_CA_BUNDLE` |
| Valeurs du rattachement publiées par le portail | `system_sso_return_urls` |
| Durée de conservation des traces exigée | `system_actionlog_retention` (§ 7) |

### Revenir au mode local

En mode SSO, le compte administrateur n'a pas de mot de passe local (empreinte que rien
n'accepte, et l'écran d'administration refuse d'en définir un). Rebasculer
`_PLOOPI_AUTH_MODE` ne suffit donc pas : il faut ensuite lui rendre un mot de passe,

- par le lien « mot de passe oublié », s'il a une adresse électronique (pour
  l'administrateur, l'*adresse émettrice des mails* de l'assistant), si
  `_PLOOPI_PUBLIC_URL` est renseignée et si le serveur envoie des courriels ;
- ou en posant en base une empreinte de `ploopi\user::generate_hash($motdepasse, $login)`
  (`password_hash()` seul ne convient pas : l'entrée mêle l'identifiant et
  `_PLOOPI_SECRETKEY`). Depuis la racine du site, préfixée de `HTTP_HOST=<hôte>` si la
  configuration sert plusieurs hôtes :

  ```sh
  sudo -u www-data php -r 'define("_PLOOPI_DIRNAME", getcwd()); include "./include/classes/loader.php"; ploopi\loader::boot_cli(); echo ploopi\user::generate_hash($argv[1], $argv[2]), "\n";' 'nouveau mot de passe' admin
  ```

  puis `UPDATE ploopi_user SET password = '<empreinte>' WHERE login = 'admin';`.

Garder un accès au serveur indépendant de l'application.

### Check-list SSO

- [ ] `php tools/test_oidc_live.php` passé sans erreur
- [ ] URL de retour **strictement identique** à celle déclarée au portail
- [ ] identifiant SSO renseigné pour **tous** les comptes appelés à se connecter, dont
      l'administrateur système
- [ ] mode `proxy` : filtrage des adresses par le serveur web **et**
      `_PLOOPI_AUTH_PROXY['trusted_proxies']` renseigné — à ne pas confondre avec
      `_PLOOPI_TRUSTED_PROXIES`, qui ne dit que de qui croire `X-Forwarded-For`
- [ ] retour au mode `local` connu (ci-dessus)
