<?php
/*
    Copyright (c) 2007-2018 Ovensia
    Copyright (c) 2009 HeXad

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
 * @package doc
 * @subpackage op
 * @copyright Ovensia, HeXad
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

/**
 * Si l'utilisateur est connecté
 */

if ($_SESSION['ploopi']['connected'])
{
    /**
     * Dossier courant : un entier, sans exception.
     */
    $currentfolder = (isset($_REQUEST['currentfolder']) && is_numeric($_REQUEST['currentfolder'])) ? (int) $_REQUEST['currentfolder'] : 0;

    /**
     * On vérifie qu'on est bien dans le module DOC.
     * Ces opérations ne peuvent être effectuées que depuis le module DOC.
     */
    if (ploopi\acl::ismoduleallowed('doc'))
    {

        switch($ploopi_op)
        {
            case 'doc_help':
                include_once './modules/doc/public_legend.php';
                ploopi\system::kill();
            break;

            case 'doc_search_next':
                ploopi\module::init('doc');
                include_once './modules/doc/public_search_result.php';
                ploopi\system::kill();
            break;

            case 'doc_folder_detail':
                if (isset($_GET['doc_folder_id']) && is_numeric($_GET['doc_folder_id']))
                {
                    ploopi\module::init('doc');

                    // Dossiers à exclure dans le choix
                    $arrExcludes = array();
                    if (!empty($_GET['doc_excludes']) && is_numeric($_GET['doc_excludes'])) $arrExcludes = explode(',', $_GET['doc_excludes']);

                    // Repris dans les identifiants et les liens de l'arbre
                    $strPrefix = isset($_GET['doc_prefix']) && is_string($_GET['doc_prefix']) && preg_match('/^[a-z0-9_]*$/iD', $_GET['doc_prefix']) ? $_GET['doc_prefix'] : '';

                    // Récupération de la structure du treeview
                    $arrTreeview = doc_gettreeview(doc_getfolders(), $strPrefix, $arrExcludes);

                    echo ploopi\skin::get()->display_treeview($arrTreeview['list'], $arrTreeview['tree'], $strPrefix.$currentfolder, $strPrefix.$_GET['doc_folder_id']);
                }
                ploopi\system::kill();
            break;

            /**
             * Enregistrement d'un document (ou ensemble de document si ajout)
             */
            case 'doc_filesave':
                if (empty($_REQUEST['doc_mode'])) ploopi\output::redirect("admin.php?doc_fileform&currentfolder={$currentfolder}");

                include_once './modules/doc/class_docfile.php';
                include_once './modules/doc/class_docfolder.php';
                include_once './modules/doc/class_docfiledraft.php';

                ploopi\module::init('doc');

                // Brouillon nécessitant validation ?
                $draft = false;

                // nouveau fichier ?
                $newfile = empty($_REQUEST['docfile_md5id']);

                // Le currentfolder peut changer en fonction du dossier de destination (cas d'un déplacement)
                // L'identifiant entre dans des requêtes (doc_countelements, validation) : entier, sans exception
                // (0 = racine : le formulaire de modification poste toujours le dossier du fichier)
                $booDestination = !$newfile && isset($_POST['docfile_id_folder']) && $_POST['docfile_id_folder'] !== '';
                if ($booDestination)
                {
                    if (!is_numeric($_POST['docfile_id_folder'])) ploopi\output::redirect('admin.php');
                    $currentfolder = (int) $_POST['docfile_id_folder'];
                }

                $docfolder = new docfolder();
                $docfolder->init_description();
                // Dossier inexistant : aucune écriture
                if ($currentfolder && !$docfolder->open($currentfolder)) ploopi\output::redirect('admin.php');


                // Vérification des droits de l'utilisateur
                // 1. Peut il modifier le fichier ?
                // 2. Peut il écrire dans ce dossier ?

                $readonly = false;
                if ($newfile)
                {
                    // cas de la racine géré
                    $readonly = doc_folder_contentisreadonly($docfolder->fields, _DOC_ACTION_ADDFILE);
                }
                else
                {
                    $docfile = new docfile();
                    // Ouverture du fichier
                    if (empty($_GET['docfile_md5id']) || !$docfile->openmd5($_GET['docfile_md5id'])) ploopi\output::redirect('admin.php');

                    $readonly = doc_file_isreadonly($docfile->fields, _DOC_ACTION_MODIFYFILE);

                    /**
                     * Déplacement : le droit de modifier le fichier ne dit rien du dossier
                     * d'arrivée. Il doit appartenir à l'instance, être visible de
                     * l'utilisateur et ouvert en écriture, comme pour un dépôt.
                     */
                    if (!$readonly && $booDestination && $currentfolder != $docfile->fields['id_folder'])
                    {
                        $readonly = doc_folder_contentisreadonly($docfolder->fields, _DOC_ACTION_ADDFILE);
                    }
                }


                if ($readonly) ploopi\output::redirect("admin.php?doc_browser&currentfolder={$currentfolder}");


                // WORKFLOW

                // on crée des documents "draft" s'il existe des validateurs et que l'utilisateur courant n'en fait pas partie
                // Sans dossier de destination, un document existant reste dans le sien : c'est lui qui compte, pas le dossier annoncé
                $arrWorkflow = doc_getworkflow($newfile || $booDestination ? $currentfolder : $docfile->fields['id_folder']);
                $draft = $arrWorkflow['draft'];

                if ($newfile)
                {
                    for ($i=0;$i<=5;$i++)
                    {
                        $arrListFic = array();

                        $error = true;

                        $tmpfile = '';
                        $filename = '';
                        $filesize = 0;

                        // récupération des infos sur le fichier en fonction du mode d'envoi
                        switch($_REQUEST['doc_mode'])
                        {
                            case 'host':
                            default:
                                if (!empty($_FILES["docfile_file_{$i}"]))
                                {
                                    $file = $_FILES["docfile_file_{$i}"];
                                    $error = $file['error'];

                                    if (!$error)
                                    {
                                        $tmpfile = $file['tmp_name'];
                                        $filename = $file['name'];
                                        $filesize = $file['size'];
                                    }

                                }
                            break;

                            case 'server':
                                if (!empty($_REQUEST["docfile_file_{$i}"]))
                                {
                                    /**
                                     * Le chemin est fourni par la requête : il doit désigner un
                                     * fichier situé réellement sous le dossier partagé
                                     * (doc_sharedfile_realpath).
                                     */
                                    $file = doc_sharedfile_realpath($_REQUEST["docfile_file_{$i}"]);
                                    $error = ($file === false);
                                    if (!$error)
                                    {
                                        $tmpfile = $file;
                                        $filename = basename($file);
                                        $filesize = filesize($file);
                                    }
                                }

                            break;
                        }

                        if(!$error) // si pas d'erreur
                        {
                            // Ce n'est pas un fichier compressé, on enregistre le document
                            if (empty($_REQUEST["docfile_decompress_{$i}"]))
                            {
                                $arrListFic[] = array(
                                    'name'        => $filename,
                                    'path'        => $tmpfile,
                                    'size'        => $filesize,
                                    'description' => ((empty($_REQUEST["docfile_description_{$i}"])) ? '' : $_REQUEST["docfile_description_{$i}"]),
                                    'readonly'    => ((empty($_REQUEST["docfile_readonly_{$i}"])) ? 0 : 1)
                                );
                            }
                            elseif(!empty($_REQUEST["docfile_decompress_{$i}"])) // Si c'est un fichier à décompresser
                            {
                                // Création d'un dossier de travail temporaire
                                $tmpfoldername = md5(uniqid(rand(), true));
                                $uncompress_path = doc_getpath()._PLOOPI_SEP.'zip'._PLOOPI_SEP.$tmpfoldername;
                                if (!is_dir($uncompress_path)) ploopi\fs::makedir($uncompress_path);

                                if (is_writeable($uncompress_path))
                                {
                                    // Archive envoyée par le navigateur : plafonnée. Une archive du dossier partagé est déposée par l'exploitant
                                    $intMaxFile = $_REQUEST['doc_mode'] == 'server' ? 0 : _PLOOPI_MAXFILESIZE;

                                    foreach (doc_unzip($tmpfile, $uncompress_path, $intMaxFile, $intMaxFile * _DOC_UNZIP_MAXFILES) as $arrFic)
                                    {
                                        $arrListFic[] = $arrFic + array(
                                            'description' => ((empty($_REQUEST["docfile_description_{$i}"])) ? '' : $_REQUEST["docfile_description_{$i}"]),
                                            'readonly'    => ((empty($_REQUEST["docfile_readonly_{$i}"])) ? 0 : 1)
                                        );
                                    }
                                }
                            }

                            if(!empty($arrListFic))
                            {
                                foreach($arrListFic as $fic)
                                {
                                    $docfile = ($draft) ? new docfiledraft() : new docfile();
                                    $docfile->setuwm();

                                    $docfile->fields['description'] = $fic['description'];
                                    $docfile->fields['readonly'] = $fic['readonly'];

                                    $docfile->fields['id_folder'] = $currentfolder;
                                    $docfile->fields['id_user_modify'] = $_SESSION['ploopi']['userid'];

                                    // si le fichier vient d'un dossier partagé, il ne faut pas le déplacer mais le copier
                                    if ($_REQUEST['doc_mode'] == 'server') $docfile->sharedfile = $fic['path'];
                                    else $docfile->tmpfile = $fic['path'];

                                    $docfile->fields['name'] = $fic['name'];
                                    $docfile->fields['size'] = $fic['size'];

                                    $error = $docfile->save();

                                    if (!$error)
                                    {
                                        if ($draft) doc_sendvalidation('document', $docfile->fields['name'], $docfile->fields['md5id'], $arrWorkflow['users']);

                                        if (!$draft && $currentfolder != 0)
                                        {
                                            // On va chercher les abonnés
                                            $arrSubscribers = $docfolder->getSubscribers(array(_DOC_ACTION_ADDFILE, _DOC_ACTION_MODIFYFILE));

                                            // on envoie le ticket de notification d'action sur l'objet
                                            if (!empty($arrSubscribers)) ploopi\subscription::notify(_DOC_OBJECT_FILE, $docfile->fields['md5id'], _DOC_ACTION_ADDFILE, doc_ticketname($docfile->fields['name']), array_keys($arrSubscribers), 'Cet objet à été créé');
                                        }

                                        ploopi\user_action_log::record(_DOC_ACTION_ADDFILE, $docfile->fields['id']);
                                    }
                                }
                            }
                            // Suppression du dossier temporaire
                            if(isset($uncompress_path) && is_dir($uncompress_path)) ploopi\fs::deletedir($uncompress_path);
                        }
                    }
                }
                // Mise à jour d'un (unique) fichier
                // Attention un fichier existant peut être déplacé et redevenir un brouillon nécessitant validation (en fonction de la destination)
                // /!\ Dans ce cas le fichier original est supprimé
                else
                {
                    $docfile = new docfile();
                    // Ouverture du fichier
                    if (empty($_GET['docfile_md5id']) || !$docfile->openmd5($_GET['docfile_md5id'])) ploopi\output::redirect('admin.php');
                    $docfile_id = $docfile->fields['id'];
                    // Dossier du document, si la requête n'en désigne pas un autre
                    if (!$booDestination) $currentfolder = (int) $docfile->fields['id_folder'];

                    // On va d'abord vérifier si le fichier est déplacé
                    $booMoved = $booDestination && $currentfolder != $docfile->fields['id_folder'];



                    $error = true;

                    $tmpfile = '';
                    $filename = '';
                    $filesize = 0;


                    // récupération des infos sur le fichier en fonction du mode d'envoi
                    switch($_REQUEST['doc_mode'])
                    {
                        case 'host':
                        default:
                            if (!empty($_FILES["docfile_file_host"]))
                            {
                                $file = $_FILES["docfile_file_host"];
                                $error = $file['error'];

                                if (!$error)
                                {
                                    $tmpfile = $file['tmp_name'];
                                    $filename = $file['name'];
                                    $filesize = $file['size'];
                                }

                            }
                        break;

                        case 'server':
                            if (!empty($_POST["_docfile_file_server"]))
                            {
                                /**
                                 * Même contrôle qu'à la création (doc_sharedfile_realpath).
                                 */
                                $file = doc_sharedfile_realpath($_POST["_docfile_file_server"]);

                                $error = ($file === false);
                                if (!$error)
                                {
                                    $tmpfile = $file;
                                    $filename = basename($file);
                                    $filesize = filesize($file);
                                }
                            }

                        break;
                    }





                    /**
                     * Nouveau contenu dans un dossier à validateurs : il attend sa validation dans
                     * un brouillon rattaché au document, qui reste inchangé et publié jusque-là.
                     */
                    $booNewVersion = $draft && !$booMoved && !$error;
                    if ($booNewVersion)
                    {
                        $docfileorigin = $docfile;

                        $docfile = new docfiledraft();
                        $docfile->setuwm();
                        $docfile->fields['id_docfile'] = $docfile_id;
                        $docfile->fields['description'] = $docfileorigin->fields['description'];
                        $docfile->fields['id_folder'] = $currentfolder;
                    }

                    // Attention on déplace un fichier dans un dossier nécessitant validation !

                    /**
                     * Seuls les champs du formulaire sont repris.
                     */
                    if (isset($_POST['docfile_name']) && is_string($_POST['docfile_name']) && trim($_POST['docfile_name']) !== '') $docfile->fields['name'] = $_POST['docfile_name'];
                    if (isset($_POST['docfile_description']) && is_string($_POST['docfile_description'])) $docfile->fields['description'] = $_POST['docfile_description'];
                    if ($booDestination) $docfile->fields['id_folder'] = $currentfolder;

                    $docfile->fields['readonly'] = empty($_POST['docfile_readonly']) ? 0 : 1;

                    if (!$error)
                    {
                        $docfile->fields['id_user_modify'] = $_SESSION['ploopi']['userid'];

                        // si le fichier vient d'un dossier partagé, il ne faut pas le déplacer mais le copier
                        if ($_REQUEST['doc_mode'] == 'server') $docfile->sharedfile = $tmpfile;
                        else $docfile->tmpfile = $tmpfile;

                        $docfile->fields['name'] = $filename;
                        $docfile->fields['size'] = $filesize;
                    }

                    $error = $docfile->save();

                    if ($booMoved && $draft)
                    {

                        // on n'est pas à la racine (pas d'abonnement sur la racine)
                        if (!empty($docfile->fields['id_folder']))
                        {
                            // On va chercher les abonnés
                            $arrSubscribers = $docfolder->getSubscribers(array(_DOC_ACTION_MODIFYFILE, _DOC_ACTION_DELETEFILE));

                            // on envoie le ticket de notification d'action sur l'objet
                            if (!empty($arrSubscribers)) ploopi\subscription::notify(_DOC_OBJECT_FILE, $docfile->fields['md5id'], _DOC_ACTION_DELETEFILE, doc_ticketname($docfile->fields['name']), array_keys($arrSubscribers), 'Cet objet à été supprimé');
                        }

                        ploopi\user_action_log::record(_DOC_ACTION_DELETEFILE, $docfile->fields['id']);


                        // Crée le brouillon et supprime le fichier d'origine
                        $docfile = $docfile->movetodraft();
                    }


                    if (!$error)
                    {
                        // Nom, description ou protection seuls : enregistrés directement, il n'y a pas de brouillon à valider
                        $booDraft = $booMoved && $draft || $booNewVersion;

                        if ($booDraft) doc_sendvalidation('document', $docfile->fields['name'], $docfile->fields['md5id'], $arrWorkflow['users']);
                        if (!$booDraft && $currentfolder != 0)
                        {
                            $docfolder = new docfolder();
                            $docfolder->open($docfile->fields['id_folder']);

                            // On va chercher les abonnés
                            $arrSubscribers = $docfolder->getSubscribers(array(_DOC_ACTION_MODIFYFILE));

                            // on envoie le ticket de notification d'action sur l'objet
                            if (!empty($arrSubscribers)) ploopi\subscription::notify(_DOC_OBJECT_FILE, $docfile->fields['md5id'], _DOC_ACTION_MODIFYFILE, doc_ticketname($docfile->fields['name']), array_keys($arrSubscribers), 'Cet objet à été modifié');
                        }
                        ploopi\user_action_log::record(_DOC_ACTION_MODIFYFILE, $docfile_id);
                    }
                }

                ploopi\output::redirect("admin.php?doc_browser&currentfolder={$currentfolder}");
            break;

            case 'doc_filedownloadzip':

                ploopi\module::init('doc');
                $error = true;

                if (!empty($_GET['docfile_md5id']))
                {
                    include_once './modules/doc/class_docfile.php';
                    $docfile = new docfile();
                    $error = ($docfile->openmd5($_GET['docfile_md5id']) === false);
                }
                if (!empty($_GET['docfiledraft_md5id']))
                {
                    include_once './modules/doc/class_docfiledraft.php';
                    $docfile = new docfiledraft();
                    $error = ($docfile->openmd5($_GET['docfiledraft_md5id']) === false);
                }

                /**
                 * L'archive révèle le contenu du document : même contrôle de visibilité que
                 * doc_filedownload.
                 */
                if (!$error) $error = empty($_GET['docfiledraft_md5id']) ? !doc_file_isreadable($docfile->fields) : !doc_draft_isreadable($docfile->fields);

                if (!$error)
                {
                    // Création d'un dossier de travail temporaire
                    $tmpfoldername = md5(uniqid(rand(), true));
                    $zip_path = doc_getpath()._PLOOPI_SEP.'zip'._PLOOPI_SEP.$tmpfoldername;
                    if (!is_dir($zip_path)) ploopi\fs::makedir($zip_path);

                    if (file_exists($docfile->getfilepath()) && is_writeable($zip_path))
                    {
                        $zip_filename = doc_cleanfilename($docfile->fields['name']).'.zip';

                        $objZip = new ZipArchive();
                        // Nom fixe sur le disque : celui du document vient de son auteur et ne compose pas un chemin
                        $zip_filepath = $zip_path._PLOOPI_SEP.'archive.zip';
                        if ($objZip->open($zip_filepath, ZIPARCHIVE::CREATE) === TRUE)
                        {
                            $objZip->addFile($docfile->getfilepath(), '/'.doc_cleanfilename($docfile->fields['name']));
                            $objZip->close();
                        }

                        // Téléchargement du fichier zip
                        ploopi\fs::downloadfile($zip_filepath, $zip_filename, true, true, false);

                        // Suppression du dossier temporaire
                        if(isset($zip_path) && is_dir($zip_path)) ploopi\fs::deletedir($zip_path);

                        // Vidage buffer
                        ploopi\system::kill(null, true);
                    }
                }

                ploopi\output::redirect("admin.php");
            break;

            case 'doc_filedownload':
            case 'doc_fileview':
                ploopi\module::init('doc');
                if (!empty($_GET['docfile_md5id']))
                {
                    include_once './modules/doc/class_docfile.php';
                    include_once './modules/doc/class_docfolder.php';
                    $docfile = new docfile();
                    $docfolder = new docfolder();

                    /**
                     * Le téléchargement révèle le contenu du document : il est soumis au même
                     * contrôle de visibilité que le dossier qui le porte (doc_isfolderallowed).
                     * doc_file_isreadable() y ajoute le propriétaire et les gestionnaires de
                     * l'instance, seuls concernés par un fichier de la racine.
                     */
                    if ($docfile->openmd5($_GET['docfile_md5id']) && doc_file_isreadable($docfile->fields))
                    {
                    if (!empty($_GET['version']))
                    {
                        include_once './modules/doc/class_docfilehistory.php';
                        $docfilehistory = new docfilehistory();
                        $docfilehistory->open($docfile->fields['id'], $_GET['version']);
                        if (file_exists($docfilehistory->getfilepath())) ploopi\fs::downloadfile($docfilehistory->getfilepath(), $docfilehistory->fields['name'], false, ($ploopi_op != 'doc_fileview'));
                    }
                    else
                    {
                        if (file_exists($docfile->getfilepath()))
                        {
                            if ($ploopi_op == 'doc_fileview' && !empty($_GET['doc_viewmode']) && $_GET['doc_viewmode'] == 'pdf' && ploopi\session::getvar('unoconv') === true)
                            {
                                // Conversion PDF demandée
                                $strUnoconvPath = ploopi\param::get('system_unoconv', _PLOOPI_MODULE_SYSTEM);

                                // Fichier temporaire
                                $strTmpPath = _PLOOPI_PATHDATA.'/tmp';
                                $strTmpFile = $strTmpPath.'/'.uniqid().'.pdf';
                                ploopi\fs::makedir($strTmpPath);

                                exec($cmd = 'export HOME=/tmp && '.escapeshellarg($strUnoconvPath).' -v --stdout -f pdf '.escapeshellarg($docfile->getfilepath()).' > '.escapeshellarg($strTmpFile));

                                ploopi\fs::downloadfile($strTmpFile, $docfile->fields['name'].'.pdf', true, false);

                            }
                            else ploopi\fs::downloadfile($docfile->getfilepath(), $docfile->fields['name'], false, ($ploopi_op != 'doc_fileview'));
                        }
                    }
                    } // fin du contrôle de visibilité du dossier
                }

                if (!empty($_GET['docfiledraft_md5id']))
                {
                    include_once './modules/doc/class_docfiledraft.php';
                    include_once './modules/doc/class_docfolder.php';
                    $docfiledraft = new docfiledraft();
                    $docfolderdraft = new docfolder();

                    /**
                     * Même contrôle pour un brouillon : le téléchargement révèle le contenu.
                     * Un brouillon n'est lisible que de son propriétaire, des validateurs du
                     * dossier et des gestionnaires de l'instance (doc_draft_isreadable), y
                     * compris à la racine.
                     */
                    if ($docfiledraft->openmd5($_GET['docfiledraft_md5id']) && doc_draft_isreadable($docfiledraft->fields))
                    {
                        if (file_exists($docfiledraft->getfilepath())) ploopi\fs::downloadfile($docfiledraft->getfilepath(),$docfiledraft->fields['name']);
                    }
                }

                ploopi\system::kill();
            break;

            case 'doc_filedraftdelete':
                if (!empty($_GET['docfiledraft_md5id']))
                {
                    ploopi\module::init('doc');
                    include_once './modules/doc/class_docfiledraft.php';
                    $docfiledraft = new docfiledraft();
                    /**
                     * Un brouillon n'est supprimable que par son propriétaire ou un
                     * gestionnaire du dossier : docfiledraft hérite de data_object, dont
                     * delete() n'applique aucun contrôle.
                     */
                    if ($docfiledraft->openmd5($_GET['docfiledraft_md5id'])
                        && !doc_file_isreadonly($docfiledraft->fields, _DOC_ACTION_DELETEFILE))
                    {
                        $error = $docfiledraft->delete();
                    }
                    ploopi\output::redirect("admin.php?op=doc_browser&currentfolder=$currentfolder&error=$error");
                }
            break;

            case 'doc_filedelete':
                ploopi\module::init('doc');

                if (!empty($_GET['docfile_md5id']))
                {
                    include_once './modules/doc/class_docfile.php';
                    include_once './modules/doc/class_docfolder.php';
                    $docfile = new docfile();
                    if ($docfile->openmd5($_GET['docfile_md5id']))
                    {
                        if (!doc_file_isreadonly($docfile->fields, _DOC_ACTION_DELETEFILE))
                        {
                            $error = $docfile->delete();

                            // on n'est pas à la racine (pas d'abonnement sur la racine)
                            if (!empty($docfile->fields['id_folder']))
                            {
                                $docfolder = new docfolder();
                                $docfolder->open($docfile->fields['id_folder']);

                                // On va chercher les abonnés
                                $arrSubscribers = $docfolder->getSubscribers(array(_DOC_ACTION_MODIFYFILE, _DOC_ACTION_DELETEFILE));

                                // on envoie le ticket de notification d'action sur l'objet
                                if (!empty($arrSubscribers)) ploopi\subscription::notify(_DOC_OBJECT_FILE, $docfile->fields['md5id'], _DOC_ACTION_DELETEFILE, doc_ticketname($docfile->fields['name']), array_keys($arrSubscribers), 'Cet objet à été supprimé');
                            }

                            ploopi\user_action_log::record(_DOC_ACTION_DELETEFILE, $docfile->fields['id']);
                            ploopi\output::redirect("admin.php?op=doc_browser&currentfolder={$currentfolder}&error={$error}");
                        }
                    }
                }

                ploopi\output::redirect("admin.php?op=doc_browser&currentfolder={$currentfolder}");
            break;

            case 'doc_fileindex':
                if (!empty($_GET['docfile_md5id']))
                {
                    ploopi\module::init('doc');
                    include_once './modules/doc/class_docfile.php';
                    $docfile = new docfile();
                    // La réindexation réécrit le fichier : réservée à qui peut le modifier
                    if ($docfile->openmd5($_GET['docfile_md5id']) && !doc_file_isreadonly($docfile->fields, _DOC_ACTION_MODIFYFILE))
                    {
                        $docfile->parse();
                        $docfile->save();
                    }
                }
                ploopi\output::redirect("admin.php?op=doc_fileform&currentfolder={$currentfolder}&docfile_md5id=".(isset($_GET['docfile_md5id']) && is_string($_GET['docfile_md5id']) ? urlencode($_GET['docfile_md5id']) : ''));
            break;

            case 'doc_filepublish':
                if (!empty($_GET['docfiledraft_md5id']))
                {
                    ploopi\module::init('doc');
                    include_once './modules/doc/class_docfiledraft.php';
                    doc_getvalidation();

                    /**
                     * Publication réservée aux validateurs du dossier du brouillon et aux
                     * gestionnaires de l'instance, comme le lien « Publier » de l'explorateur.
                     */
                    $docfiledraft = new docfiledraft();
                    if ($docfiledraft->openmd5($_GET['docfiledraft_md5id'])
                        && doc_incontext($docfiledraft->fields)
                        && (ploopi\acl::isadmin() || ploopi\acl::isactionallowed(_DOC_ACTION_ADMIN) || in_array($docfiledraft->fields['id_folder'], $_SESSION['doc'][$_SESSION['ploopi']['moduleid']]['validation']['folders'])))
                    {
                        $docfiledraft->publish();
                    }
                }
                ploopi\output::redirect("admin.php?op=doc_browser&currentfolder={$currentfolder}");
            break;

            case 'doc_folderpublish':
                if (!empty($_GET['docfolder_id']) && is_numeric($_GET['docfolder_id']))
                {
                    ploopi\module::init('doc');
                    doc_getvalidation();

                    include_once './modules/doc/class_docfolder.php';
                    $docfolder = new docfolder();

                    /**
                     * Même règle que pour un brouillon : validateurs du dossier parent (celui
                     * où le dossier attend sa publication) et gestionnaires de l'instance.
                     */
                    if ($docfolder->open((int) $_GET['docfolder_id'])
                        && doc_incontext($docfolder->fields)
                        && (ploopi\acl::isadmin() || ploopi\acl::isactionallowed(_DOC_ACTION_ADMIN) || in_array($docfolder->fields['id_folder'], $_SESSION['doc'][$_SESSION['ploopi']['moduleid']]['validation']['folders'])))
                    {
                        $docfolder->publish();

                        // On va chercher les abonnés
                        $arrSubscribers = $docfolder->getSubscribers(array(_DOC_ACTION_MODIFYFOLDER));

                        // on envoie le ticket de notification d'action sur l'objet
                        if (!empty($arrSubscribers)) ploopi\subscription::notify(_DOC_OBJECT_FOLDER, $docfolder->fields['id'], _DOC_ACTION_MODIFYFOLDER, doc_ticketname($docfolder->fields['name']), array_keys($arrSubscribers), 'Cet objet à été publié');
                    }
                }

                ploopi\output::redirect("admin.php?op=doc_browser&currentfolder={$currentfolder}");
            break;

            case 'doc_folderdelete':
                ploopi\module::init('doc');

                if (!empty($_GET['docfolder_id']) && is_numeric($_GET['docfolder_id']))
                {
                    include_once './modules/doc/class_docfolder.php';

                    $docfolder = new docfolder();
                    if ($docfolder->open((int) $_GET['docfolder_id']))
                    {

                        $currentfolder = $docfolder->fields['id_folder'];

                        if (!doc_folder_isreadonly($docfolder->fields, _DOC_ACTION_DELETEFOLDER) && ($docfolder->fields['nbelements'] == 0 || ploopi\acl::isadmin() || ploopi\acl::isactionallowed(_DOC_ACTION_ADMIN)))
                        {
                            // On va chercher les abonnés
                            $arrSubscribers = $docfolder->getSubscribers(array(_DOC_ACTION_DELETEFOLDER, _DOC_ACTION_MODIFYFOLDER));

                            // on envoie le ticket de notification d'action sur l'objet
                            if (!empty($arrSubscribers)) ploopi\subscription::notify(_DOC_OBJECT_FOLDER, $docfolder->fields['id'], _DOC_ACTION_DELETEFOLDER, doc_ticketname($docfolder->fields['name']), array_keys($arrSubscribers), 'Cet objet à été supprimé');

                            $docfolder->delete();
                            ploopi\user_action_log::record(_DOC_ACTION_DELETEFOLDER, $docfolder->fields['id']);
                        }
                    }

                    ploopi\output::redirect("admin.php?op=doc_browser&currentfolder={$currentfolder}");
                }
            break;

            case 'doc_foldersave':
                ploopi\module::init('doc');

                include_once './modules/doc/class_docfolder.php';

                // Contrôle de données (le dossier ne peut pas être son propre parent)
                if (isset($_POST['docfolder_id_folder']) && isset($_GET['docfolder_id']) && $_POST['docfolder_id_folder'] == $_GET['docfolder_id'])  ploopi\system::kill();


                // L'identifiant du dossier parent entre dans des requêtes (doc_countelements, validation) : entier, sans exception
                if (isset($_POST['docfolder_id_folder']))
                {
                    if (!is_numeric($_POST['docfolder_id_folder'])) ploopi\system::kill();
                    $currentfolder = (int) $_POST['docfolder_id_folder'];
                }
                // Dossier existant, parent non posté : son parent réel, pas le dossier annoncé par la requête
                elseif (!empty($_GET['docfolder_id']) && is_numeric($_GET['docfolder_id']))
                {
                    $docfolder = new docfolder();
                    if ($docfolder->open((int) $_GET['docfolder_id'])) $currentfolder = (int) $docfolder->fields['id_folder'];
                }

                /**
                 * Seuls les champs du formulaire sont repris.
                 * Le dossier parent est traité à part, après contrôle.
                 */
                $arrDocFolderValues = array();
                foreach (array('name', 'description') as $strChamp)
                {
                    if (isset($_POST["docfolder_{$strChamp}"]) && is_string($_POST["docfolder_{$strChamp}"])) $arrDocFolderValues[$strChamp] = $_POST["docfolder_{$strChamp}"];
                }
                if (isset($_POST['docfolder_foldertype']) && in_array($_POST['docfolder_foldertype'], array('private', 'shared', 'public'), true)) $arrDocFolderValues['foldertype'] = $_POST['docfolder_foldertype'];
                $arrDocFolderValues['readonly'] = empty($_POST['docfolder_readonly']) ? 0 : 1;
                $arrDocFolderValues['allow_feeds'] = empty($_POST['docfolder_allow_feeds']) ? 0 : 1;

                // Validateurs du dossier parent : le dossier attend-il leur accord ?
                $arrWorkflow = doc_getworkflow($currentfolder);
                $draft = $arrWorkflow['draft'];

                $docfolder = new docfolder();

                $parentfolder = new docfolder();
                $parentfolder->init_description();
                // Dossier parent inexistant : aucune écriture
                if ($currentfolder && !$parentfolder->open($currentfolder)) ploopi\system::kill();

                /**
                 * Modification dossier existant
                 */

                if (!empty($_GET['docfolder_id']) && is_numeric($_GET['docfolder_id']))
                {
                    // L'utilisateur peut il modifier ce dossier ?
                    if ($docfolder->open((int) $_GET['docfolder_id']) && !doc_folder_isreadonly($docfolder->fields, _DOC_ACTION_MODIFYFOLDER))
                    {
                        // L'utilisateur peut-il écrire dans ce dossier ? (si changement de dossier)
                        // Un dossier ne se range ni dans lui-même ni dans l'un de ses descendants
                        $booParentOk = !isset($_POST['docfolder_id_folder']) || $currentfolder == $docfolder->fields['id_folder']
                            || (!doc_folder_contentisreadonly($parentfolder->fields, _DOC_ACTION_ADDFOLDER)
                                && !in_array((string) $docfolder->fields['id'], explode(',', (string) $parentfolder->fields['parents']), true));

                        if ($booParentOk)
                        {
                            foreach ($arrDocFolderValues as $strChamp => $mixValeur) $docfolder->fields[$strChamp] = $mixValeur;
                            if (isset($_POST['docfolder_id_folder'])) $docfolder->fields['id_folder'] = $currentfolder;

                            if ($draft)
                            {
                                $docfolder->fields['published'] = 0;

                                doc_sendvalidation('dossier', $docfolder->fields['name'], $currentfolder, $arrWorkflow['users']);
                            }
                            else
                            {
                                if ($currentfolder)
                                {
                                    if ($parentfolder->fields['waiting_validation']>0) $docfolder->fields['waiting_validation'] = $parentfolder->fields['waiting_validation'];
                                    if (!$parentfolder->fields['published']) $docfolder->fields['waiting_validation'] = $parentfolder->fields['id'];
                                }
                            }

                            $currentfolder = $docfolder->save();

                            // On va chercher les abonnés
                            $arrSubscribers = $docfolder->getSubscribers(array(_DOC_ACTION_MODIFYFOLDER));

                            // on envoie le ticket de notification d'action sur l'objet
                            if (!empty($arrSubscribers)) ploopi\subscription::notify(_DOC_OBJECT_FOLDER, $docfolder->fields['id'], _DOC_ACTION_MODIFYFOLDER, doc_ticketname($docfolder->fields['name']), array_keys($arrSubscribers), 'Cet objet à été modifié');

                            // SHARES
                            ploopi\share::add(_DOC_OBJECT_FOLDER, $docfolder->fields['id'], -1, 'doc_share_folder');
                            doc_resetshare();

                            // WORKFLOW
                            // Même droit que pour le formulaire : validation::add() remplace la liste
                            if (ploopi\acl::isactionallowed(_DOC_ACTION_WORKFLOW_MANAGE)) ploopi\validation::add(_DOC_OBJECT_FOLDER, $docfolder->fields['id'], -1, 'doc_validation_folder');
                            doc_resetvalidation();

                            // LOG
                            ploopi\user_action_log::record(_DOC_ACTION_MODIFYFOLDER, $docfolder->fields['id']);
                        }
                    }
                }
                else // Nouveau dossier
                {
                    // L'utilisateur peut-il écrire dans ce dossier ? (si changement de dossier)
                    if (!doc_folder_contentisreadonly($parentfolder->fields, _DOC_ACTION_ADDFOLDER))
                    {
                        foreach ($arrDocFolderValues as $strChamp => $mixValeur) $docfolder->fields[$strChamp] = $mixValeur;

                        $docfolder->fields['id_folder'] = $currentfolder;
                        $docfolder->setuwm();

                        if ($draft)
                        {
                            $docfolder->fields['published'] = 0;

                            doc_sendvalidation('dossier', $docfolder->fields['name'], $currentfolder, $arrWorkflow['users']);
                        }
                        else
                        {
                            $parentfolder = new docfolder();
                            if ($parentfolder->open($currentfolder))
                            {
                                if ($parentfolder->fields['waiting_validation']>0) $docfolder->fields['waiting_validation'] = $parentfolder->fields['waiting_validation'];
                                if (!$parentfolder->fields['published']) $docfolder->fields['waiting_validation'] = $parentfolder->fields['id'];
                            }
                        }

                        $currentfolder = $docfolder->save();

                        // On va chercher les abonnés
                        $arrSubscribers = $docfolder->getSubscribers(array(_DOC_ACTION_ADDFOLDER, _DOC_ACTION_MODIFYFOLDER));

                        // on envoie le ticket de notification d'action sur l'objet
                        if (!empty($arrSubscribers)) ploopi\subscription::notify(_DOC_OBJECT_FOLDER, $docfolder->fields['id'], _DOC_ACTION_ADDFOLDER, doc_ticketname($docfolder->fields['name']), array_keys($arrSubscribers), 'Cet objet à été créé');

                        // SHARES
                        ploopi\share::add(_DOC_OBJECT_FOLDER, $docfolder->fields['id'], -1, 'doc_share_folder');
                        doc_resetshare();

                        // WORKFLOW
                        // Même droit que pour le formulaire : validation::add() remplace la liste
                        if (ploopi\acl::isactionallowed(_DOC_ACTION_WORKFLOW_MANAGE)) ploopi\validation::add(_DOC_OBJECT_FOLDER, $docfolder->fields['id'], -1, 'doc_validation_folder');
                        doc_resetvalidation();

                        // LOG
                        ploopi\user_action_log::record(_DOC_ACTION_ADDFOLDER, $docfolder->fields['id']);
                    }
                }

                ploopi\output::redirect("admin.php?op=doc_folderform&currentfolder={$currentfolder}");
            break;

            case 'doc_folderselect':
                ob_start();
                ploopi\module::init('doc');

                // Dossiers à exclure dans le choix (le dossier actuel)
                $arrExcludes = array();
                if (!empty($_GET['doc_excludes']) && is_numeric($_GET['doc_excludes'])) $arrExcludes = explode(',', $_GET['doc_excludes']);

                $currentfolder = isset($_GET['doc_id_folder']) && is_numeric($_GET['doc_id_folder']) ? (int) $_GET['doc_id_folder'] : 0;

                ?>
                <div style="padding:4px;height:350px;overflow:auto;">
                <?php
                // Récupération de la structure du treeview
                $arrTreeview = doc_gettreeview(doc_getfolders(), 'p_', $arrExcludes);
                echo ploopi\skin::get()->display_treeview($arrTreeview['list'], $arrTreeview['tree'], 'p_'.$currentfolder, 'p_-1');
                ?>
                </div>
                <?php
                $content = ob_get_contents();
                ob_end_clean();

                echo ploopi\skin::get()->create_popup('Choix d\'un dossier parent', $content, 'doc_popup_folderselect');
                ploopi\system::kill();
            break;
        }
    }

    /**
     * Autre opérations qui ne nécessite pas que l'on soit dans le module DOC
     */

    switch($ploopi_op)
    {
        case 'doc_getfiles':
            ploopi\module::init('doc', false, false, false);

            if (!empty($_GET['idfolder']) && is_numeric($_GET['idfolder']) && isset($_GET['filter']))
            {

                switch($_GET['filter'])
                {
                    case 'doc_selectimage':
                        $arrFilter = array('jpg', 'jpeg', 'gif', 'png', 'webp', 'bmp');
                    break;

                    case 'doc_selectflash':
                        $arrFilter = array('swf', 'flv');
                    break;

                    default:
                        $arrFilter = array();
                    break;
                }

                // on cherche les fichiers du dossier "idfolder"
                // en vérifiant au passage que le module est accessible et que le dossier est public

                $arrModules = ploopi\module::getid('doc', false);
                $arrFiles = array();
                $arrFolder = doc_folder_getrow($_GET['idfolder']);

                // Dossier publié d'un espace visible, comme le lien public de ses documents
                if (!empty($arrModules) && !empty($arrFolder) && in_array($arrFolder['id_module'], $arrModules) && doc_ispublicfolder($arrFolder))
                {
                    // exec requete + encodage JSON
                    ploopi\db::get()->query("
                        SELECT      doc.md5id,
                                    doc.name,
                                    doc.size

                        FROM        ploopi_mod_doc_file doc

                        WHERE       doc.id_folder = {$arrFolder['id']}

                        ORDER BY    doc.name
                    ");

                    while ($row = ploopi\db::get()->fetchrow())
                    {
                        switch($_GET['filter'])
                        {
                            case 'doc_selectimage':
                            case 'doc_selectflash':
                                $row['url'] = "index-quick.php?ploopi_op=doc_file_view&docfile_md5id={$row['md5id']}";
                                $row['urldecod'] = ploopi\str::urlrewrite($row['url'], doc_getrewriterules(), $row['name'], null, true);
                            break;

                            default:
                                $row['url'] = "index-quick.php?ploopi_op=doc_file_download&docfile_md5id={$row['md5id']}";
                            break;
                        }

                        if (empty($arrFilter) || in_array(ploopi\fs::file_getextension($row['name']),$arrFilter)) $arrFiles[] = $row;
                    }
                }

                ploopi\str::print_json($arrFiles);
            }

            ploopi\system::kill();
        break;

        case 'doc_selectfile':
        case 'doc_selectimage':
        case 'doc_selectflash':
            $template_body = ploopi\loader::get_template();

            // Fenêtre de choix de l'éditeur du socle (js/editor.js), paramètres reçus
            // (noms hérités de CKEditor 4) :
            // CKEditor (= editor)
            // CKEditorFuncNum : numéro rendu à ploopi.editor.picked()
            // langCode (= fr)

            ob_start();
            include_once './modules/doc/fck_explorer.php';
            $main_content = ob_get_contents();
            @ob_end_clean();

            $template_body->assign_vars(array(
                'TEMPLATE_PATH'         => $_SESSION['ploopi']['template_path'],
                'ADDITIONAL_JAVASCRIPT' => $ploopi_additional_javascript,
                'PAGE_CONTENT'          => $main_content
                )
            );

            $template_body->pparse('body');
            ploopi\system::kill();
        break;

        case 'doc_explorer':
            /**
             * L'explorateur lit le module courant de la session : l'opération n'a de sens
             * que depuis une instance de la GED.
             */
            if (!ploopi\acl::ismoduleallowed('doc')) ploopi\system::kill();

            ploopi\module::init('doc');

            include_once './modules/doc/class_docfolder.php';

            $docfolder_readonly_content = false;

            if (!empty($currentfolder))
            {
                /**
                 * Même garde que public.php : un dossier inexistant, d'une autre instance
                 * ou invisible de l'utilisateur ramène à la racine.
                 *
                 * $objFolder est le nom qu'attendent public_explorer.php et
                 * public_folder_actions.php (abonnements, annotations) : l'opération ne
                 * le définissait pas, et le bloc d'actions lisait un objet absent.
                 */
                $objFolder = new docfolder();
                if ($objFolder->open($currentfolder) && $objFolder->isEnabled()) $docfolder_readonly_content = doc_folder_contentisreadonly($objFolder->fields);
                else $currentfolder = 0;
            }

            include_once './modules/doc/public_explorer.php';
            ploopi\system::kill();
        break;
    }
}

/**
 * Autres opérations publiques (utilisateur non connecté, frontoffice)
 */

switch($ploopi_op)
{
    case 'doc_getthumbnail':
    case 'doc_image_get':

        if (isset($_GET['docfile_md5id']) && is_string($_GET['docfile_md5id']))
        {
            $intTimeCache = 2592000; // 30 jours

            $width = (!empty($_GET['width']) && is_numeric($_GET['width'])) ? (int) $_GET['width'] : 111;
            $height = (!empty($_GET['height']) && is_numeric($_GET['height'])) ? (int) $_GET['height'] : 90;

            ploopi\buffer::clean();

            ploopi\module::init('doc', false, false, false);

            // Dimensions bornées
            $width = min(max($width, 1), _DOC_THUMBNAIL_MAXSIZE);
            $height = min(max($height, 1), _DOC_THUMBNAIL_MAXSIZE);

            include_once './modules/doc/class_docfile.php';
            include_once './modules/doc/class_docfolder.php';

            /**
             * La vignette révèle le contenu du document : elle est soumise au même
             * contrôle de visibilité que son téléchargement (doc_file_isreadable), avant
             * la lecture du cache.
             */
            $objDoc = new docfile();
            if (!$objDoc->openmd5($_GET['docfile_md5id']) || !doc_file_isreadable($objDoc->fields)) ploopi\system::kill();

            // Une page de l'explorateur demande ses vignettes en parallèle : la session est
            // refermée dès le contrôle d'accès, pour qu'elles ne se suivent pas une à une
            ploopi\session::release();

            $objCache = new ploopi\cache(md5('doc_thumb_'.$objDoc->fields['md5id'].'_'.$objDoc->fields['version'].'_'.$width.'_'.$height), $intTimeCache); // Attribution d'un groupe spécifique pour le cache pour permettre un clean précis
            $objCache->set_groupe('module_doc_'.$_SESSION['ploopi']['workspaceid'].'_'.$_SESSION['ploopi']['moduleid']);

            if(!$objCache->start()) // si pas de cache on le crée
            {
                $objThumb = new ploopi\mimethumb($width, $height, 0, 'png', 'transparent');
                $objThumb->getThumbnail($objDoc->getfilepath(),$objDoc->fields['extension']);
                $objCache->end();
            }
            else
            {
                header("Content-Type: image/png");
            }
        }
        ploopi\system::kill();
    break;

    case 'doc_file_view':
    case 'doc_file_download':
        include_once './modules/doc/class_docfile.php';

        ploopi\module::init('doc', false, false, false);

        $docfile = new docfile();
        $docfolder = new docfolder();

        /**
         * doc_ispublicfolder() ajoute au contrôle de foldertype le cloisonnement par
         * espace qu'appliquent block.php et class_docapi.php. Sans lui, un document
         * d'un dossier public d'un espace étranger était téléchargeable.
         */
        if (!empty($_GET['docfile_md5id']) && $docfile->openmd5($_GET['docfile_md5id']) && $docfolder->open($docfile->fields['id_folder']) && doc_ispublicfolder($docfolder->fields) && file_exists($docfile->getfilepath()))
        {
            ploopi\fs::downloadfile($docfile->getfilepath(),$docfile->fields['name'], false, $ploopi_op == 'doc_file_download');
        }

        ploopi\system::kill();
    break;
}

// Point d'entrée vers le webservice
if ($ploopi_op == 'doc_webservice') {
    include_once './modules/doc/webservice.php';
    ploopi\system::kill();
}
?>
