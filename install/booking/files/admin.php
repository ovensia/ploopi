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
 * Interface d'administration du module
 *
 * @package booking
 * @subpackage admin
 * @copyright Ovensia
 * @author Stéphane Escaich
 * @version  $Revision$
 * @modifiedby $LastChangedBy$
 * @lastmodified $Date$
 */

/**
 * Initialisation du module
 */
ploopi\module::init('booking');

/**
 * L'écran exige les droits que ses opérations exigent déjà
 */
$booAdminType = ploopi\acl::isactionallowed(_BOOKING_ACTION_ADMIN_TYPERESOURCE);
$booAdminRessource = ploopi\acl::isactionallowed(_BOOKING_ACTION_ADMIN_RESOURCE);
if (!$booAdminType && !$booAdminRessource) ploopi\output::redirect('admin.php?ploopi_action=public');

$op = (empty($_REQUEST['op'])) ? '' : $_REQUEST['op'];

/**
 * Définition des onglets : ceux que les droits permettent
 */
$tabs = array();
if ($booAdminType) $tabs['resourcetype'] =  array(
    'title' => 'Types de ressources',
    'url' => "admin.php?booking_tab=resourcetype"
);

if ($booAdminRessource) $tabs['resource'] = array(
    'title' => 'Ressources',
    'url' => "admin.php?booking_tab=resource"
);

if ($booAdminRessource) $tabs['subresource'] = array(
    'title' => 'Sous-Ressources',
    'url' => "admin.php?booking_tab=subresource"
);

if (isset($_GET['booking_tab'])) ploopi\session::set(array('booking', 'booking_tab'), $_GET['booking_tab']);
if (empty($_SESSION['booking']['booking_tab']) || !isset($tabs[$_SESSION['booking']['booking_tab']])) ploopi\session::set(array('booking', 'booking_tab'), key($tabs));

echo ploopi\skin::get()->create_pagetitle(ploopi\str::htmlentities("{$_SESSION['ploopi']['modulelabel']} - Administration"));
// Onglet choisi, corrigé par create_tabs() (passage par référence) : réécrit par ploopi\session::set()
$strBookingSel = isset($_SESSION['booking']['booking_tab']) ? $_SESSION['booking']['booking_tab'] : null;
echo ploopi\skin::get()->create_tabs($tabs, $strBookingSel);
if (!isset($_SESSION['booking']['booking_tab']) || $_SESSION['booking']['booking_tab'] !== $strBookingSel) ploopi\session::set(array('booking', 'booking_tab'), $strBookingSel);

echo ploopi\skin::get()->open_simplebloc();


switch($_SESSION['booking']['booking_tab'])
{
    case 'resourcetype':
        include_once './modules/booking/admin_resourcetype.php';
    break;

    case 'resource':
        include_once './modules/booking/admin_resource.php';
    break;

    case 'subresource':
        include_once './modules/booking/admin_subresource.php';
    break;
}


echo ploopi\skin::get()->close_simplebloc();
?>
