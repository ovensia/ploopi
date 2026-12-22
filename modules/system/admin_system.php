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
 * Gestion des interfaces d'administration "système"
 *
 * @package system
 * @subpackage system
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

/**
 * Construction de la barre d'icones
 */

$toolbar = array();

$strSysVersion = '';

ploopi\db::get()->query('SELECT version FROM ploopi_module_type WHERE id = 1');
$row = ploopi\db::get()->fetchrow();

/**
 * On compare la version des fichiers (_PLOOPI_VERSION) avec celle de la base de données.
 * Si les versions ne concordent pas, on propose une mise à jour du système.
 */

if (version_compare(_PLOOPI_VERSION, $row['version']) > 0)
{
    $strSysVersion = $row['version'];
    $toolbar['systemupdate'] =
        array(
            'title' => _SYSTEM_LABELICON_SYSTEMUPDATE,
            'url'   => "admin.php?sysToolbarItem=systemupdate",
            'icon'  => "{$_SESSION['ploopi']['template_path']}/img/system/icons/tab_systemupdate.png"
        );
}

$toolbar['install'] =
    array(
        'title' => _SYSTEM_LABELICON_INSTALLMODULES,
        'url'   => "admin.php?sysToolbarItem=install",
        'icon'  => "{$_SESSION['ploopi']['template_path']}/img/system/icons/tab_install_module.png"
    );

$toolbar['params'] =
    array(
        'title' => _SYSTEM_LABELICON_PARAMS,
        'url'   => "admin.php?sysToolbarItem=params",
        'icon'  => "{$_SESSION['ploopi']['template_path']}/img/system/icons/tab_systemparams.png"
    );

$toolbar['directory'] =
    array(
        'title' => _SYSTEM_LABELICON_USERS,
        'url'   => "admin.php?sysToolbarItem=directory",
        'icon'  => "{$_SESSION['ploopi']['template_path']}/img/system/icons/tab_directory.png"
    );

$toolbar['api'] = array('title' => _SYSTEM_MENU_API, 'url' => 'admin.php?sysToolbarItem=api', 'icon' => "{$_SESSION['ploopi']['template_path']}/img/system/icons/tab_api.png");

$toolbar['events'] = array('title' => _SYSTEM_MENU_EVENTS, 'url' => 'admin.php?sysToolbarItem=events', 'icon' => "{$_SESSION['ploopi']['template_path']}/img/system/icons/tab_events.png");

$toolbar['tools'] =
    array(
        'title' => _SYSTEM_LABELICON_TOOLS,
        'url'   => "admin.php?sysToolbarItem=tools",
        'icon'  => "{$_SESSION['ploopi']['template_path']}/img/system/icons/tab_tools.png"
    );

if (!empty($_GET['sysToolbarItem']))  ploopi\session::set(array('system', 'sysToolbarItem'), $_GET['sysToolbarItem']);
if (!isset($_SESSION['system']['sysToolbarItem'])) ploopi\session::set(array('system', 'sysToolbarItem'), '');

// ploopi4 : les écrans sont des entrées du menu latéral, la barre d'outils ferait doublon
if (ploopi\skin::get()->version() >= 4)
{
    if (!isset($toolbar[$_SESSION['system']['sysToolbarItem']])) ploopi\session::set(array('system', 'sysToolbarItem'), key($toolbar));
    include './modules/system/admin_system_p4.php';
    return;
}

// Onglet choisi, corrigé par create_toolbar() (passage par référence) : réécrit par ploopi\session::set()
$strSystemSel = isset($_SESSION['system']['sysToolbarItem']) ? $_SESSION['system']['sysToolbarItem'] : null;
echo ploopi\skin::get()->create_toolbar($toolbar, $strSystemSel);
if (!isset($_SESSION['system']['sysToolbarItem']) || $_SESSION['system']['sysToolbarItem'] !== $strSystemSel) ploopi\session::set(array('system', 'sysToolbarItem'), $strSystemSel);
?>

<div>
    <?php
    switch($_SESSION['system']['sysToolbarItem'])
    {
        case 'systemupdate':
            if (!empty($strSysVersion)) include './modules/system/admin_system_update.php';
        break;

        // ---------------------------------
        // ONGLET "INSTALLATION DE MODULES"
        // ---------------------------------
        case 'install':
            switch($op)
            {
                case 'update':
                    include './modules/system/admin_system_installmodules_updateproc.php';
                break;

                case 'install':
                    include './modules/system/admin_system_installmodules_installproc.php';
                break;

                case 'demo':
                case 'demo_done':
                    include './modules/system/admin_system_demo.php';
                break;

                case 'uninstall':
                    global $admin_redirect;
                    $admin_redirect = true;

                    include './modules/system/admin_system_installmodules_uninstallproc.php';

                    if ($admin_redirect) ploopi\output::redirect("admin.php?reloadsession");
                    else
                    {
                        ?>
                                </TD>
                            </TR>
                            <TR>
                                <TD ALIGN="RIGHT">
                                <INPUT TYPE="Button" CLASS="flatbutton" VALUE="<?php echo _PLOOPI_CONTINUE; ?>" OnClick="javascript:document.location.href='<?php echo ploopi\crypt::urlencode("admin.php?reloadsession"); ?>'">
                                </TD>
                            </TR>
                            </TABLE>
                        <?php
                        echo ploopi\skin::get()->close_simplebloc();
                    }

                break;

                case 'addnewmodule':
                    include './modules/system/admin_system_addnewmodule.php';
                    //ploopi\output::redirect("admin.php");
                break;

                default:
                    include './modules/system/admin_system_installmodules.php';
                break;

            }
        break;

        case 'events':
            include './modules/system/admin_system_events.php';
        break;

        case 'api':
            include './modules/system/admin_system_api.php';
        break;

        case 'directory':
            include "./modules/system/admin_system_directory.php";
        break;

        case 'tools':
            switch($op)
            {
                case 'phpinfo':
                    echo ploopi\skin::get()->open_simplebloc(_SYSTEM_LABEL_PHPINFO);
                    ?>
                    <iframe id="system_tools_phpinfo" style="border:0;width:100%;height:400px;margin:0;padding:0;" src="<?php echo ploopi\crypt::urlencode("admin-light.php?ploopi_op=system_tools_phpinfo"); ?>"></iframe>
                    <?php
                    echo ploopi\skin::get()->close_simplebloc();
                break;

                case 'serverload':
                    echo ploopi\skin::get()->open_simplebloc(_SYSTEM_LABEL_SERVERLOAD);
                    ?>
                    <div id="system_serverload">
                    <?php include './modules/system/tools_serverload.php'; ?>
                    </div>
                    <script type="text/javascript">system_serverload();</script>
                    <?php
                    echo ploopi\skin::get()->close_simplebloc();
                break;

                case 'diagnostic':
                    include "./modules/system/tools_diagnostic.php";
                break;

                case 'sqldump':
                    include "./modules/system/tools_sqldump.php";
                break;

                case 'backup':
                    include "./modules/system/tools_backup.php";
                break;

                case 'connectedusers':
                    include "./modules/system/tools_connectedusers.php";
                break;

                case 'actionhistory':
                    include "./modules/system/tools_actionhistory.php";
                break;

                case 'stats':
                    include "./modules/system/tools_stats.php";
                break;

                default:
                    include './modules/system/admin_system_tools.php';
                break;

            }
        break;

        // -------------------------------------------------
        // ONGLET DE GESTION DES PARAMETRES GENERAUX DE PLOOPI
        // -------------------------------------------------
        case 'params' :
            $param_module = new ploopi\param();

            switch($op)
            {
                case 'save':
                    if (!empty($_POST['idmodule']) && is_numeric($_POST['idmodule']))
                    {
                        $module = new ploopi\module();
                        $module->open($_POST['idmodule']);
                        ploopi\user_action_log::record(_SYSTEM_ACTION_PARAMMODULE, $module->fields['label']);

                        $param_module->open($_POST['idmodule']);
                        $param_module->setvalues($_POST);
                        $param_module->save();

                        ploopi\output::redirect("admin.php?idmodule={$_POST['idmodule']}&reloadsession");
                    }
                    else ploopi\output::redirect("admin.php");
                break;

                default:
                    include_once './modules/system/admin_system_param.php';
                break;
            }
        break;

    }

    ?>

</div>
