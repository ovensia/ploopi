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
 * Opérations
 *
 * @package directory
 * @subpackage op
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

/**
 * Si on est connecté
 */

if ($_SESSION['ploopi']['connected'])
{
    /**
     * On verifie qu'on est bien dans le module Directory
     */

    if (ploopi\acl::ismoduleallowed('directory'))
    {
        // Règles d'accès : directory_heading_ismanager(), directory_contact_is*()
        ploopi\module::init('directory', false, false, false);

        switch($ploopi_op)
        {
            case 'directory_list_addnew':
            case 'directory_list_modify':
                ob_start();
                include_once './modules/directory/class_directory_list.php';

                $directory_list = new directory_list();

                if (!empty($_GET['directory_favorites_id_list']) && is_numeric($_GET['directory_favorites_id_list']))
                {
                    // Une liste de favoris n'appartient qu'à son propriétaire
                    if (!$directory_list->open($_GET['directory_favorites_id_list']) || $directory_list->fields['id_user'] != $_SESSION['ploopi']['userid']) ploopi\system::kill();
                }
                else $directory_list->init_description();

                ?>
                <form method="post" onsubmit="javascript:return directory_list_validate(this);" >
                <input type="hidden" name="ploopi_op" value="directory_list_save">
                <input type="hidden" name="directory_favorites_id_list" value="<?php echo $directory_list->fields['id']; ?>">
                <div class="ploopi_form">
                    <p>
                        <label>Libellé:</label>
                        <input type="text" class="text" name="directory_list_label" value="<?php echo ploopi\str::htmlentities($directory_list->fields['label']); ?>">
                    </p>
                </div>
                <div style="padding:0 4px 4px 0;text-align:right">
                    <input type="button" class="button" value="<?php echo _PLOOPI_CANCEL; ?>" onclick="javascript:ploopi.popup.hide('popup_directory_list_form');">
                    <?php
                    if ($ploopi_op == 'directory_list_addnew')
                    {
                        $title = 'Création d\'une nouvelle liste';
                        ?><input type="submit" class="button" value="<?php echo _PLOOPI_ADD; ?>"><?php
                    }
                    else
                    {
                        $title = 'Modification d\'une liste';
                        ?><input type="submit" class="button" value="<?php echo _PLOOPI_SAVE; ?>"><?php
                    }
                    ?>
                    </div>
                </form>
                <?php
                $content = ob_get_contents();
                ob_end_clean();
                echo ploopi\skin::get()->create_popup($title , $content, 'popup_directory_list_form');
                ploopi\system::kill();
            break;

            case 'directory_list_save':
                include_once './modules/directory/class_directory_list.php';

                $directory_list = new directory_list();

                if (!empty($_POST['directory_favorites_id_list']) && is_numeric($_POST['directory_favorites_id_list']))
                {
                    if (!$directory_list->open($_POST['directory_favorites_id_list']) || $directory_list->fields['id_user'] != $_SESSION['ploopi']['userid']) ploopi\output::redirect('admin.php?directoryTabItem=tabFavorites');
                }
                else $directory_list->setuwm();

                // Seul le libellé se saisit : propriétaire et cloisonnement ne viennent pas du formulaire
                $directory_list->setvalues(array_intersect_key($_POST, array('directory_list_label' => 1)), 'directory_list_');
                $directory_favorites_id_list = $directory_list->save();

                ploopi\output::redirect("admin.php?directoryTabItem=tabFavorites&directory_favorites_id_list={$directory_favorites_id_list}");
            break;

            case 'directory_getlists':
                ob_start();
                if (!empty($_GET['directory_favorites_id_user']) && is_numeric($_GET['directory_favorites_id_user']))
                {
                    $where = "AND f.id_ploopi_user = {$_GET['directory_favorites_id_user']}";
                }
                elseif (!empty($_GET['directory_favorites_id_contact']) && is_numeric($_GET['directory_favorites_id_contact']))
                {
                    $where = "AND f.id_contact = {$_GET['directory_favorites_id_contact']}";
                }
                else ploopi\system::kill();

                // get lists
               $sql =  "
                        SELECT      l.*, IF(ISNULL(f.id_list),0,count(*)) as nbfav

                        FROM        ploopi_mod_directory_list l

                        LEFT JOIN   ploopi_mod_directory_favorites f
                        ON          f.id_list = l.id
                        {$where}

                        WHERE       l.id_module = {$_SESSION['ploopi']['moduleid']}
                        AND         l.id_workspace = {$_SESSION['ploopi']['workspaceid']}
                        AND         l.id_user = {$_SESSION['ploopi']['userid']}

                        GROUP BY    l.id

                        ORDER BY    l.label
                        ";

                ploopi\db::get()->query($sql);
                $arrLists = ploopi\db::get()->getarray();
                $isfav = false;
                foreach($arrLists as $row) if ($row['nbfav']>0) {$isfav = true; break;}

                $intUserId = empty($_GET['directory_favorites_id_user']) ? 0 : $_GET['directory_favorites_id_user'];
                $intContactId = empty($_GET['directory_favorites_id_contact']) ? 0 : $_GET['directory_favorites_id_contact'];
                ?>
                <form action="<?php echo ploopi\crypt::urlencode("admin.php?ploopi_op=directory_favorites_add&directory_favorites_id_user={$intUserId}&directory_favorites_id_contact={$intContactId}"); ?>" method="post">
                    <div class="directory_bandeau">
                        <span style="font-weight:bold;">Modifier les rattachements :</span>
                        <br /><i>Choix d'une ou plusieurs listes</i>
                    </div>
                    <?php
                    if (empty($arrLists))
                    {
                        ?>
                        <div style="padding:4px;">
                            <a href="<?php echo ploopi\crypt::urlencode("admin.php?directoryTabItem=tabFavorites"); ?>"><i>Attention, vous devez ajouter au moins une liste pour gérer vos favoris !</i></a>
                        </div>
                        <?php
                    }
                    else
                    {
                        if ($isfav)
                        {
                            ?>
                            <div class="directory_checkbox" onclick="javascript:directory_checklist('0');">
                                <input type="checkbox" id="directory_id_list0" name="directory_favorites_id_list[]" value="0" onclick="javascript:directory_checklist('0');" />
                                <span style="color:#a60000;font-weight:bold;">Supprimer les rattachements</span>
                            </div>
                            <?php
                        }
                        foreach($arrLists as $row)
                        {
                            ?>
                            <div class="directory_checkbox" onclick="javascript:directory_checklist('<?php echo $row['id']; ?>');">
                                <input type="checkbox" class="directory_id_list" id="directory_id_list<?php echo $row['id']; ?>" name="directory_favorites_id_list[]" value="<?php echo $row['id']; ?>" onclick="javascript:directory_checklist('<?php echo $row['id']; ?>');" <?php if ($row['nbfav']>0) echo 'checked'; ?> />
                                <span><?php echo ploopi\str::htmlentities($row['label']); ?></span>
                            </div>
                            <?php
                        }
                    }
                    ?>
                    <div class="directory_barre_boutons">
                        <input type="button" class="button" value="<?php echo _PLOOPI_CANCEL; ?>" onclick="javascript:ploopi.popup.hide('popup_directory_addtofavorites');">
                        <?php
                        if (!empty($arrLists))
                        {
                            ?>
                            <input type="submit" class="button" value="<?php echo _PLOOPI_SAVE; ?>">
                            <?php
                        }
                        ?>
                    </div>
                </form>
                <?php
                $content = ob_get_contents();
                ob_end_clean();
                echo ploopi\skin::get()->create_popup('Gestion des favoris' , $content, 'popup_directory_addtofavorites');
                ploopi\system::kill();

                ploopi\system::kill();
            break;

            case 'directory_favorites':
                ploopi\module::init('directory');
                include_once './modules/directory/public_favorites.php';
                ploopi\system::kill();
            break;

            case 'directory_view':
                if ((!empty($_GET['directory_id_contact']) && is_numeric($_GET['directory_id_contact'])) || (!empty($_GET['directory_id_user']) && is_numeric($_GET['directory_id_user'])))
                {
                    if (!empty($_GET['directory_id_contact']))
                    {
                        include_once './modules/directory/class_directory_contact.php';
                        $directory_contact = new directory_contact();
                        if (!$directory_contact->open($_GET['directory_id_contact']) || !directory_contact_isreadable($directory_contact->fields)) ploopi\system::kill();
                    }

                    ploopi\module::init('directory');
                    include './modules/directory/public_directory_view.php';
                }
                ploopi\system::kill();
            break;

            case 'directory_modify':
                if ((!empty($_GET['directory_id_contact']) && is_numeric($_GET['directory_id_contact'])))
                {
                    ob_start();

                    ploopi\module::init('directory');
                    include_once './modules/directory/class_directory_contact.php';

                    $directory_contact = new directory_contact();
                    if (!$directory_contact->open($_GET['directory_id_contact']) || !directory_contact_ismodifiable($directory_contact->fields))
                    {
                        ob_end_clean();
                        ploopi\system::kill();
                    }

                    include './modules/directory/public_directory_form.php';

                    $content = ob_get_contents();
                    ob_end_clean();

                    /**
                     * On affiche le popup
                     */

                    echo ploopi\skin::get()->create_popup("Modification d'un contact", $content, 'popup_directory_modify');
                }

                ploopi\system::kill();
            break;

            case 'directory_contact_save':
                ploopi\module::init('directory', false, false, false);

                include_once './modules/directory/class_directory_contact.php';
                include_once './modules/directory/class_directory_heading.php';

                $directory_contact = new directory_contact();
                if (!empty($_GET['directory_contact_id']) && is_numeric($_GET['directory_contact_id']))
                {
                    // Le contact existant doit être modifiable par l'utilisateur
                    if (!$directory_contact->open($_GET['directory_contact_id']) || !directory_contact_ismodifiable($directory_contact->fields)) ploopi\output::redirect('admin.php');
                    $booForcePos = !empty($_POST['_directory_contact_forcepos']);
                }
                else $booForcePos = false;

                // Rattachement à une rubrique
                if (!empty($_GET['directory_heading_id']) && is_numeric($_GET['directory_heading_id']))
                {
                    $directory_heading = new directory_heading();
                    if ($directory_heading->open($_GET['directory_heading_id'])) $directory_contact->fields['id_heading'] = $_GET['directory_heading_id'];
                }

                // Rattachement à une rubrique
                if (!empty($_POST['directory_heading_id']) && is_numeric($_POST['directory_heading_id']))
                {
                    $directory_heading = new directory_heading();
                    if ($directory_heading->open($_POST['directory_heading_id'])) $directory_contact->fields['id_heading'] = $_POST['directory_heading_id'];
                }

                /**
                 * Seuls les champs du formulaire sont repris : l'identifiant du contact, dont
                 * se déduit le chemin de sa photo, son propriétaire et sa rubrique ne viennent
                 * pas d'un champ préfixé.
                 */
                $directory_contact->setvalues(directory_postvalues('directory_contact_', array_merge(array_keys($GLOBALS['arrDirectoryImportFields']), array('position'))), 'directory_contact_');

                /**
                 * Contrôle sur l'état final. Un contact personnel reste à son propriétaire, un
                 * contact partagé doit relever d'une rubrique que l'utilisateur gère.
                 */
                if (!empty($directory_contact->fields['id_heading']))
                {
                    if (!directory_heading_ismanager($directory_contact->fields['id_heading'])) ploopi\output::redirect('admin.php');
                }
                elseif (!$directory_contact->new && $directory_contact->fields['id_user'] != $_SESSION['ploopi']['userid'] && !ploopi\acl::isadmin()) ploopi\output::redirect('admin.php');

                $directory_contact->setuwm();
                // Contact non enregistré : sa photo ne change pas non plus
                if (!$directory_contact->save($booForcePos)) ploopi\output::redirect('admin.php');

                ploopi\user_action_log::record(empty($_GET['directory_contact_id']) ? _DIRECTORY_ACTION_CONTACT_ADD : _DIRECTORY_ACTION_CONTACT_MODIFY, "{$directory_contact->fields['lastname']} {$directory_contact->fields['firstname']} (id:{$directory_contact->fields['id']})");

                // Photo ?
                if (!empty($_SESSION['directory']['contact_photopath']))
                {
                    ploopi\fs::makedir(_PLOOPI_PATHDATA._PLOOPI_SEP.'directory');

                    // photo temporaire présente => copie dans le dossier définitif
                    rename($_SESSION['directory']['contact_photopath'], $directory_contact->getphotopath());
                    ploopi\session::del(array('directory', 'contact_photopath'));
                }

                $strDeletePhoto = 'deletephoto_'.(isset($_GET['directory_contact_id']) && is_numeric($_GET['directory_contact_id']) ? (int) $_GET['directory_contact_id'] : 0);
                if (ploopi\session::getvar($strDeletePhoto))
                {
                    ploopi\session::setvar($strDeletePhoto, 0);
                    $directory_contact->deletephoto();
                }

                ploopi\output::redirect('admin.php');
            break;

            case 'directory_contact_delete':
                ploopi\module::init('directory', false, false, false);
                include_once './modules/directory/class_directory_contact.php';

                if (!empty($_GET['directory_contact_id']) && is_numeric($_GET['directory_contact_id']))
                {
                    $directory_contact = new directory_contact();
                    if ($directory_contact->open($_GET['directory_contact_id']) && directory_contact_ismodifiable($directory_contact->fields)) {
                        ploopi\user_action_log::record(_DIRECTORY_ACTION_CONTACT_DELETE, "{$directory_contact->fields['lastname']} {$directory_contact->fields['firstname']} (id:{$directory_contact->fields['id']})");
                        $directory_contact->delete();
                    }
                }
                ploopi\output::redirect('admin.php');
            break;

            case 'directory_favorites_add':
                ploopi\module::init('directory', false, false, false);
                include_once './modules/directory/class_directory_favorites.php';
                include_once './modules/directory/class_directory_contact.php';

                if (!empty($_GET['directory_favorites_id_user']) && is_numeric($_GET['directory_favorites_id_user']))
                {
                    ploopi\db::get()->query("DELETE FROM ploopi_mod_directory_favorites WHERE id_ploopi_user = {$_GET['directory_favorites_id_user']} AND id_user = {$_SESSION['ploopi']['userid']} AND id_contact = 0");
                    if (isset($_POST['directory_favorites_id_list']) && is_array($_POST['directory_favorites_id_list']))
                    {
                        foreach($_POST['directory_favorites_id_list'] as $id_list)
                        {
                            if ($id_list > 0)
                            {
                                $directory_favorites = new directory_favorites();
                                $directory_favorites->open(0, $_SESSION['ploopi']['userid'], $_GET['directory_favorites_id_user'], $id_list);
                                $directory_favorites->save();
                            }
                        }
                    }
                }
                elseif (!empty($_GET['directory_favorites_id_contact']) && is_numeric($_GET['directory_favorites_id_contact']))
                {
                    ploopi\db::get()->query("DELETE FROM ploopi_mod_directory_favorites WHERE id_ploopi_user = 0 AND id_user = {$_SESSION['ploopi']['userid']} AND id_contact = {$_GET['directory_favorites_id_contact']}");

                    // Un favori se retire toujours, mais ne s'ajoute que sur un contact que l'utilisateur peut consulter
                    $objContact = new directory_contact();
                    if (isset($_POST['directory_favorites_id_list']) && is_array($_POST['directory_favorites_id_list'])
                        && $objContact->open($_GET['directory_favorites_id_contact']) && directory_contact_isreadable($objContact->fields))
                    {
                        foreach($_POST['directory_favorites_id_list'] as $id_list)
                        {
                            if ($id_list > 0)
                            {
                                $directory_favorites = new directory_favorites();
                                $directory_favorites->open($_GET['directory_favorites_id_contact'], $_SESSION['ploopi']['userid'], 0, $id_list);
                                $directory_favorites->save();
                            }
                        }
                    }
                }
                ploopi\output::redirect('admin.php');
            break;

            case 'directory_list_delete':
                include_once './modules/directory/class_directory_list.php';

                if (!empty($_GET['directory_favorites_id_list']) && is_numeric($_GET['directory_favorites_id_list']))
                {
                    $directory_list = new directory_list();
                    if ($directory_list->open($_GET['directory_favorites_id_list']) && $directory_list->fields['id_user'] == $_SESSION['ploopi']['userid']) $directory_list->delete();
                }
                ploopi\output::redirect("admin.php?directoryTabItem=tabFavorites");
            break;

            case 'directory_choose_photo':
                // Le contact visé doit être modifiable par l'utilisateur connecté
                ploopi\module::init('directory', false, false, false);
                $intPhotoContact = directory_photo_getcontact();
                $strPhotoSuffix = directory_photo_getsuffix();
                if ($intPhotoContact === false || $strPhotoSuffix === '') ploopi\system::kill();

                // Popup de choix d'une photo pour un utilisateur
                ob_start();
                ploopi\module::init('directory');
                ?>
                <form action="<?php echo ploopi\crypt::urlencode("admin.php?ploopi_op=directory_send_photo&directory_contact_id=".($intPhotoContact ? $intPhotoContact : '')."&directory_photo_id={$strPhotoSuffix}"); ?>" method="post" enctype="multipart/form-data" target="directory_contact_photo_iframe">
                <p class="ploopi_va" style="padding:2px;">
                    <label><?php echo _DIRECTORY_PHOTO; ?>: </label>
                    <input type="file" name="directory_contact_photo" />
                    <input type="submit" class="button" name="<?php echo _PLOOPI_SAVE; ?>" />
                </p>
                </form>
                <iframe name="directory_contact_photo_iframe" style="display:none;"></iframe>
                <?php
                $content = ob_get_contents();
                ob_end_clean();

                echo ploopi\skin::get()->create_popup("Chargement d'une nouvelle photo", $content, 'popup_directory_choose_photo');
                ploopi\system::kill();
            break;

            case 'directory_send_photo':
                // Envoi d'une photo temporaire dans la fiche contact
                // Le contact visé doit être modifiable par l'utilisateur connecté
                ploopi\module::init('directory', false, false, false);
                $intPhotoContact = directory_photo_getcontact();
                $strPhotoSuffix = directory_photo_getsuffix();

                if ($intPhotoContact !== false && $strPhotoSuffix !== '')
                {
                    // reset suppression
                    ploopi\session::setvar("deletephoto_{$intPhotoContact}", 0);

                    // On vérifie qu'un fichier a bien été uploadé
                    if (!empty($_FILES['directory_contact_photo']['tmp_name']))
                    {
                        $strTmpPath = _PLOOPI_PATHDATA._PLOOPI_SEP.'tmp';
                        ploopi\fs::makedir($strTmpPath);
                        ploopi\session::set(array('directory', 'contact_photopath'), tempnam($strTmpPath, ''));
                        ploopi\image::resize($_FILES['directory_contact_photo']['tmp_name'], 0, 100, 150, 'png', 0, $_SESSION['directory']['contact_photopath']);
                    }
                    ?>
                    <script type="text/javascript">
                        new function() {
                            window.parent.ploopi.getelem('directory_contact_photo<?php echo $strPhotoSuffix; ?>', window.parent.document).innerHTML = '<img src="<?php echo ploopi\crypt::urlencode('admin-light.php?ploopi_op=directory_get_photo&'.ploopi\date::createtimestamp()); ?>" />';
                            window.parent.ploopi.popup.hide('popup_directory_choose_photo');
                        }
                    </script>
                    <?php
                }
                ploopi\system::kill();
            break;

            case 'directory_delete_photo':
                // demande de suppression d'une photo
                // Le contact visé doit être modifiable par l'utilisateur connecté
                if (!empty($_GET['directory_contact_id']) && is_numeric($_GET['directory_contact_id']))
                {
                    ploopi\module::init('directory', false, false, false);
                    include_once './modules/directory/class_directory_contact.php';
                    $objPhotoContact = new directory_contact();
                    if ($objPhotoContact->open($_GET['directory_contact_id']) && directory_contact_ismodifiable($objPhotoContact->fields))
                    {
                        ploopi\session::setvar('deletephoto_'.(int) $_GET['directory_contact_id'], 1);
                        ploopi\session::set(array('directory', 'contact_photopath'), '');
                    }
                }
                ploopi\system::kill();
            break;

            case 'directory_get_photo':
                // Envoi de la photo temporaire vers le client
                if (!empty($_SESSION['directory']['contact_photopath'])) ploopi\fs::downloadfile($_SESSION['directory']['contact_photopath'], 'contact.png', false, false);
                ploopi\system::kill();
            break;

            // Gestion des rubriques
            case 'directory_heading_detail':
                ploopi\module::init('directory');
                if (!empty($_GET['directory_heading_id']))
                {
                    if (!empty($_GET['directory_option']) && $_GET['directory_option'] == 'popup')
                    {
                        $treeview = directory_gettreeview(directory_getheadings(), true);
                        echo ploopi\skin::get()->display_treeview($treeview['list'], $treeview['tree'], null, 'pop_'.$_GET['directory_heading_id']);
                    }
                    else
                    {
                        $treeview = directory_gettreeview(directory_getheadings());
                        echo ploopi\skin::get()->display_treeview($treeview['list'], $treeview['tree'], null, $_GET['directory_heading_id']);
                    }
                }
                ploopi\system::kill();
            break;

            case 'directory_heading_delete':
                ploopi\module::init('directory', false, false, false);
                include_once './modules/directory/class_directory_heading.php';

                $objHeading = new directory_heading();
                if (empty($_GET['directory_heading_id']) || !is_numeric($_GET['directory_heading_id']) || !$objHeading->open($_GET['directory_heading_id'])) ploopi\output::redirect('admin.php');

                // Gestionnaires de la rubrique uniquement (la suppression emporte les sous-rubriques)
                if (!directory_heading_ismanager($objHeading->fields['id'])) ploopi\output::redirect('admin.php');

                $intIdParent = $objHeading->fields['id_heading'];

                ploopi\user_action_log::record(_DIRECTORY_ACTION_HEADING_DELETE, "{$objHeading->fields['label']} (id:{$objHeading->fields['id']}, pos:{$objHeading->fields['position']})");

                $objHeading->delete();

                ploopi\output::redirect("admin.php?directoryTabItem=tabSharedContacts&directory_heading_id={$intIdParent}");
            break;

            case 'directory_heading_add':
                ploopi\module::init('directory', false, false, false);
                include_once './modules/directory/class_directory_heading.php';

                $objHeading = new directory_heading();
                if (empty($_GET['directory_heading_id_heading']) || !is_numeric($_GET['directory_heading_id_heading']) || !$objHeading->open($_GET['directory_heading_id_heading']))
                {
                    // Une racine ne se crée que par l'administrateur, comme dans l'interface
                    if (!ploopi\acl::isadmin()) ploopi\output::redirect('admin.php');

                    // calcul pos
                    $rs = ploopi\db::get()->query("SELECT max(position) AS maxpos FROM ploopi_mod_directory_heading WHERE id_heading = 0");
                    $row = ploopi\db::get()->fetchrow();

                    if (!isset($row['maxpos'])) $row['maxpos'] = 0;

                    // on va créer une racine
                    $objHeadingChild = new directory_heading();
                    $objHeadingChild->fields['label'] = 'Nouvelle Racine';
                    $objHeadingChild->fields['id_heading'] = 0;
                    $objHeadingChild->fields['position'] = $row['maxpos']+1;
                }
                elseif (directory_heading_ismanager($objHeading->fields['id'])) $objHeadingChild = $objHeading->create_child();
                else ploopi\output::redirect('admin.php');

                $objHeadingChild->save();

                ploopi\user_action_log::record(_DIRECTORY_ACTION_HEADING_ADD, "{$objHeadingChild->fields['label']} (id:{$objHeadingChild->fields['id']}, pos:{$objHeadingChild->fields['position']})");

                ploopi\output::redirect("admin.php?op=directory_heading_add&directory_heading_id={$objHeadingChild->fields['id']}&op=directory_modify");
            break;

            case 'directory_heading_save':
                ploopi\module::init('directory', false, false, false);
                include_once './modules/directory/class_directory_heading.php';

                $objHeading = new directory_heading();

                if (empty($_GET['directory_heading_id']) || !is_numeric($_GET['directory_heading_id']) || !$objHeading->open($_GET['directory_heading_id'])) ploopi\output::redirect('admin.php');

                /**
                 * Le gestionnaire de la rubrique en modifie les propriétés ; l'action
                 * « gérer les gestionnaires » ne donne droit qu'à la liste des validateurs,
                 * comme dans l'interface. Le rattachement (id_heading) ne vient jamais du
                 * formulaire : il déplacerait la rubrique sous une autre.
                 */
                $booManager = directory_heading_ismanager($objHeading->fields['id']);
                if (!$booManager && !ploopi\acl::isactionallowed(_DIRECTORY_ACTION_MANAGERS)) ploopi\output::redirect('admin.php');

                if ($booManager)
                {
                    $intIdParent = $objHeading->fields['id_heading'];
                    $objHeading->setvalues(directory_postvalues('directory_heading_', array('label', 'description', 'position', 'phone', 'fax', 'address', 'postalcode', 'city', 'country')), 'directory_heading_');
                    $objHeading->fields['id_heading'] = $intIdParent;
                    $objHeading->save(!empty($_POST['_directory_heading_forcepos']));
                }

                ploopi\user_action_log::record(_DIRECTORY_ACTION_HEADING_MODIFY, "{$objHeading->fields['label']} (id:{$objHeading->fields['id']}, pos:{$objHeading->fields['position']})");

                if (ploopi\acl::isactionallowed(_DIRECTORY_ACTION_MANAGERS)) ploopi\validation::add(_DIRECTORY_OBJECT_HEADING, $objHeading->fields['id']);

                ploopi\output::redirect("admin.php?directory_heading_id={$_GET['directory_heading_id']}");
            break;

            case 'directory_heading_choose':
                ob_start();

                ploopi\module::init('directory', false, false, false);

                // Récupération des rubriques
                $arrHeadings = directory_getheadings();

                // Récupération de la structure du treeview
                $arrTreeview = directory_gettreeview($arrHeadings, true);
                ?>
                <div style="height:150px;overflow:auto;padding:4px;">
                <?php echo ploopi\skin::get()->display_treeview($arrTreeview['list'], $arrTreeview['tree'], 'pop_'.$_GET['directory_heading_id'], null, false); ?>
                </div>
                <?php
                $content = ob_get_contents();
                ob_end_clean();

                echo ploopi\skin::get()->create_popup("Choix d'une rubrique", $content, 'popup_directory_heading_choose');

                ploopi\system::kill();
            break;

            case 'directory_speeddialing_save':
                ploopi\module::init('directory', false, false, false);
                if (!ploopi\acl::isactionallowed(_DIRECTORY_ACTION_SPEEDDIALING)) ploopi\output::redirect("admin.php");

                include_once './modules/directory/class_directory_speeddialing.php';

                $objSpeedDialing = new directory_speeddialing();

                if (!empty($_GET['directory_speeddialing_id']) && is_numeric($_GET['directory_speeddialing_id'])) $objSpeedDialing->open($_GET['directory_speeddialing_id']);

                $objSpeedDialing->setvalues(directory_postvalues('directory_speeddialing_', array('heading', 'label', 'number', 'shortnumber')), 'directory_speeddialing_');

                // Nouvelle rubrique
                if (empty($_POST['directory_speeddialing_heading']) && isset($_POST['_directory_speeddialing_newheading'])) $objSpeedDialing->fields['heading'] = $_POST['_directory_speeddialing_newheading'];

                $objSpeedDialing->save();

                ploopi\user_action_log::record(empty($_GET['directory_speeddialing_id']) ? _DIRECTORY_ACTION_SPEEDDIALING_ADD : _DIRECTORY_ACTION_SPEEDDIALING_MODIFY, "{$objSpeedDialing->fields['heading']} / {$objSpeedDialing->fields['label']} (id:{$objSpeedDialing->fields['id']})");

                ploopi\output::redirect("admin.php");
            break;

            case 'directory_speeddialing_modify':
                ploopi\module::init('directory', false, false, false);
                if (!ploopi\acl::isactionallowed(_DIRECTORY_ACTION_SPEEDDIALING)) ploopi\output::redirect("admin.php");

                if ((!empty($_GET['directory_speeddialing_id']) && is_numeric($_GET['directory_speeddialing_id'])))
                {
                    ob_start();

                    ploopi\module::init('directory', false, false, false);
                    include_once './modules/directory/class_directory_speeddialing.php';

                    $objSpeedDialing = new directory_speeddialing();
                    if (empty($_GET['directory_speeddialing_id']) || !is_numeric($_GET['directory_speeddialing_id']) || !$objSpeedDialing->open($_GET['directory_speeddialing_id'])) ploopi\system::kill();

                    $arrHeadings = ploopi\db::get()->getarray(
                        ploopi\db::get()->query("
                            SELECT      distinct(ds.heading)
                            FROM        ploopi_mod_directory_speeddialing ds
                            ORDER BY    ds.label
                        "), true
                    );
                    ?>
                    <form action="<?php echo ploopi\crypt::urlencode("admin.php?ploopi_op=directory_speeddialing_save&directory_speeddialing_id={$objSpeedDialing->fields['id']}"); ?>" method="post" onsubmit="return directory_speeddialing_validate(this);">
                    <div class="ploopi_form">
                        <p>
                            <label>Rubrique:</label>
                            <select class="select" name="directory_speeddialing_heading" tabindex="110">
                                <option value="" style="font-style:italic;">(Nouvelle rubrique)</option>
                                <?php foreach($arrHeadings as $strHeading) echo '<option '.($objSpeedDialing->fields['heading'] == $strHeading ? 'selected="selected" ' : '').'value="'.ploopi\str::htmlentities($strHeading).'">'.ploopi\str::htmlentities($strHeading).'</option>'; ?>
                            </select>
                        </p>
                        <p>
                            <label><em>ou</em></label>
                            <input type="text" name="_directory_speeddialing_newheading" class="text" value="Nouvelle rubrique" tabindex="111" onfocus="javascript:this.value = '';" />
                        </p>
                        <p>
                            <label>Libellé:</label>
                            <input type="text" name="directory_speeddialing_label" value="<?php echo ploopi\str::htmlentities($objSpeedDialing->fields['label']); ?>" class="text" tabindex="115" />
                        </p>
                        <p>
                            <label>Numéro:</label>
                            <input type="text" name="directory_speeddialing_number" value="<?php echo ploopi\str::htmlentities($objSpeedDialing->fields['number']); ?>" class="text" style="width:90px;" maxlength="16" tabindex="116" />
                        </p>
                        <p>
                            <label>Abrégé:</label>
                            <input type="text" name="directory_speeddialing_shortnumber" value="<?php echo ploopi\str::htmlentities($objSpeedDialing->fields['shortnumber']); ?>" class="text" style="width:60px;" maxlength="32" tabindex="117" />
                        </p>
                    </div>
                        <div style="padding:2px 4px;text-align:right;">
                        <input type="button" class="button" value="<?php echo _PLOOPI_CANCEL; ?>" onclick="javascript:document.location.href='<?php echo ploopi\crypt::urlencode("admin.php"); ?>';" tabindex="121" />
                        <input type="submit" class="button" value="<?php echo _PLOOPI_SAVE; ?>" tabindex="120" />
                    </div>
                    </form>
                    <?php
                    $content = ob_get_contents();
                    ob_end_clean();

                    echo ploopi\skin::get()->create_popup("Modification d'un numéro", $content, 'popup_directory_speeddialing_modify');
                }

                ploopi\system::kill();
            break;

            case 'directory_speeddialing_delete':
                ploopi\module::init('directory', false, false, false);
                if (!ploopi\acl::isactionallowed(_DIRECTORY_ACTION_SPEEDDIALING)) ploopi\output::redirect("admin.php");

                include_once './modules/directory/class_directory_speeddialing.php';

                $objSpeedDialing = new directory_speeddialing();

                if (!empty($_GET['directory_speeddialing_id']) && is_numeric($_GET['directory_speeddialing_id']) && $objSpeedDialing->open($_GET['directory_speeddialing_id'])) {
                    ploopi\user_action_log::record(_DIRECTORY_ACTION_SPEEDDIALING_DELETE, "{$objSpeedDialing->fields['heading']} / {$objSpeedDialing->fields['label']} (id:{$objSpeedDialing->fields['id']})");
                    $objSpeedDialing->delete();
                }

                ploopi\output::redirect("admin.php");
            break;

            case 'directory_import':
                ploopi\module::init('directory', false, false, false);
                global $arrDirectoryImportFields;

                if (empty($_GET['directory_heading_id']) || !is_numeric($_GET['directory_heading_id']) || !directory_heading_ismanager($_GET['directory_heading_id'])) ploopi\system::kill();

                if (isset($_GET['directory_step']) && $_GET['directory_step'] == '2')
                {
                    include_once './modules/directory/class_directory_contact.php';

                    $arrData = ploopi\session::getvar('contact_import');
                    if (!empty($arrData))
                    {
                        $intCount = $intDoublon = 0;
                        foreach($arrData as $arrContact)
                        {
                            // Même filtre qu'à la saisie
                            $arrContact = ploopi\security::filtervar($arrContact);

                            if (isset($arrContact['lastname']) && isset($arrContact['firstname']))
                            {
                                // Vérification de doublon
                                ploopi\db::get()->query("SELECT * FROM ploopi_mod_directory_contact WHERE id_heading = ".$_GET['directory_heading_id']." AND lastname = '".ploopi\db::get()->addslashes($arrContact['lastname'])."' AND firstname = '".ploopi\db::get()->addslashes($arrContact['firstname'])."'");
                                if (ploopi\db::get()->numrows() == 0)
                                {
                                    $objContact = new directory_contact();

                                    // Import des champs
                                    foreach($arrContact as $strField => $strValue) if (isset($arrDirectoryImportFields[$strField])) $objContact->fields[$strField] = $strValue;

                                    $objContact->fields['id_heading'] = $_GET['directory_heading_id'];
                                    $objContact->setuwm();

                                    // Enregistrement du contact
                                    $objContact->save();
                                    $intCount++;
                                }
                                else $intDoublon++;
                            }
                        }
                        ?>
                        <div class="directory_encadre">
                            <div><?php echo $intCount; ?> contact(s) importés, <?php echo $intDoublon; ?> doublons détecté(s).</div>
                            <div style="text-align:right;">
                                <input type="button" class="button" value="Continuer" onclick="javascript:document.location.href='<?php echo ploopi\crypt::urlencode('admin.php'); ?>';" style="font-weight:bold;" />
                            </div>
                        </div>
                        <?php
                    }
                }
                else
                {
                    $arrLineHeader = array();
                    $arrData = array();
                    $arrDataExcerpt = array();
                    $booDataError = false;
                    ploopi\session::setvar('contact_import', $arrData);

                    $intCount = 0;
                    if (!empty($_FILES['directory_import_file']) && !empty($_FILES['directory_import_file']['name']))
                    {

                        // Récupération & contrôle du séparateur de champs
                        $strSep = empty($_POST['directory_import_sep']) ? ',' : $_POST['directory_import_sep'];
                        if (!in_array($strSep, array(',', ';'))) $strSep = ',';

                        // Lecture du fichier si ok
                        if (file_exists($_FILES['directory_import_file']['tmp_name']))
                        {
                            $ptrHandle = fopen($_FILES['directory_import_file']['tmp_name'], 'r');

                            while (($arrLineData = fgetcsv($ptrHandle, null, $strSep, '"', '\\')) !== FALSE)
                            {
                                if ($intCount == 0) $arrLineHeader = $arrLineData;
                                else
                                {
                                    if (is_array($arrLineData) && sizeof($arrLineHeader) >= sizeof($arrLineData))
                                    {
                                        $arrData[] = array_combine($arrLineHeader, $arrLineData);
                                        if ($intCount < 3) $arrDataExcerpt[] = &$arrData[sizeof($arrData)-1];
                                    }
                                    else $booDataError = true;
                                }

                                $intCount++;

                            }
                        }

                        $arrInvalidCols = array_diff($arrLineHeader, array_keys($arrDirectoryImportFields));

                        ?>
                        <div class="directory_encadre">
                            <div><strong>Le fichier envoyé (<?php echo ploopi\str::htmlentities($_FILES['directory_import_file']['name']); ?>) contient <?php echo $intCount; ?> ligne(s) et <?php echo sizeof($arrLineHeader) ?> colonnes dont <?php echo sizeof($arrLineHeader) - sizeof($arrInvalidCols) ?> sont connues.</strong></div>
                            <?php
                            if ($booDataError) echo '<div>Des erreurs de données ont été rencontrées</div>';
                            if (!empty($arrInvalidCols)) echo '<div>Les colonnes suivantes sont inconnues : '.ploopi\str::htmlentities(implode(', ', $arrInvalidCols)).'</div>';
                            ?>

                            <div>Aperçu du fichier :</div>
                            <div class="directory_cadre_blanc"><?php echo ploopi\arr::tohtml($arrDataExcerpt); ?></div>
                            <div style="text-align:right;">
                                <input type="button" class="button" value="Annuler" onclick="javascript:document.location.href='<?php echo ploopi\crypt::urlencode('admin.php'); ?>';"/>
                                <?php
                                if (sizeof($arrData) && isset($arrData[0]['lastname']) && isset($arrData[0]['firstname'])) // Données valides
                                {
                                    // Sauvegarde des données importées en SESSION
                                    ploopi\session::setvar('contact_import', $arrData);
                                    ?>
                                    <input type="button" class="button" value="Continuer" style="font-weight:bold;" onclick="javascript:ploopi.xhr.todiv('admin-light.php', '<?php echo ploopi\crypt::queryencode("ploopi_op=directory_import&directory_step=2&directory_heading_id={$_GET['directory_heading_id']}"); ?>', 'directory_import_info');" />
                                    <?php
                                }
                                ?>
                            </div>
                        </div>
                        <?php
                    }
                }


                ploopi\system::kill();
            break;

            case 'directory_export':
                ploopi\module::init('directory', false, false, false);

                global $arrDirectoryImportFields;

                // La rubrique 0 est celle des contacts personnels
                $intHeadingId = isset($_GET['directory_heading_id']) && is_numeric($_GET['directory_heading_id']) ? (int) $_GET['directory_heading_id'] : 0;
                if ($intHeadingId <= 0 || !isset($_GET['directory_format'])) ploopi\system::kill();

                $sql =  "
                    SELECT  ".implode(',', array_keys($arrDirectoryImportFields))."
                    FROM    ploopi_mod_directory_contact
                    WHERE   id_heading = {$intHeadingId}
                ";

                $rs = ploopi\db::get()->query($sql);

                $strFormat = strtolower($_GET['directory_format']);

                ploopi\buffer::clean();

                switch($_GET['directory_format'])
                {
                    case 'xls':
                        echo ploopi\arr::toexcel(ploopi\db::get()->getarray());
                    break;

                    case 'csv':
                        echo ploopi\arr::tocsv(ploopi\db::get()->getarray());
                    break;

                    default:
                        $strFormat = 'xml';
                    case 'xml':
                        echo ploopi\arr::toxml(ploopi\db::get()->getarray(), 'contacts', 'contact');
                    break;
                }

                $strFileName = "contacts.{$strFormat}";

                header('Content-Type: ' . ploopi\fs::getmimetype($strFileName) . '; charset=ISO-8859-15');
                header('Content-Disposition: attachment; Filename="'.$strFileName.'"');
                header('Cache-Control: private');
                header('Pragma: private');
                header('Content-Length: '.ob_get_length());

                ploopi\system::kill();
            break;
        }
    }
}

switch($ploopi_op)
{
    case 'directory_contact_getphoto':
        // Envoi de la photo d'un contact vers le client
        include_once './modules/directory/class_directory_contact.php';

        $directory_contact = new directory_contact();
        if (!empty($_GET['directory_contact_id']) && is_numeric($_GET['directory_contact_id']) && $directory_contact->open($_GET['directory_contact_id']))
        {
            // Photo d'un contact personnel : son propriétaire seulement
            if (empty($directory_contact->fields['id_heading']) && (empty($_SESSION['ploopi']['connected']) || $directory_contact->fields['id_user'] != $_SESSION['ploopi']['userid'])) ploopi\system::kill();

            $strPhotoPath = $directory_contact->getphotopath();
            if (file_exists($strPhotoPath)) ploopi\fs::downloadfile($strPhotoPath, 'contact.png', false, false);
        }
        ploopi\system::kill();
    break;
}
