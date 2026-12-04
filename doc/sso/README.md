# Authentification déléguée à un SSO

Raccorder un site Ploopi à un portail WebSSO, par fédération d'identités OpenID Connect ou derrière un Reverse Proxy, sans forker le socle et sans toucher au modèle d'habilitation.

- **Version du socle** : Ploopi 2.3.0
- **Modes** : local · oidc · proxy
- **Plateformes visées** : plusieurs portails d'un même fournisseur
- **Brique SSO** : LemonLDAP::NG
- **Voir aussi** : [Mise en place de Keycloak](keycloak.md)

## 1. Principe

Ploopi sait s'authentifier de trois manières. Le mode est choisi à l'installation et stocké dans `config/config.php`, ce qui permet à un même code de servir les trois cas — c'est ce qui évite un fork.

| Mode | Description | L'application est… |
|---|---|---|
| `local` | Identifiant et mot de passe gérés par Ploopi. Comportement historique, **strictement inchangé**. C'est la valeur par défaut, retenue également lorsque la constante est absente — une installation antérieure continue donc de fonctionner à l'identique. | jointe directement |
| `oidc` | Fédération d'identités OpenID Connect. Ploopi est un « Relaying Party » auprès d'un ou plusieurs portails SSO. | jointe directement, **en HTTPS obligatoirement** |
| `proxy` | L'application est protégée par un Reverse Proxy SSO qui authentifie l'utilisateur et transmet son identité dans des entêtes HTTP. | joignable **uniquement** par les Reverse Proxies |

### Ce qui change, et ce qui ne change pas

Dans les modes `oidc` et `proxy`, Ploopi **n'authentifie plus** : il reçoit une identité déjà établie et se contente de la rattacher à un compte. En revanche il **conserve l'intégralité** de la gestion des comptes, des espaces de travail, des groupes, des rôles et des droits. Les gestionnaires d'espaces continuent de travailler exactement comme avant.

L'appariement se fait sur le champ `ploopi_user.sso_uid`, qui porte le matricule de l'utilisateur. Le champ `login` est conservé : il reste la clé fonctionnelle interne (unicité, affichage, journalisation). Le champ `password` subsiste mais n'est plus ni utilisé ni modifiable.

Les contrôles existants restent actifs et pertinents : compte désactivé (`disabled`), validité du compte (`date_expire`), appartenance à au moins un espace de travail. En revanche la mise en prison après échecs répétés (`failed_attemps`, `jailed_since`) devient sans objet, l'authentification étant portée par le SSO.

> [!TIP]
> **Point d'entrée unique**
>
> Toute la logique tient dans la façade `ploopi\auth`, appelée depuis `loader::start()` juste avant le traitement du couple identifiant / mot de passe. Les deux chemins convergent ensuite vers la même séquence d'ouverture de session : la session, la journalisation, la régénération d'identifiant et les redirections sont partagées, sans duplication.

## 2. Configuration

Tout se règle dans `config/config.php`, généré à l'installation depuis `config/config.php.model`. Ce fichier est structuré par `switch($http_host)` : un même code peut donc servir plusieurs sites avec des modes d'authentification différents.

### Constantes communes

| Constante | Rôle |
|---|---|
| `_PLOOPI_AUTH_MODE` | `'local'`, `'oidc'` ou `'proxy'`. Toute autre valeur, comme l'absence de la constante, vaut `'local'`. |
| `_PLOOPI_AUTH_CALLBACK_URL` | URL de retour déclarée auprès des administrateurs SSO. Doit être strictement identique à celle enregistrée de leur côté. Vide ⇒ `<url du site>/admin.php`. |
| `_PLOOPI_AUTH_CA_BUNDLE` | Magasin de certificats pour valider celui du portail. Vide ⇒ magasin du système. |

### Mode OIDC

```php
// config/config.php
define ('_PLOOPI_AUTH_MODE', 'oidc');

define ('_PLOOPI_AUTH_PROVIDERS', array(
    'federation' => array(
        'label'          => 'Portail fédérateur',
        'discovery'      => 'https://auth.preprod.sso.example.org/.well-known/openid-configuration',
        'issuer'         => '',                      // vide = celui annoncé par la découverte
        'client_id'      => 'APP-PLOOPI',
        'client_secret'  => '...',                   // 50 caractères minimum
        'scopes'         => array('openid'),
        'claim_uid'      => 'SSO_UID',           // revendication portant le matricule
        'claim_provider' => 'SSO_RATTACHEMENT',  // revendication portant le rattachement
        'acr_values'     => '',                      // 'loa-5' pour imposer la carte agent
        'acr_required'   => array(),                 // niveaux (acr) acceptés : double authentification
        'amr_required'   => array(),                 // méthodes (amr) dont l'une au moins est exigée
        'request_object' => array('enabled' => false)
    )
));

define ('_PLOOPI_AUTH_DEFAULT_PROVIDER', 'federation');
define ('_PLOOPI_AUTH_CALLBACK_URL', 'https://ploopi.example.org/admin.php');
```

Déclarer plusieurs fournisseurs est possible : un raccordement par portail (intranet, extranet, fédération). L'utilisateur peut alors viser un portail précis avec `?ploopi_sso_provider=<clé>`. La valeur est contrôlée contre la liste déclarée : elle ne peut pas désigner une destination arbitraire.

> [!NOTE]
> **Recommandation**
>
> Privilégier un **raccordement unique sur le portail fédérateur**, qui regroupe les autres : un seul `client_id`, un seul callback, et la revendication de rattachement suffit à savoir d'où vient l'utilisateur. Une configuration à trois raccordements impose un écran de choix du portail avant redirection, ce qui contredit l'objectif d'un accès direct à la page d'accueil.

### Mode Reverse Proxy

```php
define ('_PLOOPI_AUTH_MODE', 'proxy');

define ('_PLOOPI_AUTH_PROXY', array(
    'header_uid'      => 'SSO-UID',
    'header_provider' => 'SSO-RATTACHEMENT',
    'trusted_proxies' => array('10.20.129.0/24', '10.21.144.131'),
    'logout_url'      => ''
));
```

`trusted_proxies` accepte une adresse exacte, une notation CIDR (`10.0.0.0/24`) ou un préfixe avec joker (`10.0.0.*`). **Une liste vide refuse toutes les requêtes** : sans filtrage, un client joignant directement l'application pourrait forger l'entête d'identité. Pour ouvrir volontairement, en développement seulement, déclarer `0.0.0.0/0`.

## 3. Mode OIDC

Le flux mis en œuvre est le flux « Authorization Code » avec PKCE, seul autorisé par la politique de sécurité du fournisseur d'identité.

![Diagramme de séquence du flux Authorization Code avec PKCE](flux-oidc.svg)

*Aux étapes 8 et 9, le traitement rejoint la séquence d'ouverture de session commune au mode local.*

### Ce que le client applique

| Exigence | Mise en œuvre |
|---|---|
| Flux « Authorization Code » seul | `response_type=code`, aucun autre flux implémenté |
| PKCE systématique | `code_challenge_method=S256`, vérificateur de 32 octets aléatoires conservé en session |
| `state` et `nonce` | Produits par `random_bytes()`, contrôlés au retour avec `hash_equals()` |
| Client privé | Authentification HTTP Basic au point d'accès `token` |
| Signature RS*, HS interdits | `ploopi\jwt` n'implémente que RS256 / RS384 / RS512 ; `alg: none` et `HS*` sont rejetés |
| Rotation de clés | Le JWKS est mis en cache une heure ; en cas d'échec de signature, il est rechargé une fois puis la vérification est retentée |
| Revendications sur `userinfo` | Le point d'accès est toujours appelé ; les revendications sont fusionnées avec celles du jeton d'identité, `userinfo` primant |
| Réponse `userinfo` signée | Les formats `application/json` **et** `application/jwt` sont traités |
| Code d'autorisation valable 1 minute | Échangé immédiatement ; délai réseau plafonné à 15 s |
| Certificat du portail | `CURLOPT_SSL_VERIFYPEER` et `VERIFYHOST` toujours actifs, sans possibilité de les désactiver |
| Double authentification | Niveau demandé et vérifié au retour (ci-dessous) |

### Raccordement à ProConnect

ProConnect ne transmet pas de revendication métier libre : un jeu fixe (`sub`, `email`, `uid`, `given_name`, `usual_name`, `siret`, `idp_id`…) et, avec la portée `custom`, les seuls attributs que le fournisseur d'identité publie, dans un objet `custom`. Deux réglages du fournisseur s'y adaptent :

- `claim_uid` accepte un chemin pointé : `custom.matricule` lit la propriété `matricule` de l'objet `custom` (un nom contenant lui-même un point reste lu tel quel). À défaut de matricule publié, `email` : `sso_uid` accepte 255 caractères ;
- `claim_provider` = `idp_id` (le fournisseur d'identité qui a authentifié l'agent), traduit en rattachement par `rattachement_map` : `array('<idp_id de PASSAGE 2>' => 'passage2', '*' => 'proconnect')`, la clé `*` servant à défaut.

```php
'proconnect' => array(
    'label'            => 'ProConnect',
    'discovery'        => '…',   // communiquée à l'inscription (DataPass)
    'client_id'        => '…',
    'client_secret'    => '…',
    'scopes'           => array('openid', 'email', 'given_name', 'usual_name', 'uid', 'idp_id', 'custom'),
    'claim_uid'        => 'custom.matricule',
    'claim_provider'   => 'idp_id',
    'rattachement_map' => array('<idp_id de PASSAGE 2>' => 'passage2', '*' => 'proconnect'),
    'acr_required'     => array('eidas2', 'eidas3', 'https://proconnect.gouv.fr/assurance/consistency-checked-2fa')
)
```

À l'inscription, choisir **RS256** pour la signature des jetons (`ploopi\jwt` ne traite ni ES256 ni HS256) et déclarer l'URL de retour comme URL de redirection **et** de déconnexion. Le reste des exigences ProConnect est déjà couvert : `state` et `nonce` de 43 caractères (32 exigés), réponse `userinfo` en JWT signé, déconnexion par `end_session_endpoint` avec `id_token_hint`.

### Double authentification exigée

La double authentification est portée par le SSO ; Ploopi l'**exige** et la **vérifie**. Avec `acr_required` (et, au besoin, `amr_required`) renseigné pour un fournisseur :

- la requête d'autorisation demande le niveau comme revendication essentielle du jeton d'identité, par le paramètre `claims` : `{"id_token":{"acr":{"essential":true,"values":[…]},"amr":{"essential":true}}}`, forme qu'attend ProConnect ;
- au retour, `ploopi\oidc::checkassurance()` lit `acr` et `amr` dans le **jeton d'identité signé** (et non dans `userinfo`). Un niveau absent ou absent de la liste est refusé : écran d'accès avec le message dédié, refus journalisé avec le niveau reçu et le niveau attendu.

| Fournisseur | `acr_required` (exemples) |
|---|---|
| ProConnect | `eidas2`, `eidas3`, `https://proconnect.gouv.fr/assurance/consistency-checked-2fa` ; l'OTP par courriel (`eidas1-mfa`) n'est qu'une solution d'attente |
| LemonLDAP::NG | `loa-5` (carte agent) ; `acr_values` peut aussi le demander |
| Keycloak de développement | `1` pour une authentification fraîche (`0` lors d'une reprise de session) ; le mapper `acr` du client publie la revendication |

> [!TIP]
> **Portabilité Keycloak / LemonLDAP::NG**
>
> Le client est écrit sur le document de découverte (`/.well-known/openid-configuration`) et jamais sur des URL codées en dur. Les deux écarts connus entre Keycloak et LemonLDAP::NG — emplacement des revendications, format de la réponse `userinfo` — sont absorbés par la fusion systématique des revendications et par la double lecture JSON / JWT. Le même code fonctionne sur les deux sans modification.

## 4. Option : requête d'autorisation signée (JWS)

Le guide de raccordement du fournisseur indique qu'« un JWS sera exigé pour toutes les demandes d'autorisation ». Lue strictement, cette phrase impose un *Request Object* signé au sens de la **RFC 9101** : les paramètres de la requête d'autorisation sont transportés dans un jeton signé par l'application, et non plus en clair dans la chaîne de requête.

Cette exigence est **facultative et configurable par fournisseur**, car elle n'est pas certaine et n'est pas universelle. Elle s'active ainsi :

```php
'request_object' => array(
    'enabled'     => true,
    'private_key' => '/etc/ploopi/ploopi-oidc-private.pem',  // hors racine web
    'alg'         => 'RS256',
    'kid'         => 'ploopi-2026'
)
```

### Production de la paire de clés

```sh
# Clé privée (à protéger : lisible par le seul utilisateur du serveur web)
openssl genrsa -out /etc/ploopi/ploopi-oidc-private.pem 2048
chown www-data /etc/ploopi/ploopi-oidc-private.pem
chmod 400 /etc/ploopi/ploopi-oidc-private.pem

# Clé publique à transmettre aux administrateurs SSO
openssl rsa -in /etc/ploopi/ploopi-oidc-private.pem -pubout -out ploopi-oidc-public.pem
```

Lorsque l'option est active, `ploopi\oidc` construit un jeton signé contenant tous les paramètres d'autorisation, augmentés de `iss` (le `client_id`), `aud` (l'émetteur du portail), `iat`, `exp` (5 minutes) et `jti`. Les paramètres `response_type`, `client_id` et `scope` restent également présents en clair, comme l'exige OAuth 2.0.

> [!NOTE]
> **À confirmer avec les administrateurs SSO**
>
> Deux points restent à valider au raccordement : l'exigence réelle du Request Object, et le mode de publication de la clé publique (fichier transmis, ou JWKS exposé par l'application). Le code couvre le premier cas ; le second ne demanderait qu'un point d'accès statique supplémentaire.

## 5. Mode Reverse Proxy

Dans ce mode, l'application n'est jamais jointe directement. Toutes les requêtes traversent un Reverse Proxy SSO qui porte un agent LemonLDAP::NG : celui-ci authentifie l'utilisateur, calcule les règles d'accès et transmet les données d'identité dans des entêtes HTTP.

Ce mode est nettement moins coûteux côté application qu'une fédération OIDC — pas de client, pas de jetons, pas de cryptographie — mais il impose deux obligations strictes, l'une et l'autre implémentées par `ploopi\auth_proxy`.

### Obligation 1 — filtrer les adresses entrantes

Sans ce filtrage, n'importe qui pouvant joindre le serveur applicatif peut forger les entêtes d'identité et se faire passer pour l'utilisateur de son choix. C'est l'« attaque par contournement SSO ».

Le contrôle porte sur `REMOTE_ADDR`, c'est-à-dire sur le **pair direct**, et jamais sur un entête de type `X-Forwarded-For`, qui est forgeable par le client et ne prouve rien.

Ce contrôle applicatif ne dispense pas du filtrage au niveau du serveur web, qui reste la première barrière :

#### Apache

```apache
<VirtualHost *:80>          # le chiffrement est porté par le VS SSO
    ServerName ploopi.interne.example.org
    <Location />
        Require ip 10.20.129.0/24  # adresses fournies par les administrateurs SSO
        Require ip 127.0.0.1
    </Location>
</VirtualHost>
```

#### Nginx

```nginx
server {
    listen 80;                  # le chiffrement est porté par le VS SSO
    server_name ploopi.interne.example.org;

    location / {
        allow 10.20.129.0/24;
        allow 127.0.0.1;
        deny all;
    }
}
```

### Obligation 2 — relire les entêtes à chaque requête

> [!WARNING]
> **La faille classique des montages par Reverse Proxy**
>
> L'utilisateur A s'authentifie et obtient un cookie SSO, puis un cookie applicatif. Il se déconnecte du SSO : le cookie SSO disparaît, **pas le cookie applicatif**. Sur le même poste, l'utilisateur B s'authentifie et accède à l'application — qui le voit comme A, puisqu'elle ne lit plus les entêtes.
>
> **La correction est toujours la même : c'est le cookie applicatif qu'il faut détruire, jamais le cookie SSO.**

`ploopi\auth` relit donc les entêtes à chaque requête et compare l'identité transmise à celle de la session :

| Situation | Traitement |
|---|---|
| Requête hors des Reverse Proxies déclarés | Refus immédiat, trace en `LOG_ALERT` |
| Entêtes absents, aucune session | L'utilisateur n'est pas authentifié : écran d'accès |
| Entêtes absents, session ouverte | Fermeture de la session applicative |
| Identité identique à celle de la session | Rien à faire, la requête suit son cours |
| **Identité différente de celle de la session** | **Réinitialisation de la session** puis ouverture d'une session pour le nouvel utilisateur |

### Entêtes à demander aux administrateurs SSO

| Entête | Donnée de session | Rôle |
|---|---|---|
| `SSO-UID` | matricule de l'utilisateur | Appariement au compte Ploopi |
| `SSO-RATTACHEMENT` | selon la plateforme | Choix de l'URL de retour au portail |

Les noms d'entêtes sont normalisés selon la convention CGI : `SSO-UID` est lu dans `$_SERVER['HTTP_SSO_UID']`.

## 6. Comptes utilisateurs

### Schéma

| Colonne | Type | Rôle |
|---|---|---|
| `sso_uid` | `varchar(255)` | Matricule, ou adresse électronique selon le fournisseur. Clé d'appariement avec l'identité transmise par le SSO. |
| `sso_rattachement` | `varchar(64)` | Dernier rattachement connu, réécrit à chaque connexion. Détermine l'URL de retour proposée. |

> [!NOTE]
> **Pourquoi l'index sur sso_uid n'est pas unique**
>
> La convention du schéma Ploopi est `NOT NULL DEFAULT ''`. Or MySQL refuse plusieurs chaînes vides dans un index unique : un tel index interdirait de créer plus d'un compte sans identifiant SSO — comptes techniques, installation mixte, reprise progressive. L'unicité est donc **contrôlée applicativement**, exactement comme elle l'est déjà pour le champ `login`, à la saisie du formulaire comme à l'import CSV.

### Administration

- Le formulaire de compte porte un champ **Identifiant SSO (matricule)**, et affiche le dernier rattachement connu lorsqu'il existe.
- La liste des comptes comporte une colonne **Identifiant SSO**, triable.
- L'import CSV accepte une colonne `sso_uid`. Une ligne dont l'identifiant SSO est déjà attribué est ignorée, au même titre qu'un login en doublon.
- En mode SSO, les champs de mot de passe disparaissent des écrans d'administration et du profil utilisateur. L'utilisateur y voit son identifiant SSO, en lecture seule.

Un utilisateur authentifié sur le SSO mais dont aucun compte Ploopi ne porte l'identifiant — ou dont le champ n'est pas renseigné — se voit refuser l'accès et présenter un message paramétrable l'invitant à se rapprocher de l'administrateur du site.

## 7. Paramètres système

Ces trois paramètres s'administrent depuis **Administration système → Paramètres**, module *system*, par un profil administrateur système. Aucun développement n'est nécessaire pour les modifier.

| Paramètre | Rôle | Défaut |
|---|---|---|
| `system_sso_message_noaccess` | Message affiché à un utilisateur authentifié sur le SSO mais sans droits sur l'application. | Message générique invitant à contacter l'administrateur |
| `system_sso_logout_mode` | `return` : ferme la seule session applicative.<br>`logout` : ferme également la session SSO. | `return` |
| `system_sso_return_urls` | URL de retour au portail, une par rattachement. | vide |

### Format des URL de retour

Une ligne par entrée, au format `rattachement = URL`. La clé `*` sert de valeur par défaut. Seuls les schémas `http` et `https` sont acceptés : ces valeurs alimentent une redirection sortante.

```text
intranet   = https://portail1.sso.example.org/
extranet   = https://portail2.sso.example.org/
federation = https://sso.example.org/
*          = https://sso.example.org/
```

Le rattachement retenu est celui de la revendication `SSO_RATTACHEMENT` (ou de l'entête équivalent en mode Reverse Proxy). À défaut, c'est l'identifiant du fournisseur ayant authentifié l'utilisateur.

## 8. Déconnexion et retour SSO

Fermer sa session applicative ne ferme pas la session SSO : c'est un point que l'utilisateur doit comprendre, faute de quoi il se croira déconnecté alors qu'un simple retour à l'application le reconnecterait aussitôt.

En mode SSO, l'icône de déconnexion du backoffice change donc de comportement :

1. **L'infobulle devient « Revenir au portail d'authentification »**

   Le libellé *Retour SSO* remplace *Déconnexion*.

2. **Le clic ouvre une fenêtre modale d'avertissement**

   Elle affiche : « Attention : votre session SSO reste active tant que vous ne vous déconnecterez pas du SSO. »

3. **Un bouton « Retour SSO » ramène l'utilisateur à son portail**

   La session applicative est fermée, puis l'utilisateur est redirigé vers l'URL correspondant à son rattachement. Si aucune URL n'est configurée, il reste sur un écran confirmant la fermeture de sa session.

Lorsque `system_sso_logout_mode` vaut `logout`, Ploopi appelle en plus le point d'accès de déconnexion publié par le fournisseur (`end_session_endpoint`, avec `confirm=1` que LemonLDAP::NG attend pour ne pas redemander confirmation). La session SSO est alors réellement fermée.

> [!NOTE]
> **Quel mode choisir ?**
>
> `logout` est plus sûr sur poste partagé — c'est précisément le scénario de substitution d'utilisateur décrit plus haut. `return` correspond à la demande initiale et préserve la commodité du SSO pour un utilisateur qui enchaîne plusieurs applications. Le choix relève de la MOA et du responsable SSI.

> [!WARNING]
> **Frontoffice**
>
> Le lien de déconnexion du frontoffice (`index.php?ploopi_logout`) passe par la même façade et bénéficie donc du même traitement côté serveur. En revanche l'infobulle et la fenêtre modale n'ont été intégrées qu'au template backoffice `ploopi2` : les templates frontoffice étant propres à chaque site, l'adaptation graphique y reste à faire au cas par cas.

## 9. Installation et migration

### Site neuf

L'assistant d'installation comporte un groupe **Authentification** permettant de choisir le mode. Lorsqu'un mode SSO est retenu, l'**identifiant SSO du compte administrateur** devient obligatoire : sans lui, ce compte ne pourrait pas se connecter et le site serait inutilisable.

Les paramètres du fournisseur (URL de découverte, `client_id`, secret) se renseignent ensuite dans `config/config.php`, l'assistant ne les demandant pas.

### Site existant

1. **Mettre à jour le code**

   Déployer les fichiers du socle et du module `system`.

2. **Appliquer la mise à jour de schéma**

   Via **Administration système → Mise à jour**, qui ajoute les colonnes `sso_uid` et `sso_rattachement` (rejouable) puis applique `install/system/update_ploopi_2.3.0.sql`. Manuellement, les colonnes d'abord, le fichier ensuite :

   ```sh
   mysql -u <user> -p <base> -e "ALTER TABLE ploopi_user ADD sso_uid VARCHAR(255) NOT NULL DEFAULT '', ADD sso_rattachement VARCHAR(64) NOT NULL DEFAULT '', ADD INDEX sso_uid (sso_uid)"
   mysql -u <user> -p <base> < install/system/update_ploopi_2.3.0.sql
   ```

3. **Renseigner les identifiants SSO des comptes**

   Par le formulaire de compte, ou par import CSV avec une colonne `sso_uid`. **À faire avant de basculer le mode** : un compte sans identifiant SSO ne pourra plus se connecter.

4. **Renseigner les paramètres système**

   URL de retour par rattachement, message d'absence de droits, mode de déconnexion.

5. **Basculer le mode**

   Modifier `_PLOOPI_AUTH_MODE` dans `config/config.php` et renseigner la configuration du fournisseur.

6. **Vérifier la configuration du serveur**

   En mode `oidc`, exposer le site en HTTPS et passer `session.cookie_secure` à `On` dans `.htaccess`. En mode `proxy`, restreindre l'accès aux seuls Reverse Proxies SSO.

> [!WARNING]
> **Prévoir une porte de sortie**
>
> Tant que le raccordement n'est pas qualifié, garder un moyen de revenir au mode `local` : la bascule ne tient qu'à une constante de `config/config.php`, mais encore faut-il pouvoir éditer ce fichier. S'assurer d'un accès au serveur indépendant de l'application.

## 10. Référence des classes

| Classe | Fichier | Rôle |
|---|---|---|
| `ploopi\auth` | `include/classes/auth.php` | Façade : choix du mode, orchestration, refus d'accès, déconnexion, paramètres |
| `ploopi\auth_provider` | `include/classes/auth_provider.php` | Un fournisseur OIDC : configuration, découverte, JWKS, mise en cache |
| `ploopi\auth_proxy` | `include/classes/auth_proxy.php` | Mode Reverse Proxy : lecture des entêtes, filtrage des adresses |
| `ploopi\oidc` | `include/classes/oidc.php` | Protocole OIDC : autorisation, échange de jetons, userinfo, déconnexion, introspection |
| `ploopi\jwt` | `include/classes/jwt.php` | Jetons JWT : décodage, vérification RS*, signature, reconstruction JWK → PEM |

### Méthodes utiles

| Appel | Renvoie |
|---|---|
| `auth::mode()` | `'local'`, `'oidc'` ou `'proxy'` |
| `auth::issso()` | true si l'authentification est déléguée |
| `auth::ispasswordallowed()` | true si l'authentification par mot de passe est acceptée. **C'est le test à utiliser** pour fermer tout nouveau chemin d'authentification. |
| `auth::getreturnurl($ratt)` | URL de retour au portail pour un rattachement |
| `auth::getnoaccessmessage()` | Message paramétrable d'absence de droits |
| `oidc::introspect($p, $token)` | true / false / null — état d'un jeton d'accès |

### Points d'intégration dans le socle

| Emplacement | Intervention |
|---|---|
| `loader::boot()` | `ploopi_logout` est dérouté vers `auth::logout()` en mode SSO |
| `loader::dispatch()` | `webservice.php` n'accepte `ploopi_login` qu'en mode local |
| `loader::start()` | `auth::authenticate()` précède le bloc identifiant / mot de passe ; les deux chemins convergent vers une séquence d'ouverture de session commune |
| `backoffice.php` | Écrans SSO à la place du formulaire, configuration JavaScript de la fenêtre modale |
| `op.php` | Le mot de passe oublié est refusé en mode SSO |

## 11. Exploitation

### Journalisation

Les connexions et les refus continuent d'alimenter `ploopi_user_action_log` (`_SYSTEM_ACTION_LOGIN_OK` / `_SYSTEM_ACTION_LOGIN_ERR`), consultables et filtrables (utilisateur, action, adresse IP, période) depuis le menu **Outils**, avec l'adresse IP (IPv6 comprise). Chaque refus SSO y figure avec son motif : `SSO : identifiant … inconnu`, `SSO : revendication … absente`, `SSO : niveau d'authentification insuffisant …`, `SSO : Paramètre « state » invalide …`. Les détails techniques — jeton rejeté, revendication absente, identifiant inconnu, contournement du Reverse Proxy — partent dans le journal système via `error::syslog()` et ne sont **jamais** affichés à l'utilisateur.

> [!WARNING]
> **Conservation des traces**
>
> En fédération d'identités, les flux ne traversent pas les Reverse Proxies SSO : la traçabilité et la conservation des accès incombent à l'application. Le guide de raccordement du fournisseur mentionne une durée légale de **3 ans**. Le paramètre système `system_actionlog_retention` fixe la conservation en mois (0, par défaut : aucune purge) ; le cron du module system purge les entrées plus anciennes. Fixer la durée, et un éventuel archivage, avec le responsable SSI.

### Diagnostic des erreurs courantes

| Symptôme | Cause probable | Vérifier |
|---|---|---|
| Boucle entre l'application et le portail | Ne devrait pas se produire : un refus pose un indicateur en session qui empêche toute relance automatique | Que la session n'est pas détruite à chaque requête (cookies, `_PLOOPI_FINGERPRINT`) |
| « Paramètre state invalide » | Session perdue entre le départ vers le portail et le retour | Cookie de session, domaine du callback identique à celui du départ |
| « Demande d'authentification expirée » | Plus de 10 minutes entre le départ et le retour | Rien à corriger : l'utilisateur doit réessayer |
| « Jeton d'identité rejeté » | Signature, émetteur, audience ou nonce non conformes | Le journal système donne le motif exact ; vérifier `client_id` et l'URL de découverte |
| « Aucun compte ne correspond à votre identité » | `sso_uid` absent ou différent | Le journal indique l'identifiant reçu ; le comparer au compte |
| Réponse HTTP 4xx au point d'accès des jetons | Secret client, `redirect_uri` ou méthode d'authentification | Que `_PLOOPI_AUTH_CALLBACK_URL` est *strictement* celle déclarée au SSO |
| Erreur de certificat à l'appel du portail | Autorité de certification interne inconnue du système | Renseigner `_PLOOPI_AUTH_CA_BUNDLE` — ne jamais désactiver la vérification |

### Tests

Les briques cryptographiques et le filtrage d'adresses sont couverts par un jeu de tests autonome, exécutable sans base de données ni portail :

```sh
php tools/test_auth.php
```

Il couvre la reconstruction des clés publiques depuis un JWKS (y compris en 4096 bits), la signature et la vérification RS256/RS512, le rejet des jetons altérés, des algorithmes symétriques et de `alg: none`, les contrôles de revendications, et les seize cas de correspondance d'adresses IP. Le script renvoie un code non nul en cas d'échec.

## 12. Sécurité

### Chemins d'authentification fermés côté serveur

Masquer un formulaire ne ferme rien : tous ces chemins sont refusés **côté serveur** lorsque `auth::ispasswordallowed()` est faux, indépendamment de ce que l'interface affiche.

| Chemin | Emplacement |
|---|---|
| `ploopi_login` + `ploopi_password` sur `admin.php` / `index.php` | `loader::start()` |
| Le même couple sur `webservice.php` | `loader::dispatch()` |
| Mot de passe oublié | `include/op.php` |
| Changement de mot de passe depuis le profil | `modules/system/op.php`, `public.php` |
| Définition d'un mot de passe par un administrateur | `modules/system/admin_index_users.php` |

> [!TIP]
> **Règle à retenir**
>
> Tout nouveau chemin d'authentification ajouté au socle ou à un module doit être gardé par `ploopi\auth::ispasswordallowed()`. Un seul chemin oublié annule le bénéfice SSI de l'opération.

### Ce qui reste à la charge de l'infrastructure

- **HTTPS avec certificat serveur** en mode `oidc`, exigé par la politique du fournisseur d'identité. Un `redirect_uri` en HTTP sera refusé au raccordement.
- **`session.cookie_secure On`** dans `.htaccess` dès lors que le site est en HTTPS. Le modèle livré le laisse à `Off` avec un commentaire le rappelant.
- **Filtrage réseau** en mode `proxy` : le contrôle applicatif est une seconde barrière, pas la première.
- **Protection de la clé privée** si le Request Object signé est activé : hors racine web, lisible par le seul utilisateur du serveur web.
- **Protection du secret client** : `config/config.php` est créé en `0640` et n'est pas versionné.

### Durée de session

Les sessions SSO valent 5 heures, le jeton d'accès 1 heure ; `_PLOOPI_SESSIONTIME` vaut 3600 s par défaut. Une session Ploopi expirée est silencieusement rétablie par le SSO si son cookie est encore valide — comportement transparent et acceptable.

Le cas inverse mérite attention : une session Ploopi encore vivante alors que la session SSO est fermée. Pour l'aligner, `oidc::introspect()` permet de vérifier périodiquement que le jeton d'accès est toujours actif. Ce contrôle n'est pas activé par défaut — son coût est un appel réseau par vérification — et relève d'un arbitrage avec le responsable SSI.

---

Documentation du socle Ploopi 2.3.0. Voir également [la mise en place d'un Keycloak de développement](keycloak.md).
