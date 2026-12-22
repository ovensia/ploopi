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
 * Opérations sur les types de ressources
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
 * Gerer les types de ressources : action declaree 10. L'interface ne montre l'onglet
 * qu'a qui la detient ; les operations l'exigent aussi.
 */
ploopi\module::init('booking', false, false, false);
// Le contrôle ne vaut que pour les opérations de ce fichier : op.php inclut les
// fichiers d'opérations à la suite, et une redirection ici bloquait aussi celles
// des autres (booking_event_save pour un simple demandeur).
if (strpos($_REQUEST['ploopi_op'], 'booking_resourcetype_') === 0 && !ploopi\acl::isactionallowed(_BOOKING_ACTION_ADMIN_TYPERESOURCE)) ploopi\output::redirect('admin.php');

switch($_REQUEST['ploopi_op'])
{
    case 'booking_resourcetype_delete':
        ploopi\module::init('booking', false, false, false);

        if (!empty($_GET['booking_element_list']))
        {
            include_once './modules/booking/classes/class_booking_resourcetype.php';

            $element_array = preg_split('/,/', $_GET['booking_element_list']);
            foreach($element_array as $elementid)
            {
                // Identifiant typé, et type de l'instance courante seulement
                if (!is_numeric($elementid)) continue;

                $objResourceType = new booking_resourcetype();
                if ($objResourceType->open((int) $elementid) && booking_in_module($objResourceType)) $objResourceType->delete();
            }
        }
        ploopi\output::redirect('admin.php');
    break;

    case 'booking_resourcetype_save':
        ploopi\module::init('booking', false, false, false);

        include_once './modules/booking/classes/class_booking_resourcetype.php';

        $objResourceType = new booking_resourcetype();

        /**
         * Un type existant doit être celui de l'instance courante : le droit de gérer les
         * types d'une instance ne vaut pas pour ceux d'une autre. Un identifiant inconnu
         * n'est pas une création (le formulaire d'ajout n'en transmet pas).
         */
        if (!empty($_GET['booking_resourcetype_id']))
        {
            if (!is_numeric($_GET['booking_resourcetype_id']) || !$objResourceType->open((int) $_GET['booking_resourcetype_id']) || !booking_in_module($objResourceType)) ploopi\output::redirect("admin.php?booking_tab=resourcetype");
        }

        // Seuls les champs du formulaire sont repris : ni clé, ni contexte
        $objResourceType->setvalues(booking_form_values($_POST, 'booking_resourcetype_', array('name', 'active')), 'booking_resourcetype_');

        if (!isset($_POST['booking_resourcetype_active'])) $objResourceType->fields['active'] = 0;

        $objResourceType->save();

        ploopi\output::redirect("admin.php?booking_tab=resourcetype");
    break;

    case 'booking_resourcetype_add':
    case 'booking_resourcetype_open':
        ploopi\module::init('booking');
        ob_start();
        include_once './modules/booking/classes/class_booking_resourcetype.php';

        $objResourceType = new booking_resourcetype();

        switch($_REQUEST['ploopi_op'])
        {
            case 'booking_resourcetype_add':
                $objResourceType->init_description();
            break;

            case 'booking_resourcetype_open':
                // Un type inconnu ou d'une autre instance n'est pas affiché
                if (empty($_GET['booking_element_id']) || !is_numeric($_GET['booking_element_id']) || !$objResourceType->open((int) $_GET['booking_element_id']) || !booking_in_module($objResourceType))
                {
                    ob_end_clean();
                    ploopi\system::kill();
                }
            break;
        }
        ?>
        <form action="<?php echo ploopi\crypt::urlencode("admin-light.php?ploopi_op=booking_resourcetype_save&booking_resourcetype_id={$objResourceType->fields['id']}"); ?>" method="post" data-booking-validate="resourcetype">
        <div class=ploopi_form>
            <p>
                <label>Intitulé:</label>
                <input name="booking_resourcetype_name" type="text" class="text" value="<?php echo ploopi\str::htmlentities($objResourceType->fields['name']); ?>">
            </p>
            <p class="ploopi_checkbox_zone" data-checkbox="booking_resourcetype_active">
                <label for="booking_resourcetype_active">Actif:</label>
                <input name="booking_resourcetype_active" id="booking_resourcetype_active" type="checkbox" class="checkbox" value="1" <?php if ($objResourceType->fields['active']) echo 'checked'; ?> tabindex="111" />
            </p>
        </div>
        <div style="padding:4px;text-align:right;">
            <input type="reset" class="button" value="Réinitialiser" />
            <input type="submit" class="button" value="Enregistrer" />
        </div>
        </form>
        <?php
        $content = ob_get_contents();
        ob_end_clean();

        include_once './modules/booking/include/global.php';

        $titre = ($_REQUEST['ploopi_op'] == 'booking_resourcetype_add') ? 'Ajout' : 'Modification';

        echo ploopi\skin::get()->create_popup("{$titre} d'un type de ressource", $content, 'popup_resourcetype');
        ploopi\system::kill();
    break;
}
?>
