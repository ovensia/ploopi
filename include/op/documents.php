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
 * Opérations sur les documents
 *
 * @package ploopi
 * @subpackage document
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

switch($ploopi_op)
{

    // Appelé depuis fonction javascript d'ouverture du popup de navigation/sélection de fichier
    case 'documents_selectfile':
        if (empty($_REQUEST['documents_id'])) return;

        $documents_id = $_REQUEST['documents_id'];

        ob_start();

        ?>
        <div id="ploopidocuments_<?php echo ploopi\str::htmlentities($documents_id); ?>">
            <?php ploopi\documents::browser($_SESSION['documents'][$documents_id]['currentfolder'], $documents_id); ?>
        </div>
        <?php

        $content = ob_get_contents();
        ob_end_clean();

        ploopi\system::kill(ploopi\skin::get()->create_popup('Explorateur de fichiers', $content, 'ploopi_documents_popup'));
    break;



    case 'documents_browser':
        // Vérification de l'id de l'instance
        if (!isset($_REQUEST['documents_id'])) return;

        $documents_id = $_REQUEST['documents_id'];

        // Vérification des paramètres de l'instance
        if (!isset($_SESSION['documents'][$documents_id])) return;


        if (isset($_REQUEST['currentfolder'])) $currentfolder = $_REQUEST['currentfolder'];
        else $currentfolder = $_SESSION['documents'][$documents_id]['currentfolder'];

        ploopi\documents::browser($currentfolder, $documents_id);

        ploopi\system::kill();
    break;


    case 'documents_downloadfile':
        if (!empty($_GET['documentsfile_id']))
        {
            $documentsfile = new ploopi\documentsfile();

            if ($documentsfile->openmd5($_GET['documentsfile_id']) && ploopi\documents::isallowed($documentsfile))
            {
                $attachement = true;

                if (isset($_GET['attachement']) && ($_GET['attachement'] == 0 || $_GET['attachement'] == 'false')) $attachement = false;
                if (!isset($documentsfile->fields['s3_bucket']) || $documentsfile->fields['s3_bucket']==''){
                    if (file_exists($documentsfile->getfilepath())) ploopi\fs::downloadfile($documentsfile->getfilepath(),$documentsfile->fields['name'], false, $attachement);
                } else{
                    // S3 download
                    // La clé de l'objet est « id.extension » (documentsfile::getfilepath), pas l'identifiant seul
                    if (ploopi\fs_s3::file_exists($documentsfile->getfilepath())) ploopi\fs_s3::downloadfile($documentsfile->fields['s3_bucket'], "{$documentsfile->fields['id']}.{$documentsfile->fields['extension']}", $documentsfile->fields['name'], false, $attachement);
                }
            }
        }

        echo "Le fichier n'existe pas";
        ploopi\output::redirect('admin.php', true, true, 2);
    break;

    case 'documents_downloadfile_zip':

        if (!empty($_GET['documentsfile_id']))
        {
            $documentsfile = new ploopi\documentsfile();
            if ($documentsfile->openmd5($_GET['documentsfile_id']) && ploopi\documents::isallowed($documentsfile))
            {

                $tmpfoldername = md5(uniqid(rand(), true));
                $zip_path = ploopi\documents::getpath()._PLOOPI_SEP.'zip'._PLOOPI_SEP.$tmpfoldername;
                if (!is_dir($zip_path)) ploopi\fs::makedir($zip_path);

                if (!isset($documentsfile->fields['s3_bucket']) || $documentsfile->fields['s3_bucket']=='') {

                    if (file_exists($documentsfile->getfilepath()) && is_writeable($zip_path)) {
                        // Le nom du document ne compose aucun chemin
                        $zip_entryname = ploopi\documentsfile::cleanname($documentsfile->fields['name']);
                        if ($zip_entryname === '') $zip_entryname = 'document';
                        $zip_filename = $zip_entryname . '.zip';
                        $zip_diskpath = $zip_path . _PLOOPI_SEP . 'archive.zip';

                        $objZip = new ZipArchive();
                        if ($objZip->open($zip_diskpath, ZIPARCHIVE::CREATE) === TRUE) {
                            $objZip->addFile($documentsfile->getfilepath(), $zip_entryname);
                            $objZip->close();
                        }

                        // Téléchargement du fichier zip
                        ploopi\fs::downloadfile($zip_diskpath, $zip_filename, true, true, false);

                        // Suppression du dossier temporaire
                        if (isset($zip_path) && is_dir($zip_path)) ploopi\fs::deletedir($zip_path);

                        // Vidage buffer
                        ploopi\system::kill(null, true);
                    }
                } else{

                    if (ploopi\fs_s3::file_exists($documentsfile->getfilepath()) && is_writeable($zip_path)) {
                        $zip_entryname = ploopi\documentsfile::cleanname($documentsfile->fields['name']);
                        if ($zip_entryname === '') $zip_entryname = 'document';
                        $zip_filename = $zip_entryname . '.zip';
                        $zip_diskpath = $zip_path . _PLOOPI_SEP . 'archive.zip';
                        // Copie locale dans le dossier temporaire, supprimé après envoi : elle était
                        // écrite dans le dossier courant (la racine web), sous le nom du document
                        $tmp_filepath = $zip_path._PLOOPI_SEP.'document.tmp';

                        ploopi\fs_s3::downloadfilelocally($documentsfile->fields['s3_bucket'], "{$documentsfile->fields['id']}.{$documentsfile->fields['extension']}", $tmp_filepath);

                        $objZip = new ZipArchive();
                        if ($objZip->open($zip_diskpath, ZIPARCHIVE::CREATE) === TRUE) {
                            $objZip->addFile($tmp_filepath, $zip_entryname);
                            $objZip->close();
                        }

                        // Téléchargement du fichier zip
                        ploopi\fs::downloadfile($zip_diskpath, $zip_filename, true, true, false);

                        // Suppression du dossier temporaire
                        if (isset($zip_path) && is_dir($zip_path)) ploopi\fs::deletedir($zip_path);

                        // Vidage buffer
                        ploopi\system::kill(null, true);
                    }

                }
            }
        }

        echo "Le fichier n'existe pas";
        ploopi\output::redirect('admin.php', true, true, 2);
    break;

    case 'documents_savefolder':
        $documentsfolder = new ploopi\documentsfolder();
        $documentsfolder_parent = new ploopi\documentsfolder();

        // Contrôle id instance
        if (!isset($_GET['documents_id']) || !isset($_SESSION['documents'][$_GET['documents_id']])) ploopi\system::kill();
        // Contrôle currentfolder : dossier du contexte courant
        if (!isset($_GET['currentfolder']) || !$documentsfolder_parent->openmd5($_GET['currentfolder']) || !ploopi\documents::incontext($documentsfolder_parent, $_GET['documents_id'])) ploopi\system::kill();

        $currentfolder = rawurlencode($_GET['currentfolder']);
        $documents_id = $_GET['documents_id'];

        // Droits donnés par le module à l'ouverture du contexte
        if (!ploopi\documents::isrightallowed($documents_id, empty($_GET['documentsfolder_id']) ? 'FOLDER_CREATE' : 'FOLDER_MODIFY')) ploopi\system::kill();

        if (!empty($_GET['documentsfolder_id']))
        {
            // Le dossier modifié doit appartenir au contexte courant : openmd5() ne vérifie
            // que son existence.
            if (!$documentsfolder->openmd5($_GET['documentsfolder_id']) || !ploopi\documents::incontext($documentsfolder, $documents_id)) ploopi\system::kill();

            // Un dossier « système » (créé par le module) ou la racine ne se modifient pas depuis le navigateur
            if (!empty($documentsfolder->fields['system']) || empty($documentsfolder->fields['id_folder'])) ploopi\system::kill();

            // Seul le libellé est modifiable par le client ; id_folder, parents et le
            // triplet de contexte ne doivent jamais venir du POST (setvalues les accepterait).
            if (isset($_POST['documentsfolder_name'])) $documentsfolder->fields['name'] = $_POST['documentsfolder_name'];

            if (isset($_POST['fck_documentsfolder_description']))
                $documentsfolder->fields['description'] = ploopi\str::htmlpurifier($_POST['fck_documentsfolder_description']);

            $documentsfolder->save();
        }
        else // new folder
        {
            $documentsfolder->init_description();
            if (isset($_POST['documentsfolder_name'])) $documentsfolder->fields['name'] = $_POST['documentsfolder_name'];
            if (isset($_POST['fck_documentsfolder_description']))
                $documentsfolder->fields['description'] = ploopi\str::htmlpurifier($_POST['fck_documentsfolder_description']);

            $documentsfolder->fields['id_folder'] = $documentsfolder_parent->fields['id'];
            $documentsfolder->fields['id_object'] = $_SESSION['documents'][$documents_id]['id_object'];
            $documentsfolder->fields['id_record'] = $_SESSION['documents'][$documents_id]['id_record'];
            $documentsfolder->fields['id_module'] = $_SESSION['documents'][$documents_id]['id_module'];
            $documentsfolder->fields['id_user'] = $_SESSION['documents'][$documents_id]['id_user'];
            $documentsfolder->fields['id_workspace'] = $_SESSION['documents'][$documents_id]['id_workspace'];
            $documentsfolder->save();

            if (!empty($_SESSION['documents'][$documents_id]['callback_inc'])) include $_SESSION['documents'][$documents_id]['callback_inc'];
            if (!empty($_SESSION['documents'][$documents_id]['callback_func'])) $_SESSION['documents'][$documents_id]['callback_func']('savefolder', $documentsfolder, true);
        }
        ?>
        <script type="text/javascript" nonce="<?php echo ploopi\csp::nonce(); ?>">
            window.parent.ploopi.documents.browser('<?php echo ploopi\crypt::queryencode("ploopi_op=documents_browser&currentfolder={$currentfolder}&documents_id=".rawurlencode($documents_id)); ?>', '<?php echo ploopi\str::htmlentities($documents_id); ?>');
            window.parent.ploopi.popup.hide('ploopi_documents_openfolder_popup');
        </script>
        <?php
        ploopi\system::kill();
    break;

    case 'documents_openfolder':

        if (empty($_GET['currentfolder']) || !is_string($_GET['currentfolder'])) return;
        if (empty($_GET['documents_id']) || !ploopi\documents::isrightallowed($_GET['documents_id'], empty($_GET['documentsfolder_id']) ? 'FOLDER_CREATE' : 'FOLDER_MODIFY')) return;

        ob_start();
        $documentsfolder = new ploopi\documentsfolder();


        if (empty($_GET['documentsfolder_id']))
        {
            $documentsfolder->init_description();
            $title = "Nouveau Dossier";
        }
        else
        {
            if (!$documentsfolder->openmd5($_GET['documentsfolder_id']) || !ploopi\documents::incontext($documentsfolder, $_GET['documents_id'])) ploopi\system::kill();
            $title = "Modification du Dossier";
        }

        // Valeurs encodées
        $url = 'admin-light.php?ploopi_op=documents_savefolder&currentfolder='.rawurlencode($_GET['currentfolder']).'&documents_id='.rawurlencode($_GET['documents_id']);
        if (!empty($_GET['documentsfolder_id'])) $url .= '&documentsfolder_id='.rawurlencode($_GET['documentsfolder_id']);

        ?>
        <form id="documents_folderform" action="<?php echo ploopi\crypt::urlencode($url); ?>" method="post" target="documents_folderform_iframe" enctype="multipart/form-data">
        <div class="ploopi_form">
            <div class="documents_formcontent">
                <p>
                    <label>Libellé:</label>
                    <input type="text" class="text" name="documentsfolder_name" value="<?php echo ploopi\str::htmlentities($documentsfolder->fields['name']); ?>">
                </p>
                <p>
                    <label>Description:</label>
                    <span></span>
                </p>
                <textarea name="fck_documentsfolder_description" id="<?php echo 'editor'.uniqid(); ?>" data-ploopi-editor="simple"><?php echo ploopi\str::htmlentities($documentsfolder->fields['description']); ?></textarea>
            </div>
            <div class="documents_formcontent" style="text-align:right;padding:4px;">
                <input type="button" class="flatbutton" style="width:100px;" value="<?php echo _PLOOPI_CANCEL; ?>" data-ploopi-popup-hide="ploopi_documents_openfolder_popup">
                <input type="submit" class="flatbutton" style="width:100px;" value="<?php echo _PLOOPI_SAVE; ?>">
            </div>
        </div>
        </form>
        <iframe name="documents_folderform_iframe" src="./img/blank.gif" style="display:none;"></iframe>
        <?php
        $content = ob_get_contents();
        ob_end_clean();

        echo ploopi\skin::get()->create_popup($title, $content, 'ploopi_documents_openfolder_popup');
        ploopi\system::kill();
    break;

    case 'documents_savemultiplefile':
        $documentsfolder = new ploopi\documentsfolder();

        // Contrôle id instance
        if (!isset($_GET['documents_id']) || !isset($_SESSION['documents'][$_GET['documents_id']])) ploopi\system::kill();
        // Contrôle currentfolder : dossier du contexte courant
        if (!isset($_GET['currentfolder']) || !$documentsfolder->openmd5($_GET['currentfolder']) || !ploopi\documents::incontext($documentsfolder, $_GET['documents_id'])) ploopi\system::kill();

        $currentfolder = rawurlencode($_GET['currentfolder']);
        $documents_id = $_GET['documents_id'];

        if (!ploopi\documents::isrightallowed($documents_id, 'DOCUMENT_CREATE')) ploopi\system::kill();

        // Fichiers fournis?
        if (!empty($_FILES['documentsfile_files']['name']))
        {
            foreach(array_keys($_FILES['documentsfile_files']['name']) as $k) {
                $documentsfile = new ploopi\documentsfile();
                $documentsfile->fields['id_object'] = $_SESSION['documents'][$documents_id]['id_object'];
                $documentsfile->fields['id_record'] = $_SESSION['documents'][$documents_id]['id_record'];
                $documentsfile->fields['id_module'] = $_SESSION['documents'][$documents_id]['id_module'];
                $documentsfile->fields['id_user'] = $_SESSION['documents'][$documents_id]['id_user'];
                $documentsfile->fields['id_workspace'] = $_SESSION['documents'][$documents_id]['id_workspace'];
                $documentsfile->fields['id_folder'] = $documentsfolder->fields['id'];
                $documentsfile->fields['timestp_file'] = ploopi\date::createtimestamp();
                $documentsfile->fields['id_user_modify'] = $_SESSION['ploopi']['userid'];
                $documentsfile->settmpfile($_FILES['documentsfile_files']['tmp_name'][$k]);
                $documentsfile->fields['name'] = $_FILES['documentsfile_files']['name'][$k];
                $documentsfile->fields['size'] = $_FILES['documentsfile_files']['size'][$k];
                $error = $documentsfile->save();

                if (!$error) {
                    if (!empty($_SESSION['documents'][$documents_id]['callback_inc'])) include_once $_SESSION['documents'][$documents_id]['callback_inc'];
                    if (!empty($_SESSION['documents'][$documents_id]['callback_func'])) $_SESSION['documents'][$documents_id]['callback_func']('savefile', $documentsfile, $k == sizeof($_FILES['documentsfile_files']['name'])-1);
                }
            }
        }

        ?>
        <script type="text/javascript" nonce="<?php echo ploopi\csp::nonce(); ?>">
            window.parent.ploopi.documents.browser('<?php echo ploopi\crypt::queryencode("ploopi_op=documents_browser&currentfolder={$currentfolder}&documents_id=".rawurlencode($documents_id)); ?>', '<?php echo ploopi\str::htmlentities($documents_id); ?>');
            window.parent.ploopi.popup.hide('ploopi_documents_openfile_popup');
        </script>
        <?php
        ploopi\system::kill();

    break;

    case 'documents_savefile':
        $documentsfile = new ploopi\documentsfile();
        $documentsfolder = new ploopi\documentsfolder();

        // Contrôle id instance
        if (!isset($_GET['documents_id']) || !isset($_SESSION['documents'][$_GET['documents_id']])) ploopi\system::kill();
        // Contrôle currentfolder : dossier du contexte courant
        if (!isset($_GET['currentfolder']) || !$documentsfolder->openmd5($_GET['currentfolder']) || !ploopi\documents::incontext($documentsfolder, $_GET['documents_id'])) ploopi\system::kill();

        $documents_id = $_GET['documents_id'];

        if (!ploopi\documents::isrightallowed($documents_id, empty($_GET['documentsfile_id']) ? 'DOCUMENT_CREATE' : 'DOCUMENT_MODIFY')) ploopi\system::kill();

        // Modification
        if (!empty($_GET['documentsfile_id'])) {
            if (!$documentsfile->openmd5($_GET['documentsfile_id']) || !ploopi\documents::incontext($documentsfile, $documents_id)) ploopi\system::kill();
            $documentsfile->fields['id_folder'] = $documentsfolder->fields['id'];
            // Champs du formulaire seulement : setvalues() reprendrait tout le POST (triplet de contexte, s3_bucket…)
            foreach(array('name', 'label', 'ref', 'timestp_file') as $strChamp) if (isset($_POST["documentsfile_{$strChamp}"])) $documentsfile->fields[$strChamp] = $_POST["documentsfile_{$strChamp}"];

            // Déplacement : vers un dossier du même contexte seulement
            if (!empty($_POST['documentsfile_id_folder']))
            {
                $objCible = new ploopi\documentsfolder();
                if (!$objCible->open((int) $_POST['documentsfile_id_folder']) || !ploopi\documents::incontext($objCible, $documents_id)) ploopi\system::kill();
                $documentsfile->fields['id_folder'] = $objCible->fields['id'];
            }

            if (isset($_POST['fck_documentsfile_description']))
                $documentsfile->fields['description'] = ploopi\str::htmlpurifier($_POST['fck_documentsfile_description']);

            if (isset($documentsfile->fields['timestp_file'])) $documentsfile->fields['timestp_file'] = sprintf("%014s", preg_replace('@[^0-9]@', '', $documentsfile->fields['timestp_file']));

            if (!empty($_FILES['documentsfile_file']['name']))
            {
                $documentsfile->fields['id_user_modify'] = $_SESSION['ploopi']['userid'];
                $documentsfile->settmpfile($_FILES['documentsfile_file']['tmp_name']);
                $documentsfile->fields['name'] = $_FILES['documentsfile_file']['name'];
                $documentsfile->fields['size'] = $_FILES['documentsfile_file']['size'];
            }

            $error = $documentsfile->save();

        }
        else
        {
            // Fichiers fournis?
            if (!empty($_FILES)) {
                for($i = 0; $i < 100; $i++) {
                    if (!empty($_FILES['documentsfile_file'.$i]['tmp_name'])) {
                        $documentsfile = new ploopi\documentsfile();
                        foreach(array('label', 'ref', 'timestp_file') as $strChamp) if (isset($_POST["documentsfile_{$strChamp}"])) $documentsfile->fields[$strChamp] = $_POST["documentsfile_{$strChamp}"];
                        if (isset($_POST['fck_documentsfile_description'])) $documentsfile->fields['description'] = ploopi\str::htmlpurifier($_POST['fck_documentsfile_description']);
                        if (isset($documentsfile->fields['timestp_file'])) $documentsfile->fields['timestp_file'] = sprintf("%014s", preg_replace('@[^0-9]@', '', $documentsfile->fields['timestp_file']));

                        $documentsfile->fields['id_object'] = $_SESSION['documents'][$documents_id]['id_object'];
                        $documentsfile->fields['id_record'] = $_SESSION['documents'][$documents_id]['id_record'];
                        $documentsfile->fields['id_module'] = $_SESSION['documents'][$documents_id]['id_module'];
                        $documentsfile->fields['id_user'] = $_SESSION['documents'][$documents_id]['id_user'];
                        $documentsfile->fields['id_workspace'] = $_SESSION['documents'][$documents_id]['id_workspace'];
                        $documentsfile->fields['id_folder'] = $documentsfolder->fields['id'];
                        $documentsfile->fields['timestp_file'] = ploopi\date::createtimestamp();
                        $documentsfile->fields['id_user_modify'] = $_SESSION['ploopi']['userid'];
                        $documentsfile->settmpfile($_FILES['documentsfile_file'.$i]['tmp_name']);
                        $documentsfile->fields['name'] = $_FILES['documentsfile_file'.$i]['name'];
                        $documentsfile->fields['size'] = $_FILES['documentsfile_file'.$i]['size'];
                        if(_PLOOPI_S3_ACTIVATED == "true" && _PLOOPI_S3_BUCKET != "") {
                            $documentsfile->fields['s3_bucket'] = _PLOOPI_S3_BUCKET;
                        }
                        $error = $documentsfile->save();
                        if (!$error) {
                            if (!empty($_SESSION['documents'][$documents_id]['callback_inc'])) include_once $_SESSION['documents'][$documents_id]['callback_inc'];
                            if (!empty($_SESSION['documents'][$documents_id]['callback_func'])) $_SESSION['documents'][$documents_id]['callback_func']('savefile', $documentsfile, $k == sizeof($_FILES['documentsfile_file'.$i]['name'])-1);
                        }
                    }
                }
            }
        }



        if (!$error) {
            if (!empty($_SESSION['documents'][$documents_id]['callback_inc'])) include $_SESSION['documents'][$documents_id]['callback_inc'];
            if (!empty($_SESSION['documents'][$documents_id]['callback_func'])) $_SESSION['documents'][$documents_id]['callback_func']('savefile', $documentsfile, true);
            ploopi\str::print_json($documentsfile->fields);

            /*
            ?>
            <script type="text/javascript">
                <?php
                // Sélection directe d'un fichier
                if (isset($_GET['selectfile'])) {

                    if ($_SESSION['documents'][$documents_id]['mode'] == 'tofield')
                    {
                        echo "dest = $('{$_SESSION['documents'][$documents_id]['target']}'); if (dest.type) dest.value='{$documentsfile->fields['name']}'; else dest.innerHTML='{$documentsfile->fields['name']}'; ploopi.getelem('{$_SESSION['documents'][$documents_id]['target']}_id').value='{$documentsfile->fields['id']}';ploopi.popup.hide('ploopi_documents_popup');";
                    }
                    elseif ($_SESSION['documents'][$documents_id]['mode'] == 'tocallback')
                    {
                        echo "window.parent.{$_SESSION['documents'][$documents_id]['target']}({$documentsfile->fields['id']}, '".addslashes($documentsfile->fields['name'])."', '".ploopi\crypt::urlencode("admin-light.php?ploopi_op=documents_downloadfile&documentsfile_id={$documentsfile->fields['md5id']}")."');";
                    }

                }
                // Mise à jour du navigateur
                else {
                    ?>
                    window.parent.ploopi.documents.browser('<?php echo ploopi\crypt::queryencode("ploopi_op=documents_browser&currentfolder={$currentfolder}&documents_id=".rawurlencode($documents_id)); ?>', '<?php echo ploopi\str::htmlentities($documents_id); ?>');
                    <?php
                }
                ?>
                window.parent.ploopi.popup.hide('ploopi_documents_openfile_popup');
            </script>
            <?php
            */
        }

        ploopi\system::kill();
    break;

    case 'documents_addmultiplefiles':
        ob_start();

        if (empty($_GET['currentfolder']) || !is_string($_GET['currentfolder'])) return;
        if (empty($_GET['documents_id']) || !ploopi\documents::isrightallowed($_GET['documents_id'], 'DOCUMENT_CREATE')) return;

        $url = 'admin-light.php?ploopi_op=documents_savemultiplefile&currentfolder='.rawurlencode($_GET['currentfolder']).'&documents_id='.rawurlencode($_GET['documents_id']);
        ?>
        <form id="documents_folderform" action="<?php echo ploopi\crypt::urlencode($url); ?>" method="post" target="documents_fileform_iframe" enctype="multipart/form-data">
        <div class="ploopi_form">
            <div class="documents_formcontent">
                <p>
                    <label>Choix multiple:<br /><em>(touches CTRL et SHIFT)</em></label>
                    <input type="file" multiple="multiple" class="text" name="documentsfile_files[]" tabindex="1">
                </p>
            </div>
            <div class="documents_formcontent" style="text-align:right;padding:4px;">
                <input type="button" class="flatbutton" style="width:100px;" value="<?php echo _PLOOPI_CANCEL; ?>" data-ploopi-popup-hide="ploopi_documents_openfile_popup">
                <input type="submit" class="flatbutton" style="width:100px;" value="<?php echo _PLOOPI_SAVE; ?>" tabindex="7">
            </div>
        </div>
        </form>
        <iframe name="documents_fileform_iframe" src="./img/blank.gif" style="display:none;"></iframe>
        <?php
        $content = ob_get_contents();
        ob_end_clean();

        echo ploopi\skin::get()->create_popup("Ajout mutiple de fichiers", $content, 'ploopi_documents_openfile_popup');
        ploopi\system::kill();
    break;

    case 'documents_openfile':
        ob_start();
        $documentsfile = new ploopi\documentsfile();

        if (empty($_GET['currentfolder']) || !is_string($_GET['currentfolder'])) return;
        if (empty($_GET['documents_id']) || !ploopi\documents::isrightallowed($_GET['documents_id'], empty($_GET['documentsfile_id']) ? 'DOCUMENT_CREATE' : 'DOCUMENT_MODIFY')) return;

        if (empty($_GET['documentsfile_id']))
        {
            $documentsfile->init_description();
            $documentsfile->fields['id_folder'] = $_GET['currentfolder'];
            $title = "Nouveau Fichier";
        }
        else
        {
            if (!$documentsfile->openmd5($_GET['documentsfile_id']) || !ploopi\documents::incontext($documentsfile, $_GET['documents_id'])) ploopi\system::kill();
            $title = "Modification du Fichier";
        }

        //$ldate = ($documentsfile->fields['timestp_file']!=0 && $documentsfile->fields['timestp_file']!='') ? ploopi\date::timestamp2local($documentsfile->fields['timestp_file']) : array('date' => '');

        $url = 'admin-light.php?ploopi_op=documents_savefile&currentfolder='.rawurlencode($_GET['currentfolder']).'&documents_id='.rawurlencode($_GET['documents_id']);
        if (!empty($_GET['documentsfile_id'])) $url .= '&documentsfile_id='.rawurlencode($_GET['documentsfile_id']);
        if (isset($_GET['selectfile'])) $url .= "&selectfile";

        /**
         * Paramètres de l'envoi, lus par js/documents.js (aucun script renvoyé avec la
         * fenêtre, CSP stricte) : nouveau fichier envoyé en XHR avec les fichiers déposés,
         * puis rendu au champ ou à la fonction appelante (selectfile), ou navigateur
         * rafraîchi ; modification envoyée vers l'iframe
         */
        $documents_id = $_GET['documents_id'];
        $arrFormAttrs = array(
            'data-ploopi-documents-form' => empty($_GET['documentsfile_id']) ? 'new' : 'edit',
            'data-mode' => isset($_GET['selectfile']) && isset($_SESSION['documents'][$documents_id]['mode']) ? $_SESSION['documents'][$documents_id]['mode'] : '',
            'data-target' => isset($_SESSION['documents'][$documents_id]['target']) ? $_SESSION['documents'][$documents_id]['target'] : '',
            'data-download' => ploopi\crypt::urlencode("admin-light.php?ploopi_op=documents_downloadfile"),
            'data-query' => ploopi\crypt::queryencode('ploopi_op=documents_browser&currentfolder='.rawurlencode($_GET['currentfolder']).'&documents_id='.rawurlencode($documents_id)),
            'data-documents-id' => $documents_id,
            'data-filesize' => 50000000,
        );
        $strFormAttrs = '';
        foreach($arrFormAttrs as $strAttr => $mixValeur) $strFormAttrs .= ' '.$strAttr.'="'.ploopi\str::htmlentities((string) $mixValeur).'"';

        ?>
        <form id="documents_folderform" action="<?php echo ploopi\crypt::urlencode($url); ?>" method="post" target="documents_fileform_iframe" enctype="multipart/form-data"<?php echo $strFormAttrs; ?>>
        <div class="ploopi_form">
            <div class="documents_formcontent">
                <?php
                if (empty($_GET['documentsfile_id']))
                {
                    ?>
                    <div id="documents_dropzone">
                        <div style="padding:10px;">
                            Glissez-déposez vos fichiers dans cette zone<br />ou cliquez pour ouvrir une fenêtre de sélection.
                        </div>
                        <div id="documents_filelist"></div>
                    </div>

                    <!--p>
                        <label>Fichier:</label>
                        <input type="file" class="text" name="documentsfile_file" tabindex="1">
                    </p-->
                    <?php
                }
                else
                {
                    ?>
                    <p>
                        <label>Nom du Fichier:</label>
                        <input type="text" name="documentsfile_name" value="<?php echo ploopi\str::htmlentities($documentsfile->fields['name']); ?>" tabindex="2">
                    </p>
                    <p>
                        <label>Nouveau Fichier:</label>
                        <input type="file" name="documentsfile_file" tabindex="2">
                    </p>
                    <p>
                        <label>Dossier Parent:</label>
                        <select name="documentsfile_id_folder" tabindex="2">
                        <?php
                        foreach(ploopi\documents::listfolders($_SESSION['documents'][$_GET['documents_id']]['id_object'], $_SESSION['documents'][$_GET['documents_id']]['id_record'], $_SESSION['documents'][$_GET['documents_id']]['id_module']) as $row) {
                            ?>
                            <option value="<?php echo $row['id']; ?>" <?php if ($row['id'] == $documentsfile->fields['id_folder']) echo 'selected="selected"'; ?>><?php echo ploopi\str::htmlentities($row['name']); ?></option>
                            <?php
                        }
                        ?>
                        </select>
                    </p>
                    <?php
                }
                ?>
                <p>
                    <label>Libellé:</label>
                    <input type="text" name="documentsfile_label" value="<?php echo ploopi\str::htmlentities($documentsfile->fields['label']); ?>" tabindex="3" style="width:250px;">
                </p>
                <p>
                    <label>Référence:</label>
                    <input type="text" name="documentsfile_ref" value="<?php echo ploopi\str::htmlentities($documentsfile->fields['ref']); ?>" tabindex="4" style="width:250px;">
                </p>
                <p>
                    <label>Date:</label>
                    <input type="date" id="documentsfile_timestp_file" name="documentsfile_timestp_file" value="<?php echo date('Y-m-d', empty($documentsfile->fields['timestp_file']) ? time() : ploopi\date::timestamp2unixtimestamp($documentsfile->fields['timestp_file'])); ?>" style="width:120px;" tabindex="5">
                </p>

                <p>
                    <label>Description:</label>
                    <span></span>
                </p>

                <textarea name="fck_documentsfile_description" id="<?php echo 'editor'.uniqid(); ?>" data-ploopi-editor="simple"><?php echo ploopi\str::htmlentities($documentsfile->fields['description']); ?></textarea>
            </div>

            <div class="documents_formcontent" style="text-align:right;padding:4px;">
                <input type="button" class="flatbutton" style="width:100px;" value="<?php echo _PLOOPI_CANCEL; ?>" data-ploopi-popup-hide="ploopi_documents_openfile_popup">
                <input type="submit" class="flatbutton" style="width:100px;" value="<?php echo _PLOOPI_SAVE; ?>" tabindex="7">
            </div>
        </div>
        </form>
        <iframe name="documents_fileform_iframe" src="./img/blank.gif" style="display:none;"></iframe>
        <?php
        $content = ob_get_contents();
        ob_end_clean();

        echo ploopi\skin::get()->create_popup($title, $content, 'ploopi_documents_openfile_popup');
        ploopi\system::kill();
    break;

    case 'documents_deletefile':
        // Vérification de l'id de l'instance
        if (!isset($_REQUEST['documents_id']) || !is_string($_REQUEST['documents_id'])) return;

        if (!isset($_GET['currentfolder']) || !is_string($_GET['currentfolder'])) return;

        $documentsfile = new ploopi\documentsfile();

        if (!empty($_GET['documentsfile_id']) && ploopi\documents::isrightallowed($_REQUEST['documents_id'], 'DOCUMENT_DELETE')
            && $documentsfile->openmd5($_GET['documentsfile_id']) && ploopi\documents::incontext($documentsfile, $_REQUEST['documents_id']))
        {
            $documentsfile->delete();

            if (!empty($_SESSION['documents'][$_REQUEST['documents_id']]['callback_inc'])) include $_SESSION['documents'][$_REQUEST['documents_id']]['callback_inc'];
            if (!empty($_SESSION['documents'][$_REQUEST['documents_id']]['callback_func'])) $_SESSION['documents'][$_REQUEST['documents_id']]['callback_func']('deletefile', $documentsfile, true);
        }

        ploopi\output::redirect('admin.php?ploopi_op=documents_browser&currentfolder='.rawurlencode($_GET['currentfolder']).'&documents_id='.rawurlencode($_REQUEST['documents_id']));
    break;

    case 'documents_deletefolder':
        // Vérification de l'id de l'instance
        if (!isset($_REQUEST['documents_id']) || !is_string($_REQUEST['documents_id'])) return;

        if (!isset($_GET['currentfolder']) || !is_string($_GET['currentfolder'])) return;

        $documentsfolder = new ploopi\documentsfolder();

        if (!empty($_GET['documentsfolder_id']) && ploopi\documents::isrightallowed($_REQUEST['documents_id'], 'FOLDER_DELETE')
            && $documentsfolder->openmd5($_GET['documentsfolder_id']) && ploopi\documents::incontext($documentsfolder, $_REQUEST['documents_id'])
            // Ni la racine, ni un dossier « système » : le navigateur ne le propose pas
            && empty($documentsfolder->fields['system']) && !empty($documentsfolder->fields['id_folder']))
        {
            $documentsfolder->delete();

            if (!empty($_SESSION['documents'][$_REQUEST['documents_id']]['callback_inc'])) include_once $_SESSION['documents'][$_REQUEST['documents_id']]['callback_inc'];
            if (!empty($_SESSION['documents'][$_REQUEST['documents_id']]['callback_func'])) $_SESSION['documents'][$_REQUEST['documents_id']]['callback_func']('deletefolder', $documentsfolder, true);
        }
        ploopi\output::redirect('admin.php?ploopi_op=documents_browser&currentfolder='.rawurlencode($_GET['currentfolder']).'&documents_id='.rawurlencode($_REQUEST['documents_id']));
    break;
}
