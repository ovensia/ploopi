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

/**
 * Point d'entrée pour les webservices
 *
 * @package ploopi
 * @subpackage webservice
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

// Le nom de module sert à construire un nom de classe et un chemin de fichier :
// on n'accepte que des caractères d'identifiant (pas de traversal, pas de séparateur).
if (empty($_REQUEST['module']) || !is_string($_REQUEST['module']) || !preg_match('/^[a-z0-9_]+$/', $_REQUEST['module'])) ploopi\system::kill();

$strControllerFile = "ploopi\\{$_REQUEST['module']}\\controller";
if (ploopi\loader::classExists($strControllerFile)) {
    /**
     * Une requête qui ne s'identifie pas elle-même (ploopi_login) n'atteint que l'entité
     * « webservice » du module (actions/webservice/), à charge pour elle de contrôler l'accès.
     */
    if (!ploopi\loader::loginrequete() && (!isset($_REQUEST['entity']) || $_REQUEST['entity'] !== 'webservice')) {
        ploopi\error::syslog(LOG_INFO, "Webservice : entité du module '{$_REQUEST['module']}' refusée sans identification dans la requête");
        http_response_code(403);
        ploopi\system::kill();
    }

    /**
     * Identification dans la requête (ploopi_login) : l'instance ouverte est celle du module demandé
     * dans l'espace courant ; sans instance dans cet espace, la requête est refusée.
     */
    if ((!isset($_REQUEST['entity']) || $_REQUEST['entity'] !== 'webservice') && ploopi\context::moduletype() !== $_REQUEST['module'])
    {
        $intWsModuleId = 0;
        foreach(array_merge(array(_PLOOPI_MODULE_SYSTEM), isset($_SESSION['ploopi']['workspaces'][ploopi\context::workspaceid()]['modules']) ? $_SESSION['ploopi']['workspaces'][ploopi\context::workspaceid()]['modules'] : array()) as $intModuleId)
        {
            if (!$intWsModuleId && isset($_SESSION['ploopi']['modules'][$intModuleId]) && $_SESSION['ploopi']['modules'][$intModuleId]['moduletype'] === $_REQUEST['module']) $intWsModuleId = (int) $intModuleId;
        }

        if (!$intWsModuleId)
        {
            ploopi\error::syslog(LOG_INFO, "Webservice : le module '{$_REQUEST['module']}' n'a pas d'instance dans l'espace ".ploopi\context::workspaceid());
            http_response_code(403);
            ploopi\system::kill();
        }

        ploopi\session::set(array('ploopi', 'moduleid'), $intWsModuleId);
        ploopi\session::set(array('ploopi', 'moduletype'), $_REQUEST['module']);
        ploopi\session::set(array('ploopi', 'moduletypeid'), $_SESSION['ploopi']['modules'][$intWsModuleId]['id_module_type']);
        ploopi\session::set(array('ploopi', 'modulelabel'), $_SESSION['ploopi']['modules'][$intWsModuleId]['label']);
    }

    $strControllerFile::get()->dispatch();
}
else {
    // Rétrocompatibilité

    $webservice_path = "./modules/{$_REQUEST['module']}";
    $webservice_rootfile = "{$webservice_path}/webservice.php";

    if (is_dir($webservice_path) && file_exists($webservice_rootfile)) include $webservice_rootfile;
}
