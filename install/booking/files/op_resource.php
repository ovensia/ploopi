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
 * Opérations sur les ressources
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
 * Gerer les ressources : action declaree 11.
 */
ploopi\module::init('booking', false, false, false);
// Le contrôle ne vaut que pour les opérations de ce fichier : op.php inclut les
// fichiers d'opérations à la suite, et une redirection ici bloquait aussi celles
// des autres (booking_event_save pour un simple demandeur).
if (strpos($_REQUEST['ploopi_op'], 'booking_resource_') === 0 && !ploopi\acl::isactionallowed(_BOOKING_ACTION_ADMIN_RESOURCE)) ploopi\output::redirect('admin.php');

switch($_REQUEST['ploopi_op'])
{
    case 'booking_resource_delete':
        ploopi\module::init('booking', false, false, false);

        if (!empty($_GET['booking_element_list']))
        {
            include_once './modules/booking/classes/class_booking_resource.php';

            $element_array = preg_split('/,/', $_GET['booking_element_list']);
            foreach($element_array as $elementid)
            {
                // Identifiant typé, et ressource de l'instance courante seulement
                if (!is_numeric($elementid)) continue;

                $objResource = new booking_resource();
                if ($objResource->open((int) $elementid) && booking_in_module($objResource)) $objResource->delete();
            }
        }
        ploopi\output::redirect('admin.php');
    break;

    case 'booking_resource_save':
        ploopi\module::init('booking', false, false, false);

        include_once './modules/booking/classes/class_booking_resource.php';
        include_once './modules/booking/classes/class_booking_resource_workspace.php';

        $objResource = new booking_resource();

        /**
         * Une ressource existante doit être celle de l'instance courante : le droit de
         * gérer les ressources d'une instance ne vaut pas pour celles d'une autre. Un
         * identifiant inconnu n'est pas une création (le formulaire d'ajout n'en transmet pas).
         */
        if (!empty($_GET['booking_resource_id']))
        {
            if (!is_numeric($_GET['booking_resource_id']) || !$objResource->open((int) $_GET['booking_resource_id']) || !booking_in_module($objResource)) ploopi\output::redirect("admin.php?booking_tab=resource");
        }

        $mixIdResourceType = isset($objResource->fields['id_resourcetype']) ? $objResource->fields['id_resourcetype'] : null;

        // Seuls les champs du formulaire sont repris : ni clé, ni contexte
        $objResource->setvalues(booking_form_values($_POST, 'booking_resource_', array('name', 'reference', 'color', 'active', 'id_resourcetype')), 'booking_resource_');

        // Couleur écrite dans les styles des plannings : un code ou un nom de couleur, rien d'autre
        if (isset($objResource->fields['color']) && !preg_match('/^(#?[0-9a-f]{3,8}|[a-z]{3,30})\z/i', is_string($objResource->fields['color']) ? $objResource->fields['color'] : '-')) $objResource->fields['color'] = '';

        if (!isset($_POST['booking_resource_active'])) $objResource->fields['active'] = 0;

        // Le type de ressource choisi par le formulaire doit être un type de l'instance courante
        if (!empty($objResource->fields['id_resourcetype']) && (!is_scalar($objResource->fields['id_resourcetype']) || (string) $objResource->fields['id_resourcetype'] !== (string) $mixIdResourceType))
        {
            include_once './modules/booking/classes/class_booking_resourcetype.php';

            $objResourceType = new booking_resourcetype();
            if (!is_numeric($objResource->fields['id_resourcetype']) || !$objResourceType->open((int) $objResource->fields['id_resourcetype']) || !booking_in_module($objResourceType)) ploopi\output::redirect("admin.php?booking_tab=resource");
        }

        $intIdRes = $objResource->save();

        // Enregistrement refusé par la base : pas d'identifiant, rien à rattacher
        if (empty($intIdRes) || !is_numeric($intIdRes)) ploopi\output::redirect("admin.php?booking_tab=resource");
        $intIdRes = (int) $intIdRes;

        // suppression des espaces déjà rattachés
        ploopi\db::get()->query("
            DELETE FROM ploopi_mod_booking_resource_workspace
            WHERE       id_resource = {$intIdRes}
        ");

        if (!empty($_POST['booking_resourceworkspace_id_workspace']) && is_array($_POST['booking_resourceworkspace_id_workspace']))
        {
            foreach($_POST['booking_resourceworkspace_id_workspace'] as $intIdw)
            {
                if (!is_numeric($intIdw)) continue;
                $intIdw = (int) $intIdw;

                $ObjResourceWorkspace = new booking_resource_workspace();
                $ObjResourceWorkspace->fields['id_workspace'] = $intIdw;
                $ObjResourceWorkspace->fields['id_resource'] = $intIdRes;
                $ObjResourceWorkspace->save();
            }
        }


        ploopi\output::redirect("admin.php?booking_tab=resource");
    break;

    case 'booking_resource_add':
    case 'booking_resource_open':
        ob_start();
        ploopi\module::init('booking');

        include_once './modules/booking/classes/class_booking_resource.php';

        $objResource = new booking_resource();

        switch($_REQUEST['ploopi_op'])
        {
            case 'booking_resource_add':
                $objResource->init_description();
            break;

            case 'booking_resource_open':
                // Une ressource inconnue ou d'une autre instance n'est pas affichée
                if (empty($_GET['booking_element_id']) || !is_numeric($_GET['booking_element_id']) || !$objResource->open((int) $_GET['booking_element_id']) || !booking_in_module($objResource))
                {
                    ob_end_clean();
                    ploopi\system::kill();
                }
            break;
        }
        ?>
        <form action="<?php echo ploopi\crypt::urlencode("admin-light.php?ploopi_op=booking_resource_save&booking_resource_id={$objResource->fields['id']}"); ?>" method="post" data-booking-validate="resource">
        <div class=ploopi_form>
            <p>
                <label>Intitulé:</label>
                <input name="booking_resource_name" type="text" class="text" value="<?php echo ploopi\str::htmlentities($objResource->fields['name']); ?>">
            </p>
            <p>
                <label>Référence:</label>
                <input name="booking_resource_reference" type="text" class="text" value="<?php echo ploopi\str::htmlentities($objResource->fields['reference']); ?>">
            </p>
            <p>
                <label>Type de ressource:</label>
                <?php
                ploopi\db::get()->query("SELECT * FROM ploopi_mod_booking_resourcetype WHERE id_module = {$_SESSION['ploopi']['moduleid']} ORDER BY name");
                ?>
                <select name="booking_resource_id_resourcetype" class="select">
                    <option value="">(Choisir)</option>
                    <?php
                    while ($row = ploopi\db::get()->fetchrow())
                    {
                        ?>
                        <option value="<?php echo $row['id']; ?>" <?php if ($objResource->fields['id_resourcetype'] == $row['id']) echo 'selected="selected"'; ?>><?php echo ploopi\str::htmlentities($row['name']); ?></option>
                        <?php
                    }
                    ?>
                </select>
            </p>
            <p>
                <label>Géré par:</label>
                <div id="booking_treeview">
                    <?php
                    // Espaces concernés par la ressource
                    $arrResWorkspaces = $objResource->getworkspaces();

                    // Arbre complet des espaces ayant accès au module "booking"
                    $arrWorkspacesTree = booking_get_workspaces($_SESSION['ploopi']['modules'][$_SESSION['ploopi']['moduleid']]['id_workspace'], $arrResWorkspaces);

                    echo booking_display_workspaces($arrWorkspacesTree, 'booking_resourceworkspace_id_workspace[]', $arrResWorkspaces);
                    ?>
                </div>
            </p>
            <p>
                <label>Couleur planning:</label>
                <span>
                    <input name="booking_resource_color" id="booking_resource_color" class="text" type="text" value="<?php echo ploopi\str::htmlentities($objResource->fields['color']); ?>" style="width:60px;cursor:pointer;" data-jscolor="{}" />
                </span>
            </p>
            <p class="ploopi_checkbox_zone" data-checkbox="booking_resource_active">
                <label for="booking_resource_active">Actif:</label>
                <input name="booking_resource_active" id="booking_resource_active" type="checkbox" class="checkbox" value="1" <?php if ($objResource->fields['active']) echo 'checked'; ?> tabindex="111" />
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

        $titre = ($_REQUEST['ploopi_op'] == 'booking_resource_add') ? 'Ajout' : 'Modification';

        echo ploopi\skin::get()->create_popup("{$titre} d'une ressource", $content, 'popup_resource');
        ploopi\system::kill();
    break;
}
?>
