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
 * Interfaces systèmes intégrables dans le template frontoffice (EXPERIMENTAL !)
 *
 * @package system
 * @subpackage template
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 *
 * @todo Finaliser/Tester/Renforcer
 */

/**
 * Initialisation du module
 */

ploopi\module::init('system');

if (!isset($op)) $op = '';

switch($op)
{
    case 'showtickets':
        $template_body->assign_block_vars("switch_content_module_system.switch_tickets", array());

        $template_body->assign_block_vars('switch_content_module_system.switch_tickets.menu' , array(
                                'LABEL' => 'Messages reçus',
                                'URL' => ploopi\crypt::urlencode("index.php?modcontent={$template_moduleid}&op=showtickets&menu=received"),
                                'SELECTED' => (!isset($_GET['menu']) || (isset($_GET['menu']) && $_GET['menu'] == 'received')) ? 'sel' : 'notsel'
                                )
                            );

        $template_body->assign_block_vars('switch_content_module_system.switch_tickets.menu' , array(
                                'LABEL' => 'Messages envoyés',
                                'URL' => ploopi\crypt::urlencode("index.php?modcontent={$template_moduleid}&op=showtickets&menu=sent"),
                                'SELECTED' => (isset($_GET['menu']) && $_GET['menu'] == 'sent') ? 'sel' : 'notsel'
                                )
                            );

        if (!isset($_GET['menu']) || (isset($_GET['menu']) && $_GET['menu'] == 'received'))
        {
            $template_body->assign_vars(array('TICKETS_TITLE' => 'Messages reçus'));

            $sql =  "
                    SELECT      t.id,
                                t.title,
                                t.message,
                                t.timestp,
                                t.object_label,
                                t.id_object,
                                t.id_record,
                                td.*,
                                u.login,
                                u.firstname,
                                u.lastname,
                                m.label as module_name,
                                o.label as object_name,
                                o.script
                    FROM        ploopi_ticket t,
                                ploopi_ticket_dest td
                    LEFT JOIN   ploopi_user u ON t.id_user = u.id
                    LEFT JOIN   ploopi_module m ON t.id_module = m.id
                    LEFT JOIN   ploopi_mb_object o ON t.id_object = o.id AND m.id_module_type = o.id_module_type
                    WHERE       td.id_user = {$_SESSION['ploopi']['userid']}
                    AND         td.id_ticket = t.id
                    AND         td.deleted = 0
                    AND         t.id = t.root_id
                    ORDER BY    t.timestp DESC
                    ";
            $rs = ploopi\db::get()->query($sql);

            while ($fields = ploopi\db::get()->fetchrow($rs))
            {
                $ld = ploopi\date::timestamp2local($fields['timestp']);
                if (!$fields['opened']) $puce = '#ff2020';
                elseif (!$fields['done']) $puce = '#2020ff';
                else $puce = '#20ff20';

                $template_body->assign_block_vars('switch_content_module_system.switch_tickets.tickets' , array(
                                    'ID' => $fields['id'],
                                    'TITLE' => ploopi\ticket::displaytitle($fields['title']),
                                    'MESSAGE' => ploopi\str::nl2br($fields['message']),
                                    'DATE' => $ld['date'],
                                    'TIME' => $ld['time'],
                                    'COLOR' => $puce,
                                    'USER_LOGIN' => ploopi\str::htmlentities($fields['login']),
                                    'USER_FIRSTNAME' => ploopi\str::htmlentities($fields['firstname']),
                                    'USER_LASTNAME' => ploopi\str::htmlentities($fields['lastname']),
                                    'MODULE_LABEL' => ploopi\str::htmlentities($fields['module_label']),
                                    'OBJECT_LABEL' => ploopi\str::htmlentities($fields['object_label']),
                                    'OBJECT_SCRIPT' => $fields['script']
                                    )
                                );
            }
        }

        if (isset($_GET['menu']) && $_GET['menu'] == 'sent')
        {
            $template_body->assign_vars(array('TICKETS_TITLE' => 'Messages envoyés'));

            $sql =  "
                    SELECT      t.id,
                                t.title,
                                t.message,
                                t.timestp,
                                t.object_label,
                                t.id_object,
                                t.id_record,
                                td.*,
                                u.login,
                                u.firstname,
                                u.lastname,
                                u2.login as sender_login,
                                u2.firstname as sender_firstname,
                                u2.lastname as sender_lastname,
                                m.label as module_name,
                                o.label as object_name,
                                o.script
                    FROM        ploopi_ticket t,
                                ploopi_ticket_dest td

                    LEFT JOIN   ploopi_user u ON td.id_user = u.id
                    LEFT JOIN   ploopi_module m ON t.id_module = m.id
                    LEFT JOIN   ploopi_mb_object o ON t.id_object = o.id AND m.id_module_type = o.id_module_type
                    LEFT JOIN   ploopi_user u2 ON t.id_user = u2.id
                    WHERE       t.id_user = {$_SESSION['ploopi']['userid']}
                    AND         t.deleted = 0
                    AND         t.id = t.root_id
                    AND         t.id = td.id_ticket

                    ORDER BY    t.timestp DESC
                    ";
            $rs = ploopi\db::get()->query($sql);

            $tickets = array();

            while ($fields = ploopi\db::get()->fetchrow($rs))
            {
                $tickets[$fields['id']]['fields'] = $fields;
                $tickets[$fields['id']]['dest'][$fields['id_user']]['id'] = $fields['id_user'];
                $tickets[$fields['id']]['dest'][$fields['id_user']]['firstname'] = $fields['firstname'];
                $tickets[$fields['id']]['dest'][$fields['id_user']]['lastname'] = $fields['lastname'];
                $tickets[$fields['id']]['dest'][$fields['id_user']]['login'] = $fields['login'];
                $tickets[$fields['id']]['dest'][$fields['id_user']]['opened'] = $fields['opened'];
                $tickets[$fields['id']]['dest'][$fields['id_user']]['done'] = $fields['done'];
                $tickets[$fields['id']]['dest'][$fields['id_user']]['deleted'] = $fields['deleted'];
                $tickets[$fields['id']]['dest'][$fields['id_user']]['opened_timestp'] = $fields['opened_timestp'];
                $tickets[$fields['id']]['dest'][$fields['id_user']]['done_timestp'] = $fields['done_timestp'];
                $tickets[$fields['id']]['dest'][$fields['id_user']]['deleted_timestp'] = $fields['deleted_timestp'];
            }

            foreach($tickets as $id => $ticket)
            {
                $fields = $ticket['fields'];
                $ld = ploopi\date::timestamp2local($fields['timestp']);

                $ticket_status = 2; // 0 = nothing done // 1 = opened // 2 = done

                foreach ($ticket['dest'] as $dest)
                {
                    if ($dest['opened'] && !$dest['done'] && $ticket_status == 2) $ticket_status = 1;
                    elseif (!$dest['opened'] && !$dest['done']) $ticket_status = 0;

                    switch($ticket_status)
                    {
                        case '1':
                            $puce = '#2020ff';
                        break;

                        case '2':
                            $puce = '#20ff20';
                        break;

                        default:
                            $puce = '#ff2020';
                        break;
                    }
                }

                $template_body->assign_block_vars('switch_content_module_system.switch_tickets.tickets' , array(
                                    'ID' => $fields['id'],
                                    'TITLE' => ploopi\ticket::displaytitle($fields['title']),
                                    'MESSAGE' => ploopi\str::nl2br($fields['message']),
                                    'DATE' => $ld['date'],
                                    'TIME' => $ld['time'],
                                    'COLOR' => $puce,
                                    'USER_LOGIN' => ploopi\str::htmlentities($fields['sender_login']),
                                    'USER_FIRSTNAME' => ploopi\str::htmlentities($fields['sender_firstname']),
                                    'USER_LASTNAME' => ploopi\str::htmlentities($fields['sender_lastname']),
                                    'MODULE_LABEL' => ploopi\str::htmlentities($fields['module_label']),
                                    'OBJECT_LABEL' => ploopi\str::htmlentities($fields['object_label']),
                                    'OBJECT_SCRIPT' => $fields['script']
                                    )
                                );

                $template_body->assign_block_vars('switch_content_module_system.switch_tickets.tickets.switch_dest' , array());

                foreach ($ticket['dest'] as $dest)
                {
                    if (!$dest['opened']) $puce = '#ff2020';
                    elseif (!$dest['done']) $puce = '#2020ff';
                    else $puce = '#20ff20';

                    $template_body->assign_block_vars('switch_content_module_system.switch_tickets.tickets.switch_dest.dest' , array(
                                        'COLOR' => $puce,
                                        'NAME' => ploopi\str::htmlentities("{$dest['firstname']} {$dest['lastname']} ({$dest['login']})"),
                                        )
                                    );
                }

            }
        }

    break;

    case 'saveprofile':
    case 'showprofile':
        $template_body->assign_block_vars("switch_content_module_system.switch_profile", array());
        $user = new ploopi\user();
        $user->open($_SESSION['ploopi']['userid']);

        // Écriture sous l'identité de la session : jeton exigé (celui du frontoffice connecté)
        if ($op == 'saveprofile' && !ploopi\loader::checktoken()) ploopi\output::redirect('./?modcontent='._PLOOPI_MODULE_SYSTEM.'&op=showprofile');

        if ($op == 'saveprofile')
        {
            // Champs de profil seulement, comme dans « Mon espace » (modules/system/public.php) :
            // ni identifiant, ni état du compte, ni identité SSO, que seul un administrateur modifie
            $arrProfileFields = array('lastname', 'firstname', 'civility', 'entity', 'service', 'service2', 'function', 'rank', 'number', 'phone', 'mobile', 'fax', 'email', 'building', 'floor', 'office', 'address', 'postalcode', 'city', 'country', 'ticketsbyemail', 'servertimezone', 'timezone', 'color', 'comments');
            $arrProfileValues = array();
            foreach($arrProfileFields as $strField) if (isset($_POST["user_{$strField}"])) $arrProfileValues["user_{$strField}"] = $_POST["user_{$strField}"];
            // Adresse de courriel mal formée : l'adresse enregistrée est conservée (contrôle côté serveur,
            // en plus du contrôle de saisie de l'écran)
            $booEmailError = false;
            if (isset($arrProfileValues['user_email']))
            {
                $arrProfileValues['user_email'] = is_string($arrProfileValues['user_email']) ? trim($arrProfileValues['user_email']) : '';
                if ($arrProfileValues['user_email'] != '' && !ploopi\user::isvalidemail($arrProfileValues['user_email']))
                {
                    unset($arrProfileValues['user_email']);
                    $booEmailError = true;
                }
            }

            $user->setvalues($arrProfileValues, 'user_');
            $passwordok = true;
            // En mode SSO, le mot de passe Ploopi n'est plus utilisé : la modification est ignorée
            $userx_password = (isset($_POST['userx_password']) && ploopi\auth::ispasswordallowed()) ? trim($_POST['userx_password']) : '';
            $userx_passwordconfirm = isset($_POST['userx_passwordconfirm']) ? trim($_POST['userx_passwordconfirm']) : '';
            if ($userx_password != '')
            {
                // Mots de passe équivalents et complexité ok : empreinte bcrypt via setpassword()
                if ($userx_password == $userx_passwordconfirm && ploopi\security::passwordallowed($userx_password)) $user->setpassword($userx_password);
                else $passwordok = false;
            }
            $user->save();
            ploopi\output::redirect('./?modcontent='._PLOOPI_MODULE_SYSTEM.'&op=showprofile&reloadsession&ok='.$passwordok);
        }

        if (isset($ok))
        {
            if (!$ok)  $template_body->assign_block_vars("switch_content_module_system.switch_profile.switch_userprofile_passworderror", array());
            $template_body->assign_block_vars("switch_content_module_system.switch_profile.switch_userprofile_saved", array());
        }

        $user->totemplate($template_body, 'USERPROFILE_');
        $template_body->assign_var('USERPROFILE_VALIDATE' , ploopi\str::htmlentities(ploopi\crypt::urlencode('index.php?modcontent='._PLOOPI_MODULE_SYSTEM.'&op=saveprofile')));
    break;

}

?>

