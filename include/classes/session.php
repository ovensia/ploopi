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
 * Gestionnaire de sessions.
 * Remplace le gestionnaire de session par défaut.
 *
 * @package ploopi
 * @subpackage session
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

class session
{
    /**
     * Compression active
     *
     * @var boolean
     */
    private static $booCompress = true;

    /**
     * Gestion via base de données
     *
     * @var boolean
     */
    private static $booUseDb = null;

    /**
     * Gestion via Memcached
     *
     * @var boolean
     */
    private static $booUseMc = null;

    /**
     * Objet db
     *
     * @var db
     */
    private static $objDb = null;

    /**
     * Objet Memcached
     *
     * @var \Memcached
     */
    private static $objMc = null;

    /**
     * Lock fichier
     *
     * @var resource
     */
    private static $fpLock = null;

    /**
     * Nom du verrou tenu hors gestionnaire « file » (GET_LOCK de MySQL, clé memcached)
     *
     * @var string
     */
    private static $strLock = null;

    /**
     * Verrou non obtenu : la session a été lue sans exclusivité, elle ne sera pas écrite
     *
     * @var boolean
     */
    private static $booLectureSeule = false;

    /**
     * Session refermée avant la fin de la requête (self::release)
     *
     * @var boolean
     */
    private static $booLiberee = false;

    /**
     * $_SESSION au moment de sa libération, écritures de self::set() / self::del() comprises
     *
     * @var array
     */
    private static $arrInstantane = array();

    /**
     * Écritures faites par self::set() / self::del() depuis la libération, à reporter dans
     * la session enregistrée : tableaux (chemin, valeur, suppression)
     *
     * @var array
     */
    private static $arrFile = array();

    /**
     * Gestionnaire de fin de script déjà enregistré
     *
     * @var boolean
     */
    private static $booShutdown = false;

    /**
     * Attente maximale du verrou de session, en secondes (_PLOOPI_SESSION_LOCKTIME, 60 par défaut)
     *
     * @return int
     */
    private static function _attente() { return defined('_PLOOPI_SESSION_LOCKTIME') ? max(1, (int) _PLOOPI_SESSION_LOCKTIME) : 60; }


    /**
     * Retourne le chemin de stockage des fichiers
     *
     * @return string chemin
     */
    private static function get_basepath() { return _PLOOPI_PATHDATA.'/session'; }

    /**
     * Retourne le chemin et le nom du fichier de la session
     *
     * @return string chemin et nom du fichier de la session
     */
    public static function get_path() { return self::get_basepath().'/'.self::get_id(); }

    /**
     * Compresse les données
     *
     * @param string $data données
     *
     * @return string données compressées
     */
    private static function compress($data) { return self::$booCompress ? @gzcompress($data, defined('_PLOOPI_SESSION_COMPRESSION') ? _PLOOPI_SESSION_COMPRESSION : -1) : $data; }

    /**
     * Décompresse les données
     *
     * @param string $data données compressées
     *
     * @return données décompressées
     */
    private static function uncompress($data) { return self::$booCompress && $data != '' ? @gzuncompress($data) : $data; }

    /**
     * Indique au gestionnaire d'utiliser Memcached
     *
     * @param boolean $booUseMc true pour utiliser Memcached
     */
    public static function set_usemc($booUseMc) { self::$booUseMc = $booUseMc; }

    /**
     * Indique si le gestionnaire utilise Memcached
     *
     * @return boolean true si Memcached
     */
    public static function get_usemc() {
        if (is_null(self::$booUseMc)) self::_initdb();
        return self::$booUseMc;
    }

    /**
     * Retourne le connecteur Memcached
     *
     * @return \Memcached connecteur Memcached utilisé
     */
    public static function get_mc() {
        if (is_null(self::$booUseMc)) self::_initdb();
        return self::$objMc;
    }

    /**
     * Indique au gestionnaire d'utiliser db
     *
     * @param boolean $booUseDb true pour utiliser db
     */
    public static function set_usedb($booUseDb) { self::$booUseDb = $booUseDb; }

    /**
     * Indique si le gestionnaire utilise db
     *
     * @return boolean true si db
     */
    public static function get_usedb() {
        if (is_null(self::$booUseDb)) self::_initdb();
        return self::$booUseDb;
    }

    /**
     * Fournit le connecteur db
     *
     * @param db $objDb connecteur db à utiliser
     */

    public static function set_db($objDb) { self::$objDb = $objDb; }

    /**
     * Retourne le connecteur db
     *
     * @return db connecteur db utilisé
     */
    public static function get_db() {
        if (is_null(self::$booUseDb)) self::_initdb();
        return self::$objDb;
    }

    /**
     * Retourne l'identifiant de session
     *
     * @return string identifiant de session
     */
    public static function get_id() { return session_id(); }

    /**
     * Forme d'un identifiant de session : celle que produit PHP (session.sid_length de 22 à
     * 256). L'identifiant vient du cookie ; il sert de nom de dossier et de clé.
     *
     * @param mixed $mixId identifiant
     * @return boolean
     */
    public static function isvalidid($mixId) { return is_string($mixId) && preg_match('/^[A-Za-z0-9,-]{22,256}\z/', $mixId) === 1; }

    /**
     * La session existe-t-elle ? Consultée par PHP pour session.use_strict_mode, avec tous les
     * gestionnaires : un identifiant inconnu du serveur n'est pas repris.
     *
     * @param string $id identifiant de la session
     * @return boolean false pour que PHP tire un nouvel identifiant
     */
    public static function validateid($id)
    {
        if (!self::isvalidid($id)) return false;

        if (self::$booUseDb) return self::$objDb->numrows(self::$objDb->query("SELECT 1 FROM `ploopi_session` WHERE `id` = '".self::$objDb->addslashes($id)."'")) > 0;
        if (self::$booUseMc) return self::$objMc->get("session_{$id}") !== false;

        return is_file(self::get_basepath()."/{$id}/data");
    }

    /**
     * Initialise le connecteur
     */
    private static function _initdb()
    {
        switch(_PLOOPI_SESSION_HANDLER) {
            case 'db':
                self::set_usedb(true);
                if (_PLOOPI_DB_SERVER != _PLOOPI_SESSION_DB_SERVER || _PLOOPI_DB_DATABASE != _PLOOPI_SESSION_DB_DATABASE)
                {
                    self::$objDb = new db(_PLOOPI_SESSION_DB_SERVER, _PLOOPI_SESSION_DB_LOGIN, _PLOOPI_SESSION_DB_PASSWORD, _PLOOPI_SESSION_DB_DATABASE);
                    if(!self::$objDb->isconnected()) throw new \ErrorException(_PLOOPI_MSG_DBERROR);
                }
                else
                {
                    $db = db::get();
                    self::set_db($db);
                }
            break;

            case 'memcached':
                self::set_usemc(true);
                self::$objMc = new \Memcached();
                self::$objMc->addServer(_PLOOPI_MEMCACHED_SERVER, _PLOOPI_MEMCACHED_PORT);
            break;
        }
    }


    /**
     * Ouvre le gestionnaire de session
     *
     * @return boolean true
     */
    public static function open()
    {
        self::_initdb();

        return true;
    }

    /**
     * Ferme le gestionnaire de session
     *
     * @return boolean true
     */
    public static function close()
    {
        // Session refermée sans écriture (session_abort, verrou perdu) : le verrou est rendu quand même
        self::_deverrouiller();
        self::_unlockfile();

        return true;
    }

    /**
     * Lecture de la session
     *
     * @param string $id identifiant de la session
     * @return array contenu de la session
     */
    public static function read($id)
    {
        self::$booLectureSeule = false;

        if (self::$booUseDb)
        {
            self::_verrouiller('ploopi_lock_'.$id);
            return (self::$objDb->query("SELECT `data` FROM `ploopi_session` WHERE `id` = '".self::$objDb->addslashes($id)."'") && $arrRecord = self::$objDb->fetchrow()) ? self::uncompress($arrRecord['data']) : '';
        }
        elseif (self::$booUseMc)
        {
            self::_verrouiller("session_lock_{$id}");
            $data = self::$objMc->get("session_{$id}");
            if ($data === false) return '';
            return $data;
        }
        else
        {
            fs::makedir(self::get_path());
            self::$fpLock = fopen(self::get_path().'.lock', "w");
            flock(self::$fpLock, LOCK_EX);
            return file_exists(self::get_path().'/data') ? self::uncompress(file_get_contents(self::get_path().'/data')) : '';
        }
    }

    /**
     * Prend le verrou de la session (gestionnaires « db » et « memcached »).
     *
     * Deux requêtes d'une même session se suivent : la seconde attend la fin de la
     * première, comme avec le gestionnaire natif de PHP. Passé _PLOOPI_SESSION_LOCKTIME
     * secondes (60 par défaut), la session est lue sans verrou et n'est plus écrite par cette requête :
     * mieux vaut perdre ses propres écritures que d'écraser celles de la requête qui
     * tient le verrou (jetons anti-CSRF, contextes déposés par un écran).
     *
     * @param string $strNom nom du verrou
     */
    private static function _verrouiller($strNom)
    {
        // Identifiant régénéré (session_regenerate_id) : le verrou de l'ancien est rendu
        if (!is_null(self::$strLock) && self::$strLock != $strNom) self::_deverrouiller();
        if (self::$strLock === $strNom) return;

        $intAttente = self::_attente();
        $intFin = time() + $intAttente;

        if (self::$booUseDb)
        {
            do {
                $rs = self::$objDb->query("SELECT GET_LOCK('".self::$objDb->addslashes($strNom)."', ".max(1, min(10, $intFin - time())).") AS verrou");
                $row = $rs ? self::$objDb->fetchrow($rs) : false;
                if ($row && $row['verrou'] == 1) { self::$strLock = $strNom; return; }
            } while (time() < $intFin);
        }
        else
        {
            // Le verrou expire seul si le processus meurt sans le rendre
            do {
                if (self::$objMc->add($strNom, 1, max(120, $intAttente * 2))) { self::$strLock = $strNom; return; }
                // Serveur injoignable : inutile d'attendre, add() échouerait toujours
                if (self::$objMc->getResultCode() != \Memcached::RES_NOTSTORED) break;
                usleep(50000);
            } while (time() < $intFin);
        }

        self::$booLectureSeule = true;
        error::syslog(LOG_WARNING, 'Session : verrou non obtenu, la session est lue sans être écrite par cette requête');
    }

    /**
     * Rend le verrou de la session (gestionnaires « db » et « memcached »)
     */
    private static function _deverrouiller()
    {
        if (is_null(self::$strLock)) return;

        if (self::$booUseDb) self::$objDb->query("SELECT RELEASE_LOCK('".self::$objDb->addslashes(self::$strLock)."')");
        elseif (self::$booUseMc) self::$objMc->delete(self::$strLock);

        self::$strLock = null;
    }

    /**
     * Ecriture de la session
     *
     * @param string $id identifiant de la session
     * @param string $data données de la session
     *
     * @return boolean true
     */

    public static function write($id, $data)
    {
        if (self::$booUseDb)
        {
            if (!self::$booLectureSeule) self::$objDb->query("REPLACE INTO `ploopi_session` VALUES ('".self::$objDb->addslashes($id)."', '".self::$objDb->addslashes(time())."', '".self::$objDb->addslashes(self::compress($data))."')");
            self::_deverrouiller();
        }
        elseif (self::$booUseMc)
        {
            if (!self::$booLectureSeule) self::$objMc->set("session_{$id}", $data, _PLOOPI_SESSIONTIME);
            self::_deverrouiller();
        }
        else
        {
            fs::makedir(self::get_path());
            fwrite($resHandle = fopen(self::get_path().'/data', 'wb'), self::compress($data));
            fclose($resHandle);
            self::_unlockfile();
        }

        return true;
    }

    /**
     * Rend le verrou du gestionnaire « file »
     */
    private static function _unlockfile()
    {
        if (!is_resource(self::$fpLock)) return;

        flock(self::$fpLock, LOCK_UN);
        fclose(self::$fpLock);
        self::$fpLock = null;
    }

    /**
     * Suppression de la session
     *
     * @param string $id identifiant de la session
     *
     * @return boolean true
     */

    public static function destroy($id)
    {
        if (self::$booUseDb)
        {
            self::$objDb->query("DELETE FROM `ploopi_serializedvar` WHERE `id_session` = '".self::$objDb->addslashes($id)."'");
            self::$objDb->query("DELETE FROM `ploopi_session` WHERE `id` = '".self::$objDb->addslashes($id)."'");
            self::_deverrouiller();
        }
        elseif (self::$booUseMc)
        {
            self::$objMc->delete("session_{$id}");
            self::_deverrouiller();
        }
        else
        {
            // $id et non session_id() : PHP détruit aussi l'ancien identifiant d'une session régénérée
            $strPath = self::get_basepath().'/'.basename($id);
            fs::deletedir($strPath);
            self::_unlockfile();
            if (is_file($strPath.'.lock')) @unlink($strPath.'.lock');
        }

        return true;
    }

    /**
     * Suppression des sessions périmées (Garbage collector)
     *
     * @param int $max durée d'une session en secondes
     *
     * @return boolean true
     */

    public static function gc($max)
    {
        if (self::$booUseDb)
        {
            // Delete serialized vars
            self::$objDb->query("DELETE `ploopi_serializedvar` FROM  `ploopi_session`, `ploopi_serializedvar` WHERE `ploopi_session`.`access` < '".self::$objDb->addslashes((time() - $max))."' AND  `ploopi_session`.`id` =  `ploopi_serializedvar`.`id_session`");
            // Delete session vars
            self::$objDb->query("DELETE `ploopi_session` FROM  `ploopi_session` WHERE `ploopi_session`.`access` < '".self::$objDb->addslashes((time() - $max))."'");
        }
        elseif (self::$booUseMc)
        {
        }
        else
        {
            self::gc_files($max);
        }

        return true;
    }


    /**
     * Purge le dossier des sessions (_PLOOPI_PATHDATA/session).
     *
     * Il contient, par session : un dossier (données du gestionnaire « file », variables
     * sérialisées « sv » de serializedvar) et, pour le gestionnaire « file », un fichier
     * de verrou « <id>.lock ». Les variables sérialisées y sont rangées aussi sous le
     * gestionnaire « php », dont le ramasse-miettes ignore ce dossier : loader::boot()
     * appelle alors cette purge de temps à autre.
     *
     * @param int $max durée d'une session en secondes
     */
    public static function gc_files($max)
    {
        $strBase = self::get_basepath();
        if (!is_dir($strBase) || !($resFolder = opendir($strBase))) return;

        $intDeletetime = time() - $max;

        // Dossier sans données de session (variables sérialisées seules) : rien ne le rajeunit,
        // il est gardé la durée maximale d'une session
        $intMaxSv = max($max, defined('_PLOOPI_SESSION_MAXLIFETIME') ? (int) _PLOOPI_SESSION_MAXLIFETIME : 0, 86400);

        while (($strEntree = readdir($resFolder)) !== false)
        {
            if (in_array($strEntree, array('.', '..'))) continue;

            $strChemin = $strBase.'/'.$strEntree;

            if (is_dir($strChemin))
            {
                $strSessionData = $strChemin.'/data';
                if (is_file($strSessionData)) $booPerime = filemtime($strSessionData) < $intDeletetime;
                else $booPerime = max((int) @filemtime($strChemin), (int) @filemtime($strChemin.'/sv')) < time() - $intMaxSv;

                if ($booPerime)
                {
                    fs::deletedir($strChemin);
                    if (is_file($strChemin.'.lock')) @unlink($strChemin.'.lock');
                }
            }
            // Verrou orphelin : sa session a déjà été supprimée
            elseif (substr($strEntree, -5) == '.lock' && !is_dir(substr($strChemin, 0, -5)) && filemtime($strChemin) < $intDeletetime) @unlink($strChemin);
        }

        closedir($resFolder);
    }

    /**
     * Referme la session avant la fin de la requête, pour rendre son verrou.
     *
     * Tant que la session est ouverte, les autres requêtes de la même session attendent :
     * un téléchargement ou un export long fige alors toutes les pages de l'utilisateur.
     * Après l'appel, $_SESSION reste lisible. Ce qui y est écrit ensuite est reporté dans
     * la session enregistrée à la fin de la requête (self::flush()), le temps d'une
     * réouverture brève : par self::set() / self::del(), ou, à défaut, par comparaison de
     * $_SESSION avec son état à la libération. Ce report n'est plus possible une fois les
     * en-têtes HTTP envoyés (envoi d'un fichier en cours).
     *
     * @return boolean true si la session a été refermée par cet appel
     */
    public static function release()
    {
        if (php_sapi_name() == 'cli' || session_status() !== PHP_SESSION_ACTIVE) return false;

        // La session enregistrée garde son contexte, le script continue dans celui de la requête
        $arrContexte = context::restore();
        session_write_close();
        context::resume($arrContexte);

        self::$booLiberee = true;
        self::$arrInstantane = $_SESSION;
        self::$arrFile = array();

        // exit() dans un module, erreur fatale : system::kill() n'est pas appelée
        if (!self::$booShutdown)
        {
            register_shutdown_function(array(__CLASS__, 'flush'));
            self::$booShutdown = true;
        }

        return true;
    }

    /**
     * Indique si la session a été refermée avant la fin de la requête
     *
     * @return boolean
     */
    public static function released() { return self::$booLiberee; }

    /**
     * Un module déclare, par la constante _<MODULE>_SESSION (vraie) de son
     * include/global.php, qu'il n'écrit en session que par self::set(), self::del() et
     * self::setvar(), et que ses requêtes peuvent s'exécuter en même temps pour une même
     * session. Le socle rend alors le verrou de session avant d'exécuter ses écrans et ses
     * opérations (self::releasefor()).
     *
     * @param string $strModuleType type de module
     * @return boolean
     */
    public static function moduleready($strModuleType)
    {
        if (!is_string($strModuleType) || !preg_match('/^[a-z0-9_]+$/', $strModuleType)) return false;

        $strConstante = '_'.strtoupper($strModuleType).'_SESSION';

        // La constante vient du global.php du module, que module::init() n'a pas encore chargé
        if (!defined($strConstante) && !defined("_PLOOPI_INITMODULE_{$strModuleType}") && file_exists($strFichier = "./modules/{$strModuleType}/include/global.php")) include_once $strFichier;

        return defined($strConstante) && constant($strConstante) === true;
    }

    /**
     * Rend le verrou de session avant d'exécuter le code d'un module qui s'est déclaré prêt
     * (self::moduleready()). Sans effet pour un autre module, ou si _PLOOPI_SESSION_RELEASE
     * vaut false dans config/config.php.
     *
     * @param string $strModuleType type de module
     * @return boolean true si la session a été refermée par cet appel
     */
    public static function releasefor($strModuleType)
    {
        if (defined('_PLOOPI_SESSION_RELEASE') && !_PLOOPI_SESSION_RELEASE) return false;

        return self::moduleready($strModuleType) && self::release();
    }

    /**
     * Normalise un chemin de $_SESSION : liste de clés, de la racine à la valeur
     *
     * @param mixed $mixChemin clé de premier niveau, ou tableau de clés
     * @return array|null liste de clés (chaînes ou entiers), null si une clé n'est pas scalaire
     */
    private static function _chemin($mixChemin)
    {
        $arrChemin = is_array($mixChemin) ? array_values($mixChemin) : array($mixChemin);

        if (empty($arrChemin)) return null;

        foreach ($arrChemin as $intRang => $mixCle)
        {
            // Mêmes conversions qu'une clé de tableau PHP
            if (is_null($mixCle)) $arrChemin[$intRang] = '';
            elseif (is_bool($mixCle) || is_float($mixCle)) $arrChemin[$intRang] = (int) $mixCle;
            elseif (!is_string($mixCle) && !is_int($mixCle)) return null;
        }

        return $arrChemin;
    }

    /**
     * Applique une écriture à un tableau
     *
     * @param array $arrCible tableau modifié ($_SESSION ou une copie)
     * @param array $arrChemin liste de clés
     * @param mixed $mixValeur valeur à ranger
     * @param boolean $booSuppression true pour supprimer la clé
     */
    private static function _appliquer(&$arrCible, $arrChemin, $mixValeur, $booSuppression)
    {
        $mixNoeud = &$arrCible;
        $strDerniere = array_pop($arrChemin);

        foreach ($arrChemin as $mixCle)
        {
            if (!isset($mixNoeud[$mixCle]) || !is_array($mixNoeud[$mixCle]))
            {
                // Rien à supprimer sous une branche absente
                if ($booSuppression) return;
                $mixNoeud[$mixCle] = array();
            }
            $mixNoeud = &$mixNoeud[$mixCle];
        }

        if ($booSuppression) unset($mixNoeud[$strDerniere]);
        else $mixNoeud[$strDerniere] = $mixValeur;
    }

    /**
     * Lit une valeur de la session
     *
     * @param mixed $mixChemin clé de premier niveau, ou tableau de clés : array('doc', $intModuleId, 'dossier')
     * @param mixed $mixDefaut valeur rendue si le chemin n'existe pas
     * @return mixed
     */
    public static function get($mixChemin, $mixDefaut = null)
    {
        if (is_null($arrChemin = self::_chemin($mixChemin)) || !isset($_SESSION)) return $mixDefaut;

        $mixNoeud = $_SESSION;

        foreach ($arrChemin as $mixCle)
        {
            if (!is_array($mixNoeud) || !array_key_exists($mixCle, $mixNoeud)) return $mixDefaut;
            $mixNoeud = $mixNoeud[$mixCle];
        }

        return $mixNoeud;
    }

    /**
     * Écrit une valeur en session.
     *
     * Seule voie d'écriture d'un module déclaré prêt (self::moduleready()) : l'écriture
     * vaut que la session soit ouverte ou déjà refermée (self::release()). Dans le second
     * cas elle est reportée à la fin de la requête dans la session enregistrée, sans
     * toucher à ce qu'une autre requête y a écrit ailleurs entre-temps. La valeur est
     * rangée en un bloc : choisir le chemin de ce qui doit rester cohérent (un filtre
     * entier plutôt que chacun de ses champs).
     *
     * @param mixed $mixChemin clé de premier niveau, ou tableau de clés : array('doc', $intModuleId, 'dossier')
     * @param mixed $mixValeur valeur à ranger
     * @return boolean false si le chemin est invalide
     */
    public static function set($mixChemin, $mixValeur)
    {
        if (is_null($arrChemin = self::_chemin($mixChemin))) return false;

        if (!isset($_SESSION) || !is_array($_SESSION)) $_SESSION = array();

        self::_appliquer($_SESSION, $arrChemin, $mixValeur, false);

        if (self::$booLiberee && session_status() !== PHP_SESSION_ACTIVE)
        {
            self::_appliquer(self::$arrInstantane, $arrChemin, $mixValeur, false);
            self::$arrFile[] = array($arrChemin, $mixValeur, false);
        }

        return true;
    }

    /**
     * Range dans $_SESSION une valeur de travail de la requête, relue à chaque requête
     * (liste de droits recalculée, par exemple) : lisible comme le reste de la session,
     * elle n'est pas reportée dans la session enregistrée une fois celle-ci refermée, et
     * ne la fait donc pas rouvrir.
     *
     * @param mixed $mixChemin clé de premier niveau, ou tableau de clés
     * @param mixed $mixValeur valeur à ranger
     * @return boolean false si le chemin est invalide
     */
    public static function local($mixChemin, $mixValeur)
    {
        if (is_null($arrChemin = self::_chemin($mixChemin))) return false;

        if (!isset($_SESSION) || !is_array($_SESSION)) $_SESSION = array();

        self::_appliquer($_SESSION, $arrChemin, $mixValeur, false);

        if (self::$booLiberee && session_status() !== PHP_SESSION_ACTIVE) self::_appliquer(self::$arrInstantane, $arrChemin, $mixValeur, false);

        return true;
    }

    /**
     * Supprime une valeur de la session (cf. self::set())
     *
     * @param mixed $mixChemin clé de premier niveau, ou tableau de clés
     * @return boolean false si le chemin est invalide
     */
    public static function del($mixChemin)
    {
        if (is_null($arrChemin = self::_chemin($mixChemin))) return false;

        if (!isset($_SESSION) || !is_array($_SESSION)) return true;

        self::_appliquer($_SESSION, $arrChemin, null, true);

        if (self::$booLiberee && session_status() !== PHP_SESSION_ACTIVE)
        {
            self::_appliquer(self::$arrInstantane, $arrChemin, null, true);
            self::$arrFile[] = array($arrChemin, null, true);
        }

        return true;
    }

    /**
     * Écritures qui séparent deux états de la session : ce qu'il faut appliquer à
     * $arrAvant pour obtenir $arrApres. Une branche inchangée n'est pas parcourue (les
     * tableaux de PHP sont partagés tant qu'ils ne sont pas modifiés).
     *
     * @param array $arrAvant état de départ
     * @param array $arrApres état d'arrivée
     * @param array $arrChemin chemin des deux tableaux
     * @param array $arrEcritures écritures trouvées : tableaux (chemin, valeur, suppression)
     */
    private static function _ecarts($arrAvant, $arrApres, $arrChemin, &$arrEcritures)
    {
        if ($arrAvant === $arrApres) return;

        foreach ($arrApres as $mixCle => $mixValeur)
        {
            $arrCle = array_merge($arrChemin, array($mixCle));

            if (!array_key_exists($mixCle, $arrAvant)) $arrEcritures[] = array($arrCle, $mixValeur, false);
            elseif ($arrAvant[$mixCle] !== $mixValeur)
            {
                if (is_array($mixValeur) && is_array($arrAvant[$mixCle])) self::_ecarts($arrAvant[$mixCle], $mixValeur, $arrCle, $arrEcritures);
                elseif (!is_object($mixValeur) || !is_object($arrAvant[$mixCle]) || serialize($mixValeur) !== serialize($arrAvant[$mixCle])) $arrEcritures[] = array($arrCle, $mixValeur, false);
            }
        }

        foreach ($arrAvant as $mixCle => $mixValeur)
        {
            if (!array_key_exists($mixCle, $arrApres)) $arrEcritures[] = array(array_merge($arrChemin, array($mixCle)), null, true);
        }
    }

    /**
     * Fin de requête d'une session refermée avant terme : reporte dans la session
     * enregistrée ce qui a été écrit depuis self::release().
     *
     * Les écritures de self::set() / self::del() sont rejouées telles quelles. Une écriture
     * directe ($_SESSION[…] = …) est retrouvée par comparaison avec l'état à la libération
     * et reportée feuille par feuille ; le journal la signale, c'est du code à passer par
     * self::set(). La session n'est rouverte que s'il y a quelque chose à écrire, et
     * seulement le temps de l'écrire.
     *
     * @return boolean true si la session a été rouverte et complétée
     */
    public static function flush()
    {
        if (!self::$booLiberee || session_status() === PHP_SESSION_ACTIVE || !isset($_SESSION) || !is_array($_SESSION)) return false;

        $arrDirectes = array();
        self::_ecarts(self::$arrInstantane, $_SESSION, array(), $arrDirectes);

        $arrEcritures = array_merge(self::$arrFile, $arrDirectes);

        self::$arrFile = array();
        self::$arrInstantane = $_SESSION;

        if (empty($arrEcritures)) return false;

        $funcChemins = function($arrListe) {
            $arrChemins = array();
            foreach (array_slice($arrListe, 0, 5) as $arrEcriture) $arrChemins[] = substr(preg_replace('/[\x00-\x1F\x7F]+/', ' ', implode('/', $arrEcriture[0])), 0, 80);
            return implode(', ', $arrChemins).(sizeof($arrListe) > 5 ? '…' : '');
        };

        if (!empty($arrDirectes)) error::syslog(LOG_INFO, 'Session : écriture directe après session::release(), à passer par session::set() ('.$funcChemins($arrDirectes).')');

        if (headers_sent())
        {
            error::syslog(LOG_WARNING, 'Session : écriture perdue, faite après session::release() et l\'envoi des en-têtes ('.$funcChemins($arrEcritures).')');
            return false;
        }

        $arrMemoire = $_SESSION;
        $strId = session_id();
        $strJeton = isset($_SESSION['ploopi']['token']) ? (string) $_SESSION['ploopi']['token'] : '';
        $booEcrit = false;

        if (@session_start())
        {
            /**
             * La session a pu être fermée entre-temps (déconnexion dans un autre onglet,
             * expiration) : rien n'est écrit dans une session qui n'est plus celle de la
             * requête. Son jeton, tiré à chaque connexion et déconnexion, la désigne.
             */
            if (session_id() === $strId && (isset($_SESSION['ploopi']['token']) ? (string) $_SESSION['ploopi']['token'] : '') === $strJeton)
            {
                foreach ($arrEcritures as $arrEcriture) self::_appliquer($_SESSION, $arrEcriture[0], $arrEcriture[1], $arrEcriture[2]);
                $booEcrit = true;
            }

            session_write_close();
        }

        if (!$booEcrit) error::syslog(LOG_INFO, 'Session : écriture abandonnée, la session a changé depuis session::release()');

        // Le script, s'il continue, garde le contexte et l'état de sa requête
        $_SESSION = $arrMemoire;

        return $booEcrit;
    }

    /**
     * Réinitialise la session
     */

    public static function reset()
    {
        $ua_info = [];

        try {
            $ua_info = parse_user_agent();
        }
        catch(\Exception $e) { }

        // Suppression des données de la session active
        // Regénération d'un ID (sauf requête servie sans session : robots.txt, flux…)
        if (session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);

        $_SESSION = array('ploopi' => array(
            'login' => '',
            'password' => '',
            'userid' => '',
            'workspaceid' => '',
            'webworkspaceid' => '',
            'adminlevel' => 0,

            'updateprofile' => false,

            'connected' => false,
            'loginerror' => false,
            'paramloaded' => false,
            'mode' => '',

            'remote_ip' => ip::get(),
            'remote_browser' => empty($ua_info) ? '' : $ua_info['browser'].' '.$ua_info['version'],
            'remote_system' => empty($ua_info) ? '' : $ua_info['platform'],

            'host' => $_SERVER['HTTP_HOST'],
            'env' => '',

            'workspaces' => array(),
            'modules' => array(),
            'moduletypes' => array(),
            'allworkspaces' => '',

            'hosts' =>
                array(
                    'frontoffice' => array(),
                    'backoffice' => array()
                ),

            'starttime' => time(),
            'lastrequesttime' => time(),

            'moduleid' => '',
            'mainmenu' => '',
            'action' => 'public',
            'moduletype' => '',
            'moduletypeid' => '',
            'modulelabel' => '',

            'backoffice' =>
                array(
                    'moduleid' => '',
                    'workspaceid' => ''
                ),

            'frontoffice' =>
                array(
                    'moduleid' => '',
                    'workspaceid' => ''
                ),

            'template_name' =>  '',
            'template_path' =>  '',
            'template_palette' => '',

            'newtickets'    => 0,

            'fingerprint'   => _PLOOPI_FINGERPRINT,

            'timezone'      => timezone_name_get(date_timezone_get($objDatetime =  date_create())),

            'msgcode'       => 0,
            'errorcode'     => 0,
            'token'         => '',
            'tokens'        => array()
        ));
    }

    /**
     * Met à jour les données et vérifie la validité de la session
     */

    public static function update()
    {
        if (!isset($_SESSION['ploopi']['fingerprint']) || $_SESSION['ploopi']['fingerprint'] != _PLOOPI_FINGERPRINT) // problème d'empreinte, session invalide
        {
            error::syslog(LOG_INFO, 'Empreinte invalide');
            system::logout(_PLOOPI_ERROR_SESSIONINVALID);
        }

        $intNow = time();
        if (empty($_SESSION['ploopi']['lastrequesttime'])) $_SESSION['ploopi']['lastrequesttime'] = $intNow;

        $diff = $intNow - $_SESSION['ploopi']['lastrequesttime'];

        // Si la durée de sessoin est expirée et que l'on est connecté, on vide la session et on retourne à la page de login
        // Durée absolue : une session entretenue sans cesse finit aussi par expirer
        $intMax = defined('_PLOOPI_SESSION_MAXLIFETIME') ? (int) _PLOOPI_SESSION_MAXLIFETIME : 43200;
        if ($intMax > 0 && !empty($_SESSION['ploopi']['connected']) && !empty($_SESSION['ploopi']['starttime']) && $intNow - $_SESSION['ploopi']['starttime'] > $intMax) $diff = PHP_INT_MAX;

        if ($diff > _PLOOPI_SESSIONTIME && _PLOOPI_SESSIONTIME != '' && _PLOOPI_SESSIONTIME != 0 && !empty($_SESSION['ploopi']['connected']))
        {
            error::syslog(LOG_INFO, 'Session expirée');
            system::logout(_PLOOPI_ERROR_SESSIONEXPIRE);
        }
        else // Sinon on met simplement à jour la date/heure de la dernière requête + IP
        {
            /**
             * La date de la dernière requête n'est réécrite qu'au-delà d'un pas (une minute
             * pour une session d'une heure) : écrite à chaque requête, elle suffisait à
             * modifier la session à chaque seconde, donc à la réenregistrer. L'inactivité se
             * mesure depuis la dernière date écrite : une session peut expirer un pas plus
             * tôt que _PLOOPI_SESSIONTIME, jamais plus tard.
             */
            if ($diff >= self::lastrequeststep() || $diff < 0) $_SESSION['ploopi']['lastrequesttime'] = $intNow;

            // Affectée seulement si elle change : la session reste identique d'une requête à l'autre
            $arrIp = ip::get();
            if (!isset($_SESSION['ploopi']['remote_ip']) || $_SESSION['ploopi']['remote_ip'] !== $arrIp) $_SESSION['ploopi']['remote_ip'] = $arrIp;
        }
    }

    /**
     * Pas d'écriture de la date de la dernière requête, en secondes : un vingtième de
     * _PLOOPI_SESSIONTIME, une minute au plus (aucun pas pour une session de moins de 20 s).
     *
     * @return int
     */
    public static function lastrequeststep()
    {
        return max(0, min(60, intdiv((int) _PLOOPI_SESSIONTIME, 20)));
    }



    /**
     * Vérifie si un drapeau a été posé et met à jour le drapeau
     *
     * @param string $var type de drapeau
     * @param string $value valeur à tester
     *
     * @return bool
     */

    public static function setflag($var, $value)
    {
        if (!isset($_SESSION['flags'][$var][$value]))
        {
            self::set(array('flags', $var, $value), 1);
            return true;
        }
        else return false;
    }


    /**
     * Lit une variable de module en session
     *
     * @param string $strVarName nom de la variable à lire
     * @param int $intModuleId identifiant du module (optionnel, le module courant si non défini)
     * @param integer $intWorkspaceId Identifiant de l'espace de travail (optionnel, l'espace courant si non défini)
     *
     * @return mixed valeur de la variable
     */

    public static function getvar($strVarName, $intModuleId = null, $intWorkspaceId = null)
    {
        if (is_null($intModuleId)) $intModuleId = $_SESSION['ploopi']['moduleid'];
        if (is_null($intWorkspaceId)) $intWorkspaceId = $_SESSION['ploopi']['workspaceid'];

        if (!empty($_SESSION['ploopi']['modules'][$intModuleId]['moduletype']))
        {
            $strModuleType = $_SESSION['ploopi']['modules'][$intModuleId]['moduletype'];

            return isset($_SESSION['ploopi'][$strModuleType][$intModuleId][$intWorkspaceId][$strVarName]) ? $_SESSION['ploopi'][$strModuleType][$intModuleId][$intWorkspaceId][$strVarName] : null;
        }

        return null;
    }

    /**
     * Enregistre une variable de module en session
     *
     * @param string $strVarName nom de la variable
     * @param mixed $mixVar contenu de la variable
     * @param integer $intModuleId Identifiant du module (optionnel, le module courant si non défini)
     * @param integer $intWorkspaceId Identifiant de l'espace de travail (optionnel, l'espace courant si non défini)
     */
    public static function setvar($strVarName, $mixVar = null, $intModuleId = null, $intWorkspaceId = null)
    {
        if (is_null($intModuleId)) $intModuleId = $_SESSION['ploopi']['moduleid'];
        if (is_null($intWorkspaceId)) $intWorkspaceId = $_SESSION['ploopi']['workspaceid'];

        if (!empty($_SESSION['ploopi']['modules'][$intModuleId]['moduletype']))
        {
            $strModuleType = $_SESSION['ploopi']['modules'][$intModuleId]['moduletype'];

            self::set(array('ploopi', $strModuleType, $intModuleId, $intWorkspaceId, $strVarName), $mixVar);
        }
    }
}
