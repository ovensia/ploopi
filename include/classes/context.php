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
 * Contexte de la requête : espace, instance de module, action.
 *
 * Le contexte d'une requête du backoffice vient de son URL (ploopi_env, posé par
 * crypt::urlencode / queryencode). Il est rangé dans $_SESSION['ploopi'] (moduleid,
 * workspaceid, action, moduletype…), où le lisent le socle et les modules.
 *
 * Seule une page (admin.php, index.php) fixe le contexte de la session, celui que
 * retrouve une requête sans ploopi_env. Un appel AJAX, une fenêtre ou une opération
 * (admin-light.php, index-light.php, index-quick.php, webservice.php, backend.php)
 * travaille dans le contexte de son URL sans changer celui de la session : l'instance de
 * module qu'il a ouverte est oubliée à la fin de la requête. Deux onglets ouverts sur deux
 * modules ne se marchent plus dessus, et ces requêtes ne modifient plus la session.
 *
 * Lecture : context::moduleid(), context::workspaceid()… équivalents des clés de
 * $_SESSION['ploopi'], qui restent alimentées.
 *
 * @package ploopi
 * @subpackage session
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

abstract class context
{
    /**
     * Clés de $_SESSION['ploopi'] propres à l'instance de module ouverte par la requête
     *
     * @var array
     */
    private static $arrCles = array('moduleid', 'action', 'moduletype', 'moduletypeid', 'modulelabel', 'env');

    /**
     * Contexte de la session au début d'une requête qui ne doit pas le changer, null sinon
     *
     * @var array
     */
    private static $arrSession = null;

    /**
     * La requête travaille dans un espace imposé par le socle (self::impose())
     *
     * @var boolean
     */
    private static $booImpose = false;

    /**
     * Gestionnaire de fin de script déjà enregistré
     *
     * @var boolean
     */
    private static $booShutdown = false;

    /**
     * Lit une clé du contexte courant
     *
     * @param string $strCle clé de $_SESSION['ploopi']
     * @param mixed $mixDefaut valeur rendue si la clé est absente
     * @return mixed
     */
    public static function get($strCle, $mixDefaut = '')
    {
        return isset($_SESSION['ploopi'][$strCle]) ? $_SESSION['ploopi'][$strCle] : $mixDefaut;
    }

    /** @return int identifiant de l'instance de module courante, 0 si aucune */
    public static function moduleid() { return (int) self::get('moduleid', 0); }

    /** @return int identifiant de l'espace de travail courant, 0 si aucun */
    public static function workspaceid() { return (int) self::get('workspaceid', 0); }

    /** @return int identifiant de l'utilisateur connecté, 0 pour un visiteur */
    public static function userid() { return (int) self::get('userid', 0); }

    /** @return string type du module courant (« news2 », « doc »…) */
    public static function moduletype() { return (string) self::get('moduletype'); }

    /** @return string « public » ou « admin » */
    public static function action() { return (string) self::get('action', 'public'); }

    /** @return string « backoffice » ou « frontoffice » */
    public static function mode() { return (string) self::get('mode'); }

    /** @return string script servi (« admin », « admin-light », « quick »…) */
    public static function script() { return loader::get_script(); }

    /**
     * Indique si le script servi fixe le contexte de la session
     *
     * @param string $strScript script servi
     * @return boolean
     */
    public static function persistent($strScript)
    {
        return in_array($strScript, array('index', 'admin'), true);
    }

    /**
     * Début de requête : retient le contexte de la session, que la requête ne changera pas.
     * Sans effet pour une page (admin.php, index.php).
     *
     * @param string $strScript script servi
     */
    public static function begin($strScript)
    {
        if (php_sapi_name() == 'cli' || self::persistent($strScript) || !isset($_SESSION['ploopi']) || !is_array($_SESSION['ploopi'])) return;

        self::$arrSession = self::_lire() + array('_reperes' => self::_reperes());

        // exit() dans un module, erreur fatale : la session est écrite par PHP après les
        // gestionnaires de fin de script
        if (!self::$booShutdown)
        {
            register_shutdown_function(array(__CLASS__, 'restore'));
            self::$booShutdown = true;
        }
    }

    /**
     * Le socle va placer la requête dans l'espace par défaut du domaine (backend.php,
     * webservice.php sans identification : loader::startlight()). Le mode et l'espace de la
     * session sont alors remis eux aussi en fin de requête : ce contexte ne vaut que pour elle.
     *
     * À appeler avant de changer le mode et l'espace.
     */
    public static function impose()
    {
        if (is_null(self::$arrSession)) return;

        self::$booImpose = true;
        self::$arrSession = self::_lire() + array('_reperes' => self::_reperes());
    }

    /**
     * Clés remises en fin de requête : celles de l'instance de module, plus le mode et
     * l'espace quand le socle les a imposés
     *
     * @return array
     */
    private static function _cles()
    {
        return self::$booImpose ? array_merge(self::$arrCles, array('mode', 'workspaceid')) : self::$arrCles;
    }

    /**
     * Avant l'écriture de la session : y remet le contexte retenu par self::begin().
     *
     * Rien n'est remis si la requête a changé autre chose que l'instance de module :
     * identité (connexion, déconnexion), mode, menu ou espace de travail. Ces changements
     * rechargent les paramètres des modules en session et restent acquis, comme auparavant.
     * Un mode et un espace imposés par le socle (self::impose()) ne comptent pas : ils sont remis.
     *
     * @return array|null contexte de la requête, à rendre à self::resume() si le script continue
     */
    public static function restore()
    {
        if (is_null(self::$arrSession) || session_status() !== PHP_SESSION_ACTIVE || !isset($_SESSION['ploopi']) || !is_array($_SESSION['ploopi'])) return null;

        if (self::$arrSession['_reperes'] !== self::_reperes()) { self::$arrSession = null; return null; }

        $arrRequete = self::_lire();

        self::_ecrire(self::$arrSession);

        return $arrRequete;
    }

    /**
     * Après l'écriture de la session, quand le script continue (session::release()) : remet
     * en mémoire le contexte de la requête.
     *
     * @param array|null $arrRequete valeur rendue par self::restore()
     */
    public static function resume($arrRequete)
    {
        if (is_array($arrRequete)) self::_ecrire($arrRequete);
    }

    /**
     * Ce qui, changé par la requête, interdit de remettre le contexte de la session
     *
     * @return array
     */
    private static function _reperes()
    {
        return array(
            session_id(),
            (string) self::get('userid'),
            self::$booImpose ? '' : (string) self::get('mode'),
            (string) self::get('mainmenu'),
            self::$booImpose ? '' : (string) self::get('workspaceid'),
            isset($_SESSION['ploopi']['backoffice']['workspaceid']) ? (string) $_SESSION['ploopi']['backoffice']['workspaceid'] : '',
            isset($_SESSION['ploopi']['frontoffice']['workspaceid']) ? (string) $_SESSION['ploopi']['frontoffice']['workspaceid'] : '',
            (string) self::get('token')
        );
    }

    /**
     * Lit les clés du contexte dans $_SESSION
     *
     * @return array
     */
    private static function _lire()
    {
        $arrContexte = array('_existe' => array());

        foreach (self::_cles() as $strCle)
        {
            $arrContexte['_existe'][$strCle] = array_key_exists($strCle, $_SESSION['ploopi']);
            $arrContexte[$strCle] = $arrContexte['_existe'][$strCle] ? $_SESSION['ploopi'][$strCle] : null;
        }

        foreach (array('backoffice', 'frontoffice') as $strMode)
        {
            $arrContexte['_existe'][$strMode] = isset($_SESSION['ploopi'][$strMode]) && is_array($_SESSION['ploopi'][$strMode]) && array_key_exists('moduleid', $_SESSION['ploopi'][$strMode]);
            $arrContexte[$strMode] = $arrContexte['_existe'][$strMode] ? $_SESSION['ploopi'][$strMode]['moduleid'] : null;
        }

        return $arrContexte;
    }

    /**
     * Écrit les clés du contexte dans $_SESSION, dans l'ordre où elles s'y trouvent déjà
     *
     * @param array $arrContexte valeur rendue par self::_lire()
     */
    private static function _ecrire($arrContexte)
    {
        foreach (self::_cles() as $strCle)
        {
            if ($arrContexte['_existe'][$strCle]) $_SESSION['ploopi'][$strCle] = $arrContexte[$strCle];
            else unset($_SESSION['ploopi'][$strCle]);
        }

        foreach (array('backoffice', 'frontoffice') as $strMode)
        {
            if ($arrContexte['_existe'][$strMode]) $_SESSION['ploopi'][$strMode]['moduleid'] = $arrContexte[$strMode];
            elseif (isset($_SESSION['ploopi'][$strMode]) && is_array($_SESSION['ploopi'][$strMode])) unset($_SESSION['ploopi'][$strMode]['moduleid']);
        }
    }
}
