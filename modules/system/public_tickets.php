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
 * Interface de gestion des tickets.
 * Permet de consulter / envoyer / trier / supprimer les tickets
 *
 * @package system
 * @subpackage public
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

/**
 * Gestion du filtrage
 */
if (isset($_GET['filtertype'])) ploopi\session::set(array('tickets', 'filtertype'), $_GET['filtertype']);
if (!isset($_SESSION['tickets']['filtertype'])) ploopi\session::set(array('tickets', 'filtertype'), 'incomingbox');
$filtertype = $_SESSION['tickets']['filtertype'];

if (isset($_GET['sort'])) ploopi\session::set(array('tickets', 'sort'), $_GET['sort']);
if (!isset($_SESSION['tickets']['sort'])) ploopi\session::set(array('tickets', 'sort'), 'datereply');
$sort = $_SESSION['tickets']['sort'];

// Gabarits de génération 4 : rendu de public_tickets_p4.php, après le chargement des messages
$booSystemP4 = ploopi\skin::get()->version() >= 4;

/**
 * Recherche (ploopi4) : titre, contenu et expéditeur. Terme gardé en session, comme le
 * filtre de l'annuaire, jusqu'à tickets_search_reset.
 */
if (isset($_POST['tickets_search'])) ploopi\session::set(array('tickets', 'search'), mb_substr(trim((string) $_POST['tickets_search']), 0, 100));
if (isset($_GET['tickets_search_reset'])) ploopi\session::set(array('tickets', 'search'), '');
$strSearch = ($booSystemP4 && isset($_SESSION['tickets']['search'])) ? (string) $_SESSION['tickets']['search'] : '';

if (!$booSystemP4)
{
    echo ploopi\skin::get()->create_pagetitle(_PLOOPI_LABEL_MYWORKSPACE);
    echo ploopi\skin::get()->open_simplebloc(_PLOOPI_LABEL_MYTICKETS);
}

$where = '';
switch($filtertype)
{
    case 'all':
    break;

    case 'sendbox':
        $where = " AND u.id = {$_SESSION['ploopi']['userid']} ";
    break;

    case 'incomingbox':
        // $where = " AND ( u.id != {$_SESSION['ploopi']['userid']} OR isnull(u.id) OR td.id_user = {$_SESSION['ploopi']['userid']})";
        $where = " AND td.id_user = {$_SESSION['ploopi']['userid']}";
    break;

    /*
    case 'tovalidate':
        $where = " AND t.id_user <> {$_SESSION['ploopi']['userid']} AND t.needed_validation > 0 AND t.status < ".ploopi\ticket::DONE;
    break;

    case 'waitingvalidation':
        $where = " AND t.id_user = {$_SESSION['ploopi']['userid']} AND t.needed_validation > 0 AND t.status < ".ploopi\ticket::DONE;
    break;
    */
}

if ($strSearch !== '')
{
    // Terme cherché tel quel (jokers % et _ échappés), et sous la forme d'entités HTML
    // que gardent les messages enregistrés par les anciens éditeurs (&eacute;…)
    $arrSearchSql = array();
    foreach(array_unique(array($strSearch, ploopi\str::htmlentities($strSearch))) as $strTerm)
    {
        $strLike = "LIKE '%".ploopi\db::get()->addslashes(addcslashes($strTerm, '%_\\'))."%'";
        $arrSearchSql[] = "t.title {$strLike} OR t.message {$strLike}";
    }
    $strLike = "LIKE '%".ploopi\db::get()->addslashes(addcslashes($strSearch, '%_\\'))."%'";
    $arrSearchSql[] = "u.login {$strLike} OR CONCAT_WS(' ', u.firstname, u.lastname) {$strLike} OR CONCAT_WS(' ', u.lastname, u.firstname) {$strLike}";
    $where .= ' AND ('.implode(' OR ', $arrSearchSql).')';
}

$orderby = '';
switch($sort)
{
    case 'dateticket':
        $orderby = " ORDER BY t.timestp DESC ";
    break;

    case 'datereply':
        $orderby = " ORDER BY t.lastreply_timestp DESC, t.timestp DESC ";
    break;
}

// vérification du droit de visualisation des personnes concernées
$usr=new ploopi\user();
$usr->open($_SESSION['ploopi']['userid']);

// liste des users visibles par le user courant
$lstusers=$usr->getgroups();
// liste des espaces de travail rattachés
$lstworkspace=array_keys($usr->getworkspaces());

$sql =  "
        SELECT      t.id, t.title,
                    t.message,
                    t.needed_validation,
                    t.delivery_notification,
                    t.timestp,
                    t.lastreply_timestp,
                    t.lastedit_timestp,
                    t.object_label,
                    t.id_object,
                    t.id_record,
                    t.id_module,
                    t.id_workspace,
                    t.parent_id,
                    t.root_id,
                    t.count_read,
                    t.count_replies,
                    t.id_user AS sender_uid,

                    u.id as sender_user_id,
                    IFNULL(u.login, 'system') as login,
                    IFNULL(u.firstname, 'Système') as firstname,
                    IFNULL(u.lastname, '') as lastname,

                    tw.notify,

                    td.id_user,

                    m.label as module_name,
                    mt.label as module_type,

                    o.label as object_name,
                    o.script

        FROM        ploopi_ticket t

        INNER JOIN  ploopi_ticket_dest td
        ON          td.id_ticket = t.id

        LEFT JOIN   ploopi_ticket_watch tw
        ON          tw.id_ticket = t.id
        AND         tw.id_user = {$_SESSION['ploopi']['userid']}

        LEFT JOIN   ploopi_user u
        ON          u.id = t.id_user

        LEFT JOIN   ploopi_module m
        ON          t.id_module = m.id

        LEFT JOIN   ploopi_module_type mt
        ON          mt.id = m.id_module_type

        LEFT JOIN   ploopi_mb_object o
        ON          t.id_object = o.id
        AND         m.id_module_type = o.id_module_type

        WHERE       ((t.id_user = {$_SESSION['ploopi']['userid']} AND t.deleted = 0) OR (td.id_user = {$_SESSION['ploopi']['userid']} AND td.deleted = 0))

        {$where}

        group by t.id

        {$orderby}
        ";

$rs = ploopi\db::get()->query($sql);

$tickets = array();

while ($fields = ploopi\db::get()->fetchrow($rs))
{
    $fields['status'] = ploopi\ticket::DONE;
    if (!isset($tickets[$fields['id']])) $tickets[$fields['id']] = $fields;
}

$ticket_list = implode(',',array_keys($tickets));

if (!empty($ticket_list))
{
    // get dest users & state for all tickets
    $sql =  "
            SELECT      td.id_ticket,
                        ts.status,
                        ts.timestp,
                        u.id,
                        u.login,
                        u.firstname,
                        u.lastname

            FROM        ploopi_ticket_dest td

            LEFT JOIN   ploopi_ticket_status ts
            ON          ts.id_ticket = td.id_ticket
            AND         ts.id_user = td.id_user

            LEFT JOIN   ploopi_user u
            ON          td.id_user = u.id

            WHERE       td.id_ticket IN ({$ticket_list})
            ";

    $rs = ploopi\db::get()->query($sql);

    while ($fields = ploopi\db::get()->fetchrow($rs))
    {
        if (!isset($tickets[$fields['id_ticket']]['dest'][$fields['id']]))
        {
            $tickets[$fields['id_ticket']]['dest'][$fields['id']] = (!is_null($fields['login'])) ? array( 'login' => $fields['login'], 'firstname' => $fields['firstname'], 'lastname' => $fields['lastname']) : array( 'login' => '<i>Supprimé</i>', 'firstname' => '', 'lastname' => '<i>Supprimé</i>');
        }

        if (!is_null($fields['status'])) $tickets[$fields['id_ticket']]['dest'][$fields['id']]['status'][$fields['status']] = $fields['timestp'];

        if (empty($fields['status'])) $fields['status'] = ploopi\ticket::NONE;

        if (empty($tickets[$fields['id_ticket']]['dest'][$fields['id']]['final_status'])) $tickets[$fields['id_ticket']]['dest'][$fields['id']]['final_status'] = ploopi\ticket::NONE;

        if ($fields['status'] > $tickets[$fields['id_ticket']]['dest'][$fields['id']]['final_status']) $tickets[$fields['id_ticket']]['dest'][$fields['id']]['final_status'] = $fields['status'];
    }

    foreach($tickets as $ticket)
    {
        foreach($ticket['dest'] as $dest)
        {
            if ($dest['final_status'] < $tickets[$ticket['id']]['status']) $tickets[$ticket['id']]['status'] = $dest['final_status'];
        }
    }
}

if ($filtertype == 'tovalidate' || $filtertype == 'waitingvalidation')
{
    //echo "test";
}

if ($booSystemP4)
{
    include './modules/system/public_tickets_p4.php';
    return;
}
?>

<div id="system_tickets_titlebar">
    <?php
    $nb_tickets_page = 20;
    $numrows = sizeof($tickets);
    $nbpage = ($numrows - $numrows % $nb_tickets_page) / $nb_tickets_page + ($numrows % $nb_tickets_page > 0);
    if (isset($_GET['page'])) $page = $_GET['page'];
    else $page = 1;

    if ($nbpage>0)
    {
        ?>
        <div style="float:right;">
            <div style="float:left;">page :&nbsp;</div>
            <?php
            for ($p = 1; $p <= $nbpage; $p++)
            {
                ?>
                <a class="system_tickets_page<?php if ($p==$page) echo '_sel'; ?>" href="<?php echo ploopi\crypt::urlencode("admin.php?op=tickets&page={$p}"); ?>"><?php echo $p; ?></a>
                <?php
            }
            ?>
        </div>
        <?php
    }
    ?>

    <div>
        <a id="system_tickets_button" href="javascript:void(0);" onclick="javascript:ploopi.tickets.create(event, null, null, null, null, true);">
            <p class="ploopi_va">
               <img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/tickets/newticket.png" /><span>&nbsp;<?php echo _PLOOPI_LABEL_NEWTICKET; ?></span>
            </p>
        </a>

        <a id="system_tickets_button" href="<?php echo ploopi\crypt::urlencode("admin.php?ploopi_mainmenu="._PLOOPI_MENU_MYWORKSPACE."&op=tickets&filtertype=incomingbox"); ?>" <?php if ($filtertype=='incomingbox') echo 'style="font-weight:bold;"'; ?>>
            <p class="ploopi_va">
               <img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/tickets/incomingbox.png" /><span>&nbsp;<?php echo _SYSTEM_LABEL_TICKETS_INCOMINGBOX; ?></span>
            </p>
        </a>

        <a id="system_tickets_button" href="<?php echo ploopi\crypt::urlencode("admin.php?ploopi_mainmenu="._PLOOPI_MENU_MYWORKSPACE."&op=tickets&filtertype=sendbox"); ?>" <?php if ($filtertype=='sendbox') echo 'style="font-weight:bold;"'; ?>>
            <p class="ploopi_va">
               <img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/tickets/sendbox.png" /><span>&nbsp;<?php echo _SYSTEM_LABEL_TICKETS_SENDBOX; ?></span>
            </p>
        </a>

        <a id="system_tickets_button" href="<?php echo ploopi\crypt::urlencode("admin.php?ploopi_mainmenu="._PLOOPI_MENU_MYWORKSPACE."&op=tickets&filtertype=all"); ?>" <?php if ($filtertype=='all') echo 'style="font-weight:bold;"'; ?>>
            <p class="ploopi_va">
               <img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/tickets/alltickets.png" /><span>&nbsp;<?php echo _SYSTEM_LABEL_TICKETS_ALL; ?></span>
            </p>
        </a>

        <div style="clear:both;text-align:right;">
            <b>Tri:</b>
            <a <?php if ($sort=='dateticket') echo 'style="font-weight:bold;"'; ?> href="<?php echo ploopi\crypt::urlencode("admin.php?ploopi_mainmenu="._PLOOPI_MENU_MYWORKSPACE."&op=tickets&sort=dateticket"); ?>">Date des messages</a>&nbsp;-
            <a <?php if ($sort=='datereply') echo 'style="font-weight:bold;"'; ?> href="<?php echo ploopi\crypt::urlencode("admin.php?ploopi_mainmenu="._PLOOPI_MENU_MYWORKSPACE."&op=tickets&sort=datereply"); ?>">Date des réponses</a>&nbsp;
        </div>

        <?php
        /*
         * Ancien filtage
        <div style="clear:both;">
            <b>Filtre:</b>
            <a <?php if ($filtertype=='incomingbox') echo 'style="font-weight:bold;"'; ?> href="<?php echo ploopi\crypt::urlencode("admin.php?ploopi_mainmenu="._PLOOPI_MENU_MYWORKSPACE."&op=tickets&filtertype=incomingbox"); ?>"><?php echo _SYSTEM_LABEL_TICKETS_INCOMINGBOX; ?></a>&nbsp;-
            <a <?php if ($filtertype=='sendbox') echo 'style="font-weight:bold;"'; ?> href="<?php echo ploopi\crypt::urlencode("admin.php?ploopi_mainmenu="._PLOOPI_MENU_MYWORKSPACE."&op=tickets&filtertype=sendbox"); ?>"><?php echo _SYSTEM_LABEL_TICKETS_SENDBOX; ?></a>&nbsp;-
            <a <?php if ($filtertype=='all') echo 'style="font-weight:bold;"'; ?> href="<?php echo ploopi\crypt::urlencode("admin.php?ploopi_mainmenu="._PLOOPI_MENU_MYWORKSPACE."&op=tickets&filtertype=all"); ?>">Tous</a>&nbsp;-
            <a <?php if ($filtertype=='waitingvalidation') echo 'style="font-weight:bold;"'; ?> href="<?php echo ploopi\crypt::urlencode("admin.php?ploopi_mainmenu="._PLOOPI_MENU_MYWORKSPACE."&op=tickets&filtertype=waitingvalidation"); ?>"><?php echo _SYSTEM_LABEL_TICKETS_WAITINGVALIDATION; ?></a>&nbsp;-
            <a <?php if ($filtertype=='tovalidate') echo 'style="font-weight:bold;"'; ?> href="<?php echo ploopi\crypt::urlencode("admin.php?ploopi_mainmenu="._PLOOPI_MENU_MYWORKSPACE."&op=tickets&filtertype=tovalidate"); ?>"><?php echo _SYSTEM_LABEL_TICKETS_TOVALIDATE; ?></a>
            &nbsp;&nbsp;
            <b>Tri:</b>
            <a <?php if ($sort=='dateticket') echo 'style="font-weight:bold;"'; ?> href="<?php echo ploopi\crypt::urlencode("admin.php?ploopi_mainmenu="._PLOOPI_MENU_MYWORKSPACE."&op=tickets&sort=dateticket"); ?>">Date des messages</a>&nbsp;-
            <a <?php if ($sort=='datereply') echo 'style="font-weight:bold;"'; ?> href="<?php echo ploopi\crypt::urlencode("admin.php?ploopi_mainmenu="._PLOOPI_MENU_MYWORKSPACE."&op=tickets&sort=datereply"); ?>">Date des réponses</a>&nbsp;
        </div>
        */
        ?>
    </div>

</div>

<div class="system_tickets_row_title">

    <div style="float:left;width:20px;text-align:center;"><input type="checkbox" class="checkbox" onclick="javascript:ploopi_checkall(document.form_tickets_delete,'tickets_delete_id', this.checked);"></div>
    <div style="float:left;width:20px;">&nbsp;</div>
    <div style="float:left;width:20px;">&nbsp;</div>
    <div style="float:right;width:160px;">Posté le</div>
    <div style="float:right;width:180px;">Emetteur</div>
    <div style="float:right;width:160px;">Derniere réponse</div>
    <div style="float:right;width:40px;">Vu</div>
    <div style="float:right;width:40px;">Rep</div>
    <div style="float:right;width:20px;">A</div>
    <div>Titre</div>
</div>

<form name="form_tickets_delete" action="<?php echo ploopi\crypt::urlencode('admin.php'); ?>" method="post">
<input type="hidden" name="ploopi_op" value="tickets_delete">
    <?php

    $todaydate = ploopi\date::timestamp2local(ploopi\date::createtimestamp());
    if (!sizeof($tickets))
    {
        $color = (!isset($color) || $color == ploopi\skin::get()->values['bgline2']) ? ploopi\skin::get()->values['bgline1'] : ploopi\skin::get()->values['bgline2'];
        ?>
        <div class="system_tickets_row" style="background-color:<?php echo $color; ?>;text-align:center;">
        <?php echo _SYSTEM_LABEL_NOTICKETS; ?>
        </div>
        <?php
    }

    reset($tickets);
    for ($i=0; $i<($page-1)*$nb_tickets_page; $i++) next($tickets);

    $ticket = current($tickets);
    for  ($i=0; $i<$nb_tickets_page && !empty($ticket); $i++)
    {
        $fields = $ticket;

        $object_script = ploopi\mb_object::getscript($fields['script'], $fields['id_record'], $fields['id_module'], $fields['id_workspace']);

        $color = (!isset($color) || $color == ploopi\skin::get()->values['bgline2']) ? ploopi\skin::get()->values['bgline1'] : ploopi\skin::get()->values['bgline2'];
        $timestp = ploopi\date::timestamp2local($fields['timestp']);
        $timestp['date'] = ($todaydate['date'] == $timestp['date'])  ? "Aujourd'hui" : $timestp['date'];
        $fields['lastreply_timestp'];
        $lastreply_timestp = ploopi\date::timestamp2local($fields['lastreply_timestp']);
        $lastreply_timestp['date'] = ($todaydate['date'] == $lastreply_timestp['date'])  ? "Aujourd'hui" : $lastreply_timestp['date'];

        ?>
        <div class="system_tickets_row" style="background-color:<?php echo $color; ?>;">
            <div class="system_tickets_head">
                <div class="system_tickets_user_puce">
                    <?php
                    if (!($fields['needed_validation'] > 0 && $fields['sender_uid'] != $_SESSION['ploopi']['userid'] && !isset($tickets[$fields['id']]['dest'][$_SESSION['ploopi']['userid']]['status'][ploopi\ticket::DONE])))
                    {
                        ?><input type="checkbox" class="checkbox" name="tickets_delete_id[]" value="<?php echo $fields['id']; ?>"><?php
                    }
                    ?>
                </div>
                <div style="overflow:auto;" onclick="javascript:system_tickets_display(<?php echo $fields['id']; ?>,<?php echo (empty($fields['status'])) ? 0 : 1; ?>,1,'<?php echo $_SESSION['ploopi']['template_path']; ?>');">
                    <div class="system_tickets_user_puce" id="watch_notify_<?php echo $fields['id']; ?>">
                    <?php
                    if ($fields['notify'] == '0')
                    {
                        ?><img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/system/email_read.png" /><?php
                    }
                    else
                    {
                        ?><img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/system/email_new.png" /><?php
                    }
                    ?>
                    </div>
                    <div class="system_tickets_user_puce"><?php

                    //if ($fields['needed_validation'] >  0 && $fields['sender_uid'] == $_SESSION['ploopi']['userid'])

                    if ($fields['sender_uid'] == $_SESSION['ploopi']['userid'])
                    {
                        $username = "<span style=\"font-style:italic;\">{$fields['firstname']} {$fields['lastname']}</span>";
                        switch($fields['status'])
                        {
                            case ploopi\ticket::NONE:
                                $puce = 'red';
                            break;

                            case ploopi\ticket::OPENED:
                                $puce = 'blue';
                            break;

                            case ploopi\ticket::DONE:
                                $puce = 'green';
                            break;
                        }

                        ?><img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/system/p_<?php echo $puce; ?>.png" /><?php
                    }
                    else
                    {
                        $username = ploopi\str::htmlentities("{$fields['firstname']} {$fields['lastname']}");

                        if (is_null($fields['sender_user_id'])) // system ticket
                        {
                            $username = "<em>{$username}</em>";
                        }

                        if ($fields['needed_validation'] == 1 && $fields['sender_uid'] != $_SESSION['ploopi']['userid'] && !isset($tickets[$fields['id']]['dest'][$_SESSION['ploopi']['userid']]['status'][ploopi\ticket::DONE]))
                        {
                            ?><img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/system/attention.png" alt="vous devez valider ce message !"><?php
                        }
                    }
                    ?></div>

                    <div class="system_tickets_date"><?php echo ploopi\str::htmlentities($timestp['date']); ?> à <?php echo ploopi\str::htmlentities($timestp['time']); ?></div>
                    <div class="system_tickets_sender"><?php echo $username; ?></div>
                    <div class="system_tickets_date"><?php echo ploopi\str::htmlentities($lastreply_timestp['date']); ?> à <?php echo ploopi\str::htmlentities($lastreply_timestp['time']); ?></div>
                    <div class="system_tickets_count"><?php echo ploopi\str::htmlentities($fields['count_read']); ?></div>
                    <div class="system_tickets_count"><?php echo ploopi\str::htmlentities($fields['count_replies']); ?></div>
                    <div class="system_tickets_attachment">
                        <?php
                        if ($fields['id_record'] != '')
                        {
                            ?>
                            <img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/tickets/attachment.png" />
                            <?php
                        }
                        ?>
                    </div>
                    <div class="system_tickets_title" id="tickets_title_<?php echo $fields['id']; ?>" <?php if (empty($fields['status'])) echo 'style="font-weight:bold;"'; ?>>
                        <?php echo ploopi\ticket::displaytitle($fields['title']); ?>
                    </div>
                </div>
            </div>

            <div class="system_tickets_detail"  id="tickets_detail_<?php echo $fields['id'];?>">
                <div class="system_tickets_detail_content">
                    <?php
                    if (isset($fields['dest']))
                    {
                        ?>
                        <div class="system_tickets_user">
                            <b><?php echo _PLOOPI_LABEL_TICKET_RECIPIENTS; ?>:</b>
                            <?php
                            foreach ($fields['dest'] as $iddest => $dest)
                            {
                                $puce = '';
                                $strdate = '';

                                if ($done = isset($tickets[$fields['id']]['dest'][$iddest]['status'][ploopi\ticket::DONE]))
                                {
                                    $ldate = ploopi\date::timestamp2local($tickets[$fields['id']]['dest'][$iddest]['status'][ploopi\ticket::DONE]);
                                    $strdate = "<br />(validé le {$ldate['date']} à {$ldate['time']})";
                                    $puce = 'green';
                                }
                                elseif ($opened = isset($tickets[$fields['id']]['dest'][$iddest]['status'][ploopi\ticket::OPENED]))
                                {
                                    $ldate = ploopi\date::timestamp2local($tickets[$fields['id']]['dest'][$iddest]['status'][ploopi\ticket::OPENED]);
                                    $strdate = "<br />(lu le {$ldate['date']} à {$ldate['time']})";
                                    $puce = 'blue';
                                }
                                else
                                {
                                    $puce = 'red';
                                    $strdate = '';
                                }

                                ?>
                                    <div class="system_tickets_user_detail">
                                        <div style="clear:both;float:left;"><img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/system/p_<?php echo $puce; ?>.png"></div>
                                        <div style="float:left;"><?php echo ploopi\str::htmlentities("{$dest['firstname']} {$dest['lastname']}{$strdate}"); ?></div>
                                    </div>
                                <?php
                            }
                            ?>
                        </div>
                        <?php
                    }
                    ?>

                    <div class="system_tickets_message">
                        <?php
                        echo ploopi\str::make_links($fields['message']);
                        if ($fields['lastedit_timestp'])
                        {
                            $lastedit_local = ploopi\date::timestamp2local($fields['lastedit_timestp']);
                            echo "<div><i>Dernière modification le {$lastedit_local['date']} à {$lastedit_local['time']}</i></div>";
                        }

                        if ($fields['needed_validation'] > 0 && $_SESSION['ploopi']['userid'] == $tickets[$fields['id']]['id_user'] && !isset($tickets[$fields['id']]['dest'][$_SESSION['ploopi']['userid']]['status'][ploopi\ticket::DONE]))
                        {
                            ?>
                            <a href="<?php echo ploopi\crypt::urlencode("admin-light.php?ploopi_op=tickets_validate&ticket_id={$fields['id']}"); ?>" class="system_tickets_tovalidate">
                                <div class="system_tickets_tovalidate_msg">
                                    <img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/system/attention.png">
                                    <span>L'expéditeur vous demande de valider ce message</span>
                                </div>
                                <div class="system_tickets_tovalidate_button">
                                    <p class="ploopi_va">
                                    <img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/system/email_validate.png">Valider
                                    </p>
                                </div>
                            </a>
                            <?php
                        }
                        ?>
                    </div>
                </div>
                <?php
                if ($fields['id_record'] != '')
                {
                    // on cherche si on fonction de validation d'objet existe pour ce module
                    ploopi\module::init($fields['module_type']);

                    $boolRecordIsEnabled = true;
                    $funcRecordIsEnabled = "{$fields['module_type']}_record_isenabled";
                    if (function_exists($funcRecordIsEnabled))
                    {
                        // si la fonction existe, on l'appelle pour chaque enregistrement
                        $boolRecordIsEnabled = $funcRecordIsEnabled($fields['id_object'], $fields['id_record'], $fields['id_module']);
                    }
                    ?>
                    <div class="system_tickets_buttons">
                        <p class="ploopi_va">
                            <img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/tickets/attachment.png" />
                            <span><strong>Objet lié</strong>: </span>
                            <?php
                            if($boolRecordIsEnabled)
                            {
                                ?>
                                <a href="<?php echo ploopi\crypt::urlencode("admin.php?ploopi_mainmenu=1&{$object_script}"); ?>"><img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/system/link.png"><?php echo ploopi\str::htmlentities("{$fields['module_name']} / {$fields['object_name']} ")."<b>\"".ploopi\str::htmlentities($fields['object_label'])."\"</b>"; ?></a>
                                <?php
                            }
                            else
                            {
                                ?>
                                <span style="font-weight:bold;color:#a60000;">Vous ne pouvez pas ouvrir cet objet</span>
                                <?php
                            }
                            ?>
                        </p>
                    </div>
                    <?php
                }
                ?>
                <div class="system_tickets_buttons">
                    <p class="ploopi_va">
                        <a href="javascript:void(0);" onclick="javascript:ploopi.tickets.open(event, 'ploopi_env='+_PLOOPI_ENV+'&ploopi_op=tickets_replyto&ticket_id=<?php echo $fields['id']; ?>');"><img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/system/email_reply.png">Répondre</a-->
                        <a href="javascript:void(0);" onclick="javascript:ploopi.tickets.open(event, 'ploopi_env='+_PLOOPI_ENV+'&ploopi_op=tickets_replyto&ticket_id=<?php echo $fields['id']; ?>&quoted=true');"><img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/system/email_quote.png">Citer</a>
                        <!--a href="javascript:void(0);" onclick="javascript:ploopi.popup.show('','550',event,'click','system_popupticket');ploopi.xhr.todiv('admin-light.php', 'ploopi_env='+_PLOOPI_ENV+'&ploopi_op=tickets_replyto&ticket_id=<?php echo $fields['id']; ?>', 'system_popupticket');"><img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/system/email_reply.png">Répondre</a-->
                        <!--a href="javascript:void(0);" onclick="javascript:ploopi.popup.show('','550',event,'click','system_popupticket');ploopi.xhr.todiv('admin-light.php', 'ploopi_env='+_PLOOPI_ENV+'&ploopi_op=tickets_replyto&ticket_id=<?php echo $fields['id']; ?>&quoted=true', 'system_popupticket');"><img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/system/email_quote.png">Citer</a-->
                        <?php
                        if ($fields['sender_uid'] == $_SESSION['ploopi']['userid'])
                        {
                            ?>
                            <a href="javascript:void(0);" onclick="javascript:ploopi.tickets.open(event, 'ploopi_env='+_PLOOPI_ENV+'&ploopi_op=tickets_modify&ticket_id=<?php echo $fields['id']; ?>');"><img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/system/email_modify.png">Modifier</a>
                            <!--a href="javascript:void(0);" onclick="javascript:ploopi.popup.show('','550',event,'click','system_popupticket');ploopi.xhr.todiv('admin-light.php', 'ploopi_env='+_PLOOPI_ENV+'&ploopi_op=tickets_modify&ticket_id=<?php echo $fields['id']; ?>', 'system_popupticket');"><img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/system/email_modify.png">Modifier</a-->
                            <?php
                        }

                        if (!($fields['needed_validation'] > 0 && $fields['sender_uid'] != $_SESSION['ploopi']['userid'] && !isset($tickets[$fields['id']]['dest'][$_SESSION['ploopi']['userid']]['status'][ploopi\ticket::DONE])))
                        {
                            ?>
                            <a href="javascript:ploopi.confirmlink('<?php echo ploopi\crypt::urlencode("admin.php?ploopi_op=tickets_delete&ticket_id={$fields['id']}"); ?>','<?php echo addslashes(_PLOOPI_LABEL_TICKET_CONFIRMDELETE); ?>');"><img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/system/email_delete.png">Supprimer</a>
                            <?php
                        }
                        ?>
                    </p>
                </div>
                <div id="tickets_responses_<?php echo $fields['id'];?>"></div>
            </div>
        </div>
        <?php
        next($tickets);
        $ticket = current($tickets);
    }
    ?>
</form>

<p class="ploopi_va" style="padding:2px;">
    <img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/system/arrow_all.png" /><span>&nbsp;</span><a href="javascript:void(0);" onclick="javascript:if (confirm('<?php echo addslashes(_PLOOPI_LABEL_TICKET_CONFIRMDELETE_CHECKED); ?>')) document.form_tickets_delete.submit(); return false;"><?php echo _PLOOPI_LABEL_TICKET_DELETE_CHECKED; ?></a>
    <span>&nbsp;&nbsp;//&nbsp;Légende:&nbsp;&nbsp;</span>
    <img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/system/email_read.png" /><span>&nbsp;déjà vu&nbsp;&nbsp;</span>
    <img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/system/email_new.png" /><span>&nbsp;nouveau&nbsp;&nbsp;</span>
    <img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/system/attention.png" /><span>&nbsp;à valider&nbsp;&nbsp;</span>
    <img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/system/p_red.png" /><span>&nbsp;non lu&nbsp;&nbsp;</span>
    <img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/system/p_blue.png" /><span>&nbsp;lu&nbsp;&nbsp;</span>
    <img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/system/p_green.png" /><span>&nbsp;validé&nbsp;&nbsp;</span>
    <img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/tickets/attachment.png" /><span>&nbsp;objet lié&nbsp;&nbsp;</span>
</p>
<?php echo ploopi\skin::get()->close_simplebloc(); ?>
