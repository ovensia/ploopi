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
 * Opérations sur les abonnements
 *
 * @package ploopi
 * @subpackage subscription
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

switch($ploopi_op)
{
    case 'subscription':
        if (empty($_GET['ploopi_subscription_id'])) ploopi\system::kill();

        ploopi\subscription::display_refresh($_GET['ploopi_subscription_id'], (empty($_GET['next'])) ? '' : $_GET['next']);
        ploopi\system::kill();
    break;

    case 'subscription_save':
        $strNext = '';

        // Un bloc d'abonnement ouvert par cette session (subscription::display), pour cet utilisateur
        $strSubscriptionId = isset($_POST['ploopi_subscription_id']) && is_string($_POST['ploopi_subscription_id']) ? $_POST['ploopi_subscription_id'] : '';
        if ($strSubscriptionId === '' || !isset($_SESSION['subscription'][$strSubscriptionId]['id_module'])) ploopi\system::kill();
        $arrSubscription = $_SESSION['subscription'][$strSubscriptionId];
        if ($arrSubscription['id_user'] != $_SESSION['ploopi']['userid']) ploopi\system::kill();

        // Actions proposées par le bloc : entiers, dans la liste donnée par le module s'il y en a une
        $arrSubscriptionActions = isset($_POST['ploopi_subscription_action']) && is_array($_POST['ploopi_subscription_action']) ? array_values(array_filter($_POST['ploopi_subscription_action'], 'is_numeric')) : array();
        $arrSubscriptionActions = array_unique(array_map('intval', $arrSubscriptionActions));
        if (!empty($arrSubscription['allowedactions']) && !in_array(0, $arrSubscriptionActions, true)) $arrSubscriptionActions = array_intersect($arrSubscriptionActions, array_map('intval', $arrSubscription['allowedactions']));

        if (!empty($arrSubscriptionActions))
        {
            $objSubscription = new ploopi\subscription();

            if ($objSubscription->open($strSubscriptionId)) // abonnement existant
            {
                if ($objSubscription->fields['id_user'] != $_SESSION['ploopi']['userid']) ploopi\system::kill();
                $objSubscription->clean();
            }
            else // nouvel abonnement
            {
                $objSubscription->fields['id'] = $strSubscriptionId;
                $objSubscription->fields['id_object'] = $arrSubscription['id_object'];
                $objSubscription->fields['id_record'] = $arrSubscription['id_record'];
                // Instance du bloc affiché, qui peut n'être plus celle de la requête
                $objSubscription->fields['id_module'] = $arrSubscription['id_module'];
                $objSubscription->fields['id_user'] = $_SESSION['ploopi']['userid'];
            }

            if (in_array(0, $arrSubscriptionActions, true)) // abonnement à toutes les actions
            {
                $objSubscription->fields['allactions'] = 1;
                $objSubscription->save();
            }
            else
            {
                $objSubscription->fields['allactions'] = 0;
                $objSubscription->save();
                foreach($arrSubscriptionActions as $intActionId)
                {
                    $objSubscriptionAction = new ploopi\subscription_action();
                    $objSubscriptionAction->fields['id_action'] = $intActionId;
                    $objSubscriptionAction->fields['id_subscription'] = $strSubscriptionId;
                    $objSubscriptionAction->save();
                }
            }
            $strNext = 'subscribed';
        }
        else
        {
            $objSubscription = new ploopi\subscription();
            if ($objSubscription->open($strSubscriptionId) && $objSubscription->fields['id_user'] == $_SESSION['ploopi']['userid']) // abonnement existant
            {
                $objSubscription->delete(); // on le supprime
                $strNext = 'unsubscribed';
            }
        }

        ?>
        <script type="text/javascript" nonce="<?php echo ploopi\csp::nonce(); ?>">
            window.parent.ploopi.subscription.display('<?php echo ploopi\str::htmlentities($strSubscriptionId); ?>', '<?php echo $strNext ?>');
        </script>
        <?php

        ploopi\system::kill();
    break;
}
