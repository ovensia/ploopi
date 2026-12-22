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
 * Opérations sur les événements
 *
 * @package booking
 * @subpackage op
 * @copyright Ovensia
 * @author Stéphane Escaich
 * @version  $Revision$
 * @modifiedby $LastChangedBy$
 * @lastmodified $Date$
 */

/**
 * Switch sur les différentes opérations possibles
 */

/**
 * Instance visée par l'opération : l'instance courante en backoffice, celle passée par
 * booking_moduleid en frontoffice (booking/op.php ne l'admet que si elle est accessible
 * depuis l'espace courant). Toute demande ouverte par un identifiant venu de la requête
 * doit lui appartenir : le droit détenu sur une instance ne vaut pas pour une autre.
 */
if ($_SESSION['ploopi']['mode'] == 'frontoffice') $intBookingModuleId = (!empty($_GET['booking_moduleid']) && is_numeric($_GET['booking_moduleid'])) ? (int) $_GET['booking_moduleid'] : 0;
else $intBookingModuleId = (int) $_SESSION['ploopi']['moduleid'];

if ($_SESSION['ploopi']['connected'])
{
    switch($ploopi_op)
    {
        case 'booking_event_planning_delete':
            ploopi\module::init('booking', false, false, false);

            if (!empty($_GET['booking_event_id']) && is_numeric($_GET['booking_event_id']))
            {
                include_once './modules/booking/classes/class_booking_event.php';

                // Demande de l'instance visée, sur une ressource gérée par l'espace courant
                $objEvent = new booking_event();
                if ($objEvent->open((int) $_GET['booking_event_id']) && booking_event_can_manage($objEvent, $intBookingModuleId)) $objEvent->delete();
            }
            ploopi\output::redirect('admin-light.php?ploopi_op=booking_refresh');
        break;

        case 'booking_event_delete':
            ploopi\module::init('booking', false, false, false);

            if (!empty($_GET['booking_element_list']))
            {
                include_once './modules/booking/classes/class_booking_event.php';

                $element_array = explode(',', $_GET['booking_element_list']);
                foreach($element_array as $elementid)
                {
                    // Identifiant typé, et demande de l'instance visée, sur une ressource gérée par l'espace courant
                    if (!is_numeric($elementid)) continue;

                    $objEvent = new booking_event();
                    if ($objEvent->open((int) $elementid) && booking_event_can_manage($objEvent, $intBookingModuleId)) $objEvent->delete();
                }
            }
            ploopi\output::redirect('admin.php');
        break;

        case 'booking_event_save':
            ploopi\module::init('booking', false, false, false);

            include_once './modules/booking/classes/class_booking_event.php';
            include_once './modules/booking/classes/class_booking_event_detail.php';
            include_once './modules/booking/classes/class_booking_resource.php';
            include_once './modules/booking/classes/class_booking_subresource.php';

            /**
             * L'opération écrit une demande avec l'identité de la session : elle exige le
             * droit de demander une réservation (_BOOKING_ACTION_ASKFOREVENT) sur l'instance
             * visée. En backoffice, le droit s'évalue sur l'instance courante ; en frontoffice,
             * sur l'instance passée par booking_moduleid (booking/op.php n'a posé l'espace
             * que pour une instance accessible : ismoduleallowed vérifie l'espace courant).
             * La ressource doit appartenir à cette instance.
             */
            if ($_SESSION['ploopi']['mode'] == 'frontoffice')
            {
                if (empty($_GET['booking_moduleid']) || !is_numeric($_GET['booking_moduleid'])
                    || !ploopi\acl::isactionallowed(_BOOKING_ACTION_ASKFOREVENT, $_SESSION['ploopi']['workspaceid'], $_GET['booking_moduleid']))
                    ploopi\system::kill();
            }
            elseif (!ploopi\acl::isactionallowed(_BOOKING_ACTION_ASKFOREVENT))
            {
                ploopi\system::kill();
            }

            if (!empty($_POST['_booking_event_timestp_begin_d']) && !empty($_POST['booking_event_object']))
            {
                $booking_no_collision = 0;
                $objEvent = new booking_event();

                // Seuls les champs du formulaire sont repris : ni clé, ni contexte, ni état de traitement
                $objEvent->setvalues(booking_form_values($_POST, 'booking_event_', array('id_resource', 'object', 'periodicity', 'comment')), 'booking_event_');
                $objEvent->setdetails($_POST, '_booking_event_');

                $objEvent->setuwm();
                if ($_SESSION['ploopi']['mode'] == 'frontoffice') {
                    $objEvent->fields['id_module'] = (int)$_GET['booking_moduleid'];
                    $booking_no_collision = ploopi\param::get('booking_default_no_collision',$objEvent->fields['id_module']);
                } else {
                    $booking_no_collision = ploopi\param::get('booking_default_no_collision');
                }

                /**
                 * La ressource postée doit appartenir à l'instance visée : sinon un
                 * utilisateur muni du droit sur une instance créait des demandes sur les
                 * ressources d'une autre (le cloisonnement par instance ne tenait qu'à la
                 * discipline du formulaire, qui présélectionne la ressource).
                 */
                $objResource = new booking_resource();
                if (empty($objEvent->fields['id_resource']) || !is_numeric($objEvent->fields['id_resource'])
                    || !$objResource->open($objEvent->fields['id_resource'])
                    || (int)$objResource->fields['id_module'] !== (int)$objEvent->fields['id_module'])
                {
                    ploopi\output::redirect('admin.php');
                }

                // Sous-ressources : celles de la ressource demandée, donc de l'instance visée
                $arrBookingSR = booking_filter_subresources(isset($_POST['booking_sr']) ? $_POST['booking_sr'] : array(), $objEvent->fields['id_resource']);
                $objEvent->setsubresources($arrBookingSR);

                // Périodicité au-delà du nombre d'occurrences admis : refusée, rien n'est enregistré
                $booTooMany = $objEvent->hastoomanyoccurrences();

                $booError = $booTooMany || !$objEvent->isvalid();
                $booWarning = $booTooMany || !$objEvent->isvalid(false);
                if ($booking_no_collision) $booError = $booWarning;

                // Non valide, collision avec un autre événement (ou trop d'occurrences)
                if ($booError) {
                    $intTs = ploopi\date::timestamp2unixtimestamp(ploopi\date::local2timestamp($_POST['_booking_event_timestp_begin_d']));

                    // Tableau des paramètres complémentaires pour la redirection dans le planning
                    $arrParams = array();
                    $arrParams[] = "booking_resource_id={$objEvent->fields['id_resource']}";
                    $arrParams[] = "booking_month=".date('n', $intTs);
                    $arrParams[] = "booking_year=".date('Y', $intTs);
                    $arrParams[] = "booking_week=".date('W', $intTs);
                    $arrParams[] = "booking_day=".date('j', $intTs);
                    $arrParams[] = $booTooMany ? 'error=periodicity' : 'error=collision';

                    if ($_SESSION['ploopi']['mode'] == 'frontoffice') ploopi\output::redirect($_SESSION['booking'][$_GET['booking_moduleid']]['article_url'].'&'.implode('&', $arrParams));
                    else ploopi\output::redirect('admin.php?'.implode('&', $arrParams));
                }

                /**
                 * Envoyer un ticket aux gestionnaires de la ressource
                 * (les utilisateurs des espaces gestionnaires qui disposent de l'action de validation ou qui sont admin sys)
                 */

                $arrUsers = array();

                if ($objResource->open($objEvent->fields['id_resource']))
                {
                    // On récupère les utilisateurs gestionnaires de la ressource
                    $arrUsers = $objResource->getusers();

                    $objEvent->save();

                    // Selection des destinataires du ticket
                    $arrBookingDest = array();
                    foreach(array_keys($arrUsers) as $intIdUser) $arrBookingDest[] = $intIdUser;

                    $strResource = $objResource->fields['name'];

                    $rowDetails = $objEvent->getrawdetails();
                    $strBegin = $rowDetails['timestp_begin_d'].' à '.sprintf("%02dh%02d", $rowDetails['timestp_begin_h'], $rowDetails['timestp_begin_m']);
                    $strEnd = $rowDetails['timestp_end_d'].' à '.sprintf("%02dh%02d", $rowDetails['timestp_end_h'], $rowDetails['timestp_end_m']);

                    $arrSR = array();
                    foreach($arrBookingSR as $intIdSR) {
                        $objSR = new booking_subresource();
                        if ($objSR->open($intIdSR)) $arrSR[] = $objSR->fields['name'];
                    }

                    $strSR = empty($arrSR) ? '' : ' (incluant: '.implode(', ', $arrSR).')';

                    $strTitle = "Demande de réservation pour {$strResource}{$strSR} du {$strBegin} au {$strEnd}";
                    $strMessage = "Nouvelle demande de réservation pour {$strResource}{$strSR} pour la période du {$strBegin} au {$strEnd} pour le motif suivant : <br /><br />".ploopi\str::nl2br(ploopi\str::htmlentities($_POST['booking_event_object'])).'<br /><br />Observations:<br /><br />'.ploopi\str::nl2br(ploopi\str::htmlentities($rowDetails['message']));

                    // Envoi du ticket
                    // Destinataires du message : en un bloc, par l'API du socle
                    ploopi\session::set(array('ploopi', 'tickets', 'users_selected'), $arrBookingDest);
                    ploopi\ticket::send($strTitle, $strMessage);
                }

                $intTs = ploopi\date::timestamp2unixtimestamp(ploopi\date::local2timestamp($_POST['_booking_event_timestp_begin_d']));

                // Tableau des paramètres complémentaires pour la redirection dans le planning
                $arrParams = array();
                $arrParams[] = "booking_resource_id={$objEvent->fields['id_resource']}";
                $arrParams[] = "booking_month=".date('n', $intTs);
                $arrParams[] = "booking_year=".date('Y', $intTs);
                $arrParams[] = "booking_week=".date('W', $intTs);
                $arrParams[] = "booking_day=".date('j', $intTs);

                // Attention, collision avec un autre événement
                if ($booWarning) $arrParams[] = 'warning=collision';

                if ($_SESSION['ploopi']['mode'] == 'frontoffice') ploopi\output::redirect($_SESSION['booking'][$_GET['booking_moduleid']]['article_url'].'&'.implode('&', $arrParams));
                else ploopi\output::redirect('admin.php?'.implode('&', $arrParams));
            }
            else
            {
                if ($_SESSION['ploopi']['mode'] == 'frontoffice') ploopi\output::redirect($_SESSION['booking'][$_GET['booking_moduleid']]['article_url']);
                else ploopi\output::redirect('admin.php');
            }
        break;

        case 'booking_event_validate':
            ploopi\module::init('booking', false, false, false);

            include_once './modules/booking/classes/class_booking_event.php';
            include_once './modules/booking/classes/class_booking_event_detail.php';
            include_once './modules/booking/classes/class_booking_resource.php';
            include_once './modules/booking/classes/class_booking_subresource.php';

            $booking_no_collision = 0;

            $objEvent = new booking_event();

            /**
             * La demande doit exister, appartenir à l'instance visée et porter sur une ressource
             * que l'espace courant gère. Une demande inconnue n'est pas créée.
             * Une demande verrouillée (traitement terminé) se déverrouille d'abord.
             */
            if (empty($_GET['booking_event_id']) || !is_numeric($_GET['booking_event_id'])
                || !$objEvent->open((int) $_GET['booking_event_id'])
                || !booking_event_can_manage($objEvent, $intBookingModuleId)
                || !empty($objEvent->fields['managed']))
            {
                ploopi\output::redirect("admin.php");
            }

            $mixIdResource = $objEvent->fields['id_resource'];

            // Seuls les champs du formulaire sont repris : ni clé, ni contexte, ni état de traitement
            $objEvent->setvalues(booking_form_values($_POST, 'booking_event_', array('id_resource', 'object', 'periodicity', 'comment')), 'booking_event_');

            // La ressource, que le validateur peut changer, reste une ressource de l'instance que l'espace courant gère
            if (!is_scalar($objEvent->fields['id_resource']) || (string) $objEvent->fields['id_resource'] !== (string) $mixIdResource)
            {
                $objResource = new booking_resource();
                if (empty($objEvent->fields['id_resource']) || !is_numeric($objEvent->fields['id_resource'])
                    || !$objResource->open((int) $objEvent->fields['id_resource'])
                    || !booking_in_module($objResource, $intBookingModuleId)
                    || !booking_event_can_manage($objEvent, $intBookingModuleId))
                {
                    ploopi\output::redirect("admin.php");
                }
            }

            // Sous-ressources : celles de la ressource de la demande, donc de l'instance visée
            $arrBookingSR = booking_filter_subresources(isset($_POST['booking_sr']) ? $_POST['booking_sr'] : array(), $objEvent->fields['id_resource']);
            $objEvent->setsubresources($arrBookingSR);


            if ($_SESSION['ploopi']['mode'] == 'frontoffice') {
                $booking_no_collision = ploopi\param::get('booking_default_no_collision',$objEvent->fields['id_module']);
            } else {
                $booking_no_collision = ploopi\param::get('booking_default_no_collision');
            }

            /**
             * Seuls les détails de la demande encore indéterminés se traitent, comme dans la
             * fenêtre : une décision prise s'annule d'abord (booking_event_detail_cancel). Les
             * autres clés postées, dont celles d'une autre demande, sont écartées ici.
             */
            $arrPending = array();
            foreach ($objEvent->getdetails() as $rowDetail) if (empty($rowDetail['validated']) && empty($rowDetail['canceled'])) $arrPending[$rowDetail['id']] = 1;

            foreach ($_POST as $k => $v)
                if (is_array($v) && substr($k, 0, strlen('_booking_event_')) == '_booking_event_') $_POST[$k] = array_intersect_key($v, $arrPending);

            // Calcul de la validité
            // Ici on transforme le tableau en autant de détails d'événements différents
            // Afin de valider les détails un à un comme dans la procédure de création d'événement
            $arrDetails = array();

            foreach($_POST as $k => $v) {
                if (is_array($v) && substr($k, 0, strlen('_booking_event_')) == '_booking_event_') {
                    foreach($v as $k2 => $v2) {
                        $arrDetails[$k2][$k] = $v2;
                    }
                }
            }

            $booError = $booWarning = false;

            foreach($arrDetails as $rowDetail) {
                if (empty($rowDetail['_booking_event_validated']) || $rowDetail['_booking_event_validated'] != 1) {
                    $objEvent->setdetails($rowDetail, '_booking_event_');
                    $booError = $booError || !$objEvent->isvalid();
                    $booWarning = $booWarning || !$objEvent->isvalid(false);
                    // Reset détail
                    $objEvent->setdetails();
                }
            }

            if ($booking_no_collision) $booError = $booWarning;

            // Non valide, collision avec un autre événement
            if ($booError) {
                $intTs = ploopi\date::timestamp2unixtimestamp(ploopi\date::local2timestamp(current($_POST['_booking_event_timestp_begin_d'])));

                // Tableau des paramètres complémentaires pour la redirection dans le planning
                $arrParams = array();
                $arrParams[] = "booking_resource_id={$objEvent->fields['id_resource']}";
                $arrParams[] = "booking_month=".date('n', $intTs);
                $arrParams[] = "booking_year=".date('Y', $intTs);
                $arrParams[] = "booking_week=".date('W', $intTs);
                $arrParams[] = "booking_day=".date('j', $intTs);
                $arrParams[] = 'error=collision';

                if ($_SESSION['ploopi']['mode'] == 'frontoffice') ploopi\output::redirect($_SESSION['booking'][$_GET['booking_moduleid']]['article_url'].'&'.implode('&', $arrParams));
                else ploopi\output::redirect('admin.php?'.implode('&', $arrParams));
            }


            $objResource = new booking_resource();
            $strResource = $objResource->open($objEvent->fields['id_resource']) ? $objResource->fields['name'] : 'inconnu';


            $arrSR = array();
            foreach($arrBookingSR as $intIdSR) {
                $objSR = new booking_subresource();
                if ($objSR->open($intIdSR)) $arrSR[] = $objSR->fields['name'];
            }

            $strSR = empty($arrSR) ? '' : ' (incluant: '.implode(', ', $arrSR).')';


            if (!empty($_POST['_booking_event_timestp_begin_d']) && is_array($_POST['_booking_event_timestp_begin_d']))
            {
                $booManaged = true;

                foreach($_POST['_booking_event_timestp_begin_d'] as $intIdEventDetail => $_booking_event_timestp_begin_d)
                {
                    // Seuls les détails de la demande traitée
                    $objEventDetail = new booking_event_detail();
                    if (is_numeric($intIdEventDetail) && $objEventDetail->open((int) $intIdEventDetail) && (int) $objEventDetail->fields['id_event'] === (int) $objEvent->fields['id'])
                    {
                        $objEventDetail->fields['timestp_begin'] =
                            ploopi\date::local2timestamp(
                                $_booking_event_timestp_begin_d,
                                sprintf("%02d:%02d:00",
                                    $_POST['_booking_event_timestp_begin_h'][$intIdEventDetail],
                                    $_POST['_booking_event_timestp_begin_m'][$intIdEventDetail]
                                )
                            );

                        $objEventDetail->fields['timestp_end'] =
                            ploopi\date::local2timestamp(
                                $_POST['_booking_event_timestp_end_d'][$intIdEventDetail],
                                sprintf("%02d:%02d:00",
                                    $_POST['_booking_event_timestp_end_h'][$intIdEventDetail],
                                    $_POST['_booking_event_timestp_end_m'][$intIdEventDetail]
                                )
                            );

                        $objEventDetail->fields['message'] = isset($_POST['_booking_event_message'][$intIdEventDetail]) ? $_POST['_booking_event_message'][$intIdEventDetail] : '';
                        $objEventDetail->fields['emails'] = isset($_POST['_booking_event_emails'][$intIdEventDetail]) ? $_POST['_booking_event_emails'][$intIdEventDetail] : '';

                        // Date de début/fin au format local
                        $arrDateBegin = ploopi\date::timestamp2local($objEventDetail->fields['timestp_begin']);
                        $arrDateEnd = ploopi\date::timestamp2local($objEventDetail->fields['timestp_end']);

                        // Extraction heures/minutes
                        $arrDateBegin_h = intval(substr($arrDateBegin['time'], 0, 2));
                        $arrDateBegin_m = intval(substr($arrDateBegin['time'], 2, 2));
                        $arrDateEnd_h = intval(substr($arrDateEnd['time'], 0, 2));
                        $arrDateEnd_m = intval(substr($arrDateEnd['time'], 2, 2));


                        $strMessage = $strtitle = '';
                        $arrBookingDest = array();


                        // Changement d'état (Validation, annulation...)
                        if (isset($_POST['_booking_event_validated'][$intIdEventDetail])) {

                            switch($_POST['_booking_event_validated'][$intIdEventDetail]) {
                                // Validation de la demande
                                case '1':
                                    $objEventDetail->fields['validated'] = 1;
                                    $objEventDetail->fields['canceled'] = 0;

                                    // envoyer un ticket, demande validée

                                    // On récupère les utilisateurs gestionnaires de la ressource
                                    $arrUsers = $objResource->getusers();

                                    // Selection des destinataires du ticket
                                    foreach(array_keys($arrUsers) as $intIdUser) $arrBookingDest[] = $intIdUser;

                                    if (!in_array($objEvent->fields['id_user'], $arrBookingDest)) $arrBookingDest[] = $objEvent->fields['id_user'];

                                    $strMessage = "La demande de réservation pour {$strResource}{$strSR} du {$arrDateBegin['date']} à ".substr($arrDateBegin['time'], 0, 5)." au {$arrDateEnd['date']} à ".substr($arrDateEnd['time'], 0, 5)." a été validée par {$_SESSION['ploopi']['user']['lastname']} {$_SESSION['ploopi']['user']['firstname']}<br /><br />".ploopi\str::nl2br(ploopi\str::htmlentities($objEventDetail->fields['message']));
                                    $strTitle = "Validation de la demande de réservation pour {$strResource}{$strSR}";
                                break;

                                // Annulation de la demande
                                case '0':
                                    $objEventDetail->fields['canceled'] = 1;
                                    $objEventDetail->fields['validated'] = 0;

                                    // envoyer un ticket, demande annulée

                                    // On récupère les utilisateurs gestionnaires de la ressource
                                    $arrUsers = $objResource->getusers();

                                    // Selection des destinataires du ticket
                                    foreach(array_keys($arrUsers) as $intIdUser) $arrBookingDest[] = $intIdUser;

                                    if (!in_array($objEvent->fields['id_user'], $arrBookingDest)) $arrBookingDest[] = $objEvent->fields['id_user'];

                                    $strMessage = "La demande de réservation pour {$strResource}{$strSR} du {$arrDateBegin['date']} à ".substr($arrDateBegin['time'], 0, 5)." au {$arrDateEnd['date']} à ".substr($arrDateEnd['time'], 0, 5)." a été refusée par {$_SESSION['ploopi']['user']['lastname']} {$_SESSION['ploopi']['user']['firstname']} pour le motif suivant : <br /><br />".ploopi\str::nl2br(ploopi\str::htmlentities($objEventDetail->fields['message']));
                                    $strTitle = "Refus de la demande de réservation pour {$strResource}{$strSR}";
                                break;

                                // Suppression de la demande
                                case '9':

                                    // envoyer un ticket, demande annulée

                                    // On récupère les utilisateurs gestionnaires de la ressource
                                    $arrUsers = $objResource->getusers();

                                    // Selection des destinataires du ticket
                                    foreach(array_keys($arrUsers) as $intIdUser) $arrBookingDest[] = $intIdUser;

                                    if (!in_array($objEvent->fields['id_user'], $arrBookingDest)) $arrBookingDest[] = $objEvent->fields['id_user'];

                                    $strMessage = "La demande de réservation pour {$strResource}{$strSR} du {$arrDateBegin['date']} à ".substr($arrDateBegin['time'], 0, 5)." au {$arrDateEnd['date']} à ".substr($arrDateEnd['time'], 0, 5)." a été supprimée par {$_SESSION['ploopi']['user']['lastname']} {$_SESSION['ploopi']['user']['firstname']} pour le motif suivant : <br /><br />".ploopi\str::nl2br(ploopi\str::htmlentities($objEventDetail->fields['message']));
                                    $strTitle = "Suppression de la demande de réservation pour {$strResource}{$strSR}";
                                break;
                            }
                        }
                        // Modification "simple"
                        else {

                            $strMessage = "La demande de réservation pour {$strResource}{$strSR} du {$arrDateBegin['date']} à ".substr($arrDateBegin['time'], 0, 5)." au {$arrDateEnd['date']} à ".substr($arrDateEnd['time'], 0, 5)." a été modifiée par {$_SESSION['ploopi']['user']['lastname']} {$_SESSION['ploopi']['user']['firstname']} pour le motif suivant : <br /><br />".ploopi\str::nl2br(ploopi\str::htmlentities($objEventDetail->fields['message']));
                            $strTitle = "Modification de la demande de réservation pour {$strResource}{$strSR}";

                            // On récupère les utilisateurs gestionnaires de la ressource
                            $arrUsers = $objResource->getusers();

                            // Selection des destinataires du ticket
                            foreach(array_keys($arrUsers) as $intIdUser) $arrBookingDest[] = $intIdUser;

                            if (!in_array($objEvent->fields['id_user'], $arrBookingDest)) $arrBookingDest[] = $objEvent->fields['id_user'];
                        }

                        if (!empty($strMessage))
                        {
                            // Envoi d'un ticket à l'initiateur de la demande
                            // Destinataires du message : en un bloc, par l'API du socle
                            ploopi\session::set(array('ploopi', 'tickets', 'users_selected'), $arrBookingDest);
                            ploopi\ticket::send(
                                $strTitle,
                                $strMessage
                            );

                            // Envoi d'un mail aux autres personnes concernées
                            if (!empty($objEventDetail->fields['emails']))
                            {
                                $arrEmails = explode(",", $objEventDetail->fields['emails']);
                                $arrTo = array();

                                foreach($arrEmails as $strEmail)
                                {
                                    $strEmail = trim($strEmail);

                                    $arrTo[] =
                                        array(
                                            'address' => $strEmail,
                                            'name' => $strEmail
                                        );
                                }

                                if (!empty($arrTo))
                                {
                                    $arrFrom = array();

                                    if (!empty($_SESSION['ploopi']['user']['email']))
                                    {
                                        $arrFrom[] =
                                            array(
                                                'address' => $_SESSION['ploopi']['user']['email'],
                                                'name' => "{$_SESSION['ploopi']['user']['firstname']} {$_SESSION['ploopi']['user']['lastname']}"
                                            );
                                    }
                                    else
                                    {
                                        $arrFrom[] =
                                            array(
                                                'address' => trim(current(explode(',', _PLOOPI_ADMINMAIL))),
                                                'name' => "{$_SESSION['ploopi']['user']['firstname']} {$_SESSION['ploopi']['user']['lastname']}"
                                            );
                                    }

                                    ploopi\mail::send($arrFrom, $arrTo, $strTitle, $strMessage);

                                }
                            }
                        }

                        if ($objEventDetail->fields['validated'] == 0 && $objEventDetail->fields['canceled'] == 0) $booManaged = false;

                        // Suppression effective de la demande
                        if (isset($_POST['_booking_event_validated'][$intIdEventDetail]) && $_POST['_booking_event_validated'][$intIdEventDetail] == '9')
                        {
                            $objEventDetail->delete();
                        }
                        else {
                            // Pas d'erreur ? On peut enregistrer
                            $objEventDetail->save();
                        }
                    }
                }
            }


            // On vérifie si le traitement de la demandée est terminée en vérifiant les détails
            ploopi\db::get()->query("
                SELECT  count(*) as c
                FROM    ploopi_mod_booking_event_detail
                WHERE   id_event = {$objEvent->fields['id']}
                AND     validated = 0
                AND     canceled = 0
            ");

            $objEvent->fields['managed'] = (($row = ploopi\db::get()->fetchrow()) && ($row['c'] == 0)) ? 1 : 0;

            $objEvent->save();

            if ($booWarning) {
                if ($_SESSION['ploopi']['mode'] == 'frontoffice') ploopi\output::redirect($_SESSION['booking'][$_GET['booking_moduleid']]['article_url'].'&warning=collision');
                else ploopi\output::redirect('admin.php?warning=collision');
            }

            if ($_SESSION['ploopi']['mode'] == 'frontoffice') ploopi\output::redirect($_SESSION['booking'][$_GET['booking_moduleid']]['article_url']);
            else ploopi\output::redirect('admin.php');
        break;

        case 'booking_event_add':
            ob_start();
            ploopi\module::init('booking');

            global $arrBookingColor;
            global $arrBookingPeriodicity;

            // Cas particulier du mode frontoffice, on teste la présence de moduleid
            if ($_SESSION['ploopi']['mode'] == 'frontoffice' && (empty($_GET['booking_moduleid']) || !is_numeric($_GET['booking_moduleid']) || !ploopi\acl::isactionallowed(_BOOKING_ACTION_ASKFOREVENT, $_SESSION['ploopi']['workspaceid'], $_GET['booking_moduleid']))) ploopi\system::kill();

            $strDate = empty($_GET['booking_resource_date']) ? '' : date('d/m/Y', $_GET['booking_resource_date']);

            include_once './modules/booking/classes/class_booking_event.php';

            $arrResources = ($_SESSION['ploopi']['mode'] == 'frontoffice') ? booking_get_resources(false, $_GET['booking_moduleid']) : booking_get_resources();

            if (!empty($arrResources)) {
                ploopi\db::get()->query("SELECT * FROM ploopi_mod_booking_subresource WHERE id_resource IN (".implode(',', array_keys($arrResources)).") AND active = 1 ORDER BY name");
                $arrSubresources = ploopi\db::get()->getarray();
            }
            else $arrSubresources = array();

            $objEvent = new booking_event();
            $objEvent->init_description();
            // Si une ressource est passée en paramètre, on la sélectionne par défaut
            if (!empty($_GET['booking_resource_id']) && is_numeric($_GET['booking_resource_id'])) $objEvent->fields['id_resource'] = $_GET['booking_resource_id'];



            ?>
            <form action="<?php echo ploopi\crypt::urlencode($_SESSION['ploopi']['mode'] == 'frontoffice' ? "index-light.php?ploopi_op=booking_event_save&booking_event_id={$objEvent->fields['id']}&booking_moduleid={$_GET['booking_moduleid']}" : "admin-light.php?ploopi_op=booking_event_save&booking_event_id={$objEvent->fields['id']}"); ?>" method="post" data-booking-validate="event">
            <div class="ploopi_form p4-evform">
                <p>
                    <label>Ressource:</label>
                    <select class="select" name="booking_event_id_resource" data-ploopi-action="booking_resource_onchange" data-ploopi-on="change">
                        <option value="">(choisir)</option>
                        <?php
                        $strResourceType = '';
                        foreach ($arrResources as $row)
                        {
                            if ($row['rt_name'] != $strResourceType) // nouveau type de ressource => affichage séparateur
                            {
                                if ($strResourceType != '') echo '</optgroup>';
                                $strResourceType = $row['rt_name'];
                                ?>
                                <optgroup label="<?php echo ploopi\str::htmlentities($row['rt_name']); ?>">
                                <?php
                            }
                            ?>
                            <option value="<?php echo $row['id']; ?>" style="border-left:2px;" <?php if ($objEvent->fields['id_resource'] == $row['id']) echo 'selected="selected"'; ?>><?php echo ploopi\str::htmlentities($row['name']); ?></option>
                            <?php
                        }
                        if ($strResourceType != '') echo '</optgroup>';
                        ?>
                    </select>
                </p>
                <div style="padding:0;" id="booking_subresources"><?php echo booking_subresources_html($arrSubresources, $objEvent->fields['id_resource']); ?></div>
                <p>
                    <label>Objet:</label>
                    <input name="booking_event_object" type="text" class="text" value="<?php echo ploopi\str::htmlentities($objEvent->fields['object']); ?>">
                </p>
                <p>
                    <label>Date/heure de début:</label>
                    <input name="_booking_event_timestp_begin_d" id="_booking_event_timestp_begin_d" class="text" type="text" value="<?php echo ploopi\str::htmlentities($strDate); ?>" style="width:80px;" data-ploopi-action="booking_copydate" data-ploopi-on="change" data-ploopi-args='["_booking_event_timestp_end_d", false]' />
                    <span style="float:left;width:auto;margin:0;padding:1px;"><?php ploopi\date::open_calendar('_booking_event_timestp_begin_d'); ?></span>
                    <select name="_booking_event_timestp_begin_h" id="_booking_event_timestp_begin_h" class="select" style="width:60px;">
                    <?php
                    for ($i = 0; $i < 24; $i++)
                    {
                        ?><option value="<?php echo $i; ?>"><?php echo sprintf("%02d h", $i); ?></option><?php
                    }
                    ?>
                    </select>

                    <select name="_booking_event_timestp_begin_m" id="_booking_event_timestp_begin_m" class="select" style="width:45px;">
                    <?php
                    for ($i = 0; $i < 12; $i++)
                    {
                        ?><option value="<?php echo $i*5; ?>"><?php echo sprintf("%02d", $i*5); ?></option><?php
                    }
                    ?>
                    </select>
                </p>
                <p>
                    <label>Date/heure de fin:</label>
                    <input name="_booking_event_timestp_end_d" id="_booking_event_timestp_end_d" class="text" type="text" value="<?php echo ploopi\str::htmlentities($strDate); ?>" style="width:80px; "/>
                    <span style="float:left;width:auto;margin:0;padding:1px;"><?php ploopi\date::open_calendar('_booking_event_timestp_end_d'); ?></span>
                    <select name="_booking_event_timestp_end_h" id="_booking_event_timestp_end_h" class="select" style="width:60px;">
                    <?php
                    for ($i = 0; $i < 24; $i++)
                    {
                        ?><option value="<?php echo $i; ?>"><?php echo sprintf("%02d h", $i); ?></option><?php
                    }
                    ?>
                    </select>
                    <select name="_booking_event_timestp_end_m" id="_booking_event_timestp_end_m" class="select" style="width:45px;">
                    <?php
                    for ($i = 0; $i < 12; $i++)
                    {
                        ?><option value="<?php echo $i*5; ?>"><?php echo sprintf("%02d", $i*5); ?></option><?php
                    }
                    ?>
                    </select>
                </p>
                <p>
                    <label>Périodicité:</label>
                    <select name="booking_event_periodicity" class="select" style="width:100px;">
                        <option value="">(Aucune)</option>
                        <?php
                        foreach ($arrBookingPeriodicity as $key => $value)
                        {
                            ?>
                            <option value="<?php echo ploopi\str::htmlentities($key); ?>"><?php echo ploopi\str::htmlentities($value); ?></option>
                            <?php
                        }
                        ?>
                    </select>
                    <em style="float:left;">&nbsp;&nbsp;jusqu'au:&nbsp;&nbsp;</em>
                    <input name="_booking_event_periodicity_end_date" id="_booking_event_periodicity_end_date" class="text" type="text" value="" style="width:80px; "/>
                    <span style="float:left;width:auto;margin:0;padding:1px;"><?php ploopi\date::open_calendar('_booking_event_periodicity_end_date'); ?></span>
                </p>
                <p>
                    <label>Commentaire:</label>
                    <textarea style="height:60px;" class="text" name="_booking_event_message" id="_booking_event_message" placeholder="Indiquez éventuellement les autres ressources nécessaires"></textarea>
                </p>
                <p>
                    <label>Destinataires complémentaires (adresses de courriel séparées par &laquo; , &raquo;:</label>
                    <textarea style="height:60px;" class="text" name="_booking_event_emails" id="_booking_event_emails" placeholder="Indiquez éventuellement les adresses de courriel des personnes à avertir lors de la validation"></textarea>
                </p>
            </div>
            <div class="p4-evform-actions" style="padding:4px;text-align:right;">
                <input type="reset" class="button" value="Réinitialiser" />
                <input type="submit" class="button" value="Enregistrer" />
            </div>
            </form>
            <?php
            $content = ob_get_contents();
            ob_end_clean();

            include_once './modules/booking/include/global.php';

            echo ploopi\skin::get()->create_popup("Ajout d'une demande de réservation", $content, 'popup_event');
            ploopi\system::kill();
        break;


        /**
         * Permet de déverrouiller un événement déjà traité
         */
        case 'booking_event_unlock':
            ploopi\module::init('booking', false, false, false);

            include_once './modules/booking/classes/class_booking_event.php';

            $objEvent = new booking_event();

            if (!empty($_GET['booking_element_id']))
            {
                $arrId = explode(',', $_GET['booking_element_id']);

                // Demande de l'instance visée, sur une ressource gérée par l'espace courant
                if (is_numeric($arrId[0]) && $objEvent->open((int) $arrId[0]) && booking_event_can_manage($objEvent, $intBookingModuleId))
                {
                    $objEvent->fields['managed'] = 0;
                    $objEvent->save();

                    ploopi\output::redirect("admin.php?ploopi_op=booking_event_open&booking_element_id={$_GET['booking_element_id']}");
                }
            }

            ploopi\system::kill();
        break;

        case 'booking_event_detail_cancel':
            ploopi\module::init('booking', false, false, false);

            /**
             * Revenir sur une validation ou un refus est une décision de validateur :
             * l'interface ne propose ce lien qu'à lui, et l'opération exige le même droit, sur une
             * demande de l'instance. Une demande verrouillée se déverrouille d'abord.
             */
            include_once './modules/booking/classes/class_booking_event.php';
            include_once './modules/booking/classes/class_booking_event_detail.php';

            $objEventDetail = new booking_event_detail();

            if (!empty($_GET['booking_event_detail_id']) && is_numeric($_GET['booking_event_detail_id']) && $objEventDetail->open((int) $_GET['booking_event_detail_id']))
            {
                // Demande de l'instance visée, sur une ressource gérée par l'espace courant
                $objEvent = new booking_event();
                if ($objEvent->open((int) $objEventDetail->fields['id_event']) && booking_event_can_manage($objEvent, $intBookingModuleId) && empty($objEvent->fields['managed']))
                {
                    $objEventDetail->fields['validated'] = 0;
                    $objEventDetail->fields['canceled'] = 0;
                    $objEventDetail->save();
                }
            }
            ploopi\output::redirect("admin.php");
        break;


        case 'booking_event_detail_delete':
            ploopi\module::init('booking', false, false, false);

            include_once './modules/booking/classes/class_booking_event.php';
            include_once './modules/booking/classes/class_booking_event_detail.php';
            include_once './modules/booking/classes/class_booking_resource.php';
            include_once './modules/booking/classes/class_booking_subresource.php';

            $objEventDetail = new booking_event_detail();

            if (!empty($_GET['booking_event_detail_id']) && is_numeric($_GET['booking_event_detail_id']) && $objEventDetail->open((int) $_GET['booking_event_detail_id']))
            {

                // Le demandeur supprime sa propre demande, dans l'instance visée
                $objEvent = new booking_event();
                // et, comme à l'écran, tant qu'elle n'est ni traitée, ni validée, ni refusée
                if ($objEvent->open((int) $objEventDetail->fields['id_event']) && $objEvent->fields['id_user'] == $_SESSION['ploopi']['userid'] && booking_in_module($objEvent, $intBookingModuleId)
                    && empty($objEvent->fields['managed']) && empty($objEventDetail->fields['validated']) && empty($objEventDetail->fields['canceled']))
                {
                    $objResource = new booking_resource();
                    $strResource = $objResource->open($objEvent->fields['id_resource']) ? $objResource->fields['name'] : 'inconnu';


                    $rowDetailsB = ploopi\date::timestamp2local($objEventDetail->fields['timestp_begin']);
                    $rowDetailsE = ploopi\date::timestamp2local($objEventDetail->fields['timestp_end']);

                    $strBegin = $rowDetailsB['date'].' à '.sprintf("%02dh%02d", substr($rowDetailsB['time'], 0, 2), substr($rowDetailsB['time'], 3, 2));
                    $strEnd = $rowDetailsE['date'].' à '.sprintf("%02dh%02d", substr($rowDetailsE['time'], 0, 2), substr($rowDetailsE['time'], 3, 2));

                    $arrSR = array();
                    foreach($objEvent->getsubresources() as $intIdSR) {
                        $objSR = new booking_subresource();
                        if ($objSR->open($intIdSR)) $arrSR[] = $objSR->fields['name'];
                    }

                    $strSR = empty($arrSR) ? '' : ' (incluant: '.implode(', ', $arrSR).')';

                    $arrBookingDest = array();

                    // On récupère les utilisateurs gestionnaires de la ressource
                    $arrUsers = $objResource->getusers();

                    // Selection des destinataires du ticket
                    foreach(array_keys($arrUsers) as $intIdUser) $arrBookingDest[] = $intIdUser;

                    if (!in_array($objEvent->fields['id_user'], $arrBookingDest)) $arrBookingDest[] = $objEvent->fields['id_user'];

                    $strMessage = "La demande de réservation pour {$strResource}{$strSR} du {$strBegin} au {$strEnd} a été supprimée par {$_SESSION['ploopi']['user']['lastname']} {$_SESSION['ploopi']['user']['firstname']}";
                    $strTitle = "Suppression de la demande de réservation pour {$strResource}{$strSR}";

                    // Envoi d'un ticket à l'initiateur de la demande
                    // Destinataires du message : en un bloc, par l'API du socle
                    ploopi\session::set(array('ploopi', 'tickets', 'users_selected'), $arrBookingDest);
                    ploopi\ticket::send(
                        $strTitle,
                        $strMessage
                    );

                    $objEventDetail->delete();
                }
            }
            if ($_SESSION['ploopi']['mode'] == 'backoffice') ploopi\output::redirect('admin.php');
            else ploopi\output::redirect($_SESSION['booking'][$_GET['booking_moduleid']]['article_url']);
        break;
    }
}

switch($ploopi_op)
{
    case 'booking_event_open':
        ob_start();
        ploopi\module::init('booking');

        global $arrBookingColor;

        include_once './modules/booking/classes/class_booking_resource.php';
        include_once './modules/booking/classes/class_booking_event.php';
        $objEvent = new booking_event();

        if (!empty($_GET['booking_element_id']))
        {
            // $_GET['booking_element_id'] contient l'id de l'événement ou l'id de l'événement et l'id du détail
            // $arrId[0] = event_id
            // $arrId[1] = event_detail_id (option)
            $arrId = explode(',', $_GET['booking_element_id']);

            $booking_moduleid = $intBookingModuleId;

            $booValidator = false;
            $arrDetails = array();

            // Une demande d'une autre instance n'est pas affichée
            if (is_numeric($arrId[0]) && $objEvent->open((int) $arrId[0]) && booking_in_module($objEvent, $intBookingModuleId))
            {
                // Validateur ?
                $booValidator = ($_SESSION['ploopi']['mode'] == 'backoffice') && booking_event_can_manage($objEvent, $intBookingModuleId);

                // Récupération des détails de l'événement
                $arrDetails = $objEvent->getdetails(isset($arrId[1]) ? $arrId[1] : 0);
            }

            // On n'affiche un détail que si validé ou validateur connecté ou propriétaire (ou option de filtrage désactivée)
            $funcDetailVisible = function($detail) use ($objEvent, $booValidator, $booking_moduleid) {
                return $detail['validated'] || $booValidator || ($_SESSION['ploopi']['connected'] && $_SESSION['ploopi']['userid'] == $objEvent->fields['id_user']) || !$_SESSION['ploopi']['modules'][$booking_moduleid]['booking_eventfilter'];
            };

            // La règle vaut pour toute la fenêtre : sans détail visible, ni objet, ni ressource, ni demandeur
            if ($booValidator || array_filter($arrDetails, $funcDetailVisible))
            {
                $objUser = new ploopi\user();
                $objWorkspace = new ploopi\workspace();
                $objResource = new booking_resource();

                if ($objWorkspace->open($objEvent->fields['id_workspace'])) $strWorkspace = $objWorkspace->fields['label'];
                else $strWorkspace = "inconnu";

                if ($objUser->open($objEvent->fields['id_user'])) $strUser = "{$objUser->fields['lastname']} {$objUser->fields['firstname']}";
                else $strUser = 'inconnu';

                if ($objResource->open($objEvent->fields['id_resource'])) $strResource = $objResource->fields['name'].(empty($objResource->fields['reference']) ? '' : " ({$objResource->fields['reference']})");
                else $strResource = 'inconnue';

                // Modification possible si "traitement non terminé" (managed=0) et "backoffice"
                // Penser à gérer également les droits de modif
                $booModify = ($objEvent->fields['managed'] == 0 && $booValidator);

                // True si au moins un événement modifiable
                $booModifyEventGlobal = $booModify;

                // On boucle sur l'affichage des détails d'événement
                // Pour savoir si au moins un élément est modifiable
                foreach($arrDetails as $detail)
                {
                    $booValidate = ($objEvent->fields['managed'] == 0 && $booValidator && $detail['canceled'] == 0 && $detail['validated'] == 0);
                    $booModifyEvent = $booValidate || ($objEvent->fields['managed'] == 0 && $detail['canceled'] == 0 && $detail['validated'] == 0 && $_SESSION['ploopi']['userid'] == $objEvent->fields['id_user']);
                    $booModifyEventGlobal = $booModifyEventGlobal || $booModifyEvent;
                }

                $strUrl = $_SESSION['ploopi']['mode'] == 'frontoffice' ? ploopi\crypt::urlencode("index-light.php?ploopi_op=booking_event_validate&booking_event_id={$objEvent->fields['id']}&booking_moduleid={$_GET['booking_moduleid']}") : ploopi\crypt::urlencode("admin-light.php?ploopi_op=booking_event_validate&booking_event_id={$objEvent->fields['id']}");

                if ($booModify) $arrResources = booking_get_resources();
                else $arrResources = array($objEvent->fields['id_resource'] => 1);

                $arrSubresources = array();
                if (!empty($arrResources)) {
                    ploopi\db::get()->query("SELECT * FROM ploopi_mod_booking_subresource WHERE id_resource IN (".implode(',', array_keys($arrResources)).") AND active = 1 ORDER BY name");
                    $arrSubresources = ploopi\db::get()->getarray();
                }
                ?>

                <?php if ($booModifyEventGlobal) { ?><form action="<?php echo $strUrl; ?>" method="post" data-booking-validate="event_detail"><?php } ?>

                <div class="ploopi_form p4-evform">
                    <p>
                        <label>Ressource:</label>
                        <?php
                        if ($booModify)
                        {
                            ?>
                            <select class="select" name="booking_event_id_resource" id="booking_event_id_resource" data-ploopi-action="booking_resource_onchange" data-ploopi-on="change">
                                <option value="">(choisir)</option>
                                <?php
                                $strResourceType = '';
                                foreach ($arrResources as $row)
                                {
                                    if ($row['rt_name'] != $strResourceType) // nouveau type de ressource => affichage séparateur
                                    {
                                        if ($strResourceType != '') echo '</optgroup>';
                                        $strResourceType = $row['rt_name'];
                                        ?>
                                        <optgroup label="<?php echo ploopi\str::htmlentities($row['rt_name']); ?>">
                                        <?php
                                    }
                                    ?>
                                    <option value="<?php echo $row['id']; ?>" style="border-left:2px;" <?php if ($objEvent->fields['id_resource'] == $row['id']) echo 'selected="selected"'; ?>><?php echo ploopi\str::htmlentities($row['name']); ?></option>
                                    <?php
                                }
                                if ($strResourceType != '') echo '</optgroup>';
                                ?>
                            </select>
                            <?php
                        }
                        else
                        {
                            ?>
                            <span><?php echo ploopi\str::htmlentities($strResource); ?></span>
                            <?php
                        }
                        ?>
                    </p>
                    <?php
                    // Sous-ressources rendues côté serveur : cases de chaque ressource, celles de la
                    // ressource choisie affichées (booking_resource_onchange) ; en lecture seule, les
                    // sous-ressources réservées (et non toutes celles de la ressource)
                    if ($booModify)
                    {
                        ?><div style="padding:0;" id="booking_subresources"><?php echo booking_subresources_html($arrSubresources, $objEvent->fields['id_resource'], $objEvent->getsubresources()); ?></div><?php
                    }
                    else
                    {
                        $arrNames = array();
                        foreach ($arrSubresources as $row) if (in_array($row['id'], $objEvent->getsubresources())) $arrNames[] = ploopi\str::htmlentities($row['name']);
                        if (!empty($arrNames)) echo '<p><label>Sous-ressources</label><span>'.implode(', ', $arrNames).'</span></p>';
                    }
                    ?>
                    <p>
                        <label>Objet:</label>
                        <?php
                        if ($booModify) { ?><input name="booking_event_object" type="text" class="text" value="<?php echo ploopi\str::htmlentities($objEvent->fields['object']); ?>"><?php }
                        else echo '<span>'.ploopi\str::htmlentities($objEvent->fields['object']).'</span>';
                        ?>
                    </p>
                    <p>
                        <label>Demandeur:</label>
                        <span><?php echo ploopi\str::htmlentities("{$strUser} ({$strWorkspace})"); ?></span>
                    </p>

                    <?php
                    if (!empty($objEvent->fields['periodicity']) && !empty($arrBookingPeriodicity[$objEvent->fields['periodicity']]))
                    {
                        ?>
                        <p>
                            <label>Périodicité:</label>
                            <span><?php echo ploopi\str::htmlentities($arrBookingPeriodicity[$objEvent->fields['periodicity']]); ?></span>
                        </p>
                        <?php
                    }
                    ?>
                    <div class="p4-evform-section" style="background-color:#c0c0c0;margin:1px;padding:4px;font-weight:bold;">Détail des événements associés à cette demande:</div>
                        <div>
                        <?php
                        // True si au moins un événement modifiable
                        $booModifyEventGlobal = $booModify;
                        /* <div <?php if (sizeof($arrDetails) >2) {?>style="height:300px;overflow:auto;<?php } ?>"> */

                        // On boucle sur l'affichage des détail d'événement
                        foreach($arrDetails as $detail)
                        {
                            if ($funcDetailVisible($detail))
                            {
                                //$booModify = ($objEvent->fields['managed'] == 0 && $_SESSION['ploopi']['mode'] == 'backoffice' && (!isset($arrId[1]) || (isset($arrId[1]) && $arrId[1] == $detail['id'])));
                                //$booModify = ($objEvent->fields['managed'] == 0 && $_SESSION['ploopi']['mode'] == 'backoffice' && $detail['canceled'] == 0 && $detail['validated'] == 0 && (!isset($arrId[1]) || (isset($arrId[1]) && $arrId[1] == $detail['id'])));
                                $booValidate = ($objEvent->fields['managed'] == 0 && $booValidator && $detail['canceled'] == 0 && $detail['validated'] == 0);
                                $booModifyEvent = $booValidate || ($objEvent->fields['managed'] == 0 && $detail['canceled'] == 0 && $detail['validated'] == 0 && $_SESSION['ploopi']['userid'] == $objEvent->fields['id_user']);
                                $booModifyEventGlobal = $booModifyEventGlobal || $booModifyEvent;


                                // Date de début/fin au format local
                                $arrDateBegin = ploopi\date::timestamp2local($detail['timestp_begin']);
                                $arrDateEnd = ploopi\date::timestamp2local($detail['timestp_end']);

                                // Extraction heures/minutes
                                $arrDateBegin_h = intval(substr($arrDateBegin['time'], 0, 2), 10);
                                $arrDateBegin_m = intval(substr($arrDateBegin['time'], 3, 2), 10);
                                $arrDateEnd_h = intval(substr($arrDateEnd['time'], 0, 2), 10);
                                $arrDateEnd_m = intval(substr($arrDateEnd['time'], 3, 2), 10);

                                // Détermination de la couleur de fond
                                $strBgcolor = 'background-color:'.($detail['validated'] ? $arrBookingColor['validated'] : ($detail['canceled'] ? $arrBookingColor['canceled'] : $arrBookingColor['unknown'])).';';

                                // Si un détail doit être sélectionné
                                $strBorderColor = isset($arrId[1]) && $arrId[1] == $detail['id'] ? 'border:4px solid #8888ff' : 'border:1px solid #c0c0c0';
                                ?>
                                <div class="p4-evdetail<?php if (isset($arrId[1]) && $arrId[1] == $detail['id']) echo ' is-selected'; ?>" style="<?php echo $strBorderColor; ?>;margin:1px;<?php echo $strBgcolor; ?>" id="booking_event_bg<?php echo $detail['id']; ?>">
                                    <p>
                                        <label>Date/heure de début:</label>
                                        <?php
                                        if ($booModifyEvent)
                                        {
                                            ?>
                                            <input name="_booking_event_timestp_begin_d[<?php echo $detail['id']; ?>]" id="_booking_event_timestp_begin_d<?php echo $detail['id']; ?>" data-id="<?php echo $detail['id']; ?>" class="booking_date text" type="text" value="<?php echo ploopi\str::htmlentities($arrDateBegin['date']); ?>" style="width:80px;" data-ploopi-action="booking_copydate" data-ploopi-on="change" data-ploopi-args='["_booking_event_timestp_end_d<?php echo intval($detail['id']); ?>", true]' />
                                            <span style="float:left;width:auto;margin:0;padding:1px;"><?php ploopi\date::open_calendar("_booking_event_timestp_begin_d{$detail['id']}"); ?></span>
                                            <select name="_booking_event_timestp_begin_h[<?php echo $detail['id']; ?>]" id="_booking_event_timestp_begin_h<?php echo $detail['id']; ?>" class="select" style="width:60px;">
                                            <?php
                                            for ($i = 0; $i < 24; $i++)
                                            {
                                                ?><option value="<?php echo $i; ?>" <?php if ($arrDateBegin_h == $i) echo 'selected="selected"'; ?>><?php echo sprintf("%02d h", $i); ?></option><?php
                                            }
                                            ?>
                                            </select>
                                            <select name="_booking_event_timestp_begin_m[<?php echo $detail['id']; ?>]" id="_booking_event_timestp_begin_m<?php echo $detail['id']; ?>" class="select" style="width:45px;">
                                            <?php
                                            for ($i = 0; $i < 12; $i++)
                                            {
                                                ?><option value="<?php echo $i*5; ?>" <?php if ($arrDateBegin_m == $i*5) echo 'selected="selected"'; ?>><?php echo sprintf("%02d", $i*5); ?></option><?php
                                            }
                                            ?>
                                            </select>
                                            <?php
                                        }
                                        else
                                        {
                                            ?>
                                            <span>
                                                <?php
                                                echo ploopi\str::htmlentities($arrDateBegin['date']).' '.substr($arrDateBegin['time'], 0, 5);

                                                echo '<strong style="margin-left:10px;">'.($detail['validated'] ? 'Validé' : ($detail['canceled'] ? 'Refusé' : 'Indeterminé')).'</strong>';

                                                // Peuvent supprimer :
                                                // Propriétaire si non validé/refusé
                                                // Gestionnaire si validé/refusé
                                                // Et si non vérouillé

                                                if ($objEvent->fields['managed'] == 0 && (($_SESSION['ploopi']['userid'] == $objEvent->fields['id_user'] && $detail['validated'] == 0 && $detail['canceled'] == 0)))
                                                {
                                                    $strUrl = ploopi\crypt::urlencode($_SESSION['ploopi']['mode'] == 'backoffice' ? "admin-light.php?ploopi_op=booking_event_detail_delete&booking_event_detail_id={$detail['id']}" : "index-light.php?ploopi_op=booking_event_detail_delete&booking_moduleid={$_GET['booking_moduleid']}&booking_event_detail_id={$detail['id']}");
                                                    ?>
                                                    <strong style="margin-left:10px;">(<a href="<?php echo $strUrl; ?>" data-ploopi-confirm="Attention cette action va supprimer définitivement la demande de réservation.&#10;Voulez vous continuer ?" style="color:#a60000;" title="Supprimer cette réservation">Supprimer</a>)</strong>
                                                    <?php
                                                }

                                                // Peuvent annuler :
                                                // Gestionnaire si validé/refusé
                                                // Et si non vérouillé

                                                if ($objEvent->fields['managed'] == 0  && $booValidator && ($detail['validated'] == 1 || $detail['canceled'] == 1))
                                                {
                                                    ?>
                                                    <strong style="margin-left:10px;">(<a href="<?php echo ploopi\crypt::urlencode("admin-light.php?ploopi_op=booking_event_detail_cancel&booking_event_detail_id={$detail['id']}"); ?>" data-ploopi-confirm="Attention cette action va annuler cette validation.&#10;Voulez vous continuer ?" style="color:#a60000;" title="Annuler cette validation">Annuler</a>)</strong>
                                                    <?php
                                                }

                                                ?>
                                            </span>
                                            <?php
                                        }
                                        ?>
                                    </p>
                                    <p>
                                        <label>Date/heure de fin:</label>
                                        <?php
                                        if ($booModifyEvent)
                                        {
                                            ?>
                                            <input name="_booking_event_timestp_end_d[<?php echo $detail['id']; ?>]" id="_booking_event_timestp_end_d<?php echo $detail['id']; ?>" class="text" type="text" value="<?php echo ploopi\str::htmlentities($arrDateEnd['date']); ?>" style="width:80px; "/>
                                            <span style="float:left;width:auto;margin:0;padding:1px;"><?php ploopi\date::open_calendar("_booking_event_timestp_end_d{$detail['id']}"); ?></span>
                                            <select name="_booking_event_timestp_end_h[<?php echo $detail['id']; ?>]" id="_booking_event_timestp_end_h<?php echo $detail['id']; ?>" class="select" style="width:60px;">
                                            <?php
                                            for ($i = 0; $i < 24; $i++)
                                            {
                                                ?><option value="<?php echo $i; ?>" <?php if ($arrDateEnd_h == $i) echo 'selected="selected"'; ?>><?php echo sprintf("%02d h", $i); ?></option><?php
                                            }
                                            ?>
                                            </select>
                                            <select name="_booking_event_timestp_end_m[<?php echo $detail['id']; ?>]" id="_booking_event_timestp_end_m<?php echo $detail['id']; ?>" class="select" style="width:45px;">
                                            <?php
                                            for ($i = 0; $i < 12; $i++)
                                            {
                                                ?><option value="<?php echo $i*5; ?>" <?php if ($arrDateEnd_m == $i*5) echo 'selected="selected"'; ?>><?php echo sprintf("%02d", $i*5); ?></option><?php
                                            }
                                            ?>
                                            </select>
                                            <?php
                                        }
                                        else
                                        {
                                            ?>
                                            <span><?php echo $arrDateEnd['date']; ?>&nbsp;<?php echo substr($arrDateEnd['time'], 0, 5); ?></span>
                                            <?php
                                        }
                                        ?>
                                    </p>

                                    <?php
                                    if ($booValidate)
                                    {
                                        ?>
                                        <div style="font-weight:bold;padding-left:10px;" class="ploopi_va">
                                            <strong>Décision :</strong>
                                            <?php
                                            // calcul de la différence entre le moment actuel et la date de fin mission
                                            // si mission est passée, on ne peut plus la supprimer
                                            $diff=time()-ploopi\date::timestamp2unixtimestamp($detail['timestp_end']);
                                            if (($diff/24/3600)+1 < 1) {
                                                ?>
                                                <input type="radio" class="checkbox" name="_booking_event_validated[<?php echo $detail['id']; ?>]" id="_booking_event_validated<?php echo $detail['id']; ?>_9" value="9" data-ploopi-action="booking_bgcolor" data-ploopi-on="change" data-ploopi-args="<?php echo ploopi\str::htmlentities(json_encode(array('booking_event_bg'.$detail['id'], $arrBookingColor['deleted']))); ?>" />
                                                <label for="_booking_event_validated<?php echo $detail['id']; ?>_9" style="cursor:pointer;">Supprimer</label>
                                                <?php
                                            }
                                            ?>
                                            <input type="radio" class="checkbox" name="_booking_event_validated[<?php echo $detail['id']; ?>]" id="_booking_event_validated<?php echo $detail['id']; ?>_0" value="0" data-ploopi-action="booking_bgcolor" data-ploopi-on="change" data-ploopi-args="<?php echo ploopi\str::htmlentities(json_encode(array('booking_event_bg'.$detail['id'], $arrBookingColor['canceled']))); ?>" <?php if ($detail['canceled']) echo 'checked="checked"'; ?> />
                                            <label for="_booking_event_validated<?php echo $detail['id']; ?>_0" style="cursor:pointer;">Refuser</label>

                                            <input type="radio" class="checkbox" name="_booking_event_validated[<?php echo $detail['id']; ?>]" id="_booking_event_validated<?php echo $detail['id']; ?>_1" value="1" data-ploopi-action="booking_bgcolor" data-ploopi-on="change" data-ploopi-args="<?php echo ploopi\str::htmlentities(json_encode(array('booking_event_bg'.$detail['id'], $arrBookingColor['validated']))); ?>" <?php if ($detail['validated']) echo 'checked="checked"'; ?> />
                                            <label for="_booking_event_validated<?php echo $detail['id']; ?>_1" style="cursor:pointer;">Valider</label>
                                        </div>
                                        <?php
                                    }

                                    // seuls les validateurs et propriétaires peuvent voire "commentaire" et "emails"
                                    ?>
                                    <p>
                                        <label>Commentaire:</label>
                                        <?php
                                        if ($booModifyEvent) { ?><textarea style="height:60px;" class="text" name="_booking_event_message[<?php echo $detail['id']; ?>]" id="_booking_event_message<?php echo $detail['id']; ?>"><?php echo ploopi\str::htmlentities($detail['message']); ?></textarea><?php }
                                        else echo '<span>'.ploopi\str::nl2br(ploopi\str::htmlentities($detail['message'])).'</span>';
                                        ?>
                                    </p>
                                    <p>
                                        <label>Destinataires complémentaires (adresses de courriel séparées par &laquo; , &raquo;:</label>
                                        <?php
                                        if ($booModifyEvent) { ?><textarea style="height:60px;" class="text" name="_booking_event_emails[<?php echo $detail['id']; ?>]" id="_booking_event_emails<?php echo $detail['id']; ?>"><?php echo ploopi\str::htmlentities($detail['emails']); ?></textarea><?php }
                                        else echo '<span>'.ploopi\str::nl2br(ploopi\str::htmlentities($detail['emails'])).'</span>';
                                        ?>
                                    </p>
                                </div>
                                <?php
                            }
                        }
                        ?>
                    </div>
                </div>
                <div class="p4-evform-actions" style="padding:4px;text-align:right;">
                    <?php
                    // Enregistrement et/ou validation
                    if ($booModifyEventGlobal) {
                        if ($objEvent->fields['managed'] == 0 && (($_SESSION['ploopi']['userid'] == $objEvent->fields['id_user'] && $detail['validated'] == 0 && $detail['canceled'] == 0)))
                        {
                            $strUrl = ploopi\crypt::urlencode($_SESSION['ploopi']['mode'] == 'backoffice' ? "admin-light.php?ploopi_op=booking_event_detail_delete&booking_event_detail_id={$detail['id']}" : "index-light.php?ploopi_op=booking_event_detail_delete&booking_moduleid={$_GET['booking_moduleid']}&booking_event_detail_id={$detail['id']}");
                            ?>
                                <input type="button" class="button" value="Supprimer" title="Supprimer cette réservation" style="color:#a60000;font-weight:bold;" data-ploopi-confirm="Attention cette action va supprimer définitivement la demande de réservation.&#10;Voulez vous continuer ?" data-ploopi-href="<?php echo $strUrl; ?>" />
                            <?php
                        }
                        ?>
                        <input type="reset" class="button" value="Réinitialiser" />
                        <input type="submit" class="button" value="Enregistrer" />
                        <?php
                    }
                    // Déverrouillage
                    elseif ($objEvent->fields['managed'] == 1 && booking_event_can_manage($objEvent, $intBookingModuleId)) {

                        // Déverrouillage dans la fenêtre (js/actions.js)
                        if ($_SESSION['ploopi']['mode'] == 'frontoffice') {
                            $strUnlock = 'data-ploopi-todiv="popup_event" data-ploopi-script="index-light.php" data-ploopi-query="'.ploopi\crypt::queryencode("ploopi_op=booking_event_unlock&booking_element_id={$_GET['booking_element_id']}&booking_moduleid={$_GET['booking_moduleid']}").'"';
                        } else {
                            $strUnlock = 'data-ploopi-todiv="popup_event" data-ploopi-query="'.ploopi\crypt::queryencode("ploopi_op=booking_event_unlock&booking_element_id={$_GET['booking_element_id']}").'"';
                        }

                        ?>
                        <div style="margin-bottom:2px;"><strong style="color:#a60000;">Cette demande est verrouillée car son traitement est terminé</strong></div>
                        <div>
                            <input type="button" class="button" value="Deverrouiller" <?php echo $strUnlock; ?>/>
                            <input type="button" class="button" value="Fermer" data-ploopi-popup-hide="popup_event"/>
                        </div>
                        <?php
                    }
                    // Tout autre cas
                    else
                    {
                        ?>
                        <div>
                            <input type="button" class="button" value="Fermer" data-ploopi-popup-hide="popup_event"/>
                        </div>
                        <?php
                    }
                    ?>
                </div>

                <?php if ($booModify) { ?></form><?php } ?>

                <?php
            }
            else
            {
                ?>
                <div style="padding:4px;" class="error">Cette demande n'existe pas</div>
                <?php
            }
            $content = ob_get_contents();
            ob_end_clean();

            include_once './modules/booking/include/global.php';

            echo ploopi\skin::get()->create_popup("Consultation d'une demande de réservation", $content, 'popup_event');
        }
        ploopi\system::kill();
    break;
}

?>
