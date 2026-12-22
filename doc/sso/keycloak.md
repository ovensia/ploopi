# Monter un Keycloak pour développer le SSO

Installer un fournisseur d'identités OpenID Connect sur un poste de développement, le configurer pour qu'il se comporte comme les portails du fournisseur, et y raccorder Ploopi. Sans Docker, et sans rien configurer à la main si vous ne le souhaitez pas.

- **Durée** : 5 min (script) · 45 min (manuel)
- **Prérequis** : Java 17 ou supérieur
- **Keycloak** : 26.x (adapter si besoin)
- **Docker** : non requis
- **Voir aussi** : [Documentation technique SSO](README.md)

> [!WARNING]
> **Realm de développement uniquement**
>
> `doc/sso/keycloak-realm-ploopi.json` publie le secret du client `APP-PLOOPI` et les mots de passe des comptes de test : il ne doit jamais être importé hors d'un poste de développement. L'image Docker de production ne l'embarque pas (`doc/` en est retiré).

## 0. Chemin rapide : tout est pré-configuré

Les chapitres 5 à 8 décrivent la configuration manuelle de Keycloak, écran par écran. Elle vaut d'être lue une fois, parce qu'elle explique *pourquoi* chaque réglage est ce qu'il est. Mais elle n'a pas besoin d'être refaite à la main : le dépôt contient un **export de realm prêt à l'emploi** et un script de démarrage.

```sh
# Depuis la racine du site
./tools/keycloak_dev.sh
```

Au premier appel, le script télécharge Keycloak (environ 150 Mo), le décompresse dans `data/`, y importe le realm et démarre le serveur. Les appels suivants ne font que démarrer. <kbd>Ctrl+C</kbd> arrête ; `--reset` repart d'une base vierge.

| Élément | Valeur |
|---|---|
| Console d'administration | `http://localhost:8080` — `admin` / `admin` |
| URL de découverte | `http://localhost:8080/realms/ploopi/.well-known/openid-configuration` |
| `client_id` | `APP-PLOOPI` |
| `client_secret` | `TMwJhVnzZ8kqPd3FxLbGe6RyUcA9sNXQm2WtHrKvBj5ZfDgY7p` |
| URL de retour déclarées | `http://localhost/admin.php` et `http://localhost:8081/admin.php` |
| Utilisateurs de test | `jdupont`, `pmartin`, `cdurand` — mot de passe `Ploopi2026!` |

### Ce que le realm contient déjà

- Le client **privé**, flux Authorization Code seul — implicit, direct access grants et service accounts désactivés.
- **PKCE S256 imposé** côté serveur : une requête sans défi est refusée, comme sur les portails du fournisseur.
- Les deux mappers publiant `SSO_UID` et `SSO_RATTACHEMENT` sur le **seul point d'accès `userinfo`**, jamais dans le jeton d'identité — c'est le comportement de LemonLDAP::NG, pas celui de Keycloak par défaut.
- La politique d'attributs libres activée, sans laquelle Keycloak 24 et suivants ignorent silencieusement `ssoMat` et `ssoRattachement`.
- Trois utilisateurs couvrant le cas nominal, l'identifiant inconnu de Ploopi et l'attribut absent.

> [!TIP]
> **Ce montage a été éprouvé**
>
> Le realm a été importé dans un Keycloak 26.0.7 réel, et le flux complet déroulé contre le client OIDC de Ploopi : construction de la requête d'autorisation, authentification au portail, échange du code avec vérification PKCE, contrôle de la signature RS256 du jeton d'identité contre le JWKS du serveur, collecte des revendications sur `userinfo`, introspection du jeton d'accès et résolution de l'URL de déconnexion.
>
> Sept scénarios de rejet ont également été vérifiés : `state` falsifié, `state` absent, code absent, aucune demande en cours, demande expirée, refus du portail, et **vérificateur PKCE falsifié** — ce dernier refusé par Keycloak lui-même, ce qui prouve que PKCE est bien appliqué et pas seulement envoyé. Le rejeu d'un code déjà consommé est refusé.

### Recette du raccordement

Une fois Ploopi configuré (chapitre 9), `tools/test_oidc_live.php` déroule la même recette contre le portail déclaré dans `config/config.php` — Keycloak en développement, LemonLDAP::NG en pré-production :

```sh
php tools/test_oidc_live.php
```

Le script contrôle la découverte, les points d'accès, le jeu de clés et sa conversion en PEM, puis affiche une URL d'autorisation à ouvrir dans un navigateur. Il suffit de lui recoller l'adresse de retour : il échange le code, vérifie la signature, contrôle que les revendications attendues sont là et **qu'elles ne sont pas aussi dans le jeton d'identité**, puis vérifie que le compte Ploopi correspondant existe et n'est pas désactivé. Aucun navigateur n'est piloté : c'est utilisable derrière une authentification par carte agent.

## 1. Pourquoi Keycloak

Les portails SSO visés reposent sur **LemonLDAP::NG**, auquel un poste de développement n'a évidemment pas accès. Il faut donc un fournisseur d'identités local pour développer et tester.

Keycloak est retenu parce qu'il est autonome, gratuit, qu'il implémente OpenID Connect de façon standard et qu'il s'installe sans dépendance particulière. **Docker n'est pas nécessaire** : Keycloak se distribue aussi sous forme d'une archive à décompresser, ce que décrit ce guide. Docker fait l'objet d'une annexe, pour information.

> [!NOTE]
> **Ce que Keycloak ne dit pas**
>
> Keycloak et LemonLDAP::NG diffèrent sur deux points qui comptent. D'abord, Keycloak place par défaut les revendications métier dans le jeton d'identité, alors que LemonLDAP::NG ne les expose que sur le point d'accès `userinfo`. Ensuite, LemonLDAP::NG peut renvoyer `userinfo` sous forme de JWT signé, là où Keycloak renvoie du JSON.
>
> Le client OIDC de Ploopi traite les deux cas. Mais pour que les tests aient une valeur, **la configuration décrite ici reproduit délibérément le comportement de LemonLDAP::NG** : les revendications ne sont publiées que sur `userinfo`. Un développement validé sur ce montage a de bonnes chances de fonctionner du premier coup en pré-production.

## 2. Installer Java

Keycloak est un programme Java. Il lui faut un environnement d'exécution **Java 17 ou supérieur**.

### Vérifier ce qui est déjà installé

```sh
java -version
```

Si la commande répond quelque chose comme `openjdk version "17.0.11"` ou un numéro supérieur, il n'y a rien à faire. Si elle répond *commande introuvable*, ou un numéro inférieur à 17, installer Java :

#### Debian / Ubuntu

```sh
sudo apt update
sudo apt install openjdk-17-jre-headless
```

#### Red Hat / CentOS / Rocky

```sh
sudo dnf install java-17-openjdk-headless
```

#### Windows

Télécharger et installer un JDK 17 depuis `https://adoptium.net` (paquet « Temurin 17 »), puis rouvrir l'invite de commandes et vérifier avec `java -version`.

## 3. Installer Keycloak

Keycloak se télécharge sous forme d'une archive qu'il suffit de décompresser. Il n'y a ni installateur, ni service à déclarer, ni base de données à préparer : en mode développement, Keycloak utilise une base interne.

#### Linux

```sh
# Adapter le numéro de version si nécessaire
cd /opt
sudo curl -LO https://github.com/keycloak/keycloak/releases/download/26.0.7/keycloak-26.0.7.zip
sudo unzip keycloak-26.0.7.zip
sudo mv keycloak-26.0.7 keycloak
cd keycloak
```

#### Windows

Télécharger `keycloak-26.0.7.zip` depuis `https://github.com/keycloak/keycloak/releases`, faire un clic droit → *Extraire tout*, par exemple vers `C:\keycloak`.

> [!NOTE]
> **Ce que contient l'archive**
>
> `bin/` porte les scripts de démarrage (`kc.sh` sous Linux, `kc.bat` sous Windows), `conf/` la configuration, et `data/` la base interne — c'est ce dossier qu'il faut sauvegarder ou supprimer pour repartir de zéro.

## 4. Premier démarrage

Le mode `start-dev` démarre Keycloak en HTTP sur le port 8080, sans exiger de certificat. Il ne convient qu'au développement — c'est précisément notre cas.

#### Linux

```sh
export KC_BOOTSTRAP_ADMIN_USERNAME=admin
export KC_BOOTSTRAP_ADMIN_PASSWORD=admin
bin/kc.sh start-dev
```

#### Windows

```bat
set KC_BOOTSTRAP_ADMIN_USERNAME=admin
set KC_BOOTSTRAP_ADMIN_PASSWORD=admin
bin\kc.bat start-dev
```

> [!WARNING]
> **Selon la version**
>
> Avant Keycloak 26, les variables s'appelaient `KEYCLOAK_ADMIN` et `KEYCLOAK_ADMIN_PASSWORD`. Si le compte administrateur n'est pas créé au premier démarrage, essayer ces noms. Ces variables ne servent qu'à la **toute première** exécution : ensuite le compte existe en base et elles sont ignorées.

Laisser cette fenêtre ouverte : tant qu'elle tourne, Keycloak tourne. Pour l'arrêter, <kbd>Ctrl+C</kbd>.

Ouvrir ensuite `http://localhost:8080` dans un navigateur et se connecter avec `admin` / `admin`. La console d'administration s'affiche.

## 5. Créer le realm

> [!NOTE]
> **Rappel**
>
> Ce chapitre et les trois suivants décrivent la configuration manuelle. Si vous êtes passé par [le chemin rapide](#0-chemin-rapide--tout-est-pré-configuré), tout y est déjà fait : lisez-les pour comprendre les réglages, pas pour les refaire.

Un *realm* est un espace cloisonné : ses utilisateurs, ses applications et ses réglages lui sont propres. Le realm `master` livré d'origine sert à administrer Keycloak lui-même — on n'y touche pas.

1. **Ouvrir le sélecteur de realm**

   En haut à gauche de la console, cliquer sur **master**.

2. **Créer le realm**

   **Create realm**, saisir `ploopi` comme nom, puis **Create**.

3. **Vérifier que l'on travaille bien dedans**

   Le sélecteur en haut à gauche doit maintenant afficher **ploopi**. C'est l'erreur la plus fréquente : créer le client dans `master` au lieu de `ploopi`.

L'URL de découverte du realm est dès lors :

```text
http://localhost:8080/realms/ploopi/.well-known/openid-configuration
```

L'ouvrir dans un navigateur : elle doit renvoyer un document JSON listant les points d'accès. C'est ce document que Ploopi lira.

## 6. Créer le client

Un *client*, dans le vocabulaire de Keycloak, c'est l'application qui délègue son authentification — ici Ploopi.

1. **Clients → Create client**

   Laisser **Client type** sur `OpenID Connect`.
   **Client ID** : `APP-PLOOPI`. C'est la valeur que Ploopi enverra comme `client_id`.
   Puis **Next**.

2. **Activer l'authentification du client**

   Mettre **Client authentication** sur `On`. C'est ce qui fait un client « privé » : Keycloak exigera un secret au point d'accès des jetons, comme l'impose la politique du fournisseur d'identité.

   Dans **Authentication flow**, laisser **Standard flow** coché — c'est le flux « Authorization Code ». **Décocher tout le reste** : ni *Implicit flow*, ni *Direct access grants*, ni *Service accounts*. Aucun n'est autorisé par la politique de sécurité, et les laisser actifs masquerait une erreur de configuration.

   Puis **Next**.

3. **Déclarer les URL**

   **Valid redirect URIs** : l'URL de retour exacte de Ploopi, par exemple `http://localhost/admin.php`. Adapter au port et au chemin réels.

   **Valid post logout redirect URIs** : la même valeur.

   **Web origins** : `+` (reprend les origines des URL de redirection).

   Puis **Save**.

4. **Imposer PKCE**

   Onglet **Advanced** du client, section **Advanced settings** : mettre **Proof Key for Code Exchange Code Challenge Method** sur `S256`.

   Ploopi envoie systématiquement le défi PKCE ; ce réglage fait que Keycloak le *refuse* s'il est absent, ce qui reproduit le comportement des portails du fournisseur.

5. **Relever le secret**

   Onglet **Credentials** : copier la valeur de **Client secret**. C'est elle qui ira dans `client_secret` côté Ploopi.

> [!WARNING]
> **L'URL de retour doit être exacte**
>
> Keycloak, comme LemonLDAP::NG, compare le `redirect_uri` caractère par caractère. `http://localhost/admin.php` et `http://127.0.0.1/admin.php` sont deux valeurs différentes, et une barre oblique finale en trop suffit à faire échouer le raccordement. C'est la première chose à vérifier en cas d'erreur.

## 7. Les revendications SSO_UID et SSO_RATTACHEMENT

Il faut maintenant que Keycloak transmette à Ploopi les deux informations attendues : l'identifiant de l'agent et son rattachement. Cela se fait en deux temps — stocker l'information sur l'utilisateur, puis la publier sous forme de revendication.

1. **Créer le mapper de l'identifiant**

   Aller dans **Client scopes**, cliquer sur le scope **APP-PLOOPI-dedicated** (Keycloak le crée avec le client), puis **Add mapper → By configuration → User Attribute**.

   Renseigner :

   | Champ | Valeur |
   |---|---|
   | Name | `sso-uid` |
   | User Attribute | `ssoMat` |
   | Token Claim Name | `SSO_UID` |
   | Claim JSON Type | `String` |
   | Add to ID token | **Off** |
   | Add to access token | **Off** |
   | Add to userinfo | **On** |

   Puis **Save**.

2. **Créer le mapper du rattachement**

   Répéter l'opération avec `sso-rattachement` / attribut `ssoRattachement` / revendication `SSO_RATTACHEMENT`, mêmes réglages de publication.

3. **Publier le niveau d'authentification**

   Dans le même scope, **Add mapper → By configuration → Authentication Context Class Reference (ACR)**, nom `acr`, **Add to ID token** sur `On`. Sans lui, le client ne liste pas le scope `acr` et le jeton ne porte aucun niveau : toute exigence de double authentification (`acr_required`) serait refusée. Keycloak publie `1` pour une authentification fraîche, `0` pour une reprise de session.

> [!TIP]
> **Pourquoi « Off » sur le jeton d'identité**
>
> C'est le réglage qui reproduit LemonLDAP::NG, lequel ne publie les données utilisateur que sur `userinfo`. En le laissant sur `On`, on développerait contre un comportement que les portails du fournisseur n'ont pas — et l'erreur ne se révélerait qu'en pré-production.

## 8. Créer des utilisateurs de test

Prévoir au minimum trois profils, pour couvrir les trois cas que Ploopi doit savoir distinguer.

1. **Créer l'utilisateur**

   **Users → Add user**. Renseigner **Username** (par exemple `jdupont`), **Email**, **First name**, **Last name**. Puis **Create**.

2. **Lui donner un mot de passe**

   Onglet **Credentials → Set password**. Saisir le mot de passe deux fois et mettre **Temporary** sur `Off` — sinon Keycloak exigera un changement à la première connexion, ce qui brouille les tests.

3. **Renseigner les attributs SSO**

   Onglet **Attributes → Add an attribute** :

   | Clé | Valeur |
   |---|---|
   | `ssoMat` | `100001` — le matricule |
   | `ssoRattachement` | `extranet`, `intranet` ou `federation` |

   Puis **Save**.

### Jeu de test recommandé

| Utilisateur | ssoMat | Compte Ploopi | Comportement attendu |
|---|---|---|---|
| `jdupont` | `100001` | existe, `sso_uid` = 100001 | Connexion réussie `nominal` |
| `pmartin` | `999999` | aucun | Refus, message paramétrable |
| `cdurand` | *attribut absent* | existe | Refus, revendication absente |
| `jdupont` | `100001` | existe mais `disabled` = 1 | Refus, compte désactivé |

Ces quatre cas couvrent exactement ce que la spécification demande : un utilisateur inexistant, un identifiant non renseigné et une revendication absente doivent tous aboutir au message invitant à contacter l'administrateur.

## 9. Configurer Ploopi

Dans `config/config.php` :

```php
define ('_PLOOPI_AUTH_MODE', 'oidc');

define ('_PLOOPI_AUTH_PROVIDERS', array(
    'keycloak' => array(
        'label'          => 'Keycloak (développement)',
        'discovery'      => 'http://localhost:8080/realms/ploopi/.well-known/openid-configuration',
        'client_id'      => 'APP-PLOOPI',
        'client_secret'  => '<secret relevé à l’étape 6>',
        'scopes'         => array('openid'),
        'claim_uid'      => 'SSO_UID',
        'claim_provider' => 'SSO_RATTACHEMENT',
        'request_object' => array('enabled' => false)
    )
));

define ('_PLOOPI_AUTH_DEFAULT_PROVIDER', 'keycloak');
define ('_PLOOPI_AUTH_CALLBACK_URL', 'http://localhost/admin.php');
```

Puis, dans Ploopi, renseigner le champ **Identifiant SSO (matricule)** du compte de test avec la valeur `100001`, et les URL de retour dans **Administration système → Paramètres** :

```text
extranet = http://localhost:8080/realms/ploopi/account
*        = http://localhost:8080/realms/ploopi/account
```

> [!WARNING]
> **Renseigner l'identifiant SSO avant de basculer le mode**
>
> Un compte sans `sso_uid` ne peut plus se connecter une fois le mode basculé. Renseigner d'abord le compte administrateur, sous peine de devoir rééditer `config/config.php` pour revenir en mode `local`.

## 10. Vérifier

1. **Contrôler les briques cryptographiques**

   ```sh
   php tools/test_auth.php
   ```

   Ce test ne dépend ni de Keycloak ni de la base : s'il échoue, le problème est dans l'environnement PHP (extension `openssl`), pas dans le raccordement.

2. **Contrôler la découverte**

   ```sh
   curl -s http://localhost:8080/realms/ploopi/.well-known/openid-configuration
   ```

   Doit renvoyer du JSON comportant `authorization_endpoint`, `token_endpoint`, `userinfo_endpoint` et `jwks_uri`.

3. **Se connecter**

   Ouvrir `http://localhost/admin.php`. Le navigateur doit partir sur Keycloak, présenter son formulaire, puis revenir sur la page d'accueil de Ploopi — sans jamais afficher le formulaire de connexion de Ploopi.

4. **Contrôler la journalisation**

   Dans Ploopi, menu **Outils** : la connexion doit apparaître dans l'historique des actions, comme en mode local.

5. **Contrôler le retour SSO**

   Cliquer sur l'icône de déconnexion : l'infobulle doit afficher « Revenir au portail d'authentification » et le clic ouvrir la fenêtre modale d'avertissement.

## 11. Dépannage

| Symptôme | Cause | Correction |
|---|---|---|
| Keycloak affiche « Invalid parameter: redirect_uri » | L'URL de retour ne correspond pas exactement | Comparer caractère par caractère **Valid redirect URIs** et `_PLOOPI_AUTH_CALLBACK_URL` |
| « Le fournisseur a refusé l'échange du code » | Secret client erroné, ou *Client authentication* resté sur `Off` | Onglet **Credentials**, régénérer le secret et le reporter |
| « Aucun compte ne correspond à votre identité » | Le compte Ploopi n'a pas le bon `sso_uid` | Le journal système donne l'identifiant reçu ; le comparer à celui du compte |
| La revendication n'arrive pas | Mapper mal configuré, ou attribut absent de l'utilisateur | Vérifier `curl` sur `userinfo` (ci-dessous) |
| Connexion réussie mais retour à l'écran d'accès | Le compte n'appartient à aucun espace de travail | Le rattacher à un espace dans Ploopi |
| « Le service d'authentification est momentanément indisponible » | Keycloak arrêté, ou URL de découverte erronée | Vérifier que la fenêtre `kc.sh` tourne toujours |
| Erreur de certificat | Keycloak passé en HTTPS avec un certificat auto-signé | Renseigner `_PLOOPI_AUTH_CA_BUNDLE`. **Ne jamais désactiver la vérification** |

### Voir ce que le fournisseur renvoie réellement

Le plus sûr moyen de savoir si un mapper fonctionne est d'interroger `userinfo` directement. Récupérer d'abord un jeton d'accès, puis le présenter :

```sh
# Uniquement pour le diagnostic : ce flux (mot de passe direct) n'est pas
# celui qu'utilise Ploopi, et il faut activer temporairement
# "Direct access grants" sur le client pour qu'il fonctionne.
TOKEN=$(curl -s -X POST \
  -d grant_type=password -d username=jdupont -d password=motdepasse \
  -d client_id=APP-PLOOPI -d client_secret=LE_SECRET -d scope=openid \
  http://localhost:8080/realms/ploopi/protocol/openid-connect/token \
  | sed -n 's/.*"access_token":"\([^"]*\)".*/\1/p')

curl -s -H "Authorization: Bearer $TOKEN" \
  http://localhost:8080/realms/ploopi/protocol/openid-connect/userinfo
```

La réponse doit contenir `SSO_UID` et `SSO_RATTACHEMENT`. Si elles n'y sont pas, le mapper est en cause, pas Ploopi.

> [!WARNING]
> **Ne pas oublier de refermer**
>
> *Direct access grants* permet d'obtenir un jeton contre un simple couple identifiant / mot de passe. C'est commode pour diagnostiquer, mais ce flux n'est pas autorisé par la politique du fournisseur d'identité : le remettre sur `Off` dès le diagnostic terminé.

## 12. Annexe : la variante Docker

Cette annexe est donnée pour information ; tout ce qui précède fonctionne sans Docker.

Docker exécute un logiciel dans un conteneur, c'est-à-dire un environnement isolé embarquant déjà toutes ses dépendances — Java compris. L'avantage : rien à installer sur le poste hormis Docker lui-même, et la suppression ne laisse aucune trace.

```sh
# Démarrer Keycloak (télécharge l'image au premier lancement)
docker run --name keycloak-ploopi -p 8080:8080 \
  -e KC_BOOTSTRAP_ADMIN_USERNAME=admin \
  -e KC_BOOTSTRAP_ADMIN_PASSWORD=admin \
  quay.io/keycloak/keycloak:26.0.7 start-dev
```

| Élément | Signification |
|---|---|
| `docker run` | Crée et démarre un conteneur |
| `--name keycloak-ploopi` | Le nomme, pour pouvoir y revenir |
| `-p 8080:8080` | Rend le port 8080 du conteneur accessible sur le port 8080 du poste |
| `-e KC_BOOTSTRAP_ADMIN_…` | Définit une variable d'environnement dans le conteneur |
| `quay.io/keycloak/…:26.0.7` | L'image à exécuter, et sa version |
| `start-dev` | L'argument passé à Keycloak, comme avec `kc.sh` |

Ensuite : `docker stop keycloak-ploopi` pour arrêter, `docker start keycloak-ploopi` pour redémarrer en conservant la configuration, `docker rm keycloak-ploopi` pour supprimer définitivement.

> [!NOTE]
> **Attention à la persistance**
>
> Sans volume déclaré, tout ce qui est configuré dans Keycloak — realm, client, utilisateurs — disparaît avec le conteneur. `docker stop` puis `docker start` conservent les données ; `docker rm` les efface. C'est la principale surprise pour qui découvre Docker, et une bonne raison de préférer l'installation par archive décrite plus haut.

### Aller plus loin : un LemonLDAP::NG local

Le guide de raccordement du fournisseur mentionne une image Docker LemonLDAP::NG (`tiredofit/docker-lemonldap`). La mettre en œuvre *après* avoir validé le raccordement sur Keycloak permet de vérifier les écarts réels — revendications sur `userinfo`, réponse signée, exigence éventuelle d'un Request Object — avant la pré-production, là où les corrections coûtent le moins cher.

---

Guide de mise en place d'un environnement de développement pour le socle Ploopi 2.3.0. Les numéros de version de Keycloak sont donnés à titre d'exemple et doivent être adaptés. Voir la [documentation technique SSO](README.md) pour la configuration des plateformes de pré-production et de production.
