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
 * Gestion des tickets (table ploopi_ticket)
 *
 * @package ploopi
 * @subpackage ticket
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

class ticket extends data_object
{
    const NONE = 0;
    const OPENED = 1;
    const DONE = 2;

    /**
     * Constructeur de la classe
     */

    public function __construct()
    {
        parent::__construct('ploopi_ticket', 'id');
    }

    /**
     * Enregistre le ticket
     *
     * @return boolean true si le ticket s'est enregistré correctement
     */

    public function save()
    {
        $db = db::get();

        if (!$this->new && $this->fields['needed_validation'] > self::NONE && $this->fields['status'] < self::DONE)
        {
            // update ticket status

            $sql =  "
                    SELECT  td.id_user,
                            MAX( IF( ISNULL(ts.status), 0, ts.status)) as max_status

                    FROM    ploopi_ticket_dest td

                    LEFT JOIN   ploopi_ticket_status ts
                    ON      ts.id_ticket = td.id_ticket
                    AND     ts.id_user = td.id_user

                    WHERE   td.id_ticket = {$this->fields['id']}

                    GROUP BY td.id_user
                    ";

            $rs_status = $db->query($sql);
            $global_status = self::DONE;
            while ($fields_status = $db->fetchrow($rs_status))
            {
                if ($fields_status['max_status'] < $global_status) $global_status = $fields_status['max_status'];
            }

            $this->fields['status'] = $global_status;

        }

        // enregistrement d'un nouveau ticket
        if ($this->new)
        {
            $ret = parent::save();
            // update root_id
            if (empty($this->fields['root_id'])) $this->fields['root_id'] = $this->fields['id'];
            if (empty($this->fields['parent_id'])) $this->fields['parent_id'] = $this->fields['id'];
            if ($this->fields['parent_id'] == $this->fields['id']) $this->fields['parent_id'] = 0;
            parent::save();
        }
        else $ret = parent::save();

        return($ret);
    }

    /**
     * Gestion des tickets (messagerie interne).
     * gestion des destinataires, envoi, etc...
     *
     * @package ploopi
     * @subpackage ticket
     * @copyright Ovensia
     * @license GNU General Public License (GPL)
     * @author Ovensia
     */

    /**
     * Groupes dont les membres peuvent être choisis comme destinataires : ceux des espaces de
     * l'utilisateur, groupes fils compris (même règle que la recherche, tickets_search_users)
     *
     * @return array identifiants des groupes, en clé
     */

    public static function getgroupsallowed()
    {
        $arrGroups = array();

        foreach($_SESSION['ploopi']['workspaces'] as $intWorkspaceId => $arrWorkspace)
        {
            if (!isset($arrWorkspace['adminlevel']) || empty($arrWorkspace['backoffice'])) continue;
            $objWorkspace = new workspace();
            $objWorkspace->fields['id'] = (int) $intWorkspaceId;
            $arrGroups += $objWorkspace->getgroups(true);
        }

        return $arrGroups;
    }

    /**
     * Cet utilisateur est-il un destinataire possible : rattaché à l'un des espaces de l'utilisateur
     * connecté, directement ou par un groupe ? Même règle que la recherche.
     *
     * @param mixed $mixUserId identifiant reçu de la requête
     * @return boolean
     */

    public static function isrecipientallowed($mixUserId)
    {
        if (!is_numeric($mixUserId)) return false;
        $intUserId = (int) $mixUserId;

        $arrWorkspaces = array();
        foreach($_SESSION['ploopi']['workspaces'] as $intWorkspaceId => $arrWorkspace) if (isset($arrWorkspace['adminlevel']) && !empty($arrWorkspace['backoffice'])) $arrWorkspaces[] = (int) $intWorkspaceId;
        if (empty($arrWorkspaces)) return false;

        $db = db::get();
        $rs = $db->query("SELECT id_user FROM ploopi_workspace_user WHERE id_user = {$intUserId} AND id_workspace IN (".implode(',', $arrWorkspaces).") LIMIT 1");
        if ($db->numrows($rs)) return true;

        $arrGroups = array_map('intval', array_keys(self::getgroupsallowed()));
        if (empty($arrGroups)) return false;

        $rs = $db->query("SELECT id_user FROM ploopi_group_user WHERE id_user = {$intUserId} AND id_group IN (".implode(',', $arrGroups).") LIMIT 1");
        return $db->numrows($rs) > 0;
    }

    /**
     * Insère un bloc pour la sélection de destinataires
     *
     * @param mixed $id_user identifiant utilisateur ou tableau d'utilisateurs présélectionnés
     */

    public static function selectusers($id_user = null)
    {
        if (isset($_SESSION['ploopi']['tickets']['users_selected'])) session::del(array('ploopi', 'tickets', 'users_selected'));

        if (!empty($id_user))
        {
            if (is_array($id_user)) foreach($id_user as $idu) session::set(array('ploopi', 'tickets', 'users_selected', $idu), $idu);
            else session::set(array('ploopi', 'tickets', 'users_selected', $id_user), $id_user);
        }

        // ploopi4 : destinataires en pastilles, recherche à la frappe (js/tickets.js)
        if (skin::get()->version() >= 4)
        {
            $skin = skin::get();
            ?>
            <div class="p4-field p4-ticket-recipients">
                <label for="p4_ticket_search"><?php echo _PLOOPI_LABEL_TICKET_RECIPIENTS; ?></label>
                <div class="p4-ticket-selected" id="div_ticket_users_selected" aria-live="polite"><?php ticket::displayusers(); ?></div>
                <div class="p4-ticket-searchbar">
                    <div class="p4-seg" role="group" aria-label="<?php echo _PLOOPI_LABEL_TICKET_RECIPIENTSEARCH; ?>">
                        <button type="button" data-p4-ticket-type="user" aria-pressed="true">Utilisateurs</button>
                        <button type="button" data-p4-ticket-type="group" aria-pressed="false">Groupes</button>
                        <button type="button" data-p4-ticket-type="workspace" aria-pressed="false">Espaces</button>
                    </div>
                    <div class="p4-input-icon p4-grow">
                        <?php echo $skin->icon('search'); ?>
                        <input class="p4-input" type="search" id="p4_ticket_search" data-p4-ticket-search data-p4-ticket-type="user" data-p4-ticket-url="<?php echo crypt::queryencode('ploopi_op=tickets_search_users'); ?>" placeholder="Nom, prénom ou identifiant…" autocomplete="off" aria-controls="div_ticket_search_result">
                    </div>
                </div>
                <div class="p4-ticket-results" id="div_ticket_search_result" aria-live="polite"></div>
            </div>
            <?php
            return;
        }
        ?>
        <p class="ploopi_va">
            <span><?php echo _PLOOPI_LABEL_TICKET_RECIPIENTSEARCH; ?>:</span>
            <select type="text" id="ploopi_ticket_typefilter" class="select">
                <option value="user">Utilisateur</option>
                <option value="group">Groupe</option>
                <option value="workspace">Espace</option>
            </select>
            <input type="text" id="ploopi_ticket_userfilter" class="text" />
            <?php /* Ne pas modifier, genère une erreur curieuse sinon... */ $strUrl = crypt::queryencode("ploopi_op=tickets_search_users"); ?>
            <img id="ploopi_ticket_search_btn" style="cursor:pointer;" onclick="javascript:ploopi.tickets.select_users('<?php echo $strUrl; ?>', ploopi.getelem('ploopi_ticket_typefilter').value, ploopi.getelem('ploopi_ticket_userfilter').value, 'div_ticket_search_result');" src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/tickets/search.png">
        </p>
        <div id="div_ticket_search_result" style="padding:2px 0 6px 0;">
        </div>
        <div style="font-weight:bold;"><?php echo _PLOOPI_LABEL_TICKET_RECIPIENTS ?>:</div>
        <div id="div_ticket_users_selected" style="padding:2px 0 0 0;">
        <?php if (!empty($_SESSION['ploopi']['tickets']['users_selected'])) ticket::displayusers(); ?>
        </div>
        <script type="text/javascript">
        ploopi.tickets.selectusers_init();
        </script>
        <?php
    }

    /**
     * Titre d'un ticket prêt à être affiché dans une page : seules des balises de mise en forme
     * y sont gardées, sans attribut.
     *
     * @param string $strTitle titre du ticket
     * @return string titre
     */
    public static function displaytitle($strTitle)
    {
        return preg_replace('@<(/?)(b|strong|i|u|span)\b[^>]*>@i', '<$1$2>', strip_tags((string) $strTitle, '<b><strong><i><u><span>'));
    }

    /**
     * Envoie un ticket
     *
     * @param string $title titre du ticket
     * @param string $message contenu du ticket
     * @param boolean $needed_validation true si le ticket nécessite une validation
     * @param boolean $delivery_notification true si l'émetteur doit être averti de la lecture du message
     * @param int $id_object identifiant de l'objet lié
     * @param string $id_record identifiant de l'enregistrement lié
     * @param string $object_label libellé de l'enregistrement lié
     * @param boolean $system true s'il s'agit d'un ticket émis par le système
     */

    public static function send($title, $message, $needed_validation = 0, $delivery_notification = 0, $id_object = '', $id_record = '', $object_label = '', $system = false)
    {
        if (!empty($_SESSION['ploopi']['userid']))
        {
            $id_user = $_SESSION['ploopi']['userid'];
            $id_workspace = $_SESSION['ploopi']['workspaceid'];
            $id_module = $_SESSION['ploopi']['moduleid'];
            $id_module_type = $_SESSION['ploopi']['moduletypeid'];

            if ($system) $id_user = 0;
        }
        else
        {
            $id_user = $id_workspace = $id_module = $id_module_type = 0;
        }

        $email_message = null;
        if (isset($_SESSION['ploopi']['tickets']['users_selected']) && file_exists("{$_SESSION['ploopi']['template_path']}/ticket.tpl") && is_readable("{$_SESSION['ploopi']['template_path']}/ticket.tpl"))
        {
            // Purifié comme en base, par htmlpurifier()
            $email_message = str::make_links(str::htmlpurifier($message));
            // initialisation du moteur de template : chargé par backoffice.php et light.php
            // seulement, une opération passée par index-quick.php ne l'a pas encore
            if (!class_exists('Template', false)) include_once './lib/template/template.php';
            $tplmail = new \Template($_SESSION['ploopi']['template_path']);
            $tplmail->set_filenames(array('mail' => 'ticket.tpl'));

            // Préparation du contenu du mail
            $mb_object = new mb_object();
            if ($id_object != '' && $id_record != '' && $id_module_type != 0 && $mb_object->open($id_object, $id_module_type))
            {
                $tplmail->assign_block_vars('sw_linkedobject',array());

                $object_script = mb_object::getscript($mb_object->fields['script'], $id_record, $id_module, $id_workspace);

                // Sans environnement : le jeton du destinataire est mis dans l'URL à sa connexion (crypt::urltoken())
                $url = _PLOOPI_BASEPATH.'/'.crypt::urlencode("admin.php?ploopi_mainmenu=1&{$object_script}", null, null, null, null, false);

                $tplmail->assign_vars(array(
                    'OBJECT_URL' => str::htmlentities($url),
                    'OBJECT_TYPE' => str::htmlentities($mb_object->fields['label']),
                    'OBJECT_LABEL' => str::htmlentities($object_label),
                    'MODULE_LABEL' => str::htmlentities($_SESSION['ploopi']['modules'][$id_module]['label'])
                    )
                );
            }

            if ($id_user == 0)
            {
                $email_from[0] =
                    array(
                        'address'   => trim(current(explode(',', _PLOOPI_ADMINMAIL))),
                        'name'  => empty($_SERVER['HTTP_HOST']) ? $_SERVER['SERVER_NAME'] : $_SERVER['HTTP_HOST']
                    );
            }
            else
            {
                if (!empty($_SESSION['ploopi']['user']['email']))
                {
                    $email_from[0] =
                        array(
                            'address' => $_SESSION['ploopi']['user']['email'],
                            'name' => "{$_SESSION['ploopi']['user']['firstname']} {$_SESSION['ploopi']['user']['lastname']}"
                        );
                }
                else
                {
                    $email_from[0] =
                        array(
                            'address'   => trim(current(explode(',', _PLOOPI_ADMINMAIL))),
                            'name'  => "{$_SESSION['ploopi']['user']['firstname']} {$_SESSION['ploopi']['user']['lastname']}"
                        );
                }
            }

            $email_subject = strip_tags($title);

            $tplmail->assign_vars(array(
                'USER_FROM_NAME' => $email_from[0]['name'].' ['._PLOOPI_BASEPATH.']',
                'USER_FROM_EMAIL' => $email_from[0]['address'],
                'HTTP_HOST' => _PLOOPI_BASEPATH,
                'MAIL_CONTENT' => $email_message
                )
            );

            ob_start();
            $tplmail->pparse('mail');
            $email_message = trim(ob_get_contents());
            ob_end_clean();
        }

        // Création du ticket. Colonnes entières : '' (aucun objet lié) est refusé en mode SQL
        // strict, et le message n'était alors pas enregistré.
        $ticket = new self();
        $ticket->fields['id_object'] = (int) $id_object;
        $ticket->fields['id_record'] = (string) $id_record;
        $ticket->fields['id_module'] = $id_module;
        $ticket->fields['id_workspace'] = $id_workspace;
        $ticket->fields['id_user'] = $id_user;
        $ticket->fields['object_label'] = $object_label;
        $ticket->fields['title'] = $title;
        $ticket->fields['message'] = str::htmlpurifier($message);
        $ticket->fields['needed_validation'] = (int) $needed_validation;
        $ticket->fields['delivery_notification'] = (int) $delivery_notification;
        $ticket->fields['timestp'] = date::createtimestamp();
        $ticket->fields['lastreply_timestp'] = $ticket->fields['timestp'];
        $id_ticket = $ticket->save();
        if (empty($id_ticket)) return;

        // Envoi du ticket aux destinataires
        foreach(array_unique(isset($_SESSION['ploopi']['tickets']['users_selected']) ? $_SESSION['ploopi']['tickets']['users_selected'] : array()) as $user_id)
        {
            $user = new user();
            if ($user->open($user_id))
            {
               // Envoi d'une copie par mail si nécessaire
                if (!empty($email_message) && $user->fields['ticketsbyemail'] == 1 && !empty($user->fields['email']))
                {

                    $email_to[0] =
                        array(
                            'address' => $user->fields['email'],
                            'name' => "{$user->fields['firstname']} {$user->fields['lastname']}"
                        );


                    mail::send($email_from, $email_to, $email_subject, $email_message);
                }

                $ticket_dest = new ticket_dest();
                $ticket_dest->fields['id_user'] = $user_id;
                $ticket_dest->fields['id_ticket'] = $id_ticket;
                $ticket_dest->save();
            }
        }

        session::del(array('ploopi', 'tickets', 'users_selected'));

    }

    /**
     * Renvoie l'identifiant du dernier ticket reçu par l'utilisateur connecté et le nombre de nouveaux tickets
     *
     * @return array indice 0 : nombre nouveau tickets, 1 : id du dernier ticket
     *
     * @copyright Ovensia
     * @license GNU General Public License (GPL)
     * @author Ovensia
     */

    public static function getnew()
    {
        $db = db::get();

        $sql =  "
            SELECT      t.id
            FROM        ploopi_ticket t
            LEFT JOIN   ploopi_ticket_watch tw
            ON          tw.id_ticket = t.id
            AND         tw.id_user = {$_SESSION['ploopi']['userid']}
            WHERE       t.id_user = {$_SESSION['ploopi']['userid']} AND t.deleted = 0
            AND         isnull(tw.notify)

            UNION

            SELECT      t.id
            FROM        ploopi_ticket t
            INNER JOIN  ploopi_ticket_dest td
            ON          td.id_ticket = t.id
            AND         td.id_user = {$_SESSION['ploopi']['userid']}
            AND         td.deleted = 0
            LEFT JOIN   ploopi_ticket_watch tw
            ON          tw.id_ticket = t.id
            AND         tw.id_user = {$_SESSION['ploopi']['userid']}
            WHERE       isnull(tw.notify)
        ";

        $rs = $db->query($sql);

        $tickets_new = $db->numrows($rs);

        $tickets_lastid = ($row = $db->fetchrow()) ? $row['id'] : 0;

        return(array($tickets_new, $tickets_lastid));
    }

    /**
     * Insère un bloc pour afficher les destinataires d'un ticket et les supprimer
     */

    public static function displayusers()
    {
        $skin = skin::get();

        // ploopi4 : pastilles retirables (data-p4-ticket-remove, js/tickets.js)
        if ($skin->version() >= 4)
        {
            $arrSelected = empty($_SESSION['ploopi']['tickets']['users_selected']) ? array() : array_map('intval', $_SESSION['ploopi']['tickets']['users_selected']);
            ?>
            <input type="hidden" id="system_ticket_ctrl_user_to" name="system_ticket_ctrl_user_to" value="<?php echo implode(',', $arrSelected); ?>" />
            <?php
            if (empty($arrSelected))
            {
                ?><span class="p4-ticket-none">Aucun destinataire choisi : recherchez-les ci-dessous.</span><?php
            }
            foreach($arrSelected as $user_id)
            {
                $user = new user();
                if (!$user->open($user_id)) continue;
                $strNom = trim("{$user->fields['lastname']} {$user->fields['firstname']}");
                ?><span class="p4-ticket-chip"><?php echo str::htmlentities($strNom); ?><button type="button" data-p4-ticket-remove="<?php echo $user_id; ?>" aria-label="<?php echo str::htmlentities(_PLOOPI_LABEL_TICKET_DELETERECIPIENT.' : '.$strNom); ?>" title="<?php echo str::htmlentities(_PLOOPI_LABEL_TICKET_DELETERECIPIENT); ?>"><?php echo $skin->icon('x'); ?></button></span><?php
            }
            return;
        }

        if (!empty($_SESSION['ploopi']['tickets']['users_selected']))
        {
            ?>
            <input type="hidden" id="system_ticket_ctrl_user_to" name="system_ticket_ctrl_user_to" value="<?php echo implode(',',$_SESSION['ploopi']['tickets']['users_selected']); ?>" />
            <?php
            foreach($_SESSION['ploopi']['tickets']['users_selected'] as $user_id)
            {
                $user = new user();
                $user->open($user_id);

                $color = (!isset($color) || $color == $skin->values['bgline2']) ? $skin->values['bgline1'] : $skin->values['bgline2'];
                ?>
                <p class="ploopi_va" style="padding:2px;">
                    <a class="system_tickets_delete_user" href="javascript:void(0);" onclick="ploopi.xhr.todiv('admin.php', 'ploopi_env='+_PLOOPI_ENV+'&ploopi_op=tickets_select_user&remove_user_id=<?php echo $user->fields['id']; ?>', 'div_ticket_users_selected');">
                        <img src="<?php echo $_SESSION['ploopi']['template_path']; ?>/img/system/btn_delete.png" />
                        <span><?php echo str::htmlentities("{$user->fields['lastname']} {$user->fields['firstname']}")." ("._PLOOPI_LABEL_TICKET_DELETERECIPIENT.')'; ?></span>
                    </a>
                </p>
                <?php
            }
        }
    }


}
