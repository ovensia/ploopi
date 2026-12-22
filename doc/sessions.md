# Sessions : verrou, écritures et contexte de requête

Guide des développeurs de modules : ce que le socle fait de la session depuis Ploopi 2.3.2,
l'API à utiliser et les conséquences sur le code. La section 7 décrit pas à pas la mise à
niveau d'un module métier existant (`monmodule` dans les exemples).

Résumé :

- PHP garde un **verrou** sur la session tant qu'elle est ouverte. Jusqu'ici, il était tenu
  pendant toute la requête : un export ou un écran lent d'un utilisateur bloquait ses
  autres onglets et ses appels AJAX.
- Un module **prêt** rend ce verrou avant que son code s'exécute. Il n'écrit alors en
  session que par `ploopi\session::set()` / `del()`, et ces écritures sont reportées
  dans la session en fin de requête.
- Un module **non déclaré** fonctionne comme avant. Rien n'est obligatoire, mais tout
  module métier gagne à être mis à niveau.

---

## 1. Ce qui a changé dans le socle

| Avant | Maintenant |
|---|---|
| Verrou tenu pendant toute la requête, pour toute requête | Rendu avant le code d'un module prêt (§ 4), et dès qu'un téléchargement commence (`fs::downloadfile()`) |
| Un jeton anti-CSRF par page, gardé en session (200 au plus, une heure chacun) | **Un jeton par session**, tiré à la connexion et renouvelé à chaque connexion ou déconnexion ; rien n'est écrit en session à la vérification |
| Session réécrite à chaque requête (`lastrequesttime`, `uri`, `scriptname`…) | Session identique d'une requête à l'autre ; `lastrequesttime` n'est réécrite qu'au-delà d'une minute |
| Un appel AJAX (`admin-light.php`) changeait le module courant de la session | Seule une **page** (`admin.php`, `index.php`) fixe le contexte ; un appel light, quick, webservice ou backend travaille dans le contexte de son `ploopi_env` (`ploopi\context`) |
| Robots, flux, rapport CSP : une session par passage | Servis sans session enregistrée |
| Fichier importé (CSV) gardé en session | Gardé dans une `ploopi\serializedvar`, supprimée après usage |

Deux constantes facultatives de `config/config.php` :

| Constante | Défaut | Rôle |
|---|---|---|
| `_PLOOPI_SESSION_RELEASE` | `true` | `false` : le verrou n'est plus rendu aux modules prêts. Retour au comportement antérieur pour toute l'instance, sans toucher au code |
| `_PLOOPI_SESSION_LOCKTIME` | `60` | Attente maximale du verrou (gestionnaires `db` et `memcached`), en secondes. Au-delà, la page est servie sans écrire la session |

---

## 2. Déroulement d'une requête

```
loader::boot()
  session_start()                 verrou pris
  contrôle du jeton, contexte     context::begin() : contexte de la requête (ploopi_env)
  include/op.php                  opérations ploopi_op
     └─ opération <module>_…      → session::releasefor('<module>')   (module prêt)
  blocs de menu (block.php)       verrou encore tenu
  écran du module                 → session::releasefor('<module>')   (module prêt)
     $_SESSION reste lisible
     session::set()/del()         appliqués à $_SESSION et mis en file
system::kill()
  session::flush()                réouverture brève, file rejouée, fermeture
  envoi de la page
```

`flush()` ne rouvre la session que s'il y a quelque chose à écrire. Il vérifie que la
session est toujours la même (identifiant et jeton). Si l'utilisateur s'est déconnecté
dans un autre onglet entre-temps, rien n'est écrit.

---

## 3. API

### 3.1 `ploopi\session`

| Méthode | Rôle |
|---|---|
| `set($chemin, $valeur)` | Écrit une valeur. Le chemin est une clé de premier niveau ou un tableau de clés depuis la racine de `$_SESSION` : `array('monmodule', $intModuleId, 'filtre')` |
| `del($chemin)` | Supprime une valeur |
| `get($chemin, $defaut = null)` | Lit une valeur, `$defaut` si le chemin n'existe pas. `$_SESSION` reste lisible directement |
| `local($chemin, $valeur)` | Range une **valeur de travail** recalculée à chaque requête (liste de droits, cache de la page) : lisible dans `$_SESSION`, jamais enregistrée, elle ne fait pas rouvrir la session |
| `setvar($nom, $valeur)` / `getvar($nom)` | Variable du module et de l'espace courants (`$_SESSION['ploopi'][<type>][<module>][<espace>][<nom>]`), écrite par `set()` |
| `setflag($var, $valeur)` | Drapeau « déjà fait » (vrai la première fois), écrit par `set()` |
| `release()` | Rend le verrou maintenant (avant un traitement long sans écriture). Inutile dans un module prêt, déjà fait |
| `released()` | Vrai si la session a été refermée pendant la requête |
| `moduleready($type)` | Vrai si le module se déclare prêt |

Session ouverte, `set()` et `del()` écrivent immédiatement. Session refermée, ils écrivent
dans `$_SESSION` (la suite de la requête lit la nouvelle valeur), puis l'écriture est
rejouée en fin de requête **sur ce seul chemin**. Ce qu'une autre requête a écrit
ailleurs entre-temps est conservé.

```php
// Filtre d'un écran : un seul bloc, qui doit rester cohérent
ploopi\session::set(array('monmodule', $intModuleId, 'filtre'), array(
    'annee'  => $intAnnee,
    'statut' => $strStatut,
));

// Onglet courant
ploopi\session::setvar('onglet', 'liste');

// Lecture avec valeur par défaut
$arrFiltre = ploopi\session::get(array('monmodule', $intModuleId, 'filtre'), array());

// Effacement
ploopi\session::del(array('monmodule', $intModuleId, 'filtre'));
```

### 3.2 `ploopi\context`

Contexte **de la requête** : celui de son `ploopi_env` pour un appel light, quick,
webservice ou backend, celui de la session pour une page.

```php
ploopi\context::moduleid();    ploopi\context::workspaceid();   ploopi\context::userid();
ploopi\context::moduletype();  ploopi\context::action();        ploopi\context::mode();
```

Les clés de `$_SESSION['ploopi']` (`moduleid`, `moduletype`, `action`, `workspaceid`…)
donnent les mêmes valeurs pendant la requête. Le code existant qui les lit n'est pas à
modifier. `context` est simplement la lecture explicite, à préférer dans le code neuf.

---

## 4. Déclarer un module prêt

```php
// install/<module>/files/include/global.php

/**
 * Le module n'écrit en session que par l'API du socle (ploopi\session::set() / del() /
 * setvar()) : ses écrans et ses opérations s'exécutent sans tenir le verrou de session
 * (ploopi\session::moduleready, cf. doc/sessions.md)
 */
define('_MONMODULE_SESSION', true);
```

La constante est `_<TYPE EN MAJUSCULES>_SESSION`, et vaut exactement `true`.

**Écran qui garde le verrou.** La constante peut dépendre de la requête : le socle lit
`include/global.php` au moment de rendre le verrou, `$_REQUEST` déjà décodé. Un écran
dont la justesse repose sur l'exclusion mutuelle des requêtes de l'utilisateur (jeton
anti-rejeu lu puis consommé en session, par exemple) reste ainsi sous verrou, le reste
du module étant prêt :

```php
/**
 * Exception : l'écran des tâches de l'import (entity=import, action=taches) garde le
 * verrou. Son jeton anti-rejeu est lu puis consommé en session : sans le verrou, deux
 * envois simultanés du formulaire liraient le même jeton.
 */
if (!defined('_MONMODULE_SESSION')) define('_MONMODULE_SESSION', !(isset($_REQUEST['entity'], $_REQUEST['action']) && $_REQUEST['entity'] === 'import' && $_REQUEST['action'] === 'taches'));
```

Le module compte alors comme prêt pour l'outil d'inventaire (§ 7.1, « déclaré prêt sous
condition ») : toutes ses écritures passent par l'API, écran exclu compris. Ne lire dans
l'expression que des paramètres de requête, sans constante de langue ni accès à la base.

**Le verrou est rendu :**

- avant l'écran du module en backoffice (`admin.php` : `admin.php` / `public.php` du
  module ou `dispatch()` de son contrôleur) ;
- avant l'écran light du module (`admin-light.php`, `index-light.php`), contrôleur
  compris ;
- avant chaque opération `ploopi_op` **dont le nom commence par `<module>_`**, quel que
  soit le script qui l'appelle.

**Il reste tenu :**

- dans les blocs de menu (`block.php`), exécutés avant l'écran ;
- pour une opération sans le préfixe du module ;
- dans le frontoffice (`index.php`), y compris `template.php`, `template_content.php` et
  `wce.php` des modules, sauf pendant une opération `<module>_…` ;
- dans `webservice.php` et `backend.php` avec session. La CLI et le cron n'ont pas de
  session.

Le code exécuté avec le verrou tenu peut écrire directement sans risque. La suite 52
exige pourtant l'API dans **tous** les fichiers d'un module prêt : un même fichier peut
servir dans les deux cas, et la règle reste simple.

---

## 5. Conséquences pour le code d'un module prêt

1. **Écrire par l'API, jamais `$_SESSION[…] = …`.** Une écriture directe faite session
   refermée est reportée quand même, feuille par feuille, mais elle est journalisée (§ 8)
   et refusée par la suite 52. C'est un filet de sécurité, pas un mode de fonctionnement.

2. **Deux requêtes du même utilisateur s'exécutent en même temps.** C'est le but, mais
   une valeur lue, modifiée puis réécrite d'une requête à l'autre peut perdre une mise à
   jour :

   ```php
   // À éviter : deux requêtes simultanées partent du même compteur
   $n = ploopi\session::get(array('monmodule', 'vues'), 0);
   ploopi\session::set(array('monmodule', 'vues'), $n + 1);
   ```

   Garder ces données en base. Ne pas « compléter » une liste en session d'une requête à
   l'autre (panier, sélection multiple construite par appels AJAX successifs) : la
   stocker en base, ou la faire porter par le formulaire. Une liste reconstruite **en
   entier** à chaque requête (cache, filtre) ne pose pas de problème.

3. **Écrire en un bloc ce qui doit rester cohérent.** Le report se fait par chemin : un
   filtre de trois champs écrit en trois `set()` peut se retrouver mélangé avec celui
   d'une requête simultanée. Écrire le filtre entier en un seul `set()`.

4. **Une valeur recalculée à chaque requête passe par `local()`.** Elle ne déclenche ni
   réouverture ni écriture.

5. **Les écritures doivent précéder l'envoi des en-têtes.** Une écriture faite après le
   début d'un envoi de fichier (`fs::downloadfile()`, `readfile()` après `ob_end_flush()`)
   est perdue et journalisée. Écrire avant l'envoi.

6. **Pas de données volumineuses en session.** La session est relue à chaque requête et
   réécrite à chaque écriture. Un fichier importé, un résultat de recherche ou une liste
   de milliers d'identifiants vont dans `ploopi\serializedvar` (attachée à la session et
   supprimée avec elle) ou en base.

7. **Nommer ses opérations `<module>_…`.** Une opération sans ce préfixe garde le
   verrou. C'est sans danger, mais sans bénéfice.

8. **Construire toute URL interne par `crypt::urlencode()` / `queryencode()`.** Elles
   portent le `ploopi_env` qui donne son contexte à un appel light. Une URL light écrite à
   la main, sans `ploopi_env`, s'exécute dans le contexte de la dernière **page** affichée,
   et non dans celui de l'appel light précédent. En JavaScript, passer
   `ploopi_env=` + `_PLOOPI_ENV`.

9. **Le jeton anti-CSRF est celui de la session.** Il est stable d'une page à l'autre et
   change à la connexion. Ne pas le mémoriser ailleurs (cookie, stockage local) : il
   serait faux après une reconnexion.

10. **Ne pas manipuler la session elle-même** (`session_start()`, `session_write_close()`,
    `session_regenerate_id()`, `session_destroy()`) : c'est le rôle du socle, et la suite
    52 le refuse.

---

## 6. Ce qui reste valable pour un module non déclaré

- Le verrou est tenu pendant toute la requête, comme avant.
- Le jeton par session et le contexte de requête s'appliquent aussi. Le seul changement
  visible est le point 8 du § 5 : une URL light sans `ploopi_env`.
- Les services du socle (partages, validations, documents joints, abonnements, messages,
  annotations, tableaux, calendrier, explorateur de fichiers) écrivent déjà par l'API.

---

## 7. Mettre à niveau un module existant

### 7.1 Inventaire

```sh
php tools/session_ecritures.php install/monmodule/files
```

L'outil liste chaque écriture directe (`fichier:ligne: code`). Il indique aussi si le
module est déclaré prêt, et quelles opérations de son `op.php` n'ont pas le préfixe du
module. Il utilise le même détecteur que la suite 52 : affectation, `unset()`, `[] =`,
`.=`, `++`, référence `&$_SESSION`, tri, et `$_SESSION` passé par référence à
`skin::create_tabs()` / `create_toolbar()` / `display_array()` / `display_treeview()`.
Code de sortie 1 tant qu'il reste quelque chose à convertir.

### 7.2 Conversions

**Affectation, suppression**

```php
// Avant
$_SESSION['monmodule'][$intModuleId]['tri'] = $_GET['tri'];
unset($_SESSION['monmodule'][$intModuleId]['tri']);

// Après
ploopi\session::set(array('monmodule', $intModuleId, 'tri'), $_GET['tri']);
ploopi\session::del(array('monmodule', $intModuleId, 'tri'));
```

`if (isset($_SESSION[…])) unset($_SESSION[…]);` devient un simple `del()`, sans effet
si le chemin est absent.

**Valeur par défaut**

```php
// Avant
if (!isset($_SESSION['monmodule']['onglet'])) $_SESSION['monmodule']['onglet'] = 'liste';

// Après (la lecture reste directe)
if (!isset($_SESSION['monmodule']['onglet'])) ploopi\session::set(array('monmodule', 'onglet'), 'liste');
```

**Affectation en chaîne**

```php
// Avant
$intDossier = $_SESSION['monmodule']['dossier'] = (int) $_GET['dossier'];

// Après
$intDossier = (int) $_GET['dossier'];
ploopi\session::set(array('monmodule', 'dossier'), $intDossier);
```

Dans un `if` sans accolades, en ajouter.

**Liste complétée ligne à ligne (`[] =`, `.=`)** : la construire dans une variable,
puis l'écrire en un bloc.

```php
// Avant
$_SESSION['monmodule']['erreurs'] = array();
foreach ($arrLignes as $arrLigne) if (…) $_SESSION['monmodule']['erreurs'][] = "…";

// Après
$arrErreurs = array();
foreach ($arrLignes as $arrLigne) if (…) $arrErreurs[] = "…";
ploopi\session::set(array('monmodule', 'erreurs'), $arrErreurs);
```

Placer le `set()` avant toute sortie anticipée (`redirect`, `kill`).

**Référence vers la session** : lire une copie, la modifier, la réécrire.

```php
// Avant
$arrCal = &$_SESSION['monmodule'][$intModuleId]['calendrier'];
if (!isset($arrCal['mois'])) $arrCal['mois'] = date('m');
// … et $arrCal modifié plus loin dans le fichier

// Après
$arrCalChemin = array('monmodule', $intModuleId, 'calendrier');
$arrCal = ploopi\session::get($arrCalChemin, array());
if (!isset($arrCal['mois'])) $arrCal['mois'] = date('m');
ploopi\session::set($arrCalChemin, $arrCal);
// … et un nouveau set() après chaque modification ultérieure de $arrCal
```

Chercher **toutes** les utilisations de la variable : une référence peut être modifiée
des centaines de lignes plus loin. Une référence en lecture seule
(`$mod = &$_SESSION['ploopi']['modules'][$id];`) devient une simple copie.

**Paramètre passé par référence.** `skin::create_tabs($tabs, $_SESSION[…])` et
`create_toolbar()` corrigent l'onglet choisi : c'est une écriture.

```php
// Avant
echo ploopi\skin::get()->create_tabs($tabs, $_SESSION['monmodule']['onglet']);

// Après
$strMonModuleOnglet = isset($_SESSION['monmodule']['onglet']) ? $_SESSION['monmodule']['onglet'] : null;
echo ploopi\skin::get()->create_tabs($tabs, $strMonModuleOnglet);
if (!isset($_SESSION['monmodule']['onglet']) || $_SESSION['monmodule']['onglet'] !== $strMonModuleOnglet) ploopi\session::set(array('monmodule', 'onglet'), $strMonModuleOnglet);
```

N'écrire que si la valeur change : une écriture inutile fait rouvrir la session à
chaque page. Il en va de même pour toute fonction du module qui prend un paramètre par
référence : vérifier qu'on ne lui passe jamais `$_SESSION[…]`.

**Destinataires d'un message** (`ploopi\ticket::send()` lit
`$_SESSION['ploopi']['tickets']['users_selected']`) : les rassembler dans une variable,
puis les ranger en un bloc juste avant l'envoi.

```php
$arrDest = array();
foreach ($arrValideurs as $intUser) $arrDest[$intUser] = $intUser;
ploopi\session::set(array('ploopi', 'tickets', 'users_selected'), $arrDest);
ploopi\ticket::send($strTitre, $strMessage, true, 0, OBJET, $intId, $strLibelle);
```

**Cache recalculé à chaque requête** (droits, liste de rubriques) : `local()` s'il
n'a pas à survivre à la requête, `set()` en un bloc sinon.

**Données volumineuses** : passer à `ploopi\serializedvar` (cf.
`system_userimport()` dans `modules/system/include/functions.php`).

### 7.3 Relire ce que l'outil ne voit pas

- **Lecture-modification-écriture** d'une requête à l'autre (§ 5.2) : compteurs,
  sélections construites par appels AJAX successifs, assistants en plusieurs étapes qui
  complètent un tableau en session. Les passer en base, ou accepter le risque en
  connaissance de cause.
- **Jeton anti-rejeu** lu puis consommé en session (formulaire qui lance une tâche) :
  sans le verrou, deux envois simultanés lisent le même jeton. Garder le verrou pour
  cet écran (déclaration conditionnelle, § 4) ou passer le jeton en base.
- **Écritures indirectes** : fonction du module recevant `$_SESSION[…]` par
  référence, `extract()`, `$$variable`, code inclus depuis un autre module.
- **Opérations sans préfixe** listées par l'outil : les renommer (`monmodule_…`) si elles
  sont longues, en mettant à jour leurs appels (PHP et JavaScript).
- **`include/global.php` chargé seul** : pour lire la déclaration, le socle peut inclure
  ce fichier avant la langue du module. Il ne doit utiliser aucune constante de langue
  au chargement (dans une fonction, c'est sans risque). Vérification :
  `php -r "define('_PLOOPI_DIRNAME', getcwd()); include 'install/monmodule/files/include/global.php';"`
  depuis la racine du dépôt ne doit rien afficher.
- **Préfixe partagé** : une opération `monmodule_export_…` d'un module `monmodule_export` commence
  aussi par `monmodule_`. Le verrou est alors rendu pour le module `monmodule` pendant l'exécution
  du code de `monmodule_export`. Si `monmodule_export` n'est pas prêt, ses écritures directes sont
  reportées et journalisées : éviter les noms de modules qui sont préfixes d'un autre.
- **URL construites à la main** (§ 5.8).

### 7.4 Déclarer et livrer

1. `define('_MONMODULE_SESSION', true);` dans `install/monmodule/files/include/global.php`.
2. `php tools/session_ecritures.php install/monmodule/files` doit répondre « Aucune écriture
   directe en session ».
3. `<version>` et `<date>` de `install/monmodule/description.xml` incrémentées, entrée en tête
   de `install/monmodule/changelog.txt` (aucune migration SQL n'est nécessaire).
4. Tests (§ 7.5), puis vérification du journal sur une instance de recette (§ 8).

### 7.5 Tester

- **Persistance** : pour chaque état gardé en session (onglet, filtre, tri, dossier
  courant), un contrôle qui le choisit puis vérifie qu'il est retrouvé **à la page
  suivante**. C'est ce qui casse si une écriture est oubliée ou mal reportée. Exemples :
  `tests/24_module_booking.php` (onglet, destinataires d'un message),
  `tests/17_module_webedit.php` (rubrique choisie), `tests/38_ploopi4_system.php`
  (onglet d'un espace).
- **Suite 52** : `tests/52_session_modules.php` relit les sources de tout module déclaré
  dans `install/` et refuse toute écriture directe. Ajouter le module à la liste des
  modules prêts attendus en fin de section.
- **Suite complète** : `tests/instance.sh test`.

---

## 8. Diagnostiquer

Messages du socle, écrits dans le journal système (`syslog`) :

| Message | Sens | Action |
|---|---|---|
| `Session : écriture directe après session::release(), à passer par session::set() (chemins)` | Un module prêt (ou du code qu'il appelle) a écrit directement. L'écriture a été reportée | Convertir l'écriture à l'endroit indiqué par les chemins |
| `Session : écriture perdue, faite après session::release() et l'envoi des en-têtes (chemins)` | Écriture faite après le début d'un envoi de fichier | Écrire avant l'envoi |
| `Session : écriture abandonnée, la session a changé depuis session::release()` | Déconnexion ou expiration pendant la requête | Rien, c'est voulu |

En cas de doute en production, `_PLOOPI_SESSION_RELEASE` à `false` dans
`config/config.php` rétablit le verrou pendant toute la requête pour tous les modules,
sans autre retour arrière.

---

## 9. Références

| Fichier | Contenu |
|---|---|
| `include/classes/session.php` | `set()`, `del()`, `get()`, `local()`, `release()`, `releasefor()`, `flush()`, gestionnaires de session |
| `include/classes/context.php` | Contexte de requête |
| `include/backoffice.php`, `include/light.php`, `include/op.php` | Points où le verrou est rendu |
| `tools/session_ecritures.php` | Inventaire des écritures directes d'un module |
| `tests/51_session.php`, `tests/52_session_modules.php` | Suites du socle et des modules prêts |
| `install/doc/files/include/global.php` | `local()` pour les listes de partages et de validations |
| `install/webedit/files/display.php` | Référence vers la session remplacée par une copie réécrite (calendrier du blog) |
| `install/booking/files/admin.php` | Onglet passé par référence à `create_tabs()` |
| `modules/system/admin_index_users.php` | Liste d'erreurs construite puis écrite en un bloc |
