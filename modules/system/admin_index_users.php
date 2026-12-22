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
 * Gestion des utilisateurs
 *
 * @package system
 * @subpackage admin
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

/**
 * Inclusion des classes de gestion des utilisateurs et d'espaces de travail
 */

/**
 * Un utilisateur existant ne se consulte, ne se modifie et ne se supprime que s'il
 * relève de l'administrateur connecté (rattaché à un espace ou à un groupe qu'il
 * administre) : l'identifiant transmis n'est pas forcément celui d'une ligne de la
 * liste affichée. Vrai pour toute opération, l'onglet « Ajouter » ouvrant lui aussi la fiche
 * désignée ; rattacher et détacher font leur propre contrôle, plus bas.
 */
if (!in_array($op, array('attach_user', 'detach_user'), true) && !empty($_GET['user_id']))
{
    if (!is_numeric($_GET['user_id']) || !system_user_isadministrable($_GET['user_id'])) ploopi\output::redirect('admin.php');
}

/**
 * Placer un utilisateur dans un groupe (création, rattachement, import) ne se fait que si le
 * niveau que donne ce groupe, parents compris, ne dépasse pas celui de l'administrateur.
 */
if ($_SESSION['system']['level'] == _SYSTEM_GROUPS && (in_array($op, array('attach_user', 'import')) || ($op == 'save_user' && empty($_GET['user_id']))))
{
    if (!system_group_isjoinable($groupid)) ploopi\output::redirect('admin.php');
}

// Import : réservé aux administrateurs d'espace, comme son onglet
if ($op == 'import' && $_SESSION['ploopi']['adminlevel'] < _PLOOPI_ID_LEVEL_GROUPADMIN) ploopi\output::redirect('admin.php');

switch($op)
{
    case 'save_user':
        $user = new ploopi\user();
        $booCreation = empty($_GET['user_id']);

        // ouverture utilisateur si existant
        if (!empty($_GET['user_id']))
        {
            // ne doit pas modifier le login !
            if (isset($_POST['user_login'])) ploopi\output::redirect('admin.php');

            if (!is_numeric($_GET['user_id']) || !$user->open($_GET['user_id'])) ploopi\output::redirect('admin.php');
        }
        else // nouvel utilisateur
        {
            if (empty($_POST['user_login'])) ploopi\output::redirect('admin.php');

            ploopi\session::set(array('system', 'save_user'), $_POST);

            if (!isset($_GET['confirm'])) // pas de confirmation de création demandée
            {
                if (isset($_POST['user_lastname']) && isset($_POST['user_firstname'])) {
                    // test si utilisateur existe déjà => demande de confirmation de création (homonyme ?)
                    ploopi\db::get()->query("
                        SELECT  id
                        FROM    ploopi_user
                        WHERE   (
                                lastname = '".ploopi\db::get()->addslashes($_POST['user_lastname'])."'
                            AND firstname = '".ploopi\db::get()->addslashes($_POST['user_firstname'])."'
                        )
                        OR login = '".ploopi\db::get()->addslashes($_POST['user_login'])."'
                    ");

                    if(ploopi\db::get()->numrows()) ploopi\output::redirect("admin.php?op=manage_account&confirm");
                }
            }
            else // on vérifie qd même le doublon de login
            {
                // test si login deja existant
                ploopi\db::get()->query("SELECT id FROM ploopi_user WHERE login = '".ploopi\db::get()->addslashes($_POST['user_login'])."'");
                // problème, ce login existe déjà => redirect
                if(ploopi\db::get()->numrows()) ploopi\output::redirect("admin.php?op=manage_account&confirm");
            }
        }

        /**
         * Unicité de l'identifiant SSO (matricule).
         *
         * L'index posé sur sso_uid n'est volontairement pas unique (voir
         * install/system/update_ploopi_2.3.0.sql) : le contrôle est donc
         * applicatif, sur le modèle de celui déjà pratiqué pour le login.
         * Sans lui, deux comptes pourraient porter le même identifiant et
         * l'appariement à la connexion deviendrait ambigu.
         */
        /**
         * Portail auquel le compte est lié : un portail déclaré, ou aucun (lié à sa
         * première connexion). Une autre valeur est ignorée.
         */
        if (isset($_POST['user_sso_provider']) && (!is_string($_POST['user_sso_provider']) || ($_POST['user_sso_provider'] !== '' && !array_key_exists($_POST['user_sso_provider'], ploopi\auth::ssoproviders()))))
            unset($_POST['user_sso_provider']);
        // Base pas encore migrée : pas de colonne où l'enregistrer
        if (!ploopi\auth::ssoprovidercolumn()) unset($_POST['user_sso_provider']);

        if (!empty($_POST['user_sso_uid']) && is_string($_POST['user_sso_uid']))
        {
            $strSsoUid = trim($_POST['user_sso_uid']);
            $_POST['user_sso_uid'] = $strSsoUid;

            // Portail retenu : celui du formulaire, sinon celui déjà enregistré
            $strSsoProvider = isset($_POST['user_sso_provider']) ? $_POST['user_sso_provider'] : (isset($user->fields['sso_provider']) ? (string) $user->fields['sso_provider'] : '');

            // Un seul portail déclaré : le compte lui est lié d'office
            if ($strSsoProvider === '' && ploopi\auth::ssoprovidercolumn() && ($strSsoProvider = ploopi\auth::ssodefaultportal()) !== '') $_POST['user_sso_provider'] = $strSsoProvider;

            // En modification, le compte courant n'est évidemment pas un doublon de lui-même
            if (ploopi\auth::ssouidconflict($strSsoUid, $strSsoProvider, $user->new ? 0 : (int) $user->fields['id']))
            {
                ploopi\session::set(array('system', 'save_user'), $_POST);
                ploopi\session::set(array('system', 'save_user_ssoerror'), $strSsoUid);

                ploopi\output::redirect($user->new ? 'admin.php?op=manage_account' : 'admin.php?op=manage_account&user_id='.intval($user->fields['id']));
            }
        }

        // on efface la sauvegarde des données utilisateur si elles existent
        if (isset($_SESSION['system']['save_user'])) ploopi\session::del(array('system', 'save_user'));
        if (isset($_SESSION['system']['save_user_ssoerror'])) ploopi\session::del(array('system', 'save_user_ssoerror'));

        if (!isset($_POST['user_ticketsbyemail'])) $user->fields['ticketsbyemail'] = 0;
        if (!isset($_POST['user_password_force_update'])) $user->fields['password_force_update'] = 0;
        if (!isset($_POST['user_disabled'])) $user->fields['disabled'] = 0;
        if (!isset($_POST['user_servertimezone'])) $user->fields['servertimezone'] = 0;
        // Colonne entière : sans date, 0 (une chaîne vide est refusée en mode SQL strict)
        if (isset($_POST['user_date_expire'])) $_POST['user_date_expire'] = empty($_POST['user_date_expire']) ? 0 : ploopi\date::local2timestamp($_POST['user_date_expire']);
        if (isset($_POST['user_password_validity'])) $_POST['user_password_validity'] = (int) $_POST['user_password_validity'];

        // Adresse de courriel : format contrôlé côté serveur (le contrôle de saisie de l'écran
        // ne suffit pas) ; rien n'est enregistré, retour à la fiche avec la saisie
        if (isset($_POST['user_email']))
        {
            $_POST['user_email'] = is_string($_POST['user_email']) ? trim($_POST['user_email']) : '';
            if ($_POST['user_email'] != '' && !ploopi\user::isvalidemail($_POST['user_email']))
            {
                if ($user->new)
                {
                    ploopi\session::set(array('system', 'save_user'), array_diff_key($_POST, array_flip(array('usernewpass', 'usernewpass_confirm'))));
                    ploopi\output::redirect('admin.php?wspToolbarItem=tabUsers&usrTabItem=tabUserAdd&error=email');
                }
                ploopi\output::redirect('admin.php?op=modify_user&user_id='.intval($user->fields['id']).'&error=email');
            }
        }

        // Seuls les champs de l'écran : ni la clé, ni l'empreinte du mot de passe, ni l'état des
        // tentatives de connexion ; l'identifiant, à la création seulement
        $user->setvalues(system_allowedvalues($_POST, 'user_', array_merge($user->new ? array('login') : array(), array(
            'civility', 'lastname', 'firstname', 'email', 'phone', 'fax', 'mobile', 'address', 'postalcode', 'city', 'country',
            'building', 'floor', 'office', 'entity', 'service', 'service2', 'function', 'rank', 'number', 'comments', 'color',
            'timezone', 'servertimezone', 'ticketsbyemail', 'date_expire', 'disabled', 'password_force_update', 'password_validity',
            'sso_uid', 'sso_provider'
        ))), 'user_');

        /**
         * En mode SSO, le mot de passe Ploopi n'est plus utilisé : toute
         * tentative d'en définir un est ignorée côté serveur, indépendamment
         * du masquage des champs dans le formulaire.
         */
        if (!ploopi\auth::ispasswordallowed())
        {
            unset($_POST['usernewpass'], $_POST['usernewpass_confirm'], $_POST['useroldpass']);
            $user->fields['password_force_update'] = 0;
            $user->fields['password_validity'] = 0;
            // Compte créé en mode SSO : aucun mot de passe, plutôt qu'une empreinte inexploitable
            if ($user->isnew()) $user->fields['password'] = '';
        }

        // affectation nouveau password
        $passwordok = true;
        if (isset($_POST['usernewpass']) && isset($_POST['usernewpass_confirm']))
        {
            // Règle de mot de passe appliquée côté serveur
            if ($_POST['usernewpass']!='' && $_POST['usernewpass'] == $_POST['usernewpass_confirm'] && ploopi\security::passwordallowed($_POST['usernewpass']))
            {
                $user->setpassword($_POST['usernewpass']);
                if ($_SESSION['ploopi']['modules'][_PLOOPI_MODULE_SYSTEM]['system_generate_htpasswd']) system_generate_htpasswd($user->fields['login'], $_POST['usernewpass']);
            }
            elseif ($_POST['usernewpass'] != '') $passwordok = false;
        }


        // Affectation nouveau mot de passe
        $error = '';

        if (($user->new || isset($_POST['useroldpass'])) && isset($_POST['usernewpass']) && isset($_POST['usernewpass_confirm']))
        {
            if ($user->new || $_POST['usernewpass'] != '')
            {
                // Mots de passes équivalents
                if ($_POST['usernewpass'] == $_POST['usernewpass_confirm'])
                {
                    // Complexité ok
                    if (ploopi\security::passwordallowed($_POST['usernewpass']))
                    {
                        // Affectation du mot de passe
                        $user->setpassword($_POST['usernewpass']);
                        // Mise à jour htpasswd
                        if ($_SESSION['ploopi']['modules'][_PLOOPI_MODULE_SYSTEM]['system_generate_htpasswd']) system_generate_htpasswd($user->fields['login'], $_POST['usernewpass']);
                    }
                    else $error = 'passrejected';
                }
                else $error = 'password';
            }
        }

        // Nouvel utilisateur : rien n'est créé tant que le mot de passe est en erreur
        // (différent de sa confirmation, refusé) ; retour au formulaire avec la saisie
        if ($user->new && ($error != '' || !$passwordok))
        {
            ploopi\session::set(array('system', 'save_user'), array_diff_key($_POST, array_flip(array('usernewpass', 'usernewpass_confirm'))));
            ploopi\output::redirect('admin.php?wspToolbarItem=tabUsers&usrTabItem=tabUserAdd&error='.($error != '' ? $error : 'password'));
        }


        if ($user->new)
        {
            // Échec de l'enregistrement (identifiant trop long, mode SQL strict…) : ni
            // journalisation, ni courriel, ni rattachement ; retour au formulaire
            if (!$user->save())
            {
                ploopi\session::set(array('system', 'save_user'), array_diff_key($_POST, array_flip(array('usernewpass', 'usernewpass_confirm'))));
                ploopi\output::redirect('admin.php?wspToolbarItem=tabUsers&usrTabItem=tabUserAdd&error=save');
            }

            // Envoi du mail de création utilisateur
            if ($_SESSION['system']['level'] == _SYSTEM_GROUPS && ploopi\param::get('system_new_user_mail')) {
                // Recherche de l'espace de travail de rattachement
                $arrParents = $group->getparents();
                $id_workspace = sizeof($arrParents) > 1 ? end($arrParents)['id_workspace'] : $group->fields['id_workspace'];

                $workspace = new ploopi\workspace();
                if ($workspace->open($id_workspace)) {
                    if (!empty($workspace->fields['mail_model']) && !empty($user->fields['email'])) {
                        $arrReplacements = array(
                            '{login}' => $user->fields['login'],
                            '{lastname}' => $user->fields['lastname'],
                            '{firstname}' => $user->fields['firstname'],
                            '{password}' => $_POST['usernewpass'],
                            '{email}' => $user->fields['email'],
                            '{date}' => date('d/m/Y'),
                            '{time}' => date('H:i:s'),
                            '{url}' => _PLOOPI_BASEPATH,
                        );

                        $mail_content = str_replace(array_keys($arrReplacements), array_values($arrReplacements), $workspace->fields['mail_model']);
                        $subject = 'Vos identifiants de connexion pour '.(isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : $_SERVER['SERVER_NAME']);

                        ploopi\mail::send(
                            _PLOOPI_ADMINMAIL,
                            array(
                                array(
                                    'address' => $user->fields['email'],
                                    'name' => trim($user->fields['firstname'].' '.$user->fields['lastname'])
                                )
                            ),
                            $subject,
                            $mail_content,
                            null, null, null, null, false
                        );
                    }
                }
            }


            ploopi\user_action_log::record(_SYSTEM_ACTION_CREATEUSER, "{$user->fields['login']} - {$user->fields['lastname']} {$user->fields['firstname']} (id:{$user->fields['id']})");
        }
        else
        {
            $user->save();
            ploopi\user_action_log::record(_SYSTEM_ACTION_MODIFYUSER, "{$user->fields['login']} - {$user->fields['lastname']} {$user->fields['firstname']} (id:{$user->fields['id']})");
        }

        if (!empty($_SESSION['system']['user_photopath']))
        {
            ploopi\fs::makedir(_PLOOPI_PATHDATA._PLOOPI_SEP.'system');

            // photo temporaire présente => copie dans le dossier définitif
            rename($_SESSION['system']['user_photopath'], $user->getphotopath());
            ploopi\session::del(array('system', 'user_photopath'));
        }

        // Suppression photo
        if (ploopi\session::getvar("deletephoto_{$user->fields['id']}")) $user->deletephoto();

        $reload = ''; // reloadsession or not ?

        if ($_SESSION['system']['level'] == _SYSTEM_WORKSPACES && !empty($workspaceid))
        {
            // modify adminlevel for current workspace/user
            $workspace_user = new ploopi\workspace_user();
            // Seul le niveau vient du formulaire, et au plus celui de l'administrateur connecté
            if ($workspace_user->open($workspaceid, $user->fields['id']) && isset($_POST['userworkspace_adminlevel']) && is_numeric($_POST['userworkspace_adminlevel']) && $_POST['userworkspace_adminlevel'] >= 0 && $_POST['userworkspace_adminlevel'] <= $_SESSION['ploopi']['adminlevel']) {
                if ($workspace_user->fields['adminlevel'] != $_POST['userworkspace_adminlevel']) $reload = '&reloadsession';

                $workspace_user->fields['adminlevel'] = (int) $_POST['userworkspace_adminlevel'];
                $workspace_user->save();
            }
        }

        // Rattachement au groupe : à la création seulement (un compte existant passe par attach_user)
        if ($booCreation && $_SESSION['system']['level'] == _SYSTEM_GROUPS && !empty($groupid))
        {
            $group_user = new ploopi\group_user();
            $group_user->open($groupid, $user->fields['id']);
            $group_user->save();
        }

        if ($passwordok)
        {
            $strNom = strtolower((string) $user->fields['lastname']);
            $alphaTabItem = ($strNom === '' ? 0 : ord($strNom[0])) - 96;
            if ($alphaTabItem < 1 || $alphaTabItem > 26) $alphaTabItem = 98; // #
            ploopi\output::redirect("admin.php?wspToolbarItem=tabUsers&usrTabItem=tabUserList&alphaTabItem={$alphaTabItem}{$reload}");
        }
        else ploopi\output::redirect("admin.php?op=modify_user&user_id={$user->fields['id']}&error=password");
    break;

}

$tabs['tabUserList'] = array(
    'title' => _SYSTEM_LABELTAB_USERLIST,
    'url' => "admin.php?usrTabItem=tabUserList"
);

if ($_SESSION['system']['level'] == _SYSTEM_GROUPS)
{
    $tabs['tabUserAdd'] = array(
        'title' => _SYSTEM_LABELTAB_USERADD,
        'url' => "admin.php?usrTabItem=tabUserAdd"
    );
}

if ($_SESSION['ploopi']['adminlevel'] >= _PLOOPI_ID_LEVEL_GROUPMANAGER)
{
    $tabs['tabUserAttach'] = array(
        'title' => _SYSTEM_LABELTAB_USERATTACH,
        'url' => "admin.php?usrTabItem=tabUserAttach"
    );
}

if ($_SESSION['system']['level'] == _SYSTEM_WORKSPACES)
{
    $tabs['tabGroupList'] = array(
        'title' => _SYSTEM_LABELTAB_GROUPLIST,
        'url' => "admin.php?usrTabItem=tabGroupList"
    );

    if ($_SESSION['ploopi']['adminlevel'] >= _PLOOPI_ID_LEVEL_GROUPMANAGER)
    {
        $tabs['tabGroupAttach'] = array(
            'title' => _SYSTEM_LABELTAB_GROUPATTACH,
            'url' => "admin.php?usrTabItem=tabGroupAttach"
        );
    }
}

if ($_SESSION['system']['level'] == _SYSTEM_GROUPS)
{
    if ($_SESSION['ploopi']['adminlevel'] >= _PLOOPI_ID_LEVEL_GROUPADMIN)
    {
        $tabs['tabUserImport'] = array(
            'title' => _SYSTEM_LABELTAB_USERIMPORT,
            'url' => "admin.php?usrTabItem=tabUserImport"
        );
    }
}

if (!empty($_GET['usrTabItem']))  ploopi\session::set(array('system', 'usrTabItem'), $_GET['usrTabItem']);
if (!isset($_SESSION['system']['usrTabItem'])) ploopi\session::set(array('system', 'usrTabItem'), '');

// ploopi4 : liste et sous-écrans dans la carte de l'entité, sans onglets de second niveau
$booSystemP4 = ploopi\skin::get()->version() >= 4;

if ($booSystemP4) include './modules/system/admin_workspaces_users_head.php';
else
{
    // Onglet choisi, corrigé par create_tabs() (passage par référence) : réécrit par ploopi\session::set()
    $strSystemSel = isset($_SESSION['system']['usrTabItem']) ? $_SESSION['system']['usrTabItem'] : null;
    echo ploopi\skin::get()->create_tabs($tabs, $strSystemSel);
    if (!isset($_SESSION['system']['usrTabItem']) || $_SESSION['system']['usrTabItem'] !== $strSystemSel) ploopi\session::set(array('system', 'usrTabItem'), $strSystemSel);
    echo ploopi\skin::get()->open_simplebloc();
}

switch($_SESSION['system']['usrTabItem'])
{
    case 'tabGroupList':
        switch($op)
        {
            case 'modify_group':
                if (!empty($_GET['orgid']) && is_numeric($_GET['orgid']))
                {
                    $org = new ploopi\group();
                    $org->open($_GET['orgid']);
                    $workspace_group = new ploopi\workspace_group();
                    if (!$workspace_group->open($workspaceid,$_GET['orgid']) || $workspace_group->fields['adminlevel'] > $_SESSION['ploopi']['adminlevel']) ploopi\output::redirect('admin.php?usrTabItem=tabGroupList');

                    if ($booSystemP4) include './modules/system/admin_workspaces_groups.php';
                    else include './modules/system/admin_index_group_form.php';
                }
                else ploopi\output::redirect('admin.php');
            break;

            case 'save_group':
                if (!empty($_GET['orgid']) && is_numeric($_GET['orgid']))
                {
                    // modify adminlevel for current group/user
                    $workspace_group = new ploopi\workspace_group();
                    if (!$workspace_group->open($workspaceid,$_GET['orgid']) || $workspace_group->fields['adminlevel'] > $_SESSION['ploopi']['adminlevel']) ploopi\output::redirect('admin.php');
                    // Au plus son propre niveau
                    if (!isset($_POST['workspacegroup_adminlevel']) || !is_numeric($_POST['workspacegroup_adminlevel']) || $_POST['workspacegroup_adminlevel'] > $_SESSION['ploopi']['adminlevel']) ploopi\output::redirect('admin.php');
                    $workspace_group->setvalues(array('workspacegroup_adminlevel' => $_POST['workspacegroup_adminlevel']),'workspacegroup_');
                    $workspace_group->save();
                    ploopi\output::redirect("admin.php?reloadsession");
                }
                else ploopi\output::redirect('admin.php');
            break;

            case 'detach_group':
                if (!empty($_GET['orgid']) && is_numeric($_GET['orgid']))
                {
                    $workspace_group = new ploopi\workspace_group();
                    if (!$workspace_group->open($workspaceid,$_GET['orgid']) || $workspace_group->fields['adminlevel'] > $_SESSION['ploopi']['adminlevel']) ploopi\output::redirect('admin.php');
                    $workspace_group->delete();

                    ploopi\session::del(array('system', 'groups'));
                    ploopi\session::del(array('system', 'workspaces'));

                    ploopi\output::redirect("admin.php?reloadsession");
                }
                else ploopi\output::redirect('admin.php');
            break;

            default:
                if ($booSystemP4) include './modules/system/admin_workspaces_groups.php';
                else include './modules/system/admin_index_users_grouplist.php';
            break;
        }

    break;

    case 'tabGroupAttach':
        switch($op)
        {
            case 'attach_group':
                case _SYSTEM_GROUPS :
                    // Une seule conversion : la valeur contrôlée est celle qui est enregistrée
                    $intOrgId = !empty($_GET['orgid']) && is_numeric($_GET['orgid']) ? (int) $_GET['orgid'] : 0;
                    $org = new ploopi\group();
                    if ($intOrgId > 0 && system_group_isattachable($intOrgId) && $org->open($intOrgId))
                    {
                        $org->attachtogroup($workspaceid);

                        ploopi\session::del(array('system', 'groups'));
                        ploopi\session::del(array('system', 'workspaces'));

                        ploopi\user_action_log::record(_SYSTEM_ACTION_ATTACHGROUP, "{$org->fields['label']} (id:{$org->fields['id']}) => {$workspace->fields['label']} (id:$workspaceid)");
                        ploopi\output::redirect("admin.php?reloadsession");
                    }
                    else ploopi\output::redirect('admin.php');
            break;

            default:
                if ($booSystemP4)
                {
                    $strAttachType = 'group';
                    include './modules/system/admin_workspaces_attach.php';
                }
                else include './modules/system/admin_index_users_attachgroup.php';
            break;
        }
    break;

    case 'tabUserAttach':
        switch($op)
        {
            case 'attach_user':
                // Une seule conversion : la valeur contrôlée est celle qui est enregistrée
                $intAttachUserId = isset($_GET['userid']) && is_numeric($_GET['userid']) ? (int) $_GET['userid'] : 0;
                $user = new ploopi\user();
                if ($intAttachUserId > 0 && system_user_isattachable($intAttachUserId) && $user->open($intAttachUserId))
                {
                    $alphaTabItem = isset($_GET['alphaTabItem']) ? $_GET['alphaTabItem'] : '';
                    switch ($_SESSION['system']['level'])
                    {
                        case _SYSTEM_GROUPS :
                            $user->attachtogroup($groupid);
                            ploopi\user_action_log::record(_SYSTEM_ACTION_ATTACHUSER, "{$user->fields['login']} - {$user->fields['lastname']} {$user->fields['firstname']} (id:{$user->fields['id']}) => {$group->fields['label']} (id:$groupid)");
                            ploopi\output::redirect("admin.php?reloadsession&alphaTabItem={$alphaTabItem}");
                        break;

                        case _SYSTEM_WORKSPACES :
                            $user->attachtoworkspace($workspaceid);
                            ploopi\user_action_log::record(_SYSTEM_ACTION_ATTACHUSER, "{$user->fields['login']} - {$user->fields['lastname']} {$user->fields['firstname']} (id:{$user->fields['id']}) => {$workspace->fields['label']} (id:$workspaceid)");
                            ploopi\output::redirect("admin.php?reloadsession&alphaTabItem={$alphaTabItem}");
                        break;
                    }
                }
                else ploopi\output::redirect('admin.php');
            break;

            default:
                if ($booSystemP4)
                {
                    $strAttachType = 'user';
                    include './modules/system/admin_workspaces_attach.php';
                }
                else include './modules/system/admin_index_users_attachlist.php';
            break;
        }
    break;

    case 'tabUserList':

        $user = new ploopi\user();

        switch($op)
        {
            case 'modify_user':
                if (!empty($_GET['user_id']) && is_numeric($_GET['user_id']))
                {
                    $user->open($_GET['user_id']);
                    $group_user = new ploopi\group_user();
                    $group_user->open($groupid,$_GET['user_id']);
                    include './modules/system/admin_index_users_form.php';
                }
                else ploopi\output::redirect('admin.php');
            break;

            case 'delete_user':
                if (!empty($_GET['user_id']) && is_numeric($_GET['user_id']))
                {
                    global $admin_redirect;
                    $admin_redirect = true;

                    if ($user->open($_GET['user_id']))
                    {
                        if ($_SESSION['ploopi']['modules'][_PLOOPI_MODULE_SYSTEM]['system_generate_htpasswd']) system_generate_htpasswd($user->fields['login'], '', true);

                        ploopi\user_action_log::record(_SYSTEM_ACTION_DELETEUSER, "{$user->fields['login']} - {$user->fields['lastname']} {$user->fields['firstname']} (id:{$user->fields['id']})");

                        ?>
                        <div style="padding:4px;">
                            <div style="font-weight:bold;">
                                <?php echo str_replace('<LABEL>',$user->fields['login'],_SYSTEM_LABEL_USERDELETE); ?>
                            </div>
                            <?php

                            $user->delete();
                            if ($admin_redirect) ploopi\output::redirect("admin.php?reloadsession");

                            ?>
                            <div style="text-align:right;">
                                <input type="button" class="button" value="<?php echo _PLOOPI_CONTINUE; ?>" onclick="javascript:document.location.href='<?php echo ploopi\crypt::urlencode("admin.php?reloadsession"); ?>'">
                            </div>
                        </div>
                        <?php
                    }
                    else ploopi\output::redirect('admin.php');
                }
                else ploopi\output::redirect('admin.php');
            break;

            case 'attach_user':
                // on efface la sauvegarde des données utilisateur si elles existent
                if (isset($_SESSION['system']['save_user'])) ploopi\session::del(array('system', 'save_user'));

                $user = new ploopi\user();
                if (isset($_GET['user_id']) && is_numeric($_GET['user_id']) && system_user_isattachable($_GET['user_id']) && $user->open($_GET['user_id']))
                {
                    $user->attachtogroup($groupid);

                    $strNom = strtolower((string) $user->fields['lastname']);
                    $alphaTabItem = ($strNom === '' ? 0 : ord($strNom[0])) - 96;
                    if ($alphaTabItem < 1 || $alphaTabItem > 26) $alphaTabItem = 98; // #

                    ploopi\output::redirect("admin.php?reloadsession&usrTabItem=tabUserList&alphaTabItem={$alphaTabItem}");
                }
                else ploopi\output::redirect('admin.php');
            break;

            case 'detach_user':
                if (!empty($_GET['user_id']) && is_numeric($_GET['user_id']))
                {
                    switch ($_SESSION['system']['level'])
                    {
                        case _SYSTEM_GROUPS :
                            // Pas d'utilisateur d'un niveau supérieur à celui de l'administrateur
                            if (!system_user_isdetachable($_GET['user_id'])) ploopi\output::redirect('admin.php');

                            global $admin_redirect;
                            $admin_redirect = true;

                            $user = new ploopi\user();
                            $user->open($_GET['user_id']);

                            $group = new ploopi\group();
                            $group->open($groupid);

                            ploopi\user_action_log::record(_SYSTEM_ACTION_DETACHUSER, "{$user->fields['login']} - {$user->fields['lastname']} {$user->fields['firstname']} (id:{$user->fields['id']}) => {$group->fields['label']} (id:$groupid)");

                            ?>
                            <div style="padding:4px;">
                                <div style="font-weight:bold;">
                                    <?php echo str_replace('<LABELGROUP>',$group->fields['label'],str_replace('<LABELUSER>',$user->fields['login'],_SYSTEM_LABEL_USERDETACH)); ?>
                                </div>
                                <?php
                                $group_user = new ploopi\group_user();
                                $group_user->open($groupid,$_GET['user_id']);
                                $group_user->delete();

                                if ($admin_redirect) ploopi\output::redirect("admin.php?reloadsession");
                                ?>
                                <div style="text-align:right;">
                                    <input type="button" class="button" value="<?php echo _PLOOPI_CONTINUE; ?>" onclick="javascript:document.location.href='<?php echo ploopi\crypt::urlencode("admin.php?reloadsession"); ?>'">
                                </div>
                            </div>
                            <?php
                        break;

                        case _SYSTEM_WORKSPACES :
                            // Comme le détachement en lot : niveau dans l'espace au plus celui de l'administrateur
                            $workspace_user = new ploopi\workspace_user();
                            if (!$workspace_user->open($workspaceid, $_GET['user_id']) || $workspace_user->fields['adminlevel'] > $_SESSION['ploopi']['adminlevel']) ploopi\output::redirect('admin.php');

                            global $admin_redirect;
                            $admin_redirect = true;

                            $user = new ploopi\user();
                            $user->open($_GET['user_id']);

                            $workspace = new ploopi\workspace();
                            $workspace->open($workspaceid);

                            ploopi\user_action_log::record(_SYSTEM_ACTION_DETACHUSER, "{$user->fields['login']} - {$user->fields['lastname']} {$user->fields['firstname']} (id:{$user->fields['id']}) => {$workspace->fields['label']} (id:$workspaceid)");

                            ?>
                            <div style="padding:4px;">
                                <div style="font-weight:bold;">
                                    <?php echo str_replace('<LABELGROUP>',$workspace->fields['label'],str_replace('<LABELUSER>',$user->fields['login'],_SYSTEM_LABEL_USERDETACH)); ?>
                                </div>
                                <?php

                                $workspace_user = new ploopi\workspace_user();
                                $workspace_user->open($workspaceid,$_GET['user_id']);
                                $workspace_user->delete();

                                if ($admin_redirect) ploopi\output::redirect("admin.php?reloadsession");
                                ?>
                                <div style="text-align:right;">
                                    <input type="button" class="button" value="<?php echo _PLOOPI_CONTINUE; ?>" onclick="javascript:document.location.href='<?php echo ploopi\crypt::urlencode("admin.php?reloadsession"); ?>'">
                                </div>
                            </div>
                            <?php
                        break;
                    }
                }
            break;

            /**
             * Détachement d'une sélection d'utilisateurs (liste de ploopi4), mêmes règles
             * que detach_user : seuls les utilisateurs d'un niveau inférieur ou égal à
             * celui de l'administrateur sont détachés (dans un espace, leur niveau dans
             * l'espace ; d'un groupe, leur niveau le plus élevé dans les espaces).
             */
            case 'detach_users':
                if (!empty($_POST['user_id']) && is_array($_POST['user_id']))
                {
                    foreach($_POST['user_id'] as $intUserId)
                    {
                        if (!is_numeric($intUserId)) continue;

                        $user = new ploopi\user();
                        if (!$user->open($intUserId)) continue;

                        switch ($_SESSION['system']['level'])
                        {
                            case _SYSTEM_GROUPS :
                                $group_user = new ploopi\group_user();
                                if ($group_user->open($groupid, $intUserId) && system_user_isdetachable($intUserId))
                                {
                                    ploopi\user_action_log::record(_SYSTEM_ACTION_DETACHUSER, "{$user->fields['login']} - {$user->fields['lastname']} {$user->fields['firstname']} (id:{$user->fields['id']}) => {$group->fields['label']} (id:$groupid)");
                                    $group_user->delete();
                                }
                            break;

                            case _SYSTEM_WORKSPACES :
                                $workspace_user = new ploopi\workspace_user();
                                if ($workspace_user->open($workspaceid, $intUserId) && $_SESSION['ploopi']['adminlevel'] >= $workspace_user->fields['adminlevel'])
                                {
                                    ploopi\user_action_log::record(_SYSTEM_ACTION_DETACHUSER, "{$user->fields['login']} - {$user->fields['lastname']} {$user->fields['firstname']} (id:{$user->fields['id']}) => {$workspace->fields['label']} (id:$workspaceid)");
                                    $workspace_user->delete();
                                }
                            break;
                        }
                    }
                }
                ploopi\output::redirect("admin.php?reloadsession");
            break;

            default:
                if ($booSystemP4) include './modules/system/admin_workspaces_users.php';
                else include './modules/system/admin_index_users_list.php';
            break;

        }
    break;

    case 'tabUserAdd':
        $user = new ploopi\user();

        switch($op)
        {
            case 'modify_user':
                if (!empty($_GET['user_id']) && is_numeric($_GET['user_id'])) include './modules/system/admin_index_users_form.php';
                else ploopi\output::redirect('admin.php');
            break;

            default:
                $user->init_description();
                $user->fields['id']=-1;
                include './modules/system/admin_index_users_form.php';
            break;
        }
    break;

    case 'tabUserImport':
        // ploopi4 : envoi, aperçu et compte rendu refondus (l'import lui-même ne change pas)
        if ($booSystemP4 && in_array($op, array('', 'end', 'preview')))
        {
            include './modules/system/admin_workspaces_import.php';
            break;
        }

        switch($op)
        {
            case 'end':
                ?>
                <div class="system_bandeau"><strong>Import d'un fichier CSV contenant des utilisateurs :</strong></div>
                <div style="padding:4px;">Traitement terminé</div>
                <?php
                if (!empty($_SESSION['system']['user_import_errors']))
                {
                    ?>
                    <div style="padding:4px;">
                        <?php
                        foreach($_SESSION['system']['user_import_errors'] as $strMsg)
                        {
                            ?>
                            <p class="ploopi_va">
                                <img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/system/attention.png" style="margin-right:4px;" />
                                <span><?php echo ploopi\str::htmlentities($strMsg); ?></span>
                            </p>
                            <?php
                        }
                        ?>
                    </div>
                    <?php
                }
                ?>
                <div style="padding:4px;"><input type="button" class="button" value="Retour" onclick="javascript:document.location.href='<?php echo ploopi\crypt::urlencode("admin.php?usrTabItem=tabUserImport"); ?>';" /></div>
                <?php
            break;

            case 'import':
                // Erreurs d'import, rangées en un bloc une fois l'import traité (ploopi\session::set)
                $arrSystemImportErrors = array();

                $arrSystemUserImport = system_userimport();

                // Colonnes admises : celles de l'écran, ni la clé, ni l'état du compte
                $arrImportFields = array(
                    'login', 'password', 'civility', 'lastname', 'firstname', 'email', 'phone', 'fax', 'mobile', 'address', 'postalcode',
                    'city', 'country', 'building', 'floor', 'office', 'entity', 'service', 'service2', 'function', 'rank', 'number',
                    'comments', 'color', 'timezone', 'servertimezone', 'ticketsbyemail', 'date_expire', 'disabled',
                    'password_force_update', 'password_validity', 'sso_uid', 'sso_provider'
                );

                if (!empty($arrSystemUserImport))
                {
                    for ($intI = 1; $intI < count($arrSystemUserImport); $intI++)
                    {
                        $objUser = new ploopi\user();
                        $objUser->init_description();

                        $intJ = 0;
                        foreach($arrSystemUserImport[0] as $strFieldName)
                        {
                            if (isset($arrSystemUserImport[$intI][$intJ]))
                            {
                                // Un champ proposé par l'écran d'import, et qui existe
                                if (in_array($strFieldName, $arrImportFields, true) && isset($objUser->fields[$strFieldName]))
                                {
                                    // Même filtre qu'à la saisie, mot de passe compris : celui que tape
                                    // l'utilisateur à la connexion est filtré aussi
                                    $objUser->fields[$strFieldName] = ploopi\security::filtervar($arrSystemUserImport[$intI][$intJ]);
                                }
                            }
                            $intJ++;
                        }

                        // On vérifie que le login n'existe pas déjà
                        // ainsi que, le cas échéant, l'identifiant SSO : un numéro de
                        // matricule ne peut désigner qu'un seul compte.
                        $strImportWhere = "login = '".ploopi\db::get()->addslashes($objUser->fields['login'])."'";

                        // Comme à la saisie : l'identifiant SSO est apparié tel que le portail le transmet, sans espaces autour
                        if (isset($objUser->fields['sso_uid'])) $objUser->fields['sso_uid'] = trim((string) $objUser->fields['sso_uid']);

                        // Portail du compte : un portail déclaré, sinon aucun (lié à sa première connexion)
                        if (isset($objUser->fields['sso_provider'])) {
                            $objUser->fields['sso_provider'] = trim((string) $objUser->fields['sso_provider']);
                            if ($objUser->fields['sso_provider'] !== '' && !array_key_exists($objUser->fields['sso_provider'], ploopi\auth::ssoproviders())) $objUser->fields['sso_provider'] = '';
                        }

                        // Un seul portail déclaré : le compte lui est lié d'office
                        if (!empty($objUser->fields['sso_uid']) && empty($objUser->fields['sso_provider']) && ploopi\auth::ssoprovidercolumn() && ($strImportPortail = ploopi\auth::ssodefaultportal()) !== '')
                            $objUser->fields['sso_provider'] = $strImportPortail;

                        ploopi\db::get()->query("
                            SELECT  login
                            FROM    ploopi_user
                            WHERE   {$strImportWhere}
                        ");

                        // Adresse de courriel mal formée : le compte est créé sans adresse, l'anomalie est rapportée
                        if (isset($objUser->fields['email']))
                        {
                            $objUser->fields['email'] = trim((string) $objUser->fields['email']);
                            if ($objUser->fields['email'] != '' && !ploopi\user::isvalidemail($objUser->fields['email']))
                            {
                                $arrSystemImportErrors[] = "Adresse de courriel mal formée pour le login '{$objUser->fields['login']}' : '{$objUser->fields['email']}' (compte créé sans adresse)";
                                $objUser->fields['email'] = '';
                            }
                        }

                        // Mot de passe : même règle qu'à la saisie ; sans objet quand la connexion ne
                        // passe que par le portail SSO
                        $strImportPassword = (string) $objUser->fields['password'];

                        if (ploopi\auth::ispasswordallowed() && !ploopi\security::passwordallowed($strImportPassword))
                        {
                            $arrSystemImportErrors[] = "Mot de passe refusé pour le login '{$objUser->fields['login']}' : trop court ou trop simple (compte non créé)";
                        }
                        // Ni login identique, ni identifiant SSO déjà attribué pour ce portail
                        elseif (!ploopi\db::get()->numrows() && !ploopi\auth::ssouidconflict(isset($objUser->fields['sso_uid']) ? $objUser->fields['sso_uid'] : '', isset($objUser->fields['sso_provider']) ? $objUser->fields['sso_provider'] : ''))
                        {
                            if (ploopi\auth::ispasswordallowed()) $objUser->setpassword($strImportPassword);
                            else $objUser->fields['password'] = '';

                            // On ajoute l'utilisateur (échec : ni courriel, ni rattachement)
                            if (!$objUser->save())
                            {
                                $arrSystemImportErrors[] = "Enregistrement refusé pour le login '{$objUser->fields['login']}'";
                                continue;
                            }

                            // Envoi du mail de création utilisateur
                            if ($_SESSION['system']['level'] == _SYSTEM_GROUPS && ploopi\param::get('system_new_user_mail')) {
                                // Recherche de l'espace de travail de rattachement
                                $arrParents = $group->getparents();
                                $id_workspace = sizeof($arrParents) > 1 ? end($arrParents)['id_workspace'] : $group->fields['id_workspace'];

                                $workspace = new ploopi\workspace();
                                if ($workspace->open($id_workspace)) {
                                    if (!empty($workspace->fields['mail_model']) && !empty($objUser->fields['email'])) {
                                        $arrReplacements = array(
                                            '{login}' => $objUser->fields['login'],
                                            '{lastname}' => $objUser->fields['lastname'],
                                            '{firstname}' => $objUser->fields['firstname'],
                                            '{password}' => $strImportPassword,
                                            '{email}' => $objUser->fields['email'],
                                            '{date}' => date('d/m/Y'),
                                            '{time}' => date('H:i:s'),
                                            '{url}' => _PLOOPI_BASEPATH,
                                        );

                                        $mail_content = str_replace(array_keys($arrReplacements), array_values($arrReplacements), $workspace->fields['mail_model']);
                                        $subject = 'Vos identifiants de connexion pour '.(isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : $_SERVER['SERVER_NAME']);

                                        ploopi\mail::send(
                                            _PLOOPI_ADMINMAIL,
                                            array(
                                                array(
                                                    'address' => $objUser->fields['email'],
                                                    'name' => trim($objUser->fields['firstname'].' '.$objUser->fields['lastname'])
                                                )
                                            ),
                                            $subject,
                                            $mail_content,
                                            null, null, null, null, false
                                        );
                                    }
                                }
                            }

                            // On le rattache au groupe sélectionné
                            $objUser->attachtogroup($groupid);
                        }
                        else
                        {
                            $arrSystemImportErrors[] = "Un utilisateur existe déjà avec le login '{$objUser->fields['login']}'";
                        }
                    }
                }

                ploopi\session::set(array('system', 'user_import_errors'), $arrSystemImportErrors);

                // Import traité : le fichier, mots de passe compris, n'est pas conservé
                system_userimport(array());

                ploopi\output::redirect("admin.php?usrTabItem=tabUserImport&op=end");
            break;

            case 'preview':
                include_once './modules/system/admin_index_users_preview.php';
            break;

            default:
                include_once './modules/system/admin_index_users_import_form.php';
            break;
        }
    break;

}

if (!$booSystemP4) echo ploopi\skin::get()->close_simplebloc();
?>
