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
 * Gestion de la partie droite de l'interface d'administration des groupes d'utilisateurs et espaces de travail
 *
 * @package system
 * @subpackage admin
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

/**
 * switch principal entre groupes d'utilisateurs et espaces de travail
 */

switch ($_SESSION['system']['level'])
{
    case _SYSTEM_GROUPS :
        $group = new ploopi\group();
        $group->open($groupid);
        $workspace = null;

        $currentgroup = '';
        $childgroup = '';

        if (isset($_SESSION['ploopi']['modules'][_PLOOPI_MODULE_SYSTEM]["system_groupdepth{$group->fields['depth']}_label"]) && $_SESSION['ploopi']['modules'][_PLOOPI_MODULE_SYSTEM]["system_groupdepth{$group->fields['depth']}_label"] != '')
        {
            $currentgroup = "(" . $_SESSION['ploopi']['modules'][_PLOOPI_MODULE_SYSTEM]["system_groupdepth{$group->fields['depth']}_label"] . ")";
        }

        if (isset($_SESSION['ploopi']['modules'][_PLOOPI_MODULE_SYSTEM]["system_groupdepth".($group->fields['depth']+1)."_label"]) && $_SESSION['ploopi']['modules'][_PLOOPI_MODULE_SYSTEM]["system_groupdepth".($group->fields['depth']+1)."_label"] != '')
        {
            $childgroup = "(" . $_SESSION['ploopi']['modules'][_PLOOPI_MODULE_SYSTEM]["system_groupdepth".($group->fields['depth']+1)."_label"] . ")";
        }

        $toolbar = array();
        $toolbar['tabGroups'] =
            array(
                'title'     => _SYSTEM_LABELICON_GROUP,
                'url'       => "admin.php?wspToolbarItem=tabGroups",
                'icon'  => "{$_SESSION['ploopi']['template_path']}/img/system/icons/tab_group.png"
            );

        $toolbar['tabUsers'] =
            array(
                'title'     => _SYSTEM_LABELICON_USERS,
                'url'       => "admin.php?wspToolbarItem=tabUsers",
                'icon'  => "{$_SESSION['ploopi']['template_path']}/img/system/icons/tab_user.png"
            );

        if (!empty($_GET['wspToolbarItem']))  ploopi\session::set(array('system', 'wspToolbarItem'), $_GET['wspToolbarItem']);
        if (!isset($_SESSION['system']['wspToolbarItem'])) ploopi\session::set(array('system', 'wspToolbarItem'), '');

        // ploopi4 : en-tête de l'entité et onglets ; sinon barre d'outils historique
        if (ploopi\skin::get()->version() >= 4) include './modules/system/admin_workspaces_head.php';
        else
        {
            // Onglet choisi, corrigé par create_toolbar() (passage par référence) : réécrit par ploopi\session::set()
            $strSystemSel = isset($_SESSION['system']['wspToolbarItem']) ? $_SESSION['system']['wspToolbarItem'] : null;
            echo ploopi\skin::get()->create_toolbar($toolbar, $strSystemSel);
            if (!isset($_SESSION['system']['wspToolbarItem']) || $_SESSION['system']['wspToolbarItem'] !== $strSystemSel) ploopi\session::set(array('system', 'wspToolbarItem'), $strSystemSel);
        }

        switch($_SESSION['system']['wspToolbarItem'])
        {
            // ---------------
            // ONGLET "GROUPE"
            // ---------------
            case 'tabGroups':
                switch($op)
                {
                    case 'save_group' :

                        $group = new ploopi\group();

                        if (!empty($_REQUEST['group_id']))
                        {
                            // Modification : le groupe doit être l'un de ceux que l'utilisateur
                            // administre ($groups, cf. system_getwg()). Il n'est jamais déplacé
                            // d'ici : 'group_id_group' est ignoré.
                            $intGroupId = is_numeric($_REQUEST['group_id']) ? (int) $_REQUEST['group_id'] : 0;
                            if ($intGroupId <= 1 || !isset($groups['list'][$intGroupId]) || !$group->open($intGroupId)) ploopi\output::redirect('admin.php');
                        }
                        else
                        {
                            // Création d'un sous-groupe : réservée aux administrateurs d'espace
                            // (comme l'opération 'child'), sous un groupe que l'utilisateur administre.
                            $intParentId = (!empty($_REQUEST['group_id_group']) && is_numeric($_REQUEST['group_id_group'])) ? (int) $_REQUEST['group_id_group'] : 0;
                            $parent_group = new ploopi\group();
                            if ($_SESSION['ploopi']['adminlevel'] < _PLOOPI_ID_LEVEL_GROUPADMIN || $intParentId <= 1 || !isset($groups['list'][$intParentId]) || !$parent_group->open($intParentId)) ploopi\output::redirect('admin.php');

                            $group->fields['id_group'] = $intParentId;
                            $group->fields['parents'] = implode(';', array_merge(ploopi\system::parentids($parent_group->fields['parents']), array($intParentId)));
                        }

                        // Seuls les champs de l'écran : la clé primaire, l'arborescence et les
                        // attributs réservés au système ne viennent jamais du formulaire
                        // ('parents' se déduit du parent contrôlé).
                        $group->setvalues(system_allowedvalues($_REQUEST, 'group_', array('label', 'shared')), 'group_');
                        if (empty($_REQUEST['group_shared'])) $group->fields['shared'] = 0;

                        $group_id = $group->save();

                        if ($group->new) ploopi\user_action_log::record(_SYSTEM_ACTION_CREATEGROUP, "{$group->fields['label']} ({$group_id})");
                        else ploopi\user_action_log::record(_SYSTEM_ACTION_MODIFYGROUP, "{$group->fields['label']} ({$group_id})");

                        ploopi\session::del(array('system', 'groups'));
                        ploopi\session::del(array('system', 'workspaces'));


                        ploopi\output::redirect("admin.php?groupid={$group_id}&reloadsession");
                    break;

                    case 'child' :
                        if ($_SESSION['ploopi']['adminlevel'] >= _PLOOPI_ID_LEVEL_GROUPADMIN)
                        {
                            include './modules/system/admin_index_group_add.php';
                        }
                    break;

                    case 'clone' :
                        if ($_SESSION['ploopi']['adminlevel'] >= _PLOOPI_ID_LEVEL_GROUPADMIN)
                        {
                            $clone = $group->createclone();
                            $groupid = $clone->save();
                            ploopi\user_action_log::record(_SYSTEM_ACTION_CLONEGROUP, "{$clone->fields['label']} ({$groupid})");

                            ploopi\session::del(array('system', 'groups'));
                            ploopi\session::del(array('system', 'workspaces'));
                            ploopi\output::redirect("admin.php?groupid={$groupid}");
                        }
                        else ploopi\output::redirect('admin.php');
                    break;

                    case 'delete' :
                        if ($_SESSION['ploopi']['adminlevel'] >= _PLOOPI_ID_LEVEL_GROUPMANAGER)
                        {
                            $sizeof_groups = sizeof($group->getchildren());
                            $sizeof_users = sizeof($group->getusers());
                            if (!$sizeof_groups && !$sizeof_users)
                            {
                                ploopi\user_action_log::record(_SYSTEM_ACTION_DELETEGROUP, "{$group->fields['label']} ({$group->fields['id_group']})");
                                $group->delete();

                                ploopi\session::del(array('system', 'groups'));
                                ploopi\session::del(array('system', 'workspaces'));

                                if(!empty($group->fields['id_workspace'])) ploopi\output::redirect("admin.php?workspaceid={$group->fields['id_workspace']}");
                                else ploopi\output::redirect("admin.php?groupid={$group->fields['id_group']}");
                            }
                        }
                        ploopi\output::redirect('admin.php');
                    break;

                    default :
                        include_once './modules/system/admin_index_group.php';
                    break;
                }
            break;

            // ---------------------
            // USER MANAGEMENT
            // ---------------------
            case 'tabUsers':
                include_once './modules/system/admin_index_users.php';
            break;
        } // switch
    break;

    case _SYSTEM_WORKSPACES :
        $workspace = new ploopi\workspace();
        if (!$workspace->open($workspaceid)) ploopi\output::redirect("admin.php?workspaceid=0");

        $group = null;

        $currentworkspace = '';
        $childworkspace = '';

        if (isset($_SESSION['ploopi']['modules'][_PLOOPI_MODULE_SYSTEM]["system_workspacedepth{$workspace->fields['depth']}_label"]) && $_SESSION['ploopi']['modules'][_PLOOPI_MODULE_SYSTEM]["system_workspacedepth{$workspace->fields['depth']}_label"] != '')
        {
            $currentworkspace = "(" . $_SESSION['ploopi']['modules'][_PLOOPI_MODULE_SYSTEM]["system_workspacedepth{$workspace->fields['depth']}_label"] . ")";
        }

        if (isset($_SESSION['ploopi']['modules'][_PLOOPI_MODULE_SYSTEM]["system_workspacedepth".($workspace->fields['depth']+1)."_label"]) && $_SESSION['ploopi']['modules'][_PLOOPI_MODULE_SYSTEM]["system_workspacedepth".($workspace->fields['depth']+1)."_label"] != '')
        {
            $childworkspace = "(" . $_SESSION['ploopi']['modules'][_PLOOPI_MODULE_SYSTEM]["system_workspacedepth".($group->fields['depth']+1)."_label"] . ")";
        }

        $toolbar = array();
        $toolbar['tabWorkspaces'] =
            array(
                'title'     => _SYSTEM_LABELICON_WORKSPACE,
                'url'       => "admin.php?wspToolbarItem=tabWorkspaces",
                'icon'  => "{$_SESSION['ploopi']['template_path']}/img/system/icons/tab_workspace.png"
            );

        if ($_SESSION['ploopi']['adminlevel'] >= _PLOOPI_ID_LEVEL_GROUPADMIN)
        {

                $toolbar['tabModules'] =
                    array(
                        'title'     => _SYSTEM_LABELICON_MODULES,
                        'url'       => "admin.php?wspToolbarItem=tabModules",
                        'icon'  => "{$_SESSION['ploopi']['template_path']}/img/system/icons/tab_module.png"
                    );

                $toolbar['tabParams'] =
                    array(
                        'title'     => _SYSTEM_LABELICON_PARAMS,
                        'url'       => "admin.php?wspToolbarItem=tabParams",
                        'icon'  => "{$_SESSION['ploopi']['template_path']}/img/system/icons/tab_systemparams.png"
                    );
        }

        $toolbar['tabDirectory'] =
            array(
                'title'     => _SYSTEM_LABELICON_USERS,
                'url'       => "admin.php?wspToolbarItem=tabDirectory",
                'icon'  => "{$_SESSION['ploopi']['template_path']}/img/system/icons/tab_directory.png"
            );

        $toolbar['tabUsers'] =
            array(
                'title'     => _SYSTEM_LABELICON_AUTHORIZATIONS,
                'url'       => "admin.php?wspToolbarItem=tabUsers",
                'icon'  => "{$_SESSION['ploopi']['template_path']}/img/system/icons/tab_user.png"
            );

        if ($_SESSION['ploopi']['adminlevel'] >= _PLOOPI_ID_LEVEL_GROUPADMIN)
        {
            $toolbar['tabRoles'] =
                array(
                    'title'     => _SYSTEM_LABELICON_ROLES,
                    'url'       => "admin.php?wspToolbarItem=tabRoles",
                    'icon'  => "{$_SESSION['ploopi']['template_path']}/img/system/icons/tab_role.png"
                );
        }

        if (!empty($_GET['wspToolbarItem']))  ploopi\session::set(array('system', 'wspToolbarItem'), $_GET['wspToolbarItem']);
        if (!isset($_SESSION['system']['wspToolbarItem'])) ploopi\session::set(array('system', 'wspToolbarItem'), '');

        // Onglets réservés aux administrateurs d'espace : leurs opérations aussi
        if (in_array($_SESSION['system']['wspToolbarItem'], array('tabModules', 'tabParams', 'tabRoles')) && !isset($toolbar[$_SESSION['system']['wspToolbarItem']])) ploopi\session::set(array('system', 'wspToolbarItem'), 'tabUsers');

        // ploopi4 : en-tête de l'entité et onglets ; sinon barre d'outils historique
        if (ploopi\skin::get()->version() >= 4) include './modules/system/admin_workspaces_head.php';
        else
        {
            // Onglet choisi, corrigé par create_toolbar() (passage par référence) : réécrit par ploopi\session::set()
            $strSystemSel = isset($_SESSION['system']['wspToolbarItem']) ? $_SESSION['system']['wspToolbarItem'] : null;
            echo ploopi\skin::get()->create_toolbar($toolbar, $strSystemSel);
            if (!isset($_SESSION['system']['wspToolbarItem']) || $_SESSION['system']['wspToolbarItem'] !== $strSystemSel) ploopi\session::set(array('system', 'wspToolbarItem'), $strSystemSel);
        }

        switch($_SESSION['system']['wspToolbarItem'])
        {
            // ---------------
            // ONGLET "ESPACE DE TRAVAIL"
            // ---------------
            case 'tabWorkspaces':
                switch($op)
                {
                    case 'save_group' :
                        $group = new ploopi\group();

                        // Seuls les champs de l'écran, cf. l'enregistrement d'un groupe plus haut
                        $group->setvalues(system_allowedvalues($_POST, 'group_', array('label', 'shared')), 'group_');
                        if (empty($_POST['group_shared'])) $group->fields['shared'] = 0;
                        $group->fields['id_group'] = 1;
                        $group->fields['id_workspace'] = $workspaceid;
                        $group->fields['parents'] = '0;1';

                        $group_id = $group->save();

                        ploopi\user_action_log::record(_SYSTEM_ACTION_CREATEGROUP, "{$group->fields['label']} (id:{$group_id})");

                        $group->attachtogroup($workspaceid);

                        ploopi\user_action_log::record(_SYSTEM_ACTION_ATTACHGROUP, "{$group->fields['label']} (id:{$group_id}) => {$workspace->fields['label']} (id:{$workspaceid})");

                        ploopi\session::del(array('system', 'groups'));
                        ploopi\session::del(array('system', 'workspaces'));

                        ploopi\output::redirect("admin.php?groupid={$group_id}&reloadsession");
                    break;

                    case 'save_workspace' :
                        // Il faut être admin d'espace ou mieux pour pouvoir sauvegarder un espace de travail
                        if ($_SESSION['ploopi']['adminlevel'] <= _PLOOPI_ID_LEVEL_GROUPMANAGER) ploopi\output::redirect("admin.php?workspaceid={$workspace_id}");

                        $workspace = new ploopi\workspace();
                        if (!empty($_GET['workspace_id']))
                        {
                            // Modification : l'espace doit être l'un de ceux que l'utilisateur
                            // administre ($workspaces, cf. system_getwg()). Il n'est jamais
                            // déplacé d'ici : 'workspace_id_workspace' est ignoré.
                            $intWorkspaceId = is_numeric($_GET['workspace_id']) ? (int) $_GET['workspace_id'] : 0;
                            if ($intWorkspaceId <= 1 || !isset($workspaces['list'][$intWorkspaceId]) || !$workspace->open($intWorkspaceId)) ploopi\output::redirect('admin.php');
                        }
                        else
                        {
                            // Création d'un sous-espace sous un espace que l'utilisateur administre
                            $intParentId = (!empty($_GET['workspace_id_workspace']) && is_numeric($_GET['workspace_id_workspace'])) ? (int) $_GET['workspace_id_workspace'] : 0;
                            $parent_workspace = new ploopi\workspace();
                            if ($intParentId <= 0 || !isset($workspaces['list'][$intParentId]) || !$parent_workspace->open($intParentId)) ploopi\output::redirect('admin.php');

                            $workspace->fields['id_workspace'] = $intParentId;
                            $workspace->fields['parents'] = implode(';', array_merge(ploopi\system::parentids($parent_workspace->fields['parents']), array($intParentId)));
                        }

                        // Seuls les champs de l'écran : la clé primaire, l'arborescence et les
                        // attributs réservés au système ne viennent jamais du formulaire
                        // ('parents' se déduit du parent contrôlé).
                        $arrWorkspaceValues = system_allowedvalues($_POST, 'workspace_', array(
                            'label', 'code', 'priority', 'template', 'title', 'backoffice', 'frontoffice', 'mustdefinerule',
                            'backoffice_domainlist', 'frontoffice_domainlist', 'iprules', 'mail_model',
                            'meta_description', 'meta_keywords', 'meta_author', 'meta_copyright', 'meta_robots'
                        ));
                        // Un gabarit installé, ou aucun : la valeur sert de chemin
                        if (!empty($arrWorkspaceValues['workspace_template']) && !in_array($arrWorkspaceValues['workspace_template'], ploopi\system::getavailabletemplates('backoffice'), true)) $arrWorkspaceValues['workspace_template'] = isset($workspace->fields['template']) ? $workspace->fields['template'] : '';
                        $workspace->setvalues($arrWorkspaceValues, 'workspace_');

                        if (empty($_POST['workspace_backoffice'])) $workspace->fields['backoffice'] = 0;
                        if (empty($_POST['workspace_frontoffice'])) $workspace->fields['frontoffice'] = 0;
                        if (empty($_POST['workspace_mustdefinerule'])) $workspace->fields['mustdefinerule'] = 0;

                        $workspace_id = $workspace->save();
                        if (!$workspace_id) ploopi\output::redirect('admin.php');

                        if ($workspace->new) ploopi\user_action_log::record(_SYSTEM_ACTION_CREATEWORKSPACE, "{$workspace->fields['label']} ({$workspace_id})");
                        else ploopi\user_action_log::record(_SYSTEM_ACTION_MODIFYWORKSPACE, "{$workspace->fields['label']} ({$workspace_id})");

                        system_updateparents();

                        if (empty($_GET['workspace_id']) && isset($_POST['heritedmodule']) && is_array($_POST['heritedmodule']))
                        {
                            // Instances partagées par les espaces parents : les seules que le nouvel
                            // espace peut reprendre (même règle que l'onglet Modules)
                            $arrSharedModules = $workspace->getsharedmodules();
                            $arrInstalledModules = system_getinstalledmodules();

                            foreach($_POST['heritedmodule'] as $instance)
                            {
                                $data = explode(',', (string) $instance);
                                if (!isset($data[1]) || !is_numeric($data[1])) continue;
                                $instancetype = $data[0];
                                if ($instancetype == 'SHARED' && !isset($arrSharedModules[$data[1]])) continue;
                                // Un type de module que propose l'écran : « system » n'en est pas
                                if ($instancetype == 'NEW' && !isset($arrInstalledModules[(int) $data[1]])) continue;

                                if ($instancetype == 'NEW')
                                {
                                    $moduletype_id = (int) $data[1];
                                    $module_type = new ploopi\module_type();
                                    if (!$module_type->open($moduletype_id)) continue;

                                    ploopi\user_action_log::record(_SYSTEM_ACTION_USEMODULE, $module_type->fields['label']);

                                    $module = $module_type->createinstance($workspace_id);
                                    $module_id = $module->save();

                                    $module_workspace = new ploopi\module_workspace();
                                    $module_workspace->fields['id_module'] = $module_id;
                                    $module_workspace->fields['id_workspace'] = $workspace_id;
                                    $module_workspace->save();
                                }
                                elseif ($instancetype == 'SHARED')
                                {
                                    $module_id = $data[1];
                                    $module = new ploopi\module();
                                    $module->open($module_id);

                                    ploopi\user_action_log::record(_SYSTEM_ACTION_USEMODULE, $module->fields['label']);

                                    $module_workspace = new ploopi\module_workspace();
                                    $module_workspace->fields['id_module'] = $module_id;
                                    $module_workspace->fields['id_workspace'] = $workspace_id;
                                    $module_workspace->save();
                                }
                            }
                        }

                        ploopi\session::del(array('system', 'groups'));
                        ploopi\session::del(array('system', 'workspaces'));

                        ploopi\output::redirect("admin.php?workspaceid={$workspace_id}&reloadsession");
                    break;

                    case 'groupchild':
                        include './modules/system/admin_index_group_add.php';
                    break;

                    case 'child' :
                        include './modules/system/admin_index_workspace_add.php';
                    break;

                    case 'clone' :
                        // Mêmes règles que le bouton : administrateur d'espace, et pas son espace
                        // courant (la copie serait hors de son périmètre) sauf administrateur système
                        if ($_SESSION['ploopi']['adminlevel'] < _PLOOPI_ID_LEVEL_GROUPADMIN || ($_SESSION['ploopi']['adminlevel'] < _PLOOPI_ID_LEVEL_SYSTEMADMIN && $_SESSION['ploopi']['workspaceid'] == $workspaceid)) ploopi\output::redirect('admin.php');

                        $clone = $workspace->createclone();
                        $workspaceid = $clone->save();
                        ploopi\user_action_log::record(_SYSTEM_ACTION_CLONEGROUP, "{$clone->fields['label']} ($workspaceid)");

                        // get father

                        if ($father = $workspace->getfather())
                        {
                            $modules = $father->getsharedmodules(TRUE);

                            // inherit shared modules from father to clone (brother) of current group
                            foreach($modules as $moduleid => $module)
                            {
                                $module_workspace = new ploopi\module_workspace();
                                $module_workspace->fields['id_workspace'] = $workspaceid;
                                $module_workspace->fields['id_module'] = $moduleid;
                                $module_workspace->save();
                            }
                        }

                        ploopi\session::del(array('system', 'groups'));
                        ploopi\session::del(array('system', 'workspaces'));

                        ploopi\output::redirect("admin.php?workspaceid=$workspaceid");
                    break;

                    case 'delete' :
                        // Mêmes règles que le bouton : administrateur d'espace, espace ni protégé ni
                        // peuplé, par rattachement direct ou par un groupe
                        $sizeof_workspaces = sizeof($workspace->getchildren());
                        $sizeof_users = sizeof($workspace->getusers(true));
                        if ($_SESSION['ploopi']['adminlevel'] >= _PLOOPI_ID_LEVEL_GROUPADMIN && !$workspace->fields['protected'] && !$sizeof_workspaces && !$sizeof_users)
                        {
                            $modules = $workspace->getmodules();

                            foreach ($modules AS $moduleid => $moduleinfos)
                            {
                                $module = new ploopi\module();
                                $module->open($moduleid);

                                // Si le module appartient au groupe, on supprime le module
                                if ($moduleinfos['instanceworkspace'] == $workspaceid)
                                {
                                    $module->delete();
                                }
                                else
                                {
                                    $module->unlink($workspaceid);
                                }
                            }

                            $idfather = $workspace->fields['id_workspace'];
                            ploopi\user_action_log::record(_SYSTEM_ACTION_DELETEGROUP, "{$workspace->fields['label']} ({$workspace->fields['id_workspace']})");
                            $workspace->delete();

                            ploopi\session::del(array('system', 'groups'));
                            ploopi\session::del(array('system', 'workspaces'));

                            ploopi\output::redirect("admin.php?workspaceid=$idfather");
                        }
                        else ploopi\output::redirect('admin.php');
                    break;

                    default :
                        include_once './modules/system/admin_index_workspace.php';
                    break;
                }
            break;

            case 'tabModules':
                /**
                 * Une opération sur une instance ne vaut que pour un module rattaché à cet
                 * espace ; la modifier ou la supprimer, que pour une instance qui lui
                 * appartient. Un ajout se fait dans cet espace, d'une instance qu'il peut
                 * utiliser.
                 */
                if (!empty($_GET['moduleid']) && in_array($op, array('switch_active', 'switch_visible', 'switch_public', 'switch_shared', 'switch_herited', 'moveup', 'movedown', 'unlinkinstance', 'save_module_props', 'delete', 'apply_heritage')))
                {
                    $arrWorkspaceModules = $workspace->getmodules();

                    if (!is_numeric($_GET['moduleid']) || !isset($arrWorkspaceModules[$_GET['moduleid']])) ploopi\output::redirect('admin.php');
                    if (!in_array($op, array('moveup', 'movedown', 'unlinkinstance')) && $arrWorkspaceModules[$_GET['moduleid']]['instanceworkspace'] != $workspaceid) ploopi\output::redirect('admin.php');
                }

                if ($op == 'add' && !empty($_GET['instance']))
                {
                    $arrInstance = explode(',', $_GET['instance']);
                    if (!isset($arrInstance[1]) || $arrInstance[1] != $workspaceid) ploopi\output::redirect('admin.php');
                    if ($arrInstance[0] == 'SHARED' && (!isset($arrInstance[2]) || !array_key_exists($arrInstance[2], $workspace->getsharedmodules()))) ploopi\output::redirect('admin.php');
                    // Un type de module que propose l'écran : « system » n'en est pas
                    if ($arrInstance[0] == 'NEW' && (!isset($arrInstance[2]) || !is_numeric($arrInstance[2]) || !array_key_exists((int) $arrInstance[2], system_getinstalledmodules()))) ploopi\output::redirect('admin.php');
                }

                switch ($op)
                {
                    case 'add' :
                        if (empty($_GET['instance'])) ploopi\output::redirect('admin.php');

                        global $admin_redirect;
                        $admin_redirect = true;

                        //  create new instance or attach existing instance to current group
                        $data = explode(',',$_GET['instance']);
                        $instancetype = $data[0];
                        $workspace_id = $data[1];
                        if ($instancetype == 'NEW')
                        {
                            if (isset($data[2]) && is_numeric($data[2]))
                            {
                                $moduletype_id = (int) $data[2];
                                $module_type = new ploopi\module_type();
                                if ($module_type->open($moduletype_id))
                                {

                                    ploopi\user_action_log::record(_SYSTEM_ACTION_USEMODULE, $module_type->fields['label']);

                                    echo ploopi\skin::get()->open_simplebloc(ploopi\str::htmlentities(str_replace('<LABEL>',$module_type->fields['label'],_SYSTEM_LABEL_MODULEINSTANCIATION)));
                                    ?>
                                    <TABLE CELLPADDING="2" CELLSPACING="1"><TR><TD>
                                    <?php

                                    $module = $module_type->createinstance($workspace_id);
                                    if ($module_id = $module->save())
                                    {

                                        $module_workspace = new ploopi\module_workspace();
                                        $module_workspace->fields['id_module'] = $module_id;
                                        $module_workspace->fields['id_workspace'] = $workspace_id;
                                        $module_workspace->save();

                                        if ($admin_redirect) ploopi\output::redirect("admin.php?reloadsession&tab=modules&op=modify&moduleid=$module_id#modify");
                                        else
                                        {
                                            ?>
                                                    </TD>
                                                </TR>
                                                <TR>
                                                    <TD ALIGN="RIGHT">
                                                    <INPUT TYPE="Button" CLASS="FlatButton" VALUE="<?php echo _PLOOPI_CONTINUE; ?>" OnClick="javascript:document.location.href='<?php echo ploopi\crypt::urlencode("admin.php?reloadsession&tab=modules&op=modify&moduleid={$module_id})")."#modify"; ?>'">
                                                    </TD>
                                                </TR>
                                                </TABLE>
                                            <?php
                                            echo ploopi\skin::get()->close_simplebloc();
                                        }
                                    }
                                    else ploopi\output::redirect('admin.php');
                                }
                                else ploopi\output::redirect('admin.php');
                            }
                            else ploopi\output::redirect('admin.php');
                        }
                        elseif ($instancetype == 'SHARED')
                        {
                            if (isset($data[2]) && is_numeric($data[2]))
                            {
                                $module_id = $data[2];
                                $module = new ploopi\module();
                                if ($module->open($module_id))
                                {
                                    ploopi\user_action_log::record(_SYSTEM_ACTION_USEMODULE, $module->fields['label']);

                                    $module_workspace = new ploopi\module_workspace();
                                    $module_workspace->fields['id_module'] = $module_id;
                                    $module_workspace->fields['id_workspace'] = $workspace_id;
                                    $module_workspace->save();
                                    if ($admin_redirect) ploopi\output::redirect("admin.php?reloadsession");
                                }
                                else ploopi\output::redirect('admin.php');
                            }
                            else ploopi\output::redirect('admin.php');
                        }
                        else ploopi\output::redirect("admin.php?reloadsession");
                    break;

                    case 'switch_active':
                    case 'switch_visible':
                    case 'switch_public':
                    case 'switch_shared':
                    case 'switch_herited':
                        if (!empty($_GET['moduleid']) && is_numeric($_GET['moduleid']))
                        {
                            $module = new ploopi\module();
                            $module->open($_GET['moduleid']);
                            ploopi\user_action_log::record(_SYSTEM_ACTION_PARAMMODULE, $module->fields['label']);

                            if ($op == 'switch_active') $module->fields['active'] = ($module->fields['active']+1)%2;
                            if ($op == 'switch_visible') $module->fields['visible'] = ($module->fields['visible']+1)%2;
                            if ($op == 'switch_public') $module->fields['public'] = ($module->fields['public']+1)%2;
                            if ($op == 'switch_shared') $module->fields['shared'] = ($module->fields['shared']+1)%2;
                            if ($op == 'switch_herited') $module->fields['herited'] = ($module->fields['herited']+1)%2;

                            $module->save();
                            ploopi\output::redirect("admin.php?reloadsession");
                        }
                        else ploopi\output::redirect('admin.php');
                    break;

                    case 'moveup' :
                        if (!empty($_GET['moduleid']) && is_numeric($_GET['moduleid']))
                        {
                            $module_workspace = new ploopi\module_workspace();
                            $module_workspace->open($workspaceid,$_GET['moduleid']);
                            $module_workspace->changeposition('up');
                            ploopi\output::redirect("admin.php?reloadsession");
                        }
                        else ploopi\output::redirect('admin.php');
                    break;

                    case 'movedown' :
                        if (!empty($_GET['moduleid']) && is_numeric($_GET['moduleid']))
                        {
                            $module_workspace = new ploopi\module_workspace();
                            $module_workspace->open($workspaceid,$_GET['moduleid']);
                            $module_workspace->changeposition('down');
                            ploopi\output::redirect("admin.php?reloadsession");
                        }
                        else ploopi\output::redirect('admin.php');
                    break;

                    case 'unlinkinstance' :
                        if (!empty($_GET['moduleid']) && is_numeric($_GET['moduleid']))
                        {
                            $module = new ploopi\module();
                            $module->open($_GET['moduleid']);
                            ploopi\user_action_log::record(_SYSTEM_ACTION_UNLINKMODULE, $module->fields['label']);

                            $module_workspace = new ploopi\module_workspace();
                            $module_workspace->open($workspaceid,$_GET['moduleid']);
                            $module_workspace->delete();
                            ploopi\output::redirect("admin.php?reloadsession");
                        }
                        else ploopi\output::redirect('admin.php');
                    break;

                    case 'save_module_props' :
                        $module = new ploopi\module();
                        if (!empty($_GET['moduleid']) && is_numeric($_GET['moduleid']) && $module->open($_GET['moduleid']))
                        {
                            ploopi\user_action_log::record(_SYSTEM_ACTION_CONFIGUREMODULE, $module->fields['label']);

                            // Seuls les champs de l'écran : ni l'espace, ni le type de l'instance
                            $module->setvalues(system_allowedvalues($_POST, 'module_', array('label', 'active', 'visible', 'autoconnect', 'shared', 'herited', 'adminrestricted', 'transverseview', 'viewmode')), 'module_');

                            if (!isset($_POST['module_active'])) $module->fields['active'] = 0;
                            if (!isset($_POST['module_visible'])) $module->fields['visible'] = 0;
                            if (!isset($_POST['module_autoconnect'])) $module->fields['autoconnect'] = 0;
                            if (!isset($_POST['module_shared'])) $module->fields['shared'] = 0;
                            if (!isset($_POST['module_herited'])) $module->fields['herited'] = 0;
                            if (!isset($_POST['module_adminrestricted'])) $module->fields['adminrestricted'] = 0;
                            if (!isset($_POST['module_transverseview'])) $module->fields['transverseview'] = 0;

                            if (!$module->fields['shared']) $module->fields['herited'] = 0;
                            $module->save();

                            ploopi\output::redirect("admin.php?moduleid={$module->fields['id']}&reloadsession");
                        }
                        else ploopi\output::redirect('admin.php');
                    break;

                    case 'delete' :
                        if (!empty($_GET['moduleid']) && is_numeric($_GET['moduleid']))
                        {
                            global $admin_redirect;
                            $admin_redirect = true;

                            $module = new ploopi\module();
                            $module->open($_GET['moduleid']);

                            ploopi\user_action_log::record(_SYSTEM_ACTION_DELETEMODULE, $module->fields['label']);

                            echo ploopi\skin::get()->open_simplebloc(ploopi\str::htmlentities(str_replace('<LABEL>',$module->fields['label'],_SYSTEM_LABEL_MODULEDELETE)));
                            ?>
                            <TABLE CELLPADDING="2" CELLSPACING="1"><TR><TD>
                            <?php

                            $module->delete();

                            if ($admin_redirect) ploopi\output::redirect("admin.php?reloadsession");
                            else
                            {
                                ?>
                                        </TD>
                                    </TR>
                                    <TR>
                                        <TD ALIGN="RIGHT">
                                        <INPUT TYPE="Button" CLASS="FlatButton" VALUE="<?php echo _PLOOPI_CONTINUE; ?>" OnClick="javascript:document.location.href='<?php echo ploopi\crypt::urlencode("admin.php?reloadsession"); ?>'">
                                        </TD>
                                    </TR>
                                    </TABLE>
                                <?php
                                echo ploopi\skin::get()->close_simplebloc();
                            }
                        }
                    break;

                    case 'apply_heritage' :
                        if (!empty($_GET['moduleid']) && is_numeric($_GET['moduleid']))
                        {
                            $children = $workspace->getchildren();

                            foreach($children as $idchildren)
                            {
                                $module_workspace = new ploopi\module_workspace();
                                $module_workspace->open($idchildren,$_GET['moduleid']);
                                $module_workspace->save();
                            }
                            ploopi\output::redirect("admin.php?op=modify&moduleid={$_GET['moduleid']}#modify");
                        }
                        else ploopi\output::redirect('admin.php');
                    break;

                    case 'modify':
                    default :
                        include_once './modules/system/admin_index_modules.php';
                    break;

                }
            break;

            case 'tabParams' :
                $param_module = new ploopi\param();

                switch($op)
                {
                    case "save":

                        // Seulement les paramètres d'un module rattaché à cet espace
                        if (!empty($_POST['idmodule']) && is_numeric($_POST['idmodule']) && array_key_exists($_POST['idmodule'], $workspace->getmodules()))
                        {
                            $module = new ploopi\module();
                            $module->open($_POST['idmodule']);
                            ploopi\user_action_log::record(_SYSTEM_ACTION_PARAMMODULE, $module->fields['label']);

                            $param_module->open($_POST['idmodule'], $workspaceid);
                            $param_module->setvalues($_POST);
                            $param_module->save();

                            ploopi\output::redirect("admin.php?idmodule={$_POST['idmodule']}&reloadsession");
                        }
                    break;

                    default:
                        include_once './modules/system/admin_index_param.php';
                    break;
                }
            break;

            case 'tabDirectory':
                include_once './modules/system/admin_system_directory.php';
            break;

            case 'tabRoles':
                include_once './modules/system/admin_index_roles.php';
            break;

            // ---------------------
            // USER MANAGEMENT
            // ---------------------
            case 'tabUsers':
                include_once './modules/system/admin_index_users.php';
            break;

        } // switch
    break;

}//switch
?>
