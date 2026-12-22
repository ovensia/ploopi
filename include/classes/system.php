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
 * Fonctions de base du coeur de Ploopi
 *
 * @package ploopi
 * @subpackage system
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

abstract class system
{

    /**
     * Adresse publique du site, pour les liens envoyés hors de la page courante
     * (courriels de mot de passe oublié).
     *
     * _PLOOPI_BASEPATH est dérivée de l'entête Host de la requête : n'importe qui peut
     * la choisir. Un lien bâti dessus et envoyé par courriel mènerait le destinataire
     * vers l'hôte de l'attaquant, avec le code de confirmation. On retient donc, dans
     * l'ordre :
     * - _PLOOPI_PUBLIC_URL, renseignée par l'assistant d'installation ;
     * - à défaut, _PLOOPI_BASEPATH si l'hôte de la requête figure en clair dans la
     *   liste de domaines d'un espace (les jokers « * » ne valent pas déclaration).
     *
     * @return string|false adresse sans « / » final, false si aucune n'est sûre
     */

    public static function publicurl()
    {
        if (defined('_PLOOPI_PUBLIC_URL') && _PLOOPI_PUBLIC_URL != '') return rtrim(_PLOOPI_PUBLIC_URL, '/');

        if (empty($_SERVER['HTTP_HOST']) || !defined('_PLOOPI_BASEPATH')) return false;

        $arrListes = array();
        $db = db::get();
        $rs = $db->query('SELECT frontoffice_domainlist, backoffice_domainlist FROM ploopi_workspace');
        while ($row = $db->fetchrow($rs)) { $arrListes[] = $row['frontoffice_domainlist']; $arrListes[] = $row['backoffice_domainlist']; }

        return self::trustedhost($_SERVER['HTTP_HOST'], $arrListes) ? rtrim(_PLOOPI_BASEPATH, '/') : false;
    }

    /**
     * Indique si un hôte est déclaré en clair dans des listes de domaines d'espaces.
     *
     * @param string $strHote hôte de la requête, port éventuel compris
     * @param array $arrListes listes de domaines (séparateurs : espaces, virgules, points-virgules)
     * @return boolean true si l'hôte y figure, joker exclu
     */

    public static function trustedhost($strHote, $arrListes)
    {
        $strHote = strtolower(preg_replace('@:\d+$@', '', trim((string)$strHote)));
        if ($strHote === '') return false;

        foreach($arrListes as $strListe)
        {
            foreach(preg_split('/[\s,;]+/', (string)$strListe) as $strDomaine)
            {
                $strDomaine = strtolower(preg_replace('@:\d+$@', '', trim($strDomaine)));
                if ($strDomaine === '' || strpos($strDomaine, '*') !== false) continue;
                if ($strDomaine === $strHote) return true;
            }
        }

        return false;
    }

    /**
     * Affiche un message et termine le script courant.
     * Peut envoyer un mail contenant les erreurs rencontrées durant l'exécution du script.
     * Peut vider le buffer en cours.
     * Ferme la session en cours.
     * Ferme la connexion à la base de données (si ouverte).
     *
     * @param mixed $var variable à afficher
     * @param boolean $flush true si la sortie doit être vidée (true par défaut)
     */

    public static function kill($var = null, $flush = true)
    {
        $strHost = (php_sapi_name() != 'cli') ? $_SERVER['HTTP_HOST'] : '';

        if (!empty(error::$level) && error::$level)
        {
            if (defined('_PLOOPI_MAIL_ERRORS') && _PLOOPI_MAIL_ERRORS  && defined('_PLOOPI_SYSMAIL') && _PLOOPI_SYSMAIL != '')
            {
                // Mots de passe, jetons, cookie de session et Authorization masqués
                $funcMasquer = function($arrVar) use (&$funcMasquer) {
                    foreach($arrVar as $strCle => $mixVal)
                    {
                        if (is_array($mixVal)) $arrVar[$strCle] = $funcMasquer($mixVal);
                        elseif (preg_match('/pass|token|secret|cookie|authorization|ploopi_url|ploopi_env|code/i', (string) $strCle)) $arrVar[$strCle] = '***';
                    }
                    return $arrVar;
                };

                mail(
                    _PLOOPI_SYSMAIL,
                    "[".error::$errorlevel[error::$level]."] sur [{$strHost}]",
                    error::$nb." erreur(s) sur ".error::$msg.
                    "\n_SERVER:\n".print_r($funcMasquer($_SERVER), true).
                    "\n_POST:\n".print_r($funcMasquer($_POST), true).
                    "\n_GET:\n".print_r($funcMasquer($_GET), true),
                    "From: ".trim(current(explode(',', _PLOOPI_ADMINMAIL)))
                );
            }

            if (defined('_PLOOPI_LOG_ERRORS') && _PLOOPI_LOG_ERRORS && defined('_PLOOPI_LOG_ERRORS_FILE') && _PLOOPI_LOG_ERRORS_FILE != '')
            {
                file_put_contents(_PLOOPI_LOG_ERRORS_FILE, "=============================================\n".error::$msg, FILE_APPEND);
            }
        }

        if (!is_null($var))
        {
            if (is_string($var)) echo $var;
            else output::print_r($var);
        }

        if (php_sapi_name() != 'cli')
        {
            // Session refermée avant terme : report de ce qui a été écrit depuis
            session::flush();
            // Appel AJAX ou opération : le contexte de la session n'est pas celui de la requête
            context::restore();
            session_write_close();
        }

        if ($flush) while (ob_get_level()>1) ob_end_flush();

        die();
    }


    /**
     * Retourne le nombre de coeurs du serveur apache
     *
     * @return integer Nombre de coeurs
     */

    public static function getnbcore() {
        return intval(shell_exec('cat /proc/cpuinfo | grep processor | wc -l'));
    }


    /**
     * Exécute une commande système
     * Crédit : http://stackoverflow.com/questions/2320608/php-stderr-after-exec/25879953#25879953
     *
     * @param string $cmd commande système à exécuter
     * @param string $stdout sortie stdout
     * @param string $stderr sortie stderr
     *
     * @return integer code de sortie du processus, -1 en cas d'échec
     */

    public static function exec($cmd, &$stdout=null, &$stderr=null) {
        $proc = proc_open($cmd,[
            1 => ['pipe','w'],
            2 => ['pipe','w'],
        ],$pipes);

        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        return proc_close($proc);
    }

    /**
     * Déconnecte l'utilisateur, nettoie la session, initialise le code d'erreur
     *
     * @param int $intErrorCode code d'erreur
     * @param int $intSleep durée d'attente avant la redirection en seconde
     */
    public static function logout($intErrorCode = 0, $intSleep = 1, $booRedirect = true, $arrSession = array())
    {
        global $arrParsedURI;

        // Suppression de l'information de connexion
        $objConnectedUser = new connecteduser();
        if ($objConnectedUser->open(session_id())) $objConnectedUser->delete();

        // Suppression des données de la session active
        // Ecriture (suppression effective)
        // Regénération d'un ID
        // Nouvelle session
        session::reset();
        //session_regenerate_id(true);
        session_write_close();
        session_start();

        // Mise à jour de la session post logout
        $_SESSION['ploopi']['errorcode'] = $intErrorCode;
        $_SESSION['ploopi'] = array_merge($_SESSION['ploopi'], $arrSession);

        // SSO : un refus (aucun espace, compte désactivé…) ne doit pas relancer
        // l'authentification, qui rouvrirait la session puis la refermerait sans fin
        if ($intErrorCode && auth::issso()) $_SESSION['ploopi']['sso'] = auth::deniedcontext();


        // Plus rien à écrire : la session est refermée avant l'attente, qui ne retient pas son verrou
        session::release();

        if ($intSleep > 0) sleep($intSleep);

        // Redirection ?
        if ($booRedirect && isset($_SERVER['HTTP_REFERER']))
        {
            output::redirect($_SERVER['HTTP_REFERER'], false, false);
        }
        else
        {
            output::redirect(basename($arrParsedURI['path']), false);
        }
    }


    /**
     * Renvoie un tableau des templates disponibles (frontoffice ou backoffice)
     *
     * @param string $type au choix entre 'frontoffice' et 'backoffice', par défaut 'frontoffice'
     * @return array tableau des templates disponibles
     */

    public static function getavailabletemplates($type = 'frontoffice')
    {
        $templates = array();
        $basepath = '.'._PLOOPI_SEP.'templates'._PLOOPI_SEP.$type;

        clearstatcache();

        $p = @opendir(realpath($basepath));

        while ($template = @readdir($p))
        {
            $tplpath=realpath($basepath._PLOOPI_SEP.$template);

            if ((substr($template, 0, 1) != '.') && is_dir($tplpath) && file_exists($tplpath._PLOOPI_SEP.'index.tpl')) $templates[] = $template;
            // Déclinaison d'un gabarit de backoffice (skin.ini : extends), cf. skin::resolve()
            elseif ($type == 'backoffice' && substr($template, 0, 1) != '.' && !is_null(skin::resolve($template))) $templates[] = $template;
        }

        closedir($p);

        sort($templates);

        return($templates);
    }

    /**
     * Identifiants d'une chaîne d'ascendance (colonne 'parents' des groupes, espaces,
     * dossiers…) : seuls des entiers sont rendus, quels que soient le séparateur (';' ou ',')
     * et le contenu stocké. À utiliser avant toute interpolation de 'parents' dans du SQL.
     *
     * @param string $strParents chaîne d'ascendance, par exemple '0;1;3'
     * @return array identifiants entiers, dans l'ordre
     */

    public static function parentids($strParents)
    {
        return array_values(array_map('intval', array_filter(preg_split('@[;,]@', (string) $strParents), 'strlen')));
    }

    /**
     * Retourne la liste des espaces affectés par la vue du module (ascendante/descendante/globale/privée/transversale)
     *
     * @param int $moduleid identifiant du module
     * @return string chaine contenant la liste des espaces séparés par une virgule
     */

    public static function viewworkspaces($moduleid = -1)
    {

        if ($_SESSION['ploopi']['workspaceid'] == '') $current_workspaceid = _PLOOPI_SYSTEMGROUP; // HOME PAGE / NO GROUP;
        else $current_workspaceid = $_SESSION['ploopi']['workspaceid'];

        $workspaces = '';

        if ($moduleid == -1) $moduleid = $_SESSION['ploopi']['moduleid']; // get session value if not defined

        switch($_SESSION['ploopi']['modules'][$moduleid]['viewmode'])
        {
            default:
            case _PLOOPI_VIEWMODE_PRIVATE:

                $workspaces = $current_workspaceid;

            break;

            case _PLOOPI_VIEWMODE_DESC:

                $objWorkspace = new workspace();
                $objWorkspace->open($current_workspaceid);
                $workspaces = self::parentids($objWorkspace->fields['parents']);
                $workspaces[] = $current_workspaceid;
                $workspaces = implode(',', $workspaces);

            break;

            case _PLOOPI_VIEWMODE_ASC:

                $objWorkspace = new workspace();
                $objWorkspace->open($current_workspaceid);
                $workspaces = array_keys($objWorkspace->getChildren());
                $workspaces[] = $current_workspaceid;
                $workspaces = implode(',', $workspaces);

            break;

            case _PLOOPI_VIEWMODE_GLOBAL:

                $workspaces = $_SESSION['ploopi']['allworkspaces'];

            break;

            case _PLOOPI_VIEWMODE_ASCDESC:

                $objWorkspace = new workspace();
                $objWorkspace->open($current_workspaceid);

                $workspaces = self::parentids($objWorkspace->fields['parents']);
                $workspaces = array_merge($workspaces, array_keys($objWorkspace->getChildren()));
                $workspaces[] = $current_workspaceid;
                $workspaces = implode(',', $workspaces);

            break;

        }

        if ($_SESSION['ploopi']['modules'][$moduleid]['transverseview'])
        {

            if (!isset($objWorkspace))
            {
                $objWorkspace = new workspace();
                $objWorkspace->open($current_workspaceid);
            }

            $arrBrothers = $objWorkspace->getbrothers();

            if (!empty($arrBrothers)) $workspaces .= ','.implode(',', $arrBrothers);

        }

        return $workspaces;
    }

    /**
     * Retourne la liste des espaces inversement affectés par la vue du module (ascendante/descendante/globale/privée/transversale)
     *
     * @param int $moduleid identifiant du module
     * @return string chaine contenant la liste des espaces séparés par une virgule
     */

    public static function viewworkspaces_inv($moduleid = -1)
    {

        if ($_SESSION['ploopi']['workspaceid'] == '') $current_workspaceid = _PLOOPI_SYSTEMGROUP; // HOME PAGE / NO GROUP;
        else $current_workspaceid = $_SESSION['ploopi']['workspaceid'];

        $workspaces = '';

        if ($moduleid == -1) $moduleid = $_SESSION['ploopi']['moduleid']; // get session value if not defined

        switch($_SESSION['ploopi']['modules'][$moduleid]['viewmode'])
        {
            default:
            case _PLOOPI_VIEWMODE_PRIVATE:

                $workspaces = $current_workspaceid;

            break;

            case _PLOOPI_VIEWMODE_ASC:

                $workspaces = self::parentids($_SESSION['ploopi']['workspaces'][$current_workspaceid]['parents']);
                $workspaces[] = $current_workspaceid;
                $workspaces = implode(',', $workspaces);

            break;

            case _PLOOPI_VIEWMODE_DESC:

                $objWorkspace = new workspace();
                $objWorkspace->open($current_workspaceid);
                $workspaces = array_keys($objWorkspace->getChildren());
                $workspaces[] = $current_workspaceid;
                $workspaces = implode(',', $workspaces);

            break;

            case _PLOOPI_VIEWMODE_GLOBAL:

                $workspaces = $_SESSION['ploopi']['allworkspaces'];

            break;


            case _PLOOPI_VIEWMODE_ASCDESC:

                $workspaces = self::parentids($_SESSION['ploopi']['workspaces'][$current_workspaceid]['parents']);

                $objWorkspace = new workspace();
                $objWorkspace->open($current_workspaceid);

                $workspaces = array_merge($workspaces, array_keys($objWorkspace->getChildren()));
                $workspaces[] = $current_workspaceid;
                $workspaces = implode(',', $workspaces);

            break;

        }

        if ($_SESSION['ploopi']['modules'][$moduleid]['transverseview'])
        {

            if (!isset($objWorkspace))
            {
                $objWorkspace = new workspace();
                $objWorkspace->open($current_workspaceid);
            }

            $arrBrothers = $objWorkspace->getbrothers();

            if (!empty($arrBrothers)) $workspaces .= ','.implode(',', $arrBrothers);

        }

        return $workspaces;
    }
}
