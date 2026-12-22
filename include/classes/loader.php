<?php
/*
    Copyright (c) 2007-2018 Ovensia
    Contributors hold Copyright (c) to their code submissions.

    This file is part of Ploopi.

    Ploopi is free software; you can redistribute it and/or modify
    it under the terms of the GNU General Public License as published by
    the Free Software Foundation; either version 2 of the License, or
    (at your option) any later version.

    Ploopi is distributed in the hope that it will be useful,
    but WITHOUT ANY WARRANTY; without even the implied warranty of
    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
    GNU General Public License for more details.

    You should have received a copy of the GNU General Public License
    along with Ploopi; if not, write to the Free Software
    Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA  02110-1301  USA
*/

namespace ploopi;

use ploopi;

/**
 * Initialisation de Ploopi
 * Autoload, bufferisation, chargement de session, connexion à la base de données...
 *
 * @package ploopi
 * @subpackage loader
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

abstract class loader
{
    /**
     * Session initialisée ?
     *
     * @var boolean
     */
    private static $initsession = false;

    /**
     * Vrai quand le rechargement de la session est la relecture périodique des droits :
     * l'utilisateur reste sur l'écran où il est.
     *
     * @var boolean
     */
    private static $booRevalidation = false;

    /**
     * Vrai quand la requête en cours a ouvert la session par un identifiant et un mot de
     * passe vérifiés (self::loginrequete).
     *
     * @var boolean
     */
    private static $booLoginRequete = false;

    /**
     * Vrai quand les paramètres de la requête arrivent chiffrés (ploopi_url) : produits
     * par le serveur, donc pas choisis par le visiteur.
     *
     * @var boolean
     */
    private static $booUrlChiffree = false;

    /**
     * Noms des paramètres venus de l'URL chiffrée (ploopi_url)
     *
     * @var array
     */
    private static $arrParamsChiffres = array();

    /**
     * Les paramètres de la requête arrivent-ils chiffrés (ploopi_url) ?
     *
     * @return boolean
     */
    public static function urlchiffree() { return self::$booUrlChiffree; }

    /**
     * Ces paramètres viennent-ils tous de l'URL chiffrée ?
     *
     * urlchiffree() ne dit rien de l'origine de chaque paramètre. Un paramètre
     * chiffré prime toujours sur le même en clair.
     *
     * @param string ...$arrNoms noms des paramètres
     * @return boolean
     */
    public static function paramschiffres(...$arrNoms) { return !empty($arrNoms) && !array_diff($arrNoms, array_keys(self::$arrParamsChiffres)); }

    /**
     * Script principal appelé
     * index/admin/light/quick/webservice/backend...
     *
     * @var string
     */
    private static $script = 'index'; //

    /**
     * Liste des espaces de travail
     *
     * @var array
     */
    private static $workspaces = array();

    /**
     * Espace de travail sélectionné
     *
     * @var string
     */
    private static $workspace = array(); // workspace sélectionné

    /**
     * Liste des classes chargées par l'autoload
     *
     * @var array
     */
    private static $_arrLoaded = array();


    /**
     * Objet template pour le rendu HTML
     *
     * @var \Template
     */
    private static $template_body = null;


    /**
     * Conversion d'un nom de classe en chemin physique
     *
     * @param string $strClassName nom de classe
     *
     * @return string chemin physique
     */
    private static function _classToFile($strClassName) {
        $path = explode('\\', $strClassName);
        switch (sizeof($path)) {
            case 0:
            case 1:
                return '';
            break;

            case 2:
                return realpath('.').'/include/classes/'.$path[1].'.php';
            break;

            default:
                return realpath('.').'/modules/'.$path[1].'/classes/'.implode('/', array_slice($path, 2)).'.php';
            break;
        }
    }

    /**
     * Vérifie l'existence d'une classe
     *
     * @param string $strClassName nom de classe
     *
     * @return boolean true si la classe existe
     */
    public static function classExists($strClassName) {
        return file_exists(self::_classToFile($strClassName));
    }

    /**
     * Autoload
     *
     * @param string $strClassName nom de classe
     */
    private static function _autoload($strClassName)
    {
        // Classe déjà chargée
        if (in_array($strClassName, self::$_arrLoaded)) return true;


        if (strpos($strClassName, 'ploopi\\') === 0) {
            // Sinon, on essaye d'inclure le fichier selon les règles de nommage
            $strClassFile = self::_classToFile($strClassName);

            // Inclusion du fichier de classe
            include_once $strClassFile;

            self::$_arrLoaded[] = $strClassName;

            return true;
        }

        return false;
    }

    /**
     * Chemin du fichier de configuration
     *
     * config/config.php par défaut. La variable d'environnement PLOOPI_CONFIG en désigne
     * un autre, lu par le socle et écrit par l'assistant d'installation. Sous Docker, le
     * dépôt est monté tel quel dans le conteneur : le config.php d'une installation hors
     * Docker du même dépôt n'a pas à y être lu, ni à être écrasé.
     *
     * @return string chemin du fichier de configuration
     *
     * @package ploopi
     * @subpackage loader
     * @copyright Ovensia
     * @license GNU General Public License (GPL)
     * @author Ovensia
     */

    public static function configpath()
    {
        $strChemin = getenv('PLOOPI_CONFIG');

        return ($strChemin === false || $strChemin === '') ? './config/config.php' : $strChemin;
    }

    /**
     * Partie commune des scripts de chargement de l'environnement Ploopi
     * Démarrage du timer principal.
     * Chargement du fichier de config.
     * Chargement du handler de gestion du buffer.
     * Chargement du handler de gestion des erreurs.
     * Chargement du handler de gestion des sessions.
     * Filtrage des variables $POST, $GET, $COOKIE, $SERVER.
     * Connexion à la base de données.
     * Mise à jour de la session
     *
     * Options (toutes facultatives, par défaut le comportement d'index.php / admin.php) :
     * - script    : nom du script courant (get_script(), en-têtes CSP), 'index' par défaut ;
     * - session   : false pour ne démarrer aucune session (appels de machine à machine) ;
     * - rewrite   : false pour ne pas appliquer le rewriting inverse (include/rewrite.php des modules) ;
     * - importgpr : false pour laisser les entrées telles quelles (ni déchiffrement de ploopi_url,
     *               ni filtrage), pour un point d'entrée qui les traite lui-même.
     *
     * @param array $arrOptions options de démarrage
     *
     * @package ploopi
     * @subpackage loader
     * @copyright Ovensia
     * @license GNU General Public License (GPL)
     * @author Ovensia
     */

    public static function boot($arrOptions = array())
    {
        $arrOptions = array_merge(array('script' => null, 'session' => true, 'rewrite' => true, 'importgpr' => true), $arrOptions);
        if (!is_null($arrOptions['script'])) self::$script = (string) $arrOptions['script'];

        /**
         * Démarrage du timer principal.
         */

        include_once './include/classes/timer.php' ;
        timer::get();

        /**
         * Encodage interne en UTF-8
         */
        mb_internal_encoding('UTF-8');

        /**
         * $_REQUEST ne contient que GET et POST, quelle que soit la configuration.
         *
         * Sans php.ini (images Docker officielles, PHP compilé), request_order est vide
         * et variables_order vaut EGPCS : les cookies entrent dans $_REQUEST. Le socle
         * prend alors le cookie de session pour un paramètre — checktoken() exige un
         * jeton pour un simple admin.php, et la connexion elle-même échoue. C'est le
         * comportement de request_order = "GP" (php.ini-production) : POST l'emporte, clés numériques comprises.
         */
        $_REQUEST = $_POST + $_GET;

        /**
         * Autload
         */
        spl_autoload_register(array(__CLASS__, '_autoload'));
        include_once './vendor/autoload.php';

        /**
         * Chargement du fichier de configuration
         */
        if (!file_exists(self::configpath()))
        {
            include_once './config/install/install.php' ;
            system::kill();
        }

        // Une sortie du fichier de configuration (espace ou ligne vide après la balise de fin PHP) partirait avant
        // le buffer et empêcherait la session et les en-têtes : on l'écarte, puis on la signale.
        ob_start();
        include_once self::configpath(); // load config (mysql, path, etc.)
        $strSortieConfig = ob_get_clean();

        /**
         * Création du buffer principal.
         */
        buffer::start();

        /**
         * Initialisation du gestionnaire d'erreur
         */
        error::set_handler();

        if ($strSortieConfig !== '') trigger_error(sprintf("Sortie parasite du fichier de configuration (%d octet(s)) ignorée : supprimer ce qui suit « ?> » ou précède « <?php »", strlen($strSortieConfig)), E_USER_WARNING);

        /**
         * Chargement des constantes, globales
         */
        include_once './include/constants.php';

        // Hôte de la requête : _PLOOPI_BASEPATH en dérive
        self::_checkhost();

        // Chargement des dépendances pour l'écriture du log dans le buffer (cas particulier, autoloader non fonctionnel)
        if (defined('_PLOOPI_ACTIVELOG') && _PLOOPI_ACTIVELOG) include_once './include/classes/log.php';

        /**
         * Initialisation du gestionnaire de session
         */

        /**
         * Requête servie sans session (robots.txt, rapport CSP, flux et webservice anonymes) :
         * $_SESSION est rempli en mémoire comme pour un visiteur anonyme, mais rien n'est
         * enregistré, aucun cookie n'est émis et aucun verrou n'est pris.
         */
        $booSession = $arrOptions['session'];
        if ($arrOptions['session'] && self::_sanssession()) $arrOptions['session'] = false;

        if ($arrOptions['session'] && _PLOOPI_SESSION_HANDLER != 'php') {

            /**
             * Gestionnaire interne de session
             */

            include_once './include/classes/session_handler.php';
            session_set_save_handler(new session_handler());

            session_name('ploopi'.hash('sha256', _PLOOPI_BASEPATH));
        }

        /**
         * Durcissement du cookie de session.
         *
         * Ces réglages doublent ceux du .htaccess : ils s'appliquent donc aussi aux
         * déploiements sans Apache (nginx/php-fpm) ou sans AllowOverride.
         *
         * use_only_cookies interdit à PHP d'accepter un identifiant de session fourni dans
         * l'URL ou en POST, ce qui ferme la fixation de session et évite la fuite de
         * l'identifiant par l'entête Referer.
         *
         * session.cookie_samesite n'existe qu'à partir de PHP 7.3 ; ini_set() y est sans
         * effet sur les versions antérieures.
         */
        if ($arrOptions['session']) {
            self::_sessionini('session.use_only_cookies', '1');
            self::_sessionini('session.use_trans_sid', '0');
            self::_sessionini('session.cookie_httponly', '1');
            self::_sessionini('session.cookie_samesite', 'Lax');
            // Identifiant de session inconnu du serveur refusé
            self::_sessionini('session.use_strict_mode', '1');
            if (self::_isssl()) self::_sessionini('session.cookie_secure', '1');

            /**
             * Démarrage de la session
             */
            self::_sessionini('session.gc_probability', '10');
            self::_sessionini('session.gc_maxlifetime', (string) _PLOOPI_SESSIONTIME);

            // Identifiant mal formé ignoré avant que PHP ne le lise
            if (isset($_COOKIE[session_name()]) && !session::isvalidid($_COOKIE[session_name()])) unset($_COOKIE[session_name()]);

            session_start();

            // Variables sérialisées (serializedvar) : rangées dans _PLOOPI_PATHDATA/session même
            // sous le gestionnaire « php », dont le ramasse-miettes ne connaît pas ce dossier
            if (_PLOOPI_SESSION_HANDLER == 'php' && mt_rand(1, 1000) == 1) session::gc_files((int) _PLOOPI_SESSIONTIME);
        }

        /**
         * Traitement du rewriting inverse
         */
        if ($arrOptions['rewrite']) self::_rewrite();

        /**
         * Filtrage des variables entrantes
         */
        if ($arrOptions['importgpr']) self::_importgpr();

        if ($booSession) {
            /**
             * Séquence de logout
             * En mode SSO, la déconnexion est prise en charge par la façade
             * d'authentification : selon la configuration, elle se limite à la
             * session applicative ou ferme également la session du portail.
             */
            // Déconnexion d'une session connectée : jeton exigé
            if ($arrOptions['session'] && isset($_REQUEST['ploopi_logout']) && self::checktoken()) {
                if (auth::issso()) auth::logout();
                else system::logout(0, 0, false);
            }

            /**
             * Pas de session, ou host différent => init session
             */
            if (empty($_SESSION) || (!empty($_SESSION['ploopi']['host']) && $_SESSION['ploopi']['host'] != $_SERVER['HTTP_HOST']))  {
                if (!empty($_SESSION)) error::syslog(LOG_INFO, 'Réinitialisation de session liée à un changement de domaine');
                session::reset();
                self::$initsession = true;
            }

            /**
             * Mise à jour des données de la session
             */
            session::update();
        }

        /**
         * Initialisation du header par défaut
         */
        self::_setheader();

        cache::init();

    }

    /**
     * Chargement de l'environnement Ploopi en mode CLI
     * Démarrage du timer principal.
     * Chargement du fichier de config.
     * Chargement du handler de gestion des erreurs.
     * Connexion à la base de données.
     *
     * @package ploopi
     * @subpackage loader
     * @copyright Ovensia
     * @license GNU General Public License (GPL)
     * @author Ovensia
     */

    public static function boot_cli()
    {
        /**
         * Démarrage du timer principal.
         */

        include_once './include/classes/timer.php' ;
        timer::get();

        /**
         * Autload
         */
        spl_autoload_register(array(__CLASS__, '_autoload'));
        include_once './vendor/autoload.php';

        /**
         * Chargement du fichier de configuration
         */
        if (!file_exists(self::configpath())) system::kill();
        include_once self::configpath();

        /**
         * Initialisation du gestionnaire d'erreur
         */
        error::set_handler();

        /**
         * Chargement des constantes, globales
         */
        include_once './include/constants.php';
    }

    /**
     * Indique si la requête peut être servie sans session enregistrée.
     *
     * Chaque requête sans cookie ouvrait une session : un robot qui relit robots.txt ou un
     * agrégateur qui relève un flux en créait une par passage, et le rapport CSP d'un
     * navigateur attendait le verrou de la page en cours de chargement.
     *
     * - robots.txt et le rapport CSP ne lisent pas la session : jamais de session ;
     * - backend.php et webservice.php : pas de session pour un client sans cookie de session
     *   qui ne s'identifie pas dans la requête (ploopi_login). Un client qui présente un
     *   cookie garde sa session.
     *
     * Le chemin est lu comme dans self::_rewrite(), qui ne s'exécute qu'après le démarrage
     * de la session. Les chemins réécrits par un module (rewrite.php) gardent leur session.
     *
     * @return boolean true si la session ne doit pas être démarrée
     */

    private static function _sanssession()
    {
        if (!isset($_SERVER['REDIRECT_STATUS']) || $_SERVER['REDIRECT_STATUS'] != '200' || empty($_SERVER['REQUEST_URI'])) return false;

        $strPath = (string) @parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);
        if (_PLOOPI_SELFPATH != '' && strpos($strPath, _PLOOPI_SELFPATH) === 0) $strPath = substr($strPath, strlen(_PLOOPI_SELFPATH));

        switch ($strPath)
        {
            case '/robots.txt':
                return true;

            case '/index-quick.php':
                return isset($_GET['ploopi_op']) && $_GET['ploopi_op'] === 'ploopi_csp_report';

            case '/backend.php':
            case '/webservice.php':
                return !isset($_GET['ploopi_login']) && !isset($_POST['ploopi_login']) && !isset($_COOKIE[session_name()]);
        }

        return false;
    }

    /**
     * Refuse une requête dont l'hôte (entête Host) n'est pas déclaré.
     *
     * _PLOOPI_BASEPATH, et avec elle les liens absolus, la politique CSP et les redirections,
     * dérive de l'entête Host, que le client choisit. Sont acceptés : localhost, l'hôte de
     * _PLOOPI_PUBLIC_URL, ceux de _PLOOPI_TRUSTED_HOSTS (adresse IP, nom de supervision…) et
     * ceux déclarés en clair dans les domaines d'un espace (les jokers « * » ne déclarent rien).
     * Si rien n'est déclaré en clair nulle part (configuration antérieure à l'assistant, sans
     * _PLOOPI_PUBLIC_URL), la requête est servie : refuser rendrait le site injoignable.
     */

    private static function _checkhost()
    {
        if (php_sapi_name() == 'cli' || empty($_SERVER['HTTP_HOST'])) return;

        $strHote = strtolower(preg_replace('@:\d+$@', '', trim((string) $_SERVER['HTTP_HOST'])));
        if (in_array($strHote, array('localhost', '127.0.0.1', '[::1]'), true)) return;

        $arrListes = array();
        if (defined('_PLOOPI_PUBLIC_URL') && _PLOOPI_PUBLIC_URL != '') $arrListes[] = (string) parse_url(_PLOOPI_PUBLIC_URL, PHP_URL_HOST);
        if (defined('_PLOOPI_TRUSTED_HOSTS')) $arrListes[] = (string) _PLOOPI_TRUSTED_HOSTS;
        if (system::trustedhost($strHote, $arrListes)) return;

        $db = db::get();
        $rs = $db->query('SELECT frontoffice_domainlist, backoffice_domainlist FROM ploopi_workspace');
        while ($row = $db->fetchrow($rs)) { $arrListes[] = $row['frontoffice_domainlist']; $arrListes[] = $row['backoffice_domainlist']; }
        if (system::trustedhost($strHote, $arrListes)) return;

        // Aucun hôte déclaré en clair : impossible de trancher, la requête est servie
        $booDeclare = false;
        foreach ($arrListes as $strListe)
            foreach (preg_split('/[\s,;]+/', (string) $strListe) as $strDomaine)
                if (trim($strDomaine) !== '' && strpos($strDomaine, '*') === false) $booDeclare = true;
        if (!$booDeclare) return;

        error::syslog(LOG_WARNING, 'Hôte non déclaré refusé : '.substr(preg_replace('/[^a-z0-9.:\[\]-]/', '?', $strHote), 0, 100));

        buffer::clean();
        http_response_code(400);
        header('Content-Type: text/plain; charset=utf-8');
        echo "Hôte non déclaré.\nDéclarer cet hôte dans _PLOOPI_TRUSTED_HOSTS (config/config.php) ou dans les domaines d'un espace.";
        system::kill();
    }

    /**
     * Filtre les superglobales $_GET / $_POST / $_REQUEST / $_COOKIE / $_SERVER
     * Déchiffre l'URL si elle est chiffrée.
     *
     * @package ploopi
     * @subpackage loader
     * @copyright Ovensia
     * @license GNU General Public License (GPL)
     * @author Ovensia
     *
     * @see ploopi_filtervar
     * @see ploopi_cipher
     */

    private static function _importgpr()
    {
        /**
         * Traitement du paramètre spécial 'ploopi_url' via POST/GET
         */
        foreach(array('POST', 'GET') as $strGlobalVar)
        {
            if (!empty($GLOBALS["_{$strGlobalVar}"]['ploopi_url']))
            {
                $GLOBALS["_{$strGlobalVar}"]['ploopi_url'] = security::filtervar($GLOBALS["_{$strGlobalVar}"]['ploopi_url']);

                $strPloopiUrl = cipher::singleton()->decrypt($GLOBALS["_{$strGlobalVar}"]['ploopi_url']);
                if ($strPloopiUrl !== false) self::$booUrlChiffree = true;

                foreach(explode('&',$strPloopiUrl) as $strParam)
                {
                    if (strstr($strParam, '=')) list($strKey, $strValue) = explode('=',$strParam);
                    else {$strKey = $strParam; $strValue = '';}

                    $strKey = urldecode($strKey);
                    if ($strPloopiUrl !== false) self::$arrParamsChiffres[$strKey] = true;

                    // Variable structurée ?
                    // Traitement des variables de type var[dimension1][dimension2]=value
                    if (($pos = strpos($strKey, '[')) !== false)
                    {
                        // Extraction des [xxx]
                        preg_match_all('@\[([^\]]*)\]@', $strKey, $arrMatches);
                        if (sizeof($arrMatches))
                        {
                            $funcBuildVar = function($var, $key = 0) use ($arrMatches, $strValue, &$funcBuildVar)
                            {
                                // Cas général : on construit la variable en suivant la branche
                                if (isset($arrMatches[1][$key])) {
                                    if (!isset($var[$arrMatches[1][$key]])) $var[$arrMatches[1][$key]] = array();
                                    $var[$arrMatches[1][$key]] = $funcBuildVar($var[$arrMatches[1][$key]], $key+1);
                                }
                                // Cas particuler : terminaison de branche, on stocke la variable
                                else $var = urldecode($strValue);

                                return $var;
                            };

                            // Variable racine
                            $strRootKey = substr($strKey, 0, $pos);

                            if (!isset($_REQUEST[$strRootKey])) $_REQUEST[$strRootKey] = array();
                            $_REQUEST[$strRootKey] = $GLOBALS["_{$strGlobalVar}"][$strRootKey] = $funcBuildVar($_REQUEST[$strRootKey]);
                        }
                    }
                    // variable simple
                    else $_REQUEST[$strKey] = $GLOBALS["_{$strGlobalVar}"][$strKey] = urldecode($strValue);
                }

                unset($strKey);
                unset($strValue);
                unset($strParam);
                unset($strPloopiUrl);
                unset($GLOBALS["_{$strGlobalVar}"]['ploopi_url']);
            }
        }
        unset($strGlobalVar);
        unset($_REQUEST['ploopi_url']);

        $_GET = security::filtervar($_GET);
        $_POST = security::filtervar($_POST);
        $_REQUEST = security::filtervar($_REQUEST);
        $_COOKIE = security::filtervar($_COOKIE);
        $_SERVER = security::filtervar($_SERVER);
    }

    /**
     * Indique si la requête courante est servie en HTTPS, terminaison TLS déportée comprise.
     *
     * @return boolean true si la requête est chiffrée
     *
     * @package ploopi
     * @subpackage loader
     * @copyright Ovensia
     * @license GNU General Public License (GPL)
     * @author Ovensia
     */

    /**
     * Règle une option de session avant session_start().
     *
     * PHP 8.4.28 / 8.5.13 et suivants lèvent une erreur à toute modification d'un
     * réglage de session à l'exécution quand session.upload_progress.enabled est
     * actif (ancien .htaccess) : un réglage déjà à la bonne valeur n'est pas touché,
     * un refus est journalisé au lieu d'interrompre la page.
     *
     * @param string $strName réglage
     * @param string $strValue valeur
     */
    private static function _sessionini($strName, $strValue)
    {
        $mixActuel = ini_get($strName);
        if ($mixActuel !== false && (string) $mixActuel === $strValue) return;
        // Les booléens se lisent « 1 » ou « » selon leur origine (.htaccess, php.ini)
        if (in_array($strValue, array('0', '1'), true) && in_array(strtolower((string) $mixActuel), $strValue === '1' ? array('on', 'true', 'yes') : array('', 'off', 'false', 'no'), true)) return;

        try { ini_set($strName, $strValue); }
        catch (\Error $e) { error::syslog(LOG_WARNING, "Réglage {$strName} = {$strValue} refusé par PHP ({$e->getMessage()}) : le fixer dans .htaccess ou php.ini"); }
    }

    private static function _isssl()
    {
        // Renseignés par le serveur web
        if (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) != 'off') return true;
        if (!empty($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443) return true;

        /**
         * Renseignés par un frontal assurant la terminaison TLS.
         * Un client peut les forger, mais il ne peut ainsi que restreindre son propre cookie
         * de session : le sens est celui de la fermeture, pas de l'ouverture.
         */
        if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) == 'https') return true;
        if (!empty($_SERVER['HTTP_X_SSL_REQUEST']) && in_array(strtolower((string)$_SERVER['HTTP_X_SSL_REQUEST']), array('1', 'on', 'true'))) return true;

        return false;
    }

    /**
     * Modifie les entêtes HTTP envoyées.
     * Modifie notamment la gestion du cache (no-cache)
     *
     * @package ploopi
     * @subpackage loader
     * @copyright Ovensia
     * @license GNU General Public License (GPL)
     * @author Ovensia
     */

    private static function _setheader()
    {
        /**
         * Entêtes de sécurité.
         * Doublées dans le .htaccess pour couvrir les ressources statiques, mais posées ici
         * pour rester effectives sans Apache ou sans AllowOverride.
         */

        // Interdit au navigateur de deviner un type plus permissif que celui annoncé
        header('X-Content-Type-Options: nosniff');

        // Limite la fuite d'URL internes (identifiants de session, jetons) vers les sites tiers
        header('Referrer-Policy: strict-origin-when-cross-origin');

        // HSTS : impose le HTTPS au navigateur pendant un an (sous-domaines compris)
        if (self::_isssl()) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');

        /**
         * Content-Security-Policy (décision D6, § 3.32) : politique de base appliquée,
         * politique cible en Report-Only ; la politique stricte remplace la première en
         * fin de requête sur les pages déclarées prêtes (ploopi\csp). Le mode n'est connu
         * qu'après la session : _setheader() est rappelée, ses entêtes remplacent les
         * précédentes.
         */
        $booBackoffice = in_array(self::$script, array('admin', 'admin-light')) || (in_array(self::$script, array('index', 'index-light')) && isset($_SESSION['ploopi']['mode']) && $_SESSION['ploopi']['mode'] == 'backoffice');
        csp::setheaders($booBackoffice);

        header('Expires: Sat, 1 Jan 2000 05:00:00 GMT');
        header('Last-Modified: ' . gmdate("D, d M Y H:i:s").' GMT');

        // Pages dynamiques jamais conservées ; les téléchargements posent les leurs
        header('Cache-Control: no-store, no-cache, must-revalidate');

        // HTTP/1.0
        header('Pragma: no-cache');

        // On génère un Etag unique
        header('Etag: '.microtime());

        header('Accept-Ranges: bytes');
        header('Content-type: text/html; charset=utf-8');
    }

    /**
     * Indique dans les entêtes si l'utilisateur est connecté
     */

    private static function _setheader_connected()
    {
        header('Ploopi-Connected: '.(empty($_SESSION['ploopi']['connected']) ? 0 : 1));
    }

    /**
     * Attribue à la session son jeton anti-CSRF, si elle n'en a pas encore.
     *
     * Le jeton est tiré une fois par session : session::reset() l'efface à la connexion
     * comme à la déconnexion, il change donc avec l'identité. Un jeton par page obligeait
     * chaque requête à écrire en session (jusqu'à _PLOOPI_TOKENMAX jetons conservés), ce
     * qui interdisait de la refermer tôt, et périmait les pages restées ouvertes.
     *
     * $_SESSION['ploopi']['tokens'] est conservé pour le code qui le lit : il ne contient
     * plus que ce jeton.
     */

    private static function _settoken()
    {
        if (!empty($_SESSION['ploopi']['token'])) return;

        $_SESSION['ploopi']['token'] = security::generatetoken();
        $_SESSION['ploopi']['tokens'] = array($_SESSION['ploopi']['token'] => time());
    }

    /**
     * Renvoie le jeton anti-CSRF transporté par la requête courante.
     * Le jeton est le 5ème élément du paramètre "ploopi_env".
     *
     * @return string jeton fourni par la requête, chaîne vide s'il est absent
     *
     * @package ploopi
     * @subpackage loader
     * @copyright Ovensia
     * @license GNU General Public License (GPL)
     * @author Ovensia
     *
     * @see crypt::queryencode
     */

    public static function gettoken()
    {
        if (!isset($_REQUEST['ploopi_env'])) return '';

        $arrEnv = explode('/', $_REQUEST['ploopi_env']);

        return isset($arrEnv[4]) ? $arrEnv[4] : '';
    }

    /**
     * Vérifie la validité du jeton anti-CSRF de la requête courante.
     *
     * Le contrôle ne s'applique qu'aux requêtes authentifiées du backoffice : c'est le seul
     * contexte dans lequel un jeton est généré et transporté par les URL.
     * Le jeton est celui de la session (self::_settoken) : il vaut jusqu'à sa fermeture.
     *
     * @return boolean true si la requête peut être exécutée
     *
     * @package ploopi
     * @subpackage loader
     * @copyright Ovensia
     * @license GNU General Public License (GPL)
     * @author Ovensia
     *
     * @see _PLOOPI_TOKEN
     */

    public static function checktoken()
    {
        /**
         * Jetons désactivés, ou utilisateur non connecté : aucun jeton n'est émis
         * dans ces contextes, il n'y a donc rien à vérifier.
         *
         * Lot 8, décision D3 : le contrôle s'applique aussi au frontoffice des
         * sessions connectées — c'est là qu'un jeton y est désormais émis. Les
         * visiteurs anonymes ne portent aucun jeton : leurs opérations restent
         * celles déclarées dans publicops.php, sans vérification possible.
         */
        if (!_PLOOPI_TOKEN
            || empty($_SESSION['ploopi']['mode'])
            || empty($_SESSION['ploopi']['connected'])) return true;
        if ($_SESSION['ploopi']['mode'] != 'backoffice'
            && $_SESSION['ploopi']['mode'] != 'frontoffice') return true;

        // On autorise un jeton non valide ou non fourni à l'unique condition que la requête ne contienne aucun paramètre
        if (empty($_REQUEST)) return true;

        $strToken = self::gettoken();

        if (empty($strToken) || !is_string($strToken)) return false;

        // Jeton de la session, comparé en temps constant ; rien n'est écrit en session
        if (!empty($_SESSION['ploopi']['token']) && hash_equals((string) $_SESSION['ploopi']['token'], $strToken)) return true;

        // Session ouverte avant le jeton unique : les jetons déjà émis par ses pages restent
        // acceptés jusqu'à sa fermeture
        return isset($_SESSION['ploopi']['tokens'][$strToken]);
    }

    /**
     * Vérifie la validité du jeton anti-CSRF et interrompt la requête s'il est absent ou invalide.
     *
     * @package ploopi
     * @subpackage loader
     * @copyright Ovensia
     * @license GNU General Public License (GPL)
     * @author Ovensia
     *
     * @see self::checktoken
     */

    public static function requiretoken()
    {
        if (self::checktoken()) return;

        if (self::gettoken() == '') {
            error::syslog(LOG_INFO, 'Jeton absent');
            echo 'Jeton absent, redirection en cours...';
        }
        else {
            error::syslog(LOG_INFO, 'Jeton non valide');
            echo 'Jeton non valide, redirection en cours...';
        }

        output::redirect('admin.php', true, true, 2);
        system::kill();
    }


    /**
     * Dispatcher en fonction du point d'entrée
     *
     * @package ploopi
     * @subpackage loader
     * @copyright Ovensia
     * @license GNU General Public License (GPL)
     * @author Ovensia
     */

    public static function dispatch()
    {
        // Modules écrits pour le socle 1.9 (via une couche de compatibilité) :
        // leurs scripts, inclus dans la portée de cette méthode, attendent $db, $skin et
        // $ploopi_timer globaux. Un module 2.x qui les affecte au niveau du script (et non
        // dans une fonction) écrit donc la variable globale : modules/system n'y met que
        // ploopi\db::get(), la connexion déjà partagée.
        global $db;
        global $skin;
        global $ploopi_timer;
        global $template_body;
        global $ploopi_viewmodes;
        global $ploopi_system_levels;
        global $ploopi_days;
        global $ploopi_months;
        global $ploopi_errormsg;
        global $ploopi_msg;
        global $ploopi_civility;
        global $ploopi_additional_head;
        global $ploopi_additional_javascript;

        // Appel AJAX, fenêtre ou opération : le contexte de la session n'est pas changé (ploopi\context)
        context::begin(self::$script);

        switch(self::$script)
        {
            case 'index':
                self::start();
                include_once ($_SESSION['ploopi']['mode'] == 'frontoffice') ? './include/frontoffice.php' : './include/backoffice.php';
            break;

            case 'admin':
                self::start();
                include_once './include/backoffice.php';
            break;

            case 'admin-light':
            case 'index-light':
                self::start();
                include_once './include/light.php';
            break;

            case 'webservice':
                // L'authentification par identifiant et mot de passe n'est
                // acceptée qu'en mode local : sans ce contrôle, le webservice
                // resterait un second chemin d'authentification ouvert alors
                // que le site est raccordé à un SSO.
                if (isset($_REQUEST['ploopi_login']) && auth::ispasswordallowed()) self::start();
                else self::startlight();
                include_once './include/webservice.php';
            break;

            case 'backend':
                self::startlight();
                include_once './include/backend.php';
            break;

            case 'quick':
                if (empty($_SESSION['ploopi']['mode']))
                {
                    self::_get_workspaces();
                    self::_get_modules();

                    if (!empty($_SESSION['ploopi']['hosts']['frontoffice'][0]))
                    {
                        $_SESSION['ploopi']['workspaceid'] = $_SESSION['ploopi']['frontoffice']['workspaceid'] = $_SESSION['ploopi']['hosts']['frontoffice'][0];
                    }
                }

                /**
                 * Derrière un Reverse Proxy SSO, l'identité transmise est relue ici aussi
                 * : sans entête, ou avec celui d'un autre utilisateur, la session
                 * applicative est fermée au lieu de servir les opérations. Une session ne
                 * s'ouvre pas par ce chemin.
                 */
                auth::checkproxysession();

                // Opérations rapides : le compte d'une session connectée est relu aussi
                self::_checkaccount(false);

                // Contexte de l'URL (ploopi_env) : l'opération sert l'instance de module de sa page
                self::_quickcontext();

                self::_setheader();
                self::_setheader_connected();

                include './include/op.php';
            break;
        }

    }

    /**
     * Applique à une opération rapide (index-quick.php) le contexte de son URL.
     *
     * index-quick.php ne passe pas par self::start() : l'opération s'exécutait dans le
     * contexte laissé en session par la dernière requête, quelle qu'elle soit. Avec deux
     * onglets ouverts sur deux modules, l'opération de l'un travaillait sur l'instance de
     * l'autre. L'instance et l'action de ploopi_env sont appliquées, pour la durée de la
     * requête (ploopi\context), aux conditions de self::start() : jeton valide, instance
     * rattachée à l'espace. Le menu et l'espace doivent être ceux de la session : en changer
     * recharge les paramètres des modules, ce que seule une page ou un appel light fait.
     */

    private static function _quickcontext()
    {
        if (empty($_SESSION['ploopi']['connected']) || empty($_SESSION['ploopi']['backoffice']['connected'])
            || !isset($_SESSION['ploopi']['mode']) || $_SESSION['ploopi']['mode'] != 'backoffice'
            || !isset($_REQUEST['ploopi_env']) || !is_string($_REQUEST['ploopi_env'])) return;

        if (_PLOOPI_TOKEN && (self::gettoken() == '' || !self::checktoken())) return;

        $arrEnv = explode('/', $_REQUEST['ploopi_env']);
        if (!isset($arrEnv[2]) || !is_numeric($arrEnv[0]) || !is_numeric($arrEnv[1]) || !is_numeric($arrEnv[2])) return;

        if (!isset($_SESSION['ploopi']['mainmenu'], $_SESSION['ploopi']['backoffice']['workspaceid'])
            || (int) $arrEnv[0] !== (int) $_SESSION['ploopi']['mainmenu']
            || (int) $arrEnv[1] !== (int) $_SESSION['ploopi']['backoffice']['workspaceid']
            || (int) $arrEnv[1] !== (int) $_SESSION['ploopi']['workspaceid']) return;

        $intWorkspace = (int) $arrEnv[1];
        $intModule = (int) $arrEnv[2];

        if ($intModule > 0 && $intModule !== (int) $_SESSION['ploopi']['moduleid'])
        {
            // Seulement une instance rattachée à l'espace servi
            if (!in_array($intModule, array((int) _PLOOPI_MODULE_SYSTEM, (int) _PLOOPI_MODULE_SEARCH), true)
                && !in_array($intModule, array_map('intval', isset($_SESSION['ploopi']['workspaces'][$intWorkspace]['modules']) ? $_SESSION['ploopi']['workspaces'][$intWorkspace]['modules'] : array()), true)) return;

            $db = db::get();
            $rs = $db->query("SELECT m.id_module_type, m.label, mt.label AS module_type FROM ploopi_module m INNER JOIN ploopi_module_type mt ON mt.id = m.id_module_type WHERE m.id = {$intModule}");
            if (!$rs || !($row = $db->fetchrow($rs))) return;

            $_SESSION['ploopi']['moduleid'] = $_SESSION['ploopi']['backoffice']['moduleid'] = $intModule;
            $_SESSION['ploopi']['moduletype'] = $row['module_type'];
            $_SESSION['ploopi']['moduletypeid'] = $row['id_module_type'];
            $_SESSION['ploopi']['modulelabel'] = $row['label'];
        }
        elseif ($intModule !== (int) $_SESSION['ploopi']['moduleid']) return;

        if (isset($arrEnv[3]) && ($arrEnv[3] == 'public' || $arrEnv[3] == 'admin')) $_SESSION['ploopi']['action'] = $arrEnv[3];

        $_SESSION['ploopi']['env'] = sprintf('%s/%s/%s/%s', $_SESSION['ploopi']['mainmenu'], $_SESSION['ploopi']['workspaceid'], $_SESSION['ploopi']['moduleid'], $_SESSION['ploopi']['action']).(_PLOOPI_TOKEN ? '/'.$_SESSION['ploopi']['token'] : '');
    }

    /**
     * Gère le rewriting inverse des URL
     *
     * @package ploopi
     * @subpackage loader
     * @copyright Ovensia
     * @license GNU General Public License (GPL)
     * @author Ovensia
     */

    private static function _rewrite()
    {
        global $arrParsedURI;

        if (isset($_SERVER['REDIRECT_STATUS']) && $_SERVER['REDIRECT_STATUS'] == '200')
        {
            $booRewriteRuleFound = false;

            // Attention ! $_SERVER['REQUEST_URI'] peut contenir une url complète avec le nom de domaine
            $arrParsedURI = @parse_url($_SERVER['REQUEST_URI']);
            $strRequestURI = $arrParsedURI['path'].(empty($arrParsedURI['query']) ? '' : "?{$arrParsedURI['query']}");

            if (_PLOOPI_SELFPATH == '' || strpos($strRequestURI, _PLOOPI_SELFPATH) === 0) define('_PLOOPI_REQUEST_URI', substr($strRequestURI, strlen(_PLOOPI_SELFPATH) - strlen($strRequestURI)));
            else define('_PLOOPI_REQUEST_URI', $strRequestURI);

            $arrParsedURI = @parse_url(_PLOOPI_REQUEST_URI);

            if (!empty($arrParsedURI['path']))
            {
                // robots.txt
                if ($booRewriteRuleFound = ($arrParsedURI['path'] == '/robots.txt'))
                {
                    self::$script = 'quick';
                    $_REQUEST['ploopi_op'] = $_GET['ploopi_op'] = 'ploopi_robots';
                }
                elseif ($booRewriteRuleFound = ($arrParsedURI['path'] == '/admin.php'))
                {
                    self::$script = 'admin';
                }
                elseif ($booRewriteRuleFound = ($arrParsedURI['path'] == '/admin-light.php'))
                {
                    self::$script = 'admin-light';
                }
                elseif ($booRewriteRuleFound = ($arrParsedURI['path'] == '/index-light.php'))
                {
                    self::$script = 'index-light';
                }
                elseif ($booRewriteRuleFound = ($arrParsedURI['path'] == '/webservice.php'))
                {
                    self::$script = 'webservice';
                }
                elseif ($booRewriteRuleFound = ($arrParsedURI['path'] == '/backend.php'))
                {
                    self::$script = 'backend';
                }
                elseif ($booRewriteRuleFound = ($arrParsedURI['path'] == '/index-quick.php'))
                {
                    self::$script = 'quick';
                }
            }
            else $arrParsedURI['path'] = '';

            if (!$booRewriteRuleFound)
            {
                // Gestion du rewriting inverse des modules
                clearstatcache();
                $rscFolder = @opendir(realpath('./modules/'));
                while ($strFolderName = @readdir($rscFolder))
                {
                    if (!$booRewriteRuleFound && $strFolderName != '.' && $strFolderName != '..' && file_exists($strModuleRewrite = "./modules/{$strFolderName}/include/rewrite.php")) include_once $strModuleRewrite;
                }
                closedir($rscFolder);
            }

            if (!$booRewriteRuleFound)
            {
                output::h404();
                system::kill('Page non trouvée');
            }
        }
    }

    /**
     * Chargement de l'environnement Ploopi.
     * Charge les fonctions et classes principales.
     * Connecte l'utilisateur, initialise la session, charge les paramètres.
     *
     * @package ploopi
     * @subpackage loader
     * @copyright Ovensia
     * @license GNU General Public License (GPL)
     * @author Ovensia
     */

    public static function start()
    {
        $db = db::get();
        global $ploopi_viewmodes;
        global $ploopi_system_levels;

        /**
         * Gestion de la connexion d'un utilisateur
         *
         * Deux chemins mènent à l'ouverture d'une session :
         * - le couple identifiant / mot de passe géré par Ploopi (mode 'local') ;
         * - la délégation à un SSO, en fédération d'identités OpenID Connect
         *   (mode 'oidc') ou derrière un Reverse Proxy SSO (mode 'proxy').
         *
         * Les deux chemins convergent vers la même séquence d'ouverture de
         * session : $arrAuthUser porte alors la ligne ploopi_user de
         * l'utilisateur authentifié.
         */

        $arrAuthUser = false;

        if (auth::issso())
        {
            $arrAuthUser = auth::authenticate(self::$script);
        }
        elseif (!empty($_REQUEST['ploopi_login']) && !empty($_REQUEST['ploopi_password']) && !self::_loginetranger())
        {
            /**
             * Trop d'échecs depuis cette adresse, tous comptes confondus : refus sans
             * vérification, avec le message d'un mot de passe faux.
             */
            if (auth::ipfailuresexceeded())
            {
                error::syslog(LOG_INFO, 'Trop de connexions échouées depuis '.implode(',', ip::get()));
                system::logout(_PLOOPI_ERROR_LOGINERROR);
            }

            $db->query("
                SELECT      *
                FROM        ploopi_user
                WHERE       login = '".$db->addslashes($_REQUEST['ploopi_login'])."'
            ");

            // Un seul utilisateur trouvé
            if ($db->numrows() == 1)
            {
                $fields = $db->fetchrow();

                // Trop de tentatives de connexion : mise en prison pendant _PLOOPI_JAILING_TIME
                $booJailed = $fields['jailed_since'] > 0 && date::timestamp_add($fields['jailed_since'], 0, 0, _PLOOPI_JAILING_TIME) > date::createtimestamp();

                /**
                 * Compte suspendu : la réponse d'un échec, quel que soit le mot de passe. La
                 * vérification est faite quand même : la durée ne trahit pas la suspension.
                 */
                if ($booJailed) {
                    user::password_verify($_REQUEST['ploopi_password'], $_REQUEST['ploopi_login'], $fields['password']);
                    user_action_log::record(_SYSTEM_ACTION_LOGIN_ERR, $_REQUEST['ploopi_login'],_PLOOPI_MODULE_SYSTEM,_PLOOPI_MODULE_SYSTEM);
                    error::syslog(LOG_INFO, "Le compte {$_REQUEST['ploopi_login']} est suspendu pendant "._PLOOPI_JAILING_TIME."s suite à un trop grand nombre de tentatives de connexion");
                    system::logout(_PLOOPI_ERROR_LOGINERROR);
                }

                /**
                 * Mot de passe vérifié AVANT l'état désactivé : un compte désactivé ne se
                 * signale qu'à qui connaît son mot de passe.
                 */
                // Mot de passe erronné
                $booPasswordOk = true;
                if (!user::password_verify($_REQUEST['ploopi_password'], $_REQUEST['ploopi_login'], $fields['password'])) {
                    if (!user::password_verify($_REQUEST['ploopi_password'], $_REQUEST['ploopi_login'], $fields['password'], true)) {
                        $booPasswordOk = false;

                        $objUser = new user();
                        $objUser->open($fields['id']);
                        $objUser->fields['failed_attemps']++;
                        // Nombre de tentatives echouées trop élevé ? => case prison
                        if (_PLOOPI_MAX_CONNECTION_ATTEMPS && $objUser->fields['failed_attemps'] >= _PLOOPI_MAX_CONNECTION_ATTEMPS) {
                            $objUser->fields['jailed_since'] = date::createtimestamp();
                        }
                        $objUser->save();

                        user_action_log::record(_SYSTEM_ACTION_LOGIN_ERR, $_REQUEST['ploopi_login'], _PLOOPI_MODULE_SYSTEM, _PLOOPI_MODULE_SYSTEM);
                        error::syslog(LOG_INFO, "Mot de passe incorrect pour {$_REQUEST['ploopi_login']}");
                        system::logout(_PLOOPI_ERROR_LOGINERROR);
                    }
                    // Connexion avec algo de chiffrement
                    // Nécessité de changer de mot de passe
                    else $fields['password_force_update'] = 1;
                }

                // Compte désactivé
                if ($fields['disabled']) {
                    user_action_log::record(_SYSTEM_ACTION_LOGIN_ERR, $_REQUEST['ploopi_login'],_PLOOPI_MODULE_SYSTEM,_PLOOPI_MODULE_SYSTEM);
                    error::syslog(LOG_INFO, "Le compte {$_REQUEST['ploopi_login']} est désactivé");
                    system::logout(_PLOOPI_ERROR_ACCOUNTEXPIRE);
                }

                /**
                 * Empreinte bcrypt de l'ancienne forme, que bcrypt tronquait à 72 octets
                 * (user::bcrypt_input) : recalculée dès la première connexion réussie. La
                 * date de dernier changement de mot de passe n'est pas touchée.
                 */
                if ($booPasswordOk && empty($fields['password_force_update']) && user::password_needs_rehash($_REQUEST['ploopi_password'], $_REQUEST['ploopi_login'], $fields['password'])) {
                    $db->query("UPDATE ploopi_user SET password = '".$db->addslashes(user::generate_hash($_REQUEST['ploopi_password'], $_REQUEST['ploopi_login']))."' WHERE id = ".(int)$fields['id']);
                }

                if ($booPasswordOk && (!empty($fields['failed_attemps']) || !empty($fields['jailed_since']))) {
                    $objUser = new user();
                    $objUser->open($fields['id']);
                    $objUser->fields['failed_attemps'] = 0;
                    $objUser->fields['jailed_since'] = 0;
                    $objUser->save();
                }

                // Vérification de la validité du compte
                if (!empty($fields['date_expire']))
                {
                    // Compte expiré (définitif sauf intervention administrateur)
                    if ($fields['date_expire'] <= date::createtimestamp())
                    {
                        user_action_log::record(_SYSTEM_ACTION_LOGIN_ERR, $_REQUEST['ploopi_login'],_PLOOPI_MODULE_SYSTEM,_PLOOPI_MODULE_SYSTEM);
                        error::syslog(LOG_INFO, "Validité du compte expirée pour {$_REQUEST['ploopi_login']}");
                        system::logout(_PLOOPI_ERROR_ACCOUNTEXPIRE);
                    }
                }

                // On force l'utilisateur à changer de mot de passe ?
                // Le mot de passe est périmé ?
                if (!empty($fields['password_force_update']) || (!empty($fields['password_validity']) && date::timestamp2unixtimestamp($fields['password_last_update'])+$fields['password_validity']*86400 < time())) {

                    $intErrorCode = 0;

                    // Nouveau mot de passe ?
                    if (isset($_REQUEST['ploopi_password_new']) && isset($_REQUEST['ploopi_password_new_confirm']) && $_REQUEST['ploopi_password_new'] != $_REQUEST['ploopi_password']) {

                        // Mot de passe correctement saisi ?
                        if ($_REQUEST['ploopi_password_new'] == $_REQUEST['ploopi_password_new_confirm']) {

                            // Mot de passe valide ?
                            if (security::passwordallowed($_REQUEST['ploopi_password_new'])) {

                                // On peut mettre à jour la base de données
                                $objUser = new user();
                                $objUser->open($fields['id']);
                                $objUser->setpassword($_REQUEST['ploopi_password_new']);
                                $objUser->fields['password_force_update'] = 0;
                                $objUser->save();
                            }
                            else $intErrorCode = _PLOOPI_ERROR_PASSWORDINVALID;
                        }
                        else $intErrorCode = _PLOOPI_ERROR_PASSWORDERROR;
                    }
                    else $intErrorCode = _PLOOPI_ERROR_PASSWORDRESET;

                    if ($intErrorCode) {
                        user_action_log::record(_SYSTEM_ACTION_LOGIN_ERR, $_REQUEST['ploopi_login'], _PLOOPI_MODULE_SYSTEM,_PLOOPI_MODULE_SYSTEM);
                        error::syslog(LOG_INFO, 'Erreur lors du changement de mot de passe');
                        system::logout($intErrorCode, 1, true, array('login' => $fields['login']));
                    }
                }


                $arrAuthUser = $fields;
                self::$booLoginRequete = true;
            }
            else
            {
                // Même coût qu'un compte existant : la durée ne révèle pas l'identifiant
                user::password_verify($_REQUEST['ploopi_password'], $_REQUEST['ploopi_login'], user::DUMMY_HASH);
                user_action_log::record(_SYSTEM_ACTION_LOGIN_ERR, $_REQUEST['ploopi_login'], _PLOOPI_MODULE_SYSTEM, _PLOOPI_MODULE_SYSTEM);
                error::syslog(LOG_INFO, "Utilisateur inconnu ({$_REQUEST['ploopi_login']})");
                system::logout(_PLOOPI_ERROR_LOGINERROR);
            }
        }

        /**
         * Ouverture de session, commune au mode local et aux modes SSO
         */

        if (!empty($arrAuthUser))
        {
            $fields = $arrAuthUser;

            $_SESSION['ploopi']['login'] = $fields['login'];
            $_SESSION['ploopi']['userid'] = $fields['id'];
            $_SESSION['ploopi']['user'] = $fields;

            user_action_log::record(_SYSTEM_ACTION_LOGIN_OK, $fields['login'],_PLOOPI_MODULE_SYSTEM,_PLOOPI_MODULE_SYSTEM);

            $objUser = new user();
            $objUser->open($fields['id']);
            $objUser->fields['last_connection'] = date::createtimestamp();
            $objUser->save();

            // Contexte SSO à reporter dans la nouvelle session (vidée par le reset)
            $arrSsoContext = isset($_SESSION['ploopi']['sso']) ? $_SESSION['ploopi']['sso'] : array();
            $strSsoIdToken = isset($_SESSION['ploopi']['sso_idtoken']) ? $_SESSION['ploopi']['sso_idtoken'] : '';
            $strSsoTarget = isset($_SESSION['ploopi']['sso_target']) ? $_SESSION['ploopi']['sso_target'] : '';

            // Reset de la session + nouvel ID
            session::reset();
            // Indique qu'il faut recharger la session
            self::$initsession = true;

            $_SESSION['ploopi']['login'] = $fields['login'];
            $_SESSION['ploopi']['userid'] = $fields['id'];
            $_SESSION['ploopi']['user'] = $fields;
            // Un mot de passe changé après cet instant ferme la session
            $_SESSION['ploopi']['login_ts'] = date::createtimestamp();

            if (!empty($arrSsoContext)) $_SESSION['ploopi']['sso'] = $arrSsoContext;
            if ($strSsoIdToken !== '') $_SESSION['ploopi']['sso_idtoken'] = $strSsoIdToken;

            // Vérification de la validité du profil
            // Il faut récupérer la liste des champs à contrôler dans les paramètres du module system
            $objParamDefault = new param_default();
            if ($objParamDefault->open(1, 'system_user_required_fields') && !empty($objParamDefault->fields['value']))
            {
                foreach(explode(',', $objParamDefault->fields['value']) as $strField)
                {
                    $strField = trim($strField);
                    if (isset($fields[$strField]) && $fields[$strField] == '') { $_SESSION['ploopi']['updateprofile'] = true; break; }
                }
            }

            if (empty($_REQUEST['noredir'])) {
                // En mode SSO, on ramène l'utilisateur là où il souhaitait aller
                // avant d'être dérouté vers le portail d'authentification.
                if (auth::issso()) {
                    // $strSsoTarget est relatif à la racine du site, _PLOOPI_BASEPATH
                    // portant déjà le chemin d'installation.
                    $strLoginRedirect = _PLOOPI_BASEPATH.'/'.(($strSsoTarget !== '') ? $strSsoTarget : basename(!empty($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : 'admin.php'));
                    // Garantie indépendante du filtre amont (auth::_getcurrenturi())
                    if (!output::isinternalurl($strLoginRedirect)) $strLoginRedirect = _PLOOPI_BASEPATH.'/admin.php';
                }
                else {
                    // Gestion de la redirection après login (en fonction de l'url de provenance et du script d'authentification)
                    $arrReferer = isset($_SERVER['HTTP_REFERER']) ? parse_url($_SERVER['HTTP_REFERER']) : array(); // Provenance
                    $arrRequest = isset($_SERVER['REQUEST_URI']) ? parse_url($_SERVER['REQUEST_URI']) : array();  // Demande d'authentification

                    $strRefererHost = isset($arrReferer['host']) ? $arrReferer['host'].(isset($arrReferer['port']) && $arrReferer['port'] != 80 ? ':'.$arrReferer['port'] : '') : '';
                    $strRequestHost = $_SERVER['HTTP_HOST'];

                    $strRefererScript = isset($arrReferer['path']) ? ltrim(str_replace(dirname($_SERVER['PHP_SELF']), '', $arrReferer['path']), '/') : '';
                    $strRequestScript = isset($arrRequest['path']) ? ltrim(str_replace(dirname($_SERVER['PHP_SELF']), '', $arrRequest['path']), '/') : '';

                    $strLoginRedirect = '';

                    // Même domaine, même script, redirection acceptée
                    if ($strRefererHost == $strRequestHost && ($strRefererScript == $strRequestScript || $strRequestScript != 'admin.php')) {
                        $strLoginRedirect = $_SERVER['HTTP_REFERER'];
                    }
                    // on force la redirection sur le domaine+script courant
                    else $strLoginRedirect = _PLOOPI_BASEPATH.'/'.$strRequestScript;
                }
            }
        }

        /**
         * Session connectée : compte relu à chaque requête, droits relus périodiquement
         */
        self::_checkaccount(true);

        /**
         * Permet de forcer un rechargement de session
         */
        self::$initsession |= isset($_REQUEST['reloadsession']);

        /**
         * Permet de gérer le cas ou la session est partiellement chargée (on passe d'abord par index-quick.php...)
         */
        self::$initsession |= empty($_SESSION['ploopi']['mode']);

        /**
         * Chargement Espaces
         */

        if (self::$initsession) self::_get_workspaces();

        /**
         * Switch entre backoffice et frontoffice en fonction du nom du script appelant (admin.php/index.php) et de la config du portail
         */

        switch(self::$script)
        {
            case 'index':
            case 'index-light':
                if ((!empty($_GET['webedit_mode'])) && isset($_SESSION['ploopi']['backoffice']['connected']) && $_SESSION['ploopi']['backoffice']['connected'] && isset($_SESSION['ploopi']['modules'][$_SESSION['ploopi']['backoffice']['moduleid']]) && $_SESSION['ploopi']['modules'][$_SESSION['ploopi']['backoffice']['moduleid']]['moduletype'] == 'webedit')
                {
                    // cas spécial du mode de rendu public du module Webedit (on utilise le rendu frontoffice sans activer tout le processus)
                    $newmode = 'frontoffice';
                    $_SESSION['ploopi']['frontoffice']['workspaceid'] = $_SESSION['ploopi']['backoffice']['workspaceid'];
                    $_SESSION['ploopi']['frontoffice']['moduleid'] = $_SESSION['ploopi']['backoffice']['moduleid'];
                }
                else
                {
                    $newmode = (_PLOOPI_FRONTOFFICE && is_dir('./modules/webedit/') && isset($_SESSION['ploopi']['hosts']['frontoffice'][0])) ? 'frontoffice' : 'backoffice';

                    // SSO OIDC : sur un site doté d'un frontoffice, c'est ici seulement que l'on sait
                    // si index.php sert le backoffice (auth::authenticate() ne redirige pas avant)
                    if ($newmode == 'backoffice' && self::$script == 'index') auth::redirectbackoffice();

                    if ($_SESSION['ploopi']['mode'] != $newmode && $newmode == 'frontoffice')
                    {

                        if (!isset($_SESSION['ploopi']['workspaces'][$_SESSION['ploopi']['hosts']['frontoffice'][0]]['webeditmoduleid']))
                        {
                            // on cherche le module webedit
                            $db->query( "
                                        select      ploopi_module_workspace.id_module

                                        from        ploopi_module,
                                                    ploopi_module_type,
                                                    ploopi_module_workspace

                                        where       ploopi_module.id_module_type = ploopi_module_type.id
                                        and         (ploopi_module_type.label = 'webedit')
                                        and         ploopi_module.id = ploopi_module_workspace.id_module
                                        and         ploopi_module_workspace.id_workspace = {$_SESSION['ploopi']['hosts']['frontoffice'][0]}
                                        order by    ploopi_module_workspace.position, ploopi_module.id
                                        ");

                            if ($fields = $db->fetchrow()) $_SESSION['ploopi']['workspaces'][$_SESSION['ploopi']['hosts']['frontoffice'][0]]['webeditmoduleid'] = $fields['id_module'];
                            else $newmode = 'backoffice';
                        }

                        if ($newmode == 'frontoffice')
                        {
                            $_SESSION['ploopi']['frontoffice']['workspaceid'] = $_SESSION['ploopi']['hosts']['frontoffice'][0];
                            $_SESSION['ploopi']['frontoffice']['moduleid'] = $_SESSION['ploopi']['webeditmoduleid'] = $_SESSION['ploopi']['workspaces'][$_SESSION['ploopi']['frontoffice']['workspaceid']]['webeditmoduleid'];
                        }
                    }
                }

                $_SESSION['ploopi']['mode'] = $newmode;

            break;

            case 'admin':
            case 'admin-light':
            default:
                $_SESSION['ploopi']['mode'] = 'backoffice';
            break;
        }

        if (self::$initsession)
        {
            /**
             * Chargement du profil utilisateur
             */

            if (!empty($_SESSION['ploopi']['userid']))
            {
                self::_get_modules();

                //include './include/start/load_param.php';

                $user = new user();
                if (!$user->open($_SESSION['ploopi']['userid'])) system::logout();

                $booRedirectProfile = false;

                $_SESSION['ploopi']['user'] = $user->fields;

                if ($_SESSION['ploopi']['user']['servertimezone']) $_SESSION['ploopi']['user']['timezone'] = $_SESSION['ploopi']['timezone'];

                $_SESSION['ploopi']['actions'] = array();
                $_SESSION['ploopi']['actions'] = $user->getactions($_SESSION['ploopi']['actions']);

                $user_workspaces = $user->getworkspaces();
                foreach($user_workspaces as &$row) {
                    $row['adlvl'] = $row['adminlevel'];
                    $row['groups'] = isset($row['groups']) ? implode(',', $row['groups']) : array();
                }

                $_SESSION['ploopi']['frontoffice']['connected'] = 0;
                $_SESSION['ploopi']['backoffice']['connected'] = 0;

                foreach ($user_workspaces as $wid => $fields)
                {
                    // workspace frontoffice ?
                    if (in_array($wid, $_SESSION['ploopi']['hosts']['frontoffice']) || $fields['adlvl'] == _PLOOPI_ID_LEVEL_SYSTEMADMIN)
                    {
                        $_SESSION['ploopi']['frontoffice']['connected'] = 1;
                    }

                    // workspace backoffice ?
                    if (in_array($wid, $_SESSION['ploopi']['hosts']['backoffice']) || $fields['adlvl'] == _PLOOPI_ID_LEVEL_SYSTEMADMIN)
                    {
                        $adminlevel = $fields['adlvl'];

                        $workspace = new workspace();
                        $workspace->fields = self::$workspaces[$wid];

                        $iprules = ip::getrules($fields['iprules']);

                        if (ip::isvalid($iprules))
                        {
                            if (!empty($fields['groups']))
                            {
                                foreach(explode(',', $fields['groups']) as $idg)
                                {
                                    $grp = new group();
                                    if ($grp->open($idg)) $_SESSION['ploopi']['actions'] = $grp->getactions($_SESSION['ploopi']['actions']);
                                }
                            }

                            $workspace_ok = true;

                            if ($fields['mustdefinerule']) $workspace_ok = (isset($_SESSION['ploopi']['actions'][$wid])  || ($gu_exists && $group_user->fields['adminlevel'] >= _PLOOPI_ID_LEVEL_GROUPADMIN));

                            if ($workspace_ok)
                            {
                                $_SESSION['ploopi']['workspaces'][$wid] = self::$workspaces[$wid];
                                $_SESSION['ploopi']['workspaces'][$wid]['adminlevel']  = $adminlevel;
                                $_SESSION['ploopi']['workspaces'][$wid]['backoffice']  = 1;

                                // Faire une requête globale pour les modules ici ?
                                $_SESSION['ploopi']['workspaces'][$wid]['modules'] = $workspace->getmodules(true);

                                $_SESSION['ploopi']['backoffice']['connected'] = 1;

                            }
                        }
                    }
                }


                if (!$_SESSION['ploopi']['frontoffice']['connected'] && !$_SESSION['ploopi']['backoffice']['connected'] || (!$_SESSION['ploopi']['backoffice']['connected'] && $_SESSION['ploopi']['mode'] == 'backoffice'))
                {
                    error::syslog(LOG_INFO, 'Aucun espace de travail pour cet utilisateur');
                    system::logout(_PLOOPI_ERROR_NOWORKSPACEDEFINED);
                }

                // sorting workspaces by priority/label
                uksort ($_SESSION['ploopi']['workspaces'], function($a, $b) {
                    return (int)(sprintf("%03d_%s", intval($_SESSION['ploopi']['workspaces'][$b]['priority']), $_SESSION['ploopi']['workspaces'][$b]['label']) < sprintf("%03d_%s", intval($_SESSION['ploopi']['workspaces'][$a]['priority']), $_SESSION['ploopi']['workspaces'][$a]['label']));
                });

                // create a list with allowed workspaces only
                $_SESSION['ploopi']['workspaces_allowed'] = array();
                foreach($_SESSION['ploopi']['workspaces'] as $idwsp => $workspace) if (!empty($workspace['adminlevel'])) $_SESSION['ploopi']['workspaces_allowed'][] = $idwsp;

                if (!isset($_REQUEST['reloadsession']) && !self::$booRevalidation) $ploopi_mainmenu = _PLOOPI_MENU_WORKSPACES;
            }
        }

        if (!$_SESSION['ploopi']['paramloaded']) self::_get_modules();


        // Jeton de la session en backoffice, et en frontoffice pour les sessions
        // connectées (lot 8, décision D3) : sans lui, les opérations frontoffice
        // qui écrivent avec l'identité de la session (demandes de réservation)
        // ne peuvent être protégées que par une déclaration publicops — qui les
        // expose aux requêtes forgées.
        if (_PLOOPI_TOKEN && $_SESSION['ploopi']['mode'] == 'backoffice')
        {
            self::_settoken();

            // Injection du nouveau jeton
            if (!empty($strLoginRedirect)) $strLoginRedirect = crypt::urltoken($strLoginRedirect);
        }
        elseif (_PLOOPI_TOKEN && $_SESSION['ploopi']['mode'] == 'frontoffice' && !empty($_SESSION['ploopi']['frontoffice']['connected']))
        {
            // Lot 8, décision D3 : jeton de la session frontoffice connectée
            self::_settoken();
        }


        if (!empty($strLoginRedirect)) output::redirect($strLoginRedirect, false, false);

        unset($strLoginRedirect);


        // Indicateur global de connexion
        $_SESSION['ploopi']['connected'] = isset($_SESSION['ploopi'][$_SESSION['ploopi']['mode']]['connected']) && $_SESSION['ploopi'][$_SESSION['ploopi']['mode']]['connected'];
        self::_setheader_connected();

        ///////////////////////////////////////////////////////////////////////////
        // ADMIN SWITCHES
        ///////////////////////////////////////////////////////////////////////////

        if ($_SESSION['ploopi']['mode'] == 'backoffice')
        {
            if (isset($_REQUEST['ploopi_env']))
            {
                /**
                 * ploopi_env contient ploopi_mainmenu (int), ploopi_workspaceid (int), ploopi_moduleid (int), ploopi_action (string) et le token (str) de la page appelante
                 */
                $arrEnv = explode('/', $_REQUEST['ploopi_env']);

                if (isset($arrEnv[0]) && is_numeric($arrEnv[0])) $ploopi_mainmenu = $arrEnv[0];

                if (isset($arrEnv[1]) && is_numeric($arrEnv[1])) $ploopi_workspaceid = $arrEnv[1];

                if (isset($arrEnv[2]) && is_numeric($arrEnv[2])) $ploopi_moduleid = $arrEnv[2];

                if (isset($arrEnv[3])) $ploopi_action = $arrEnv[3];
            }


            if ($_SESSION['ploopi']['connected'])
            {
                /**
                 * Vérification de la validité du jeton anti-CSRF.
                 *
                 * Un webservice appelé avec un identifiant et un mot de passe, vérifiés à
                 * l'instant, n'a pas de jeton à présenter et n'en a pas besoin : la requête
                 * ne doit rien au cookie de session (self::loginrequete). Sans cette
                 * dispense, tout appel ainsi identifié s'arrêtait sur « Jeton absent ».
                 */
                if (!(self::$script == 'webservice' && self::$booLoginRequete)) self::requiretoken();

                if (isset($_REQUEST['ploopi_mainmenu']) && is_numeric($_REQUEST['ploopi_mainmenu']))
                    $ploopi_mainmenu = $_REQUEST['ploopi_mainmenu'];

                if (isset($_REQUEST['ploopi_workspaceid']) && is_numeric($_REQUEST['ploopi_workspaceid']))
                    $ploopi_workspaceid = $_REQUEST['ploopi_workspaceid'];

                if (isset($_REQUEST['ploopi_moduleid']) && is_numeric($_REQUEST['ploopi_moduleid']))
                    $ploopi_moduleid = $_REQUEST['ploopi_moduleid'];

                if (isset($_REQUEST['ploopi_action']))
                    $ploopi_action = $_REQUEST['ploopi_action'];

                // Cas particulier de la connexion ou du transfert front/back
                if (empty($ploopi_mainmenu) && empty($_SESSION['ploopi']['mainmenu'])) $ploopi_mainmenu = _PLOOPI_MENU_WORKSPACES;

                ///////////////////////////////////////////////////////////////////////////
                // SWITCH MAIN MENU (Workspaces, Profile, etc.)
                ///////////////////////////////////////////////////////////////////////////
                if (isset($ploopi_mainmenu) && $ploopi_mainmenu != $_SESSION['ploopi']['mainmenu']) // new main menu selected
                {
                    $_SESSION['ploopi']['mainmenu'] = $ploopi_mainmenu;

                    $_SESSION['ploopi']['backoffice']['workspaceid'] = $_SESSION['ploopi']['workspaces_allowed'][0];

                    if ($_SESSION['ploopi']['mainmenu'] == _PLOOPI_MENU_WORKSPACES) param::load();

                    $_SESSION['ploopi']['backoffice']['moduleid'] = '';
                    $_SESSION['ploopi']['action'] = 'public';
                    $_SESSION['ploopi']['moduletype'] = '';
                    $_SESSION['ploopi']['moduletypeid'] = '';
                    $_SESSION['ploopi']['modulelabel'] = '';

                    switch($_SESSION['ploopi']['mainmenu'])
                    {
                        case _PLOOPI_MENU_MYWORKSPACE:
                        case _PLOOPI_MENU_SEARCH:
                        //case _PLOOPI_MENU_ABOUT:
                            $ploopi_moduleid = _PLOOPI_MODULE_SYSTEM;
                            $ploopi_action = 'public';
                        break;
                    }
                }

                if ($_SESSION['ploopi']['mainmenu'] == _PLOOPI_MENU_WORKSPACES)
                {

                    ///////////////////////////////////////////////////////////////////////////
                    // SWITCH WORKSPACE
                    ///////////////////////////////////////////////////////////////////////////

                    // Traitement d'un cas particulier lié au détachement d'un utilisateur à l'espace qu'il consulte
                    // (['workspaces'] contient tous les espaces du domaine, ['adminlevel'] ceux de l'utilisateur)
                    if (!isset($_SESSION['ploopi']['workspaces'][$_SESSION['ploopi']['backoffice']['workspaceid']]['adminlevel']) && !empty($_SESSION['ploopi']['workspaces_allowed']))
                    {
                        $ploopi_workspaceid = $_SESSION['ploopi']['workspaces_allowed'][0];
                    }

                    // Changement d'espace, ou retour à l'accueil de l'espace courant (ploopi_switch_workspace) :
                    // dans les deux cas, un espace de l'utilisateur seulement
                    if (isset($ploopi_workspaceid)
                        && isset($_SESSION['ploopi']['workspaces'][$ploopi_workspaceid]['adminlevel']) && $_SESSION['ploopi']['workspaces'][$ploopi_workspaceid]['backoffice']
                        && (isset($_REQUEST['ploopi_switch_workspace']) || $_SESSION['ploopi']['backoffice']['workspaceid'] != $ploopi_workspaceid)) // new group selected
                    {
                        $_SESSION['ploopi']['mainmenu'] = _PLOOPI_MENU_WORKSPACES;
                        $_SESSION['ploopi']['backoffice']['workspaceid'] = $ploopi_workspaceid;
                        $_SESSION['ploopi']['backoffice']['moduleid'] = '';
                        $_SESSION['ploopi']['action'] = 'public';
                        $_SESSION['ploopi']['moduletype'] = '';
                        $_SESSION['ploopi']['moduletypeid'] = '';
                        $_SESSION['ploopi']['modulelabel'] = '';

                        // load params
                        param::load();
                    }

                    ///////////////////////////////////////////////////////////////////////////
                    // LOOK FOR AUTOCONNECT MODULE
                    ///////////////////////////////////////////////////////////////////////////

                    if (!isset($ploopi_moduleid) && $_SESSION['ploopi']['backoffice']['moduleid'] == '')
                    {
                        $arrModules = $_SESSION['ploopi']['workspaces'][$_SESSION['ploopi']['backoffice']['workspaceid']]['modules'];
                        $intAutoconnectModuleId = null;

                        foreach($arrModules as $intModuleId)
                        {
                            if (is_null($intAutoconnectModuleId) && $_SESSION['ploopi']['modules'][$intModuleId]['active'] && $_SESSION['ploopi']['modules'][$intModuleId]['autoconnect']) $intAutoconnectModuleId = $intModuleId;
                        }

                        if (is_null($intAutoconnectModuleId) && acl::ismanager()) $intAutoconnectModuleId = _PLOOPI_MODULE_SYSTEM;

                        if (!is_null($intAutoconnectModuleId))
                        {

                            $ploopi_moduleid = $intAutoconnectModuleId;

                            $ploopi_action = $intAutoconnectModuleId == _PLOOPI_MODULE_SYSTEM ? 'admin' : 'public';
                        }
                    }
                }

                ///////////////////////////////////////////////////////////////////////////
                // SWITCH MODULE
                ///////////////////////////////////////////////////////////////////////////

                if (isset($ploopi_moduleid) && $ploopi_moduleid != $_SESSION['ploopi']['backoffice']['moduleid']) // new module selected
                {
                    $_SESSION['ploopi']['backoffice']['moduleid'] = $ploopi_moduleid;

                    /**
                    * New module selected
                    * => Load module informations
                    */

                    $select =   "
                                SELECT  ploopi_module.id,
                                        ploopi_module.id_module_type,
                                        ploopi_module.label,
                                        ploopi_module_type.label AS module_type

                                FROM    ploopi_module,
                                        ploopi_module_type

                                WHERE   ploopi_module.id_module_type = ploopi_module_type.id
                                AND     ploopi_module.id = {$_SESSION['ploopi']['backoffice']['moduleid']}
                                ";

                    $answer = $db->query($select);
                    if ($fields = $db->fetchrow($answer))
                    {
                        $_SESSION['ploopi']['moduletype'] = $fields['module_type'];
                        $_SESSION['ploopi']['moduletypeid'] = $fields['id_module_type'];
                        $_SESSION['ploopi']['modulelabel'] = $fields['label'];
                    }
                }

                // new action selected
                if (isset($ploopi_action) && ($ploopi_action == 'public' || $ploopi_action == 'admin') ) $_SESSION['ploopi']['action'] = $ploopi_action;
            }

            if (empty($_SESSION['ploopi']['backoffice']['workspaceid'])) $_SESSION['ploopi']['backoffice']['workspaceid'] = $_SESSION['ploopi']['hosts']['backoffice'][0];

            $_SESSION['ploopi']['moduleid'] = $_SESSION['ploopi']['backoffice']['moduleid'];
            $_SESSION['ploopi']['workspaceid'] = $_SESSION['ploopi']['backoffice']['workspaceid'];

            /**
             * Une instance de module n'est ouverte que dans un espace auquel elle est
             * rattachée (system et la recherche exceptés).
             */
            if (!empty($_SESSION['ploopi']['backoffice']['connected']) && !in_array((int) $_SESSION['ploopi']['moduleid'], array(0, (int) _PLOOPI_MODULE_SYSTEM, (int) _PLOOPI_MODULE_SEARCH), true)
                && !in_array((int) $_SESSION['ploopi']['moduleid'], array_map('intval', isset($_SESSION['ploopi']['workspaces'][$_SESSION['ploopi']['workspaceid']]['modules']) ? $_SESSION['ploopi']['workspaces'][$_SESSION['ploopi']['workspaceid']]['modules'] : array()), true))
            {
                error::syslog(LOG_INFO, "Instance {$_SESSION['ploopi']['moduleid']} hors de l'espace {$_SESSION['ploopi']['workspaceid']} refusée");
                $_SESSION['ploopi']['moduleid'] = $_SESSION['ploopi']['backoffice']['moduleid'] = '';
                $_SESSION['ploopi']['moduletype'] = $_SESSION['ploopi']['moduletypeid'] = $_SESSION['ploopi']['modulelabel'] = '';
                $_SESSION['ploopi']['action'] = 'public';
            }


            if (_PLOOPI_TOKEN) {
                $_SESSION['ploopi']['env'] = sprintf(
                    "%s/%s/%s/%s/%s",
                    $_SESSION['ploopi']['mainmenu'],
                    $_SESSION['ploopi']['workspaceid'],
                    $_SESSION['ploopi']['moduleid'],
                    $_SESSION['ploopi']['action'],
                    $_SESSION['ploopi']['token']
                );

            } else {
                $_SESSION['ploopi']['env'] = sprintf(
                    "%s/%s/%s/%s",
                    $_SESSION['ploopi']['mainmenu'],
                    $_SESSION['ploopi']['workspaceid'],
                    $_SESSION['ploopi']['moduleid'],
                    $_SESSION['ploopi']['action']
                );
            }

        }
        else
        {
            $_SESSION['ploopi']['moduleid'] = $_SESSION['ploopi']['frontoffice']['moduleid'];
            $_SESSION['ploopi']['workspaceid'] = $_SESSION['ploopi']['frontoffice']['workspaceid'];

            /**
             * Lot 8, décision D3 : le frontoffice d'une session connectée porte lui
             * aussi un environnement avec jeton. Les opérations qui écrivent avec
             * l'identité de la session l'exigent (include/op.php), celles des
             * visiteurs anonymes restent déclarées dans publicops.php comme
             * auparavant — la vérification ne s'applique qu'aux sessions connectées.
             */
            if (_PLOOPI_TOKEN && !empty($_SESSION['ploopi']['connected']))
            {
                $_SESSION['ploopi']['env'] = sprintf(
                    "%s/%s/%s/%s/%s",
                    $_SESSION['ploopi']['mainmenu'],
                    $_SESSION['ploopi']['workspaceid'],
                    $_SESSION['ploopi']['moduleid'],
                    $_SESSION['ploopi']['action'],
                    $_SESSION['ploopi']['token']
                );
            }
        }


        if (in_array(self::$script, array('admin', 'admin-light', 'index', 'index-light'))) {
            self::$workspace = array();
            $objWorkspace = new workspace();
            $objWorkspace->open($_SESSION['ploopi']['workspaceid']);
            self::$workspace = $objWorkspace->fields;

            ///////////////////////////////////////////////////////////////////////////
            // CHOOSE TEMPLATE
            ///////////////////////////////////////////////////////////////////////////

            $template_name = self::$workspace['template'];

            // Déclinaison (ploopi4.1…) : fichiers du gabarit étendu, palette en plus
            $arrTemplate = empty($template_name) ? null : skin::resolve($template_name);
            if (is_null($arrTemplate))
            {
                $template_name = _PLOOPI_DEFAULT_TEMPLATE;
                $arrTemplate = skin::resolve($template_name);
                if (is_null($arrTemplate)) $arrTemplate = array('path' => "./templates/backoffice/{$template_name}", 'palette' => '');
            }

            $_SESSION['ploopi']['template_name'] = $template_name;
            $_SESSION['ploopi']['template_path'] = $arrTemplate['path'];
            $_SESSION['ploopi']['template_palette'] = $arrTemplate['palette'];
        }


        // shortcuts for admin & workspaceid
        if (isset($_SESSION['ploopi']['workspaces'][$_SESSION['ploopi']['workspaceid']]['adminlevel'])) $_SESSION['ploopi']['adminlevel'] = $_SESSION['ploopi']['workspaces'][$_SESSION['ploopi']['workspaceid']]['adminlevel'];
        else $_SESSION['ploopi']['adminlevel'] = 0;

        ///////////////////////////////////////////////////////////////////////////
        // LOAD LANGUAGE FILE
        ///////////////////////////////////////////////////////////////////////////

        // Nom de langue simple : le paramètre entre dans un chemin d'inclusion
        if (!preg_match('/^[a-z_]+$/', (string) $_SESSION['ploopi']['modules'][_PLOOPI_MODULE_SYSTEM]['system_language'])) $_SESSION['ploopi']['modules'][_PLOOPI_MODULE_SYSTEM]['system_language'] = 'french';

        if ($_SESSION['ploopi']['modules'][_PLOOPI_MODULE_SYSTEM]['system_language'] != 'french' && file_exists("./lang/{$_SESSION['ploopi']['modules'][_PLOOPI_MODULE_SYSTEM]['system_language']}.php"))
        {
            include_once "./lang/{$_SESSION['ploopi']['modules'][_PLOOPI_MODULE_SYSTEM]['system_language']}.php";
        }
        else include_once "./lang/french.php"; // default language file (french)

        // View modes for modules
        $ploopi_viewmodes =
            array(
                _PLOOPI_VIEWMODE_UNDEFINED  => _PLOOPI_LABEL_VIEWMODE_UNDEFINED,
                _PLOOPI_VIEWMODE_PRIVATE    => _PLOOPI_LABEL_VIEWMODE_PRIVATE,
                _PLOOPI_VIEWMODE_DESC       => _PLOOPI_LABEL_VIEWMODE_DESC,
                _PLOOPI_VIEWMODE_ASC        => _PLOOPI_LABEL_VIEWMODE_ASC,
                _PLOOPI_VIEWMODE_GLOBAL     => _PLOOPI_LABEL_VIEWMODE_GLOBAL,
                _PLOOPI_VIEWMODE_ASCDESC   => _PLOOPI_LABEL_VIEWMODE_ASCDESC
            );

        $ploopi_system_levels =
            array(
                _PLOOPI_ID_LEVEL_USER           => _PLOOPI_LEVEL_USER,
                _PLOOPI_ID_LEVEL_GROUPMANAGER   => _PLOOPI_LEVEL_GROUPMANAGER,
                _PLOOPI_ID_LEVEL_GROUPADMIN     => _PLOOPI_LEVEL_GROUPADMIN,
                _PLOOPI_ID_LEVEL_SYSTEMADMIN    => _PLOOPI_LEVEL_SYSTEMADMIN
            );

        ///////////////////////////////////////////////////////////////////////////
        // UPDATE LIVE STATS
        ///////////////////////////////////////////////////////////////////////////
        if (session_id() != '')
        {
            $timestplimit = date::timestamp_add(date::createtimestamp(), 0, 0, -min( _PLOOPI_SESSIONTIME,  86400));
            $db->query("DELETE FROM ploopi_connecteduser WHERE timestp < {$timestplimit}");
            $objConnectedUser = new connecteduser();
            $objConnectedUser->open(session_id());
            $objConnectedUser->fields['sid'] = session_id();
            $objConnectedUser->fields['ip'] = implode(',', $_SESSION['ploopi']['remote_ip']);
            $objConnectedUser->fields['domain'] = (empty($_SESSION['ploopi']['host'])) ? '' : $_SESSION['ploopi']['host'];
            $objConnectedUser->fields['timestp'] = date::createtimestamp();
            $objConnectedUser->fields['user_id'] = isset($_SESSION['ploopi']['userid']) ? intval($_SESSION['ploopi']['userid'], 10) : 0;
            $objConnectedUser->fields['workspace_id'] = isset($_SESSION['ploopi']['workspaceid']) ? intval($_SESSION['ploopi']['workspaceid'], 10) : 0;
            $objConnectedUser->fields['module_id'] = isset($_SESSION['ploopi']['moduleid']) ? intval($_SESSION['ploopi']['moduleid'], 10) : 0;
            $objConnectedUser->fields['timestp'] = date::createtimestamp();
            $objConnectedUser->save();
            // Désormais suivie : la ligne effacée par un administrateur ferme la session
            if (!empty($_SESSION['ploopi']['userid'])) $_SESSION['ploopi']['connecteduser_suivi'] = 1;
            $db->query("SELECT count(*) as c FROM ploopi_connecteduser WHERE user_id > 0");
            $row = $db->fetchrow();
            $_SESSION['ploopi']['connectedusers'] = $row['c'];

            $db->query("SELECT count(*) as c FROM ploopi_connecteduser WHERE user_id = 0");
            $row = $db->fetchrow();
            $_SESSION['ploopi']['anonymoususers'] = $row['c'];
        }

        ///////////////////////////////////////////////////////////////////////////
        // SOME SECURITY TESTS
        ///////////////////////////////////////////////////////////////////////////

        $ploopi_errornum = 0;
        if ($_SESSION['ploopi']['connected'])
        {
            // teste moduleid
            if (!$ploopi_errornum && ($_SESSION['ploopi']['moduleid']!= '' && !isset($_SESSION['ploopi']['modules'][$_SESSION['ploopi']['moduleid']]))) $ploopi_errornum = 3;
            // test if module is active
            elseif (!$ploopi_errornum && ($_SESSION['ploopi']['moduleid']!= '' && !$_SESSION['ploopi']['modules'][$_SESSION['ploopi']['moduleid']]['active'])) $ploopi_errornum = 5;

            // test workspaceid
            if (!$ploopi_errornum && ($_SESSION['ploopi']['workspaceid']!= '' && !isset($_SESSION['ploopi']['workspaces'][$_SESSION['ploopi']['workspaceid']]))) $ploopi_errornum = 6;
        }

        if ($ploopi_errornum)
        {
            session_destroy();
            echo "<html><body><div style=\"text-align:center;\"><br /><br /><h1>Erreur de sécurité</h1>reconnectez vous ou fermez votre navigateur ou contactez l'administrateur système<br /><br /><b>erreur : $ploopi_errornum</b><br /><br /><a href=\"admin.php\">continuer</a></div></body></html>";
            system::kill();
        }
    }

    /**
     * Vérifie que le compte d'une session connectée peut encore l'être.
     *
     * Le compte est relu à chaque requête ; la session est fermée s'il a été
     * supprimé, désactivé ou s'il a expiré, si son mot de passe a changé depuis la connexion
     * (hors changement fait dans la session même, cf. user::save), ou si un administrateur
     * a effacé la ligne de la session parmi les utilisateurs connectés. Les droits et les
     * espaces sont relus toutes les _PLOOPI_SESSION_REVALIDATE secondes (60 par défaut).
     *
     * @param boolean $booDroits true pour relire aussi, périodiquement, droits et espaces
     */

    private static function _checkaccount($booDroits)
    {
        if (empty($_SESSION['ploopi']['userid'])) return;

        $db = db::get();

        // Session ouverte avant la mise à jour : sa date de connexion est inconnue
        if (empty($_SESSION['ploopi']['login_ts'])) $_SESSION['ploopi']['login_ts'] = date::createtimestamp();

        $db->query('SELECT disabled, date_expire, password_last_update FROM ploopi_user WHERE id = '.(int) $_SESSION['ploopi']['userid']);
        $row = $db->fetchrow();

        $strMotif = '';
        if (!$row) $strMotif = 'compte supprimé';
        elseif ($row['disabled']) $strMotif = 'compte désactivé';
        elseif (!empty($row['date_expire']) && $row['date_expire'] <= date::createtimestamp()) $strMotif = 'compte expiré';
        elseif ((string) $row['password_last_update'] > (string) $_SESSION['ploopi']['login_ts']) $strMotif = 'mot de passe changé';
        elseif (!empty($_SESSION['ploopi']['connecteduser_suivi']))
        {
            $db->query("SELECT 1 FROM ploopi_connecteduser WHERE sid = '".$db->addslashes(session_id())."'");
            if (!$db->numrows()) $strMotif = 'session fermée par un administrateur';
        }

        if ($strMotif !== '')
        {
            error::syslog(LOG_INFO, "Session de l'utilisateur {$_SESSION['ploopi']['userid']} fermée : {$strMotif}");
            system::logout(_PLOOPI_ERROR_SESSIONEXPIRE);
        }

        if (!$booDroits) return;

        $intDelai = defined('_PLOOPI_SESSION_REVALIDATE') ? (int) _PLOOPI_SESSION_REVALIDATE : 60;
        if (empty($_SESSION['ploopi']['revalidation'])) $_SESSION['ploopi']['revalidation'] = time();
        elseif ($intDelai > 0 && time() - $_SESSION['ploopi']['revalidation'] >= $intDelai)
        {
            $_SESSION['ploopi']['revalidation'] = time();
            self::$initsession = self::$booRevalidation = true;
        }
    }

    /**
     * Indique si la requête en cours s'est authentifiée elle-même, par un identifiant et
     * un mot de passe vérifiés à l'instant.
     *
     * Une telle requête ne doit rien au cookie de session : elle ne peut pas avoir été
     * forgée par un autre site à l'insu de l'utilisateur. Un webservice s'en sert pour
     * dispenser de jeton anti-CSRF le client qui s'identifie à chaque appel.
     *
     * @return boolean true si la session vient d'être ouverte par cette requête
     */

    public static function loginrequete()
    {
        return self::$booLoginRequete;
    }

    /**
     * Demande émise par un autre site, d'après Sec-Fetch-Site ou à défaut Origin, que le
     * navigateur pose lui-même. Sans l'un ni l'autre (client hors navigateur), la demande
     * n'est pas tenue pour étrangère.
     *
     * @return boolean true si la demande vient d'un autre site
     */

    public static function requeteetrangere()
    {
        $strSite = isset($_SERVER['HTTP_SEC_FETCH_SITE']) ? strtolower(trim($_SERVER['HTTP_SEC_FETCH_SITE'])) : '';

        if ($strSite !== '') return $strSite === 'cross-site';

        if (!empty($_SERVER['HTTP_ORIGIN']))
        {
            $strOrigine = strtolower((string) parse_url($_SERVER['HTTP_ORIGIN'], PHP_URL_HOST));
            $strHote = strtolower(preg_replace('@:\d+$@', '', isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : ''));
            return $strOrigine === '' || $strOrigine !== $strHote;
        }

        return false;
    }

    /**
     * Demande de connexion émise par un autre site, ignorée. Le formulaire de connexion ne
     * porte pas de jeton ; on s'appuie sur Sec-Fetch-Site, ou à défaut sur Origin, que le
     * navigateur pose lui-même. Sans l'un ni l'autre (client hors navigateur), rien n'est refusé.
     *
     * @return boolean true si la demande vient d'un autre site et doit être ignorée
     */

    private static function _loginetranger()
    {
        $booEtranger = self::requeteetrangere();

        if ($booEtranger) error::syslog(LOG_WARNING, 'Connexion refusée : demande émise par un autre site');

        return $booEtranger;
    }

    /**
     * Chargement très simplifié de l'environnement Ploopi.
     *
     * @package ploopi
     * @subpackage loader
     * @copyright Ovensia
     * @license GNU General Public License (GPL)
     * @author Ovensia
     */

    public static function startlight()
    {
        // Identité transmise par le portail SSO et état du compte relus, comme pour index-quick.php
        auth::checkproxysession();
        self::_checkaccount(false);

        if (self::$initsession) self::_get_workspaces();

        // Mode et espace imposés ci-dessous, sans contrôle d'appartenance : pour cette requête seulement
        context::impose();

        switch(self::$script)
        {
            case 'cron':
            case 'webservice':
            case 'backend':
                $_SESSION['ploopi']['mode'] = 'backoffice';
            break;

            default:
                $_SESSION['ploopi']['mode'] = 'frontoffice';
            break;
        }

        switch ($_SESSION['ploopi']['mode'])
        {
            case 'frontoffice':
                if (isset($_SESSION['ploopi']['hosts']['frontoffice'][0]))
                    $_SESSION['ploopi']['workspaceid'] = $_SESSION['ploopi']['hosts']['frontoffice'][0];
                else system::kill();
            break;

            case 'backoffice':
                if (isset($_SESSION['ploopi']['hosts']['backoffice'][0]))
                    $_SESSION['ploopi']['workspaceid'] = $_SESSION['ploopi']['hosts']['backoffice'][0];
                else system::kill();

                self::_get_modules();
            break;
        }

        // Seulement une instance rattachée à l'espace servi
        if (isset($_REQUEST['ploopi_moduleid']) && is_numeric($_REQUEST['ploopi_moduleid'])
            && isset($_SESSION['ploopi']['workspaces'][$_SESSION['ploopi']['workspaceid']]['modules'])
            && in_array((int) $_REQUEST['ploopi_moduleid'], array_map('intval', $_SESSION['ploopi']['workspaces'][$_SESSION['ploopi']['workspaceid']]['modules']), true)) $_SESSION['ploopi']['moduleid'] = $_REQUEST['ploopi_moduleid'];

        self::_setheader();
        self::_setheader_connected();
    }

    /**
     * Chargement des espaces de travail (avec application du filtrage par nom de domaine)
     *
     * @package ploopi
     * @subpackage start
     * @copyright Ovensia
     * @license GNU General Public License (GPL)
     * @author Ovensia
     */

    private static function _get_workspaces()
    {
        $db = db::get();

        /**
         * Suppression des espaces de travail déjà sélectionnés
         */

        unset($_SESSION['ploopi']['workspaces']);

        ///////////////////////////////////////////////////////////////////////////
        // Liste des espaces pour le domaine courant
        // On en profite pour appliquer l'héritage implicite des domaines pour les sous-espaces de travail
        ///////////////////////////////////////////////////////////////////////////

        $db->query("
            SELECT      id,
                        frontoffice_domainlist,
                        backoffice_domainlist,
                        parents,
                        backoffice,
                        frontoffice,
                        priority,
                        label,
                        code

            FROM        ploopi_workspace
            WHERE       system = 0
            ORDER BY    depth,
                        label
        ");

        $workspaces = array();
        while ($fields = $db->fetchrow())
        {
            $workspaces[$fields['id']] = $fields;

            self::$workspaces[$fields['id']] = array(
                'id' => $fields['id'],
                'label' => $fields['label'],
                'code' => $fields['code'],
                'priority' => $fields['priority']
            );

            $workspaces[$fields['id']]['parents_array'] = preg_split('/;/',$workspaces[$fields['id']]['parents']);
            $workspaces[$fields['id']]['frontoffice_domain_array'] = preg_split("/[\s,;]+/", $fields['frontoffice_domainlist']);
            $workspaces[$fields['id']]['backoffice_domain_array'] = preg_split("/[\s,;]+/", $fields['backoffice_domainlist']);

            if (trim($workspaces[$fields['id']]['frontoffice_domainlist']) == '')
            {
                $p_array = $workspaces[$fields['id']]['parents_array'];
                for ($i=sizeof($p_array)-1;$i>=0;$i--)
                {
                    if (isset($workspaces[$p_array[$i]]) && trim($workspaces[$p_array[$i]]['frontoffice_domainlist']) != '')
                    {
                        $workspaces[$fields['id']]['frontoffice_domainlist'] = $workspaces[$p_array[$i]]['frontoffice_domainlist'];
                        $workspaces[$fields['id']]['frontoffice_domain_array'] = $workspaces[$p_array[$i]]['frontoffice_domain_array'];
                        break;
                    }
                }
            }

            if (trim($workspaces[$fields['id']]['backoffice_domainlist']) == '')
            {
                $p_array = $workspaces[$fields['id']]['parents_array'];
                for ($i=sizeof($p_array)-1;$i>=0;$i--)
                {
                    if (isset($workspaces[$p_array[$i]]) && trim($workspaces[$p_array[$i]]['backoffice_domainlist']) != '')
                    {
                        $workspaces[$fields['id']]['backoffice_domainlist'] = $workspaces[$p_array[$i]]['backoffice_domainlist'];
                        $workspaces[$fields['id']]['backoffice_domain_array'] = $workspaces[$p_array[$i]]['backoffice_domain_array'];
                        break;
                    }
                }
            }
        }

        $_SESSION['ploopi']['allworkspaces'] = implode(',', array_keys($workspaces));

        $host_array = array($_SESSION['ploopi']['host'], '*');

        $_SESSION['ploopi']['hosts'] =
            array(
                'frontoffice' => array(),
                'backoffice' => array()
            );

        // on garde les id de espaces autorisés en fonction du domaine courant
        foreach($workspaces as $wid => $wsp)
        {
            foreach($wsp['frontoffice_domain_array'] as $domain)
            {
                if ($workspaces[$wid]['frontoffice'] && sizeof(array_intersect($workspaces[$wid]['frontoffice_domain_array'], $host_array)) && !in_array($wid, $_SESSION['ploopi']['hosts']['frontoffice'])) $_SESSION['ploopi']['hosts']['frontoffice'][] = $wid;
            }
            foreach($wsp['backoffice_domain_array'] as $domain)
            {
                if ($workspaces[$wid]['backoffice'] && sizeof(array_intersect($workspaces[$wid]['backoffice_domain_array'], $host_array)) && !in_array($wid, $_SESSION['ploopi']['hosts']['backoffice'])) $_SESSION['ploopi']['hosts']['backoffice'][] = $wid;
            }
        }

        // Espace par défaut front/back
        if (isset($_SESSION['ploopi']['hosts']['frontoffice'][0])) $_SESSION['ploopi']['workspaces'][$_SESSION['ploopi']['hosts']['frontoffice'][0]] = $workspaces[$_SESSION['ploopi']['hosts']['frontoffice'][0]];
        if (isset($_SESSION['ploopi']['hosts']['backoffice'][0])) $_SESSION['ploopi']['workspaces'][$_SESSION['ploopi']['hosts']['backoffice'][0]] = $workspaces[$_SESSION['ploopi']['hosts']['backoffice'][0]];

        foreach($_SESSION['ploopi']['workspaces'] as $wid => $wsp)
        {
            $workspace = new workspace();
            if ($workspace->open($wid))
            {
                $_SESSION['ploopi']['workspaces'][$wid]['modules'] = $workspace->getmodules(true);
            }
        }

        //output::print_r($_SESSION['ploopi']['workspaces']);
        //output::print_r($workspaces);
        //die();

    }

    /**
     * Chargement des modules + paramètres
     *
     * @package ploopi
     * @subpackage loader
     * @copyright Ovensia
     * @license GNU General Public License (GPL)
     * @author Ovensia
     */

    private static function _get_modules()
    {
        $db = db::get();

        $_SESSION['ploopi']['modules'] = array();
        $_SESSION['ploopi']['moduletypes'] = array();

        // On récupère les modules
        $db->query("
            SELECT      m.id,
                        m.label,
                        m.active,
                        m.visible,
                        m.public,
                        m.autoconnect,
                        m.shared,
                        m.viewmode,
                        m.transverseview,
                        m.id_module_type,
                        m.id_workspace,
                        mt.label as moduletype,
                        mt.version,
                        mt.author,
                        mt.date

            FROM        ploopi_module m

            INNER JOIN  ploopi_module_type mt ON m.id_module_type = mt.id
        ");

        while ($fields = $db->fetchrow())
        {
            if (empty($_SESSION['ploopi']['moduletypes'][$fields['moduletype']]))
            {
                $_SESSION['ploopi']['moduletypes'][$fields['moduletype']] = array('version' => $fields['version'], 'author' => $fields['author'], 'date' => $fields['date']);
            }
            $_SESSION['ploopi']['modules'][$fields['id']] = $fields;
        }

        $listmodules = implode(',',array_keys($_SESSION['ploopi']['modules']));

        param::load();

        $_SESSION['ploopi']['paramloaded'] = true;
    }

    /**
     * Retourne les informations de l'espace courant
     *
     * @package ploopi
     * @subpackage loader
     * @copyright Ovensia
     * @license GNU General Public License (GPL)
     * @author Ovensia
     * @return array
     */

    public static function getworkspace() {
        trigger_error("Deprecated function called.", E_USER_NOTICE);
        return self::$workspace;
    }


    /**
     * Retourne les informations de l'espace courant
     *
     * @package ploopi
     * @subpackage loader
     * @copyright Ovensia
     * @license GNU General Public License (GPL)
     * @author Ovensia
     * @return array
     */

    public static function get_workspace() { return self::$workspace; }

    /**
     * Retourne le type de script
     *
     * @package ploopi
     * @subpackage loader
     * @copyright Ovensia
     * @license GNU General Public License (GPL)
     * @author Ovensia
     * @return array
     */

    public static function getscript() {
        trigger_error("Deprecated function called.", E_USER_NOTICE);
        return self::$script;
    }

    /**
     * Retourne le type de script
     *
     * @package ploopi
     * @subpackage loader
     * @copyright Ovensia
     * @license GNU General Public License (GPL)
     * @author Ovensia
     * @return array
     */

    public static function get_script() { return self::$script; }

    /**
     * Retourne le template
     *
     * @package ploopi
     * @subpackage loader
     * @copyright Ovensia
     * @license GNU General Public License (GPL)
     * @author Ovensia
     * @return \Template
     */

    public static function gettemplate() {
        trigger_error("Deprecated function called.", E_USER_NOTICE);
        return self::$template_body;
    }

    /**
     * Retourne le template
     *
     * @package ploopi
     * @subpackage loader
     * @copyright Ovensia
     * @license GNU General Public License (GPL)
     * @author Ovensia
     * @return \Template
     */

    public static function get_template() { return self::$template_body; }
}
