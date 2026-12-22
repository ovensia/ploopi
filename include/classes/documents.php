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
 * Gestion d'un bloc de documents associé à un enregistrement d'un objet.
 * Permet notamment de gérer des pièces jointes à n'importe quel objet de ploopi.
 *
 * @package ploopi
 * @subpackage document
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

abstract class documents {

    /**
     * Renvoie l'identifiant d'un bloc de documents pour un enregistrement d'un objet
     *
     * @param int $id_object identifiant de l'objet
     * @param string $id_record identifiant de l'enregistrement
     * @param int $id_module identifiant du module
     * @return string identifiant du bloc de documents
     *
     * @see md5
     */

    public static function getid($id_object, $id_record, $id_module = -1)
    {
        if ($id_module == -1) $id_module = $_SESSION['ploopi']['moduleid'];

        return md5("{$id_module}_{$id_object}_".addslashes((string) $id_record));
    }

    /**
     * Indique si un fichier ou un dossier de la GED appartient au contexte GED ouvert $documents_id
     * (même triplet id_module / id_object / id_record).
     *
     * Les opérations "documents_*" reçoivent un contexte et un md5id : l'objet désigné doit
     * appartenir à ce contexte.
     *
     * @param object $objRecord fichier (documentsfile) ou dossier (documentsfolder) ouvert
     * @param string $documents_id identifiant du contexte GED
     * @return boolean true si l'enregistrement appartient au contexte
     */

    public static function incontext($objRecord, $documents_id)
    {
        if (!isset($_SESSION['documents'][$documents_id]) || empty($objRecord->fields['id'])) return false;

        $arrContexte = $_SESSION['documents'][$documents_id];
        foreach(array('id_module', 'id_object', 'id_record') as $strChamp)
        {
            if (!isset($objRecord->fields[$strChamp]) || (string) $objRecord->fields[$strChamp] !== (string) $arrContexte[$strChamp]) return false;
        }

        return true;
    }

    /**
     * Indique si le contexte GED ouvert par le module accorde un droit.
     *
     * Les droits passés à self::insert() valent pour les boutons et pour les opérations
     * "documents_*", qui les relisent.
     *
     * @param string $documents_id identifiant du contexte GED
     * @param string $strRight DOCUMENT_CREATE, DOCUMENT_MODIFY, DOCUMENT_DELETE, FOLDER_CREATE, FOLDER_MODIFY ou FOLDER_DELETE
     * @return boolean true si le contexte existe et accorde ce droit
     */

    public static function isrightallowed($documents_id, $strRight)
    {
        return is_string($documents_id) && !empty($_SESSION['documents'][$documents_id]['rights'][$strRight]);
    }

    /**
     * Indique si l'utilisateur courant a le droit d'accéder à un fichier ou à un dossier de la GED.
     *
     * Les opérations "documents_*" désignent un fichier ou un dossier par son identifiant MD5.
     * Cet identifiant est dérivé de (timestp_create, id) : ce n'est pas un secret, il est
     * énumérable. Il ne peut donc pas tenir lieu de contrôle d'accès.
     *
     * Deux sources d'autorisation sont acceptées :
     *
     * 1. Un contexte GED ouvert par un module durant la session. Le module a contrôlé les droits
     *    de l'utilisateur sur l'enregistrement porteur au moment de l'appel à self::insert().
     * 2. À défaut, l'utilisateur doit disposer de l'instance de module propriétaire du document
     *    dans l'espace de travail propriétaire.
     *
     * @param object $objRecord fichier (documentsfile) ou dossier (documentsfolder) ouvert
     * @return boolean true si l'utilisateur courant peut accéder à cet enregistrement
     *
     * @copyright Ovensia
     * @license GNU General Public License (GPL)
     * @author Ovensia
     *
     * @see self::insert
     */

    public static function isallowed($objRecord)
    {
        // Enregistrement non ouvert (open/openmd5 en échec)
        if (empty($objRecord) || empty($objRecord->fields) || !isset($objRecord->fields['id_module'])) return false;

        $intModuleId    = $objRecord->fields['id_module'];
        $intWorkspaceId = isset($objRecord->fields['id_workspace']) ? $objRecord->fields['id_workspace'] : 0;

        /**
         * 1. Contexte GED ouvert par un module durant la session.
         * La clé du contexte peut porter un suffixe (paramètre UNIQID) : on compare donc le
         * triplet porteur plutôt que la clé.
         */
        if (!empty($_SESSION['documents']) && is_array($_SESSION['documents']))
        {
            foreach($_SESSION['documents'] as $arrContext)
            {
                if (!is_array($arrContext) || !isset($arrContext['id_module'])) continue;

                if ($arrContext['id_module'] == $intModuleId
                    && $arrContext['id_object'] == $objRecord->fields['id_object']
                    && (string)$arrContext['id_record'] === (string)$objRecord->fields['id_record']) return true;
            }
        }

        /**
         * 2. À défaut : l'utilisateur doit être membre de l'espace propriétaire.
         * $_SESSION['ploopi']['workspaces'] contient aussi les espaces du domaine auxquels il
         * n'est pas rattaché : seuls les siens ont un niveau (« adminlevel », @see loader::start).
         * Un espace qui n'est servi qu'en frontoffice n'y a jamais de niveau : le rattachement est
         * alors relu en base.
         */
        if (empty($intWorkspaceId) || !isset($_SESSION['ploopi']['workspaces'][$intWorkspaceId])) return false;
        if (empty($_SESSION['ploopi']['workspaces'][$intWorkspaceId]['adminlevel']))
        {
            $objUser = new user();
            if (empty($_SESSION['ploopi']['userid']) || !$objUser->open((int) $_SESSION['ploopi']['userid']) || !isset($objUser->getworkspaces(true)[$intWorkspaceId])) return false;
        }

        // Administrateur système de l'espace propriétaire
        if (acl::isadmin($intWorkspaceId)) return true;

        /**
         * Le module "system" est le module natif : il n'est jamais rattaché à un espace par
         * ploopi_module_workspace (@see workspace::getmodules) et n'apparaît donc dans la
         * liste des modules d'aucun espace, alors qu'il est implicitement présent dans tous.
         * C'est lui qui porte les documents de profil utilisateur (_SYSTEM_OBJECT_USER).
         */
        if (defined('_PLOOPI_MODULE_SYSTEM') && $intModuleId == _PLOOPI_MODULE_SYSTEM)
        {
            /**
             * Documents d'un profil utilisateur (_SYSTEM_OBJECT_USER, id_record = titulaire) :
             * au titulaire et aux gestionnaires de l'espace, qui administrent la fiche. Ils
             * étaient ouverts à tout membre de l'espace.
             */
            $intObjetUser = defined('_SYSTEM_OBJECT_USER') ? _SYSTEM_OBJECT_USER : 3;
            if (isset($objRecord->fields['id_object']) && $objRecord->fields['id_object'] == $intObjetUser)
            {
                return (isset($_SESSION['ploopi']['userid']) && (string)$objRecord->fields['id_record'] === (string)$_SESSION['ploopi']['userid'])
                    || acl::ismanager($intWorkspaceId);
            }

            return true;
        }

        /**
         * Instance de module accessible à l'utilisateur.
         * On balaie tous ses espaces et non le seul espace propriétaire : un module partagé
         * ou hérité est rattaché à l'espace parent, alors que les documents qu'il produit
         * portent l'espace courant (@see data_object::setuwm, workspace::getsharedmodules).
         * L'appartenance à l'espace propriétaire, exigée ci-dessus, reste la borne.
         */
        if (empty($intModuleId)) return false;

        foreach($_SESSION['ploopi']['workspaces'] as $arrWorkspace)
        {
            if (!empty($arrWorkspace['modules']) && in_array($intModuleId, $arrWorkspace['modules'])) return true;
        }

        return false;
    }

    /**
     * Retourne le code d'appel javascript du popup de création de fichier
     *
     * @param int $id_object identifiant de l'objet
     * @param string $id_record identifiant de l'enregistrement
     * @param array $rights tableau définissant les droits 'DOCUMENT_CREATE':boolean, 'DOCUMENT_MODIFY':boolean, 'DOCUMENT_DELETE':boolean, 'FOLDER_CREATE':boolean, 'FOLDER_MODIFY':boolean, 'FOLDER_DELETE': boolean, 'SEARCH': boolean
     * @param array $default_folders tableau définissant les sous-dossiers par défaut à créer
     * @param array $params tableau définissant les paramètres du bloc 'ROOT_NAME':string, 'ATTACHEMENT':boolean, 'FIELDS':array
     * @param int $width largeur du popup
     * @param int $id_user identifiant de l'utilisateur
     * @param int $id_workspace identifiant de l'espace
     * @param int $id_module identifiant du module
     *
     * @return string code d'appel javascript
     */

    public static function getopenfilejs($id_object, $id_record, $rights = array(), $default_folders = array(), $params = array(), $width = 600, $id_user = -1, $id_workspace = -1, $id_module = -1)
    {
        // Important : il faut définir un mode de fonctionnement et une cible dans le paramètre $params
        // Mode : tofield / tocallback
        // Target : champ de destination (tofield) ou fonction de callback tocallback)

        // Instanciation de la ged
        $documents_id = self::insert($id_object, $id_record, $rights, $default_folders, $params, false, $id_user, $id_workspace, $id_module);

        $query = crypt::queryencode("ploopi_op=documents_openfile&currentfolder={$_SESSION['documents'][$documents_id]['currentfolder']}&documents_id={$documents_id}&selectfile");

        return "ploopi.documents.openfile('{$query}', event)";
    }

    /**
     * Retourne le code d'appel javascript du popup de sélection de fichier
     *
     * @param int $id_object identifiant de l'objet
     * @param string $id_record identifiant de l'enregistrement
     * @param array $rights tableau définissant les droits 'DOCUMENT_CREATE':boolean, 'DOCUMENT_MODIFY':boolean, 'DOCUMENT_DELETE':boolean, 'FOLDER_CREATE':boolean, 'FOLDER_MODIFY':boolean, 'FOLDER_DELETE': boolean, 'SEARCH': boolean
     * @param array $default_folders tableau définissant les sous-dossiers par défaut à créer
     * @param array $params tableau définissant les paramètres du bloc 'ROOT_NAME':string, 'ATTACHEMENT':boolean, 'FIELDS':array
     * @param int $width largeur du popup
     * @param int $id_user identifiant de l'utilisateur
     * @param int $id_workspace identifiant de l'espace
     * @param int $id_module identifiant du module
     *
     * @return string code d'appel javascript
     */

    public static function getselectfilejs($id_object, $id_record, $rights = array(), $default_folders = array(), $params = array(), $width = 600, $id_user = -1, $id_workspace = -1, $id_module = -1)
    {
        // Important : il faut définir un mode de fonctionnement et une cible dans le paramètre $params
        // Mode : tofield / tocallback
        // Target : champ de destination (tofield) ou fonction de callback tocallback)

        // Instanciation de la ged
        $documents_id = self::insert($id_object, $id_record, $rights, $default_folders, $params, false, $id_user, $id_workspace, $id_module);

        $query = crypt::queryencode("ploopi_op=documents_selectfile&documents_id={$documents_id}");

        return "ploopi.documents.selectfile('{$query}', event, {$width})";
    }


    /**
     * Insère un bloc de documents pour un enregistrement d'un objet
     *
     * @param int $id_object identifiant de l'objet
     * @param string $id_record identifiant de l'enregistrement
     * @param array $rights tableau définissant les droits 'DOCUMENT_CREATE':boolean, 'DOCUMENT_MODIFY':boolean, 'DOCUMENT_DELETE':boolean, 'FOLDER_CREATE':boolean, 'FOLDER_MODIFY':boolean, 'FOLDER_DELETE': boolean, 'SEARCH': boolean
     * @param array $default_folders tableau définissant les sous-dossiers par défaut à créer
     * @param array $params tableau définissant les paramètres du bloc 'ROOT_NAME':string, 'ATTACHEMENT':boolean, 'FIELDS':array
     * @param bool $load_doc true si on souhaite afficher directement les documents
     * @param int $id_user identifiant de l'utilisateur
     * @param int $id_workspace identifiant de l'espace
     * @param int $id_module identifiant du module
     *
     * @return string identifiant de l'instance
     */

    public static function insert($id_object, $id_record, $rights = array(), $default_folders = array(), $params = array(), $load_doc = true, $id_user = -1, $id_workspace = -1, $id_module = -1)
    {
        $db = db::get();

        if ($id_user == -1) $id_user = $_SESSION['ploopi']['userid'];
        if ($id_workspace == -1) $id_workspace = $_SESSION['ploopi']['workspaceid'];
        if ($id_module == -1) $id_module = $_SESSION['ploopi']['moduleid'];

        // generate documents id
        $documents_id = self::getid($id_object, $id_record, $id_module).(isset($params['UNIQID']) ? $params['UNIQID'] : '');

        // permet de mettre des droits par défaut si le paramètre est incomplet
        $rights =
            array_merge(
                array(
                    'DOCUMENT_CREATE' => true,
                    'DOCUMENT_MODIFY' => true,
                    'DOCUMENT_DELETE' => true,
                    'FOLDER_CREATE' => true,
                    'FOLDER_MODIFY' => true,
                    'FOLDER_DELETE' => true,
                    'SEARCH' => true
                ),
                (is_array($rights)) ? $rights : array()
            );

        if (empty($params['ROOT_NAME'])) $params['ROOT_NAME'] = 'Racine';
        if (empty($params['ATTACHEMENT'])) $params['ATTACHEMENT'] = true;
        if (empty($params['FIELDS'])) $params['FIELDS'] = array();
        if (empty($params['FIELDS_SIZE'])) $params['FIELDS_SIZE'] = array();
        if (empty($params['CALLBACK_FUNC'])) $params['CALLBACK_FUNC'] = null;
        if (empty($params['CALLBACK_INC'])) $params['CALLBACK_INC'] = null;
        if (empty($params['DEFAULT_FOLDER'])) $params['DEFAULT_FOLDER'] = '';
        if (empty($params['LIMIT'])) $params['LIMIT'] = 0;
        if (empty($params['MODE'])) $params['MODE'] = '';
        if (empty($params['TARGET'])) $params['TARGET'] = '';

        // permet de modifier le champ sur lequel va s'effectuer le tri du tableau
        if (empty($params['ORDER_BY'])) $params['ORDER_BY'] = 'name';

        // permet de modifier l'ordre de tri du tableau (croissant/décroissant)
        if (empty($params['SORT'])) $params['SORT'] = 'ASC';

        // hauteur fixe de la fenêtre
        if (empty($params['HEIGHT'])) $params['HEIGHT'] = 0;

        // permet de paramétrer le libellé et l'icone des boutons de la mini-ged
        if (empty($params['ROOT_PLACE'])) $params['ROOT_PLACE'] = 'Aller au Dossier Racine';
        if (empty($params['ROOT_PLACE_IMG'])) $params['ROOT_PLACE_IMG'] = $_SESSION['ploopi']['template_path'] . '/img/documents/ico_home.png';
        if (empty($params['NEW_FOLDER'])) $params['NEW_FOLDER'] = 'Créer un nouveau Dossier';
        if (empty($params['NEW_FOLDER_IMG'])) $params['NEW_FOLDER_IMG'] = $_SESSION['ploopi']['template_path'] . '/img/documents/ico_newfolder.png';
        if (empty($params['NEW_FILE'])) $params['NEW_FILE'] = 'Ajouter un Fichier';
        if (empty($params['NEW_FILE_IMG'])) $params['NEW_FILE_IMG'] = $_SESSION['ploopi']['template_path'] . '/img/documents/ico_newfile.png';
        if (empty($params['NEW_FILES'])) $params['NEW_FILES'] = 'Ajouter plusieurs Fichiers';
        if (empty($params['NEW_FILES_IMG'])) $params['NEW_FILES_IMG'] = $_SESSION['ploopi']['template_path'] . '/img/documents/ico_newfiles.png';

        session::set(array('documents', $documents_id), array (
            'id_object'     => $id_object,
            'id_record'     => $id_record,
            'id_user'       => $id_user,
            'id_workspace'  => $id_workspace,
            'id_module'     => $id_module,
            'documents_id'  => $documents_id,
            'root_name'     => $params['ROOT_NAME'],
            'attachement'   => $params['ATTACHEMENT'],
            'fields'        => $params['FIELDS'],
            'fields_size'   => $params['FIELDS_SIZE'],
            'callback_func' => $params['CALLBACK_FUNC'], // Fonction de callback php appelée suite à l'ajout d'un fichier/dossier
            'callback_inc'  => $params['CALLBACK_INC'], // Inclusion nécessaire au callback php
            'default_folder'=> $params['DEFAULT_FOLDER'],
            'order_by'      => $params['ORDER_BY'],
            'sort'          => $params['SORT'],
            'rights'        => $rights,
            'limit'         => $params['LIMIT'],
            'height'        => $params['HEIGHT'],
            'root_place'    => $params['ROOT_PLACE'],
            'root_place_img'=> $params['ROOT_PLACE_IMG'],
            'new_folder'    => $params['NEW_FOLDER'],
            'new_folder_img'=> $params['NEW_FOLDER_IMG'],
            'new_file'      => $params['NEW_FILE'],
            'new_file_img'  => $params['NEW_FILE_IMG'],
            'new_files'     => $params['NEW_FILES'],
            'new_files_img' => $params['NEW_FILES_IMG'],
            // Pour le sélecteur de fichier
            'mode'          => $params['MODE'], // peut valoir 'selectfile'
            'target'        => $params['TARGET'], // id de champ ou fonction de callback
        ));

        // on va chercher la racine
        // Contexte passé par le code du module : typé quand même
        $strContexte = 'id_object = '.((int) $id_object).' AND id_module = '.((int) $id_module).' AND id_record = \''.$db->addslashes((string) $id_record).'\'';
        $db->query("SELECT md5id, id FROM ploopi_documents_folder WHERE id_folder = 0 AND {$strContexte}");

        if ($row = $db->fetchrow()) {
            $currentfolder = $row['md5id'];
            $id = $row['id'];
            $documentsfolder = new documentsfolder();
            $documentsfolder->open($id);
        }
        else // racine inexistante, il faut la créer
        {
            $documentsfolder = new documentsfolder();
            $documentsfolder->fields['name'] = $params['ROOT_NAME'];
            $documentsfolder->fields['id_folder'] = 0;
            $documentsfolder->fields['id_object'] = $_SESSION['documents'][$documents_id]['id_object'];
            $documentsfolder->fields['id_record'] = $_SESSION['documents'][$documents_id]['id_record'];
            $documentsfolder->fields['id_module'] = $_SESSION['documents'][$documents_id]['id_module'];
            $documentsfolder->fields['id_user'] = $_SESSION['documents'][$documents_id]['id_user'];
            $documentsfolder->fields['id_workspace'] = $_SESSION['documents'][$documents_id]['id_workspace'];
            $id =  $documentsfolder->save();
            $currentfolder = $documentsfolder->fields['md5id'];
        }

        if (is_array($default_folders))
        {
            // on vérifie si les sous-dossiers ont déjà été créés.
            $rs = $db->query("
                SELECT  name
                FROM    ploopi_documents_folder
                WHERE   id_folder = ".((int) $id)."
                AND     {$strContexte}
                AND     system = 1
            ");

            $folders = $db->getarray($rs, true);

            foreach ($default_folders as $foldername)
            {
                if (!isset($folders[$foldername])) {
                    $documentsfolder = new documentsfolder();
                    $documentsfolder->fields['id_folder'] = $id;
                    $documentsfolder->fields['id_object'] = $_SESSION['documents'][$documents_id]['id_object'];
                    $documentsfolder->fields['id_record'] = $_SESSION['documents'][$documents_id]['id_record'];
                    $documentsfolder->fields['id_module'] = $_SESSION['documents'][$documents_id]['id_module'];
                    $documentsfolder->fields['id_user'] = $_SESSION['documents'][$documents_id]['id_user'];
                    $documentsfolder->fields['id_workspace'] = $_SESSION['documents'][$documents_id]['id_workspace'];
                    $documentsfolder->fields['name'] = $foldername;
                    $documentsfolder->fields['system'] = 1;
                    $documentsfolder->save();
                }
            }
        }

        session::set(array('documents', $documents_id, 'currentfolder'), $currentfolder);

        if ($load_doc)
        {
            ?>
            <div id="ploopidocuments_<?php echo $documents_id; ?>">
                <?php self::browser($currentfolder, $documents_id); ?>
            </div>
            <?php
        }

        return $documents_id;
    }

    /**
     * Renvoie le dossier de stockage des documents
     *
     * @param boolean indique si le dossier doit être créé
     * @return string chemin physique relatif du dossier de stockage
     */

    public static function getpath($createpath = false)
    {
        $path = _PLOOPI_PATHDATA._PLOOPI_SEP."documents";

        if ($createpath)
        {
            // test for existing _PLOOPI_PATHDATA path
            if (!is_dir(_PLOOPI_PATHDATA)) mkdir(_PLOOPI_PATHDATA);

            if ($path != '' && !is_dir($path)) mkdir($path);
        }

        return($path);
    }

    /**
     * Renvoie le nombre d'éléments d'un dossier
     *
     * @param int $id_folder identifiant du dossier
     * @return int nombre d'élément du dossier
     */

    public static function countelements($id_folder)
    {
        $db = db::get();

        $id_folder = (int) $id_folder;
        $c = 0;

        $db->query("SELECT count(id) as c FROM ploopi_documents_folder WHERE id_folder = {$id_folder}");
        if ($row = $db->fetchrow()) $c += $row['c'];

        $db->query("SELECT count(id) as c FROM ploopi_documents_file WHERE id_folder = {$id_folder}");
        if ($row = $db->fetchrow()) $c += $row['c'];

        return($c);
    }

    /**
     * Renvoie un tableau de fichiers attachés à enregistrement d'un objet
     *
     * @param int $id_object identifiant de l'objet
     * @param string $id_record identifiant de l'enregistrement
     * @param int $id_folder identifiant du sous-dossier (optionnel)
     * @param int $id_workspace identifiant de l'espace de travail (optionnel)
     * @param int $id_module identifiant du module (optionnel)
     * @return array tableau contenant le nom des fichiers
     */

    public static function getfiles($id_object, $id_record, $id_folder = 0, $id_module = -1)
    {
        $db = db::get();

        if ($id_module == -1) $id_module = $_SESSION['ploopi']['moduleid'];

        $id_module = (int) $id_module;
        $id_object = (int) $id_object;
        $id_folder = (int) $id_folder;
        $id_record = $db->addslashes((string) $id_record);

        $files = array();

        if ($id_folder == 0) $db->query("SELECT * FROM ploopi_documents_file WHERE id_module = {$id_module} AND id_object = '{$id_object}' AND id_record = '{$id_record}' ORDER BY name");
        else $db->query("SELECT * FROM ploopi_documents_file WHERE id_module = {$id_module} AND id_object = '{$id_object}' AND id_record = '{$id_record}' and id_folder = {$id_folder} ORDER BY name");
        while ($row = $db->fetchrow()) $files[] = $row;

        return($files);
    }

    /**
     * Renvoie un tableau de dossiers attachés à un enregistrement d'un objet
     *
     * @param int $id_object identifiant de l'objet
     * @param string $id_record identifiant de l'enregistrement
     * @param int $id_workspace identifiant de l'espace de travail (optionnel)
     * @param int $id_module identifiant du module (optionnel)
     * @return array tableau contenant le nom des dossiers
     */

    public static function getfolders($id_object, $id_record, $id_module = -1)
    {
        $db = db::get();

        if ($id_module == -1) $id_module = $_SESSION['ploopi']['moduleid'];

        $id_module = (int) $id_module;
        $id_object = (int) $id_object;
        $id_record = $db->addslashes((string) $id_record);

        $folders = array();

        $db->query("SELECT * FROM ploopi_documents_folder WHERE id_module = {$id_module} AND id_object = '{$id_object}' AND id_record = '{$id_record}' ORDER BY parents, name");

        while ($row = $db->fetchrow()) $folders[$row['id_folder']][] = $row;

        return($folders);
    }

    /**
     * Renvoie un tableau de dossiers attachés à un enregistrement d'un objet (liste récursive)
     *
     * @param int $id_object identifiant de l'objet
     * @param string $id_record identifiant de l'enregistrement
     * @param int $id_workspace identifiant de l'espace de travail (optionnel)
     * @param int $id_module identifiant du module (optionnel)
     * @return array tableau contenant le nom des dossiers
     */

    public static function listfolders($id_object, $id_record, $id_module = -1)
    {
        $arrFolders = self::getfolders($id_object, $id_record, $id_module);
        return self::_listfolders_rec($arrFolders);
    }

    /**
     * Dépendance "privée" de "documents::listfolders"
     */

    private static function _listfolders_rec($arrFolders, $key = 0)
    {
        $arrFoldersRec = array();

        if (isset($arrFolders[$key])) {
            foreach($arrFolders[$key] as $row) {
                $arrFoldersRec[] = $row;
                $arrFoldersRec = array_merge($arrFoldersRec, self::_listfolders_rec($arrFolders, $row['id']));
            }
        }

        return $arrFoldersRec;
    }

    /**
     * Sauvegarde un fichier dans un dossier attaché à un enregistrement d'un objet
     *
     * @param int $id_object identifiant de l'objet
     * @param string $id_record identifiant de l'enregistrement
     * @param string $file chemin du fichier
     * @param string $filename nom du fichier
     * @param int $id_folder identifiant du dossier
     * @param string $label libellé du fichier (optionnel)
     * @param string $description description du fichier (optionnel)
     * @param string $ref référence du fichier (optionnel)
     * @param int $id_user identifiant du l'utilisateur (optionnel)
     * @param int $id_workspace identifiant de l'espace de travail (optionnel)
     * @param int $id_module identifiant du module (optionnel)
     *
     * @copyright Ovensia
     */

    public static function savefile($id_object, $id_record, $file, $filename, $id_folder, $label = '', $description = '', $ref = '', $id_user = null, $id_workspace = null, $id_module = null)
    {
        if (file_exists($file))
        {
            $documentsfile = new documentsfile();

            if (empty($id_user)) $id_user = $_SESSION['ploopi']['userid'];
            if (empty($id_workspace)) $id_workspace = $_SESSION['ploopi']['workspaceid'];
            if (empty($id_module)) $id_module = $_SESSION['ploopi']['moduleid'];

            $documentsfile->fields['id_object'] = $id_object;
            $documentsfile->fields['id_record'] = $id_record;

            $documentsfile->fields['name'] = $filename;
            $documentsfile->fields['size'] = filesize($file);
            $documentsfile->fields['extension'] = fs::file_getextension($filename);
            $documentsfile->fields['label'] = $label;
            $documentsfile->fields['description'] = $description;
            $documentsfile->fields['ref'] = $ref;

            $documentsfile->fields['timestp_file'] = date::createtimestamp();
            $documentsfile->fields['timestp_create'] = $documentsfile->fields['timestp_file'];
            $documentsfile->fields['timestp_modify'] = $documentsfile->fields['timestp_file'];

            $documentsfile->fields['id_user'] = $id_user;
            $documentsfile->fields['id_workspace'] = $id_workspace;
            $documentsfile->fields['id_module'] = $id_module;

            $documentsfile->fields['id_folder'] = $id_folder;

            $documentsfile->fields['id_user_modify'] = $documentsfile->fields['id_user'];

            if(_PLOOPI_S3_ACTIVATED){
                $documentsfile->fields['s3_bucket'] = _PLOOPI_S3_BUCKET;
            }

            $documentsfile->setfile($file);

            return $documentsfile->save() ? null : $documentsfile->fields['id'];
        }
        else return false;
    }

    /**
     * Sauvegarde un dossier attaché à un enregistrement d'un objet
     *
     * @param int $id_object identifiant de l'objet
     * @param string $id_record identifiant de l'enregistrement
     * @param string $name nom du dossier
     * @param int $id_folder identifiant du dossier
     * @param string $label libellé du fichier (optionnel)
     * @param string $description description du fichier (optionnel)
     * @param bool $system 1 si c'est un dossier "système" (optionnel)
     * @param int $id_user identifiant du l'utilisateur (optionnel)
     * @param int $id_workspace identifiant de l'espace de travail (optionnel)
     * @param int $id_module identifiant du module (optionnel)
     *
     * @copyright Ovensia
     */

    public static function savefolder($id_object, $id_record, $name, $id_folder, $description = '', $system = 0, $id_user = null, $id_workspace = null, $id_module = null)
    {
        $documentsfolder = new documentsfolder();

        if (empty($id_user)) $id_user = $_SESSION['ploopi']['userid'];
        if (empty($id_workspace)) $id_workspace = $_SESSION['ploopi']['workspaceid'];
        if (empty($id_module)) $id_module = $_SESSION['ploopi']['moduleid'];

        $documentsfolder->fields['id_object'] = $id_object;
        $documentsfolder->fields['id_record'] = $id_record;

        $documentsfolder->fields['name'] = $name;
        $documentsfolder->fields['description'] = $description;
        $documentsfolder->fields['system'] = $system;

        $documentsfolder->fields['timestp_create'] = date::createtimestamp();
        $documentsfolder->fields['timestp_modify'] = $documentsfolder->fields['timestp_create'];

        $documentsfolder->fields['id_user'] = $id_user;
        $documentsfolder->fields['id_workspace'] = $id_workspace;
        $documentsfolder->fields['id_module'] = $id_module;

        $documentsfolder->fields['id_folder'] = $id_folder;

        $documentsfolder->fields['id_user_modify'] = $documentsfolder->fields['id_user'];

        return $documentsfolder->save();
    }

    /**
     * Affiche l'explorateur de documents
     *
     * @param int $currentfolder identifiant du dossier parcouru
     */

    public static function browser($currentfolder, $documents_id)
    {
        // Vérification paramètres
        if (!isset($_SESSION['documents'][$documents_id])) return;

        // Dossier affiché : celui demandé s'il appartient au contexte, sinon la racine du contexte
        $documentsfolder = new documentsfolder();
        if (empty($currentfolder) || !$documentsfolder->openmd5($currentfolder) || !self::incontext($documentsfolder, $documents_id))
        {
            $currentfolder = $_SESSION['documents'][$documents_id]['currentfolder'];
            if (empty($currentfolder) || !$documentsfolder->openmd5($currentfolder)) return;
        }

        $db = db::get();
        $skin = skin::get();

        /**
         * Attributs d'une action du navigateur (data-ploopi-documents), lue par délégation
         * dans js/documents.js : aucun gestionnaire en ligne (CSP stricte, § 3.32)
         */
        $funcAction = function($strAction, $arrData = array()) {
            $strAttrs = ' data-ploopi-documents="'.str::htmlentities($strAction).'"';
            foreach($arrData as $strCle => $strValeur) $strAttrs .= ' data-'.$strCle.'="'.str::htmlentities((string) $strValeur).'"';
            return $strAttrs;
        };
        ?>
        <div class="documents_browser">

            <div class="documents_path">
                <div style="float:right;padding:0;">
                    <?php
                    if ($_SESSION['documents'][$documents_id]['rights']['FOLDER_CREATE'])
                    {
                        ?><button type="button" title="<?php echo $_SESSION['documents'][$documents_id]['new_folder']; ?>" class="icon invert icon_foldernew"<?php echo $funcAction('openfolder', array('query' => crypt::queryencode("ploopi_op=documents_openfolder&currentfolder={$currentfolder}&documents_id={$documents_id}&documentsfolder_id="))); ?>>Nouveau dossier</button><?php
                    }
                    if ($_SESSION['documents'][$documents_id]['rights']['DOCUMENT_CREATE'])
                    {
                        ?><button type="button" title="<?php echo $_SESSION['documents'][$documents_id]['new_file']; ?>" class="icon invert icon_filenew"<?php echo $funcAction('openfile', array('query' => crypt::queryencode("ploopi_op=documents_openfile&currentfolder={$currentfolder}&documents_id={$documents_id}&documentsfile_id="))); ?>>Nouveau fichier</button><?php
                    }
                    ?>

                </div>

                <div>Emplacement :</div>
                <?php
                if (!empty($documentsfolder->fields['id']))
                {
                    $strFolderParents = implode(',', system::parentids($documentsfolder->fields['parents']));
                    $db->query("SELECT id, md5id, name, id_folder FROM ploopi_documents_folder WHERE id in (".($strFolderParents !== '' ? $strFolderParents.',' : '').(int) $documentsfolder->fields['id'].") ORDER by id");

                    while ($row = $db->fetchrow())
                    {
                        // change root name
                        $foldername = (!$row['id_folder']) ? $_SESSION['documents'][$documents_id]['root_name'] : $row['name'];
                        ?>
                        <button type="button" class="icon invert icon_folder<?php if ($currentfolder == $row['md5id']) echo ' selected'; ?>"<?php echo $funcAction('browser', array('query' => crypt::queryencode("ploopi_op=documents_browser&currentfolder={$row['md5id']}&documents_id={$documents_id}&mode={$_SESSION['documents'][$documents_id]['mode']}"), 'documents-id' => $_SESSION['documents'][$documents_id]['documents_id'])); ?>><?php echo str::htmlentities($foldername); ?></button>
                        <?php
                    }
                }
                ?>
            </div>
            <?php

            $documents_columns = array();

            $documents_columns['auto']['name'] =
                array(
                    'label' => 'Nom',
                    'options' => array('sort' => true)
                );

            if (empty($_SESSION['documents'][$documents_id]['fields']) || in_array('type', $_SESSION['documents'][$documents_id]['fields']))
            {
                $documents_columns['right']['type'] =
                    array(
                        'label' => 'Type',
                        'width' => empty($_SESSION['documents'][$documents_id]['fields_size']['type']) ? 65 : $_SESSION['documents'][$documents_id]['fields_size']['type'],
                        'options' => array('sort' => true)
                    );
            }

            if (empty($_SESSION['documents'][$documents_id]['fields']) || in_array('timestp_modify', $_SESSION['documents'][$documents_id]['fields']))
            {
                $documents_columns['right']['timestp_modify'] =
                    array(
                        'label' => 'Date Modif',
                        'width' => empty($_SESSION['documents'][$documents_id]['fields_size']['timestp_modify']) ? 130 : $_SESSION['documents'][$documents_id]['fields_size']['timestp_modify'],
                        'options' => array('sort' => true)
                    );
            }

            if (empty($_SESSION['documents'][$documents_id]['fields']) || in_array('timestp_file', $_SESSION['documents'][$documents_id]['fields']))
            {
                $documents_columns['right']['timestp_file'] =
                    array(
                        'label' => 'Date',
                        'width' => empty($_SESSION['documents'][$documents_id]['fields_size']['timestp_file']) ? 80 : $_SESSION['documents'][$documents_id]['fields_size']['timestp_file'],
                        'options' => array('sort' => true)
                    );
            }

            if (empty($_SESSION['documents'][$documents_id]['fields']) || in_array('ref', $_SESSION['documents'][$documents_id]['fields']))
            {
                $documents_columns['right']['ref'] =
                    array(
                        'label' => 'Ref',
                        'width' => empty($_SESSION['documents'][$documents_id]['fields_size']['ref']) ? 100 : $_SESSION['documents'][$documents_id]['fields_size']['ref'],
                        'options' => array('sort' => true)
                    );
            }

            if (empty($_SESSION['documents'][$documents_id]['fields']) || in_array('label', $_SESSION['documents'][$documents_id]['fields']))
            {
                $documents_columns['right']['label'] =
                    array(
                        'label' => 'Libellé',
                        'width' => empty($_SESSION['documents'][$documents_id]['fields_size']['label']) ? 150 : $_SESSION['documents'][$documents_id]['fields_size']['label'],
                        'options' => array('sort' => true)
                    );
            }

            if (empty($_SESSION['documents'][$documents_id]['fields']) || in_array('size', $_SESSION['documents'][$documents_id]['fields']))
            {
                $documents_columns['right']['size'] =
                    array(
                        'label' => 'Taille',
                        'width' => empty($_SESSION['documents'][$documents_id]['fields_size']['size']) ? 90 : $_SESSION['documents'][$documents_id]['fields_size']['size'],
                        'options' => array('sort' => true)
                    );
            }

            if (empty($_SESSION['documents'][$documents_id]['mode']))
                $documents_columns['actions_right']['actions'] =
                    array(
                        'label' => 'Actions',
                        'width' => 250
                    );

            $documents_values = array();

            // DISPLAY FOLDERS
            $sql =  "
                    SELECT      f.*,
                                u.login
                    FROM        ploopi_documents_folder f
                    LEFT JOIN   ploopi_user u
                    ON          f.id_user = u.id
                    WHERE       f.id_folder = {$documentsfolder->fields['id']}
                    ";

            $db->query($sql);

            $i = 0;
            while ($row = $db->fetchrow())
            {
                $ldate = date::timestamp2local($row['timestp_modify']);

                $documents_values[$i]['values'] =
                    array(
                        'name' =>
                            array(
                                'label' => "<img src=\"{$_SESSION['ploopi']['template_path']}/img/documents/folder".($row['system'] ? '_locked' : '').".svg\" style=\"width:16px;height:16px;\" /><span>&nbsp;".str::htmlentities($row['name'])."</span>",
                                'sort_label' => '1_'.$row['name']
                            ),
                        'type' =>
                            array(
                                'label' => 'Dossier'
                            ),
                        'timestp_modify' =>
                             array(
                                'label' => "{$ldate['date']} {$ldate['time']}",
                                'sort_label' => $row['timestp_modify']
                             ),
                        'timestp_file' =>
                            array(
                                'label' => '&nbsp;'
                            ),
                        'ref' =>
                            array(
                                'label' => '&nbsp;'
                            ),
                        'label' =>
                            array(
                                'label' => '&nbsp;',
                            ),
                        'size' =>
                            array(
                                'label' => "{$row['nbelements']} element(s)",
                                'sort_label' => '1_'.$row['nbelements']
                            )
                    );

                $actions = '';
                if ($_SESSION['documents'][$documents_id]['rights']['FOLDER_MODIFY']) $actions .= '<button type="button" title="Modifier" class="icon small_icon invert icon_edit"'.$funcAction('openfolder', array('query' => crypt::queryencode("ploopi_op=documents_openfolder&currentfolder={$currentfolder}&documents_id={$documents_id}&documentsfolder_id={$row['md5id']}"))).'>Modif.</button>';
                if ($_SESSION['documents'][$documents_id]['rights']['FOLDER_DELETE']) $actions .= '<button type="button" title="Supprimer" style="margin-right:4px;" class="icon small_icon invert icon_delete"'.$funcAction('deletefolder', array('query' => crypt::queryencode("ploopi_op=documents_deletefolder&currentfolder={$currentfolder}&documents_id={$documents_id}&documentsfolder_id={$row['md5id']}"), 'documents-id' => $_SESSION['documents'][$documents_id]['documents_id'], 'confirm' => 'Attention, cette action va supprimer définitivement le dossier et son contenu')).'>Suppr.</button>';


                if ($actions == '') $actions = '&nbsp;';

                $documents_values[$i]['values']['actions'] =
                    array(
                        'label' => (empty($_SESSION['documents'][$documents_id]['mode']) && !$row['system']) ? $actions : '&nbsp;',
                        'style' => 'text-align:right;'
                    );

                $documents_values[$i]['description'] = '';
                $documents_values[$i]['link'] = '#';
                $documents_values[$i]['option'] = trim($funcAction('browser', array('query' => crypt::queryencode("ploopi_op=documents_browser&currentfolder={$row['md5id']}&documents_id={$documents_id}&mode={$_SESSION['documents'][$documents_id]['mode']}"), 'documents-id' => $documents_id)));
                $documents_values[$i]['style'] = '';

                $i++;
            }

            // DISPLAY FILES
            $sql =  "
                    SELECT      f.*,
                                u.login,
                                mt.filetype

                    FROM        ploopi_documents_file f

                    LEFT JOIN   ploopi_user u
                    ON          f.id_user = u.id

                    LEFT JOIN   ploopi_mimetype mt
                    ON          mt.ext = f.extension

                    WHERE       f.id_folder = {$documentsfolder->fields['id']}
                    ";

            $db->query($sql);

            while ($row = $db->fetchrow())
            {
                $ksize = sprintf("%.02f",$row['size']/1024);
                $ldate = date::timestamp2local($row['timestp_modify']);

                $ldate_file = ($row['timestp_file'] != 0) ? date::timestamp2local($row['timestp_file']) : array('date' => '');

                $ico = 'file-alt.svg';
                if (file_exists("{$_SESSION['ploopi']['template_path']}/img/documents/file-{$row['extension']}.svg")) $ico = "file-{$row['extension']}.svg";
                elseif (file_exists("{$_SESSION['ploopi']['template_path']}/img/documents/file-{$row['filetype']}.svg")) $ico = "file-{$row['filetype']}.svg";

                $actions = '<button type="button" title="Télécharger" class="icon small_icon invert icon_download"'.$funcAction('download', array('href' => crypt::urlencode("admin.php?ploopi_op=documents_downloadfile&documentsfile_id={$row['md5id']}"))).'>Téléch.</button>';
                if ($_SESSION['documents'][$documents_id]['rights']['DOCUMENT_MODIFY']) $actions .= '<button type="button" title="Modifier" class="icon small_icon invert icon_edit"'.$funcAction('openfile', array('query' => crypt::queryencode("ploopi_op=documents_openfile&currentfolder={$currentfolder}&documents_id={$documents_id}&documentsfile_id={$row['md5id']}"))).'>Modif.</button>';
                if ($_SESSION['documents'][$documents_id]['rights']['DOCUMENT_DELETE']) $actions .= '<button type="button" title="Supprimer" style="margin-right:4px;" class="icon small_icon invert icon_delete"'.$funcAction('deletefile', array('query' => crypt::queryencode("ploopi_op=documents_deletefile&currentfolder={$currentfolder}&documents_id={$documents_id}&documentsfile_id={$row['md5id']}"), 'documents-id' => $_SESSION['documents'][$documents_id]['documents_id'], 'confirm' => 'Attention, cette action va supprimer définitivement le fichier')).'>Suppr.</button>';


                $documents_values[$i]['values'] =
                    array(
                        'name' =>
                            array(
                                'label' => "<img src=\"{$_SESSION['ploopi']['template_path']}/img/documents/{$ico}\" style=\"width:16px;height:16px;\" /><span>&nbsp;".str::htmlentities($row['name'])."</span>",
                                'sort_label' => '2_'.$row['name']
                            ),
                        'type' =>
                            array(
                                'label' => 'Fichier'
                            ),
                        'timestp_modify' =>
                             array(
                                'label' => str::htmlentities("{$ldate['date']} {$ldate['time']}"),
                                'sort_label' => $row['timestp_modify']
                             ),
                        'timestp_file' =>
                            array(
                                'label' => str::htmlentities($ldate_file['date']),
                                'sort_label' => $row['timestp_file']
                            ),
                        'ref' =>
                            array(
                                'label' => str::htmlentities($row['ref']),
                                'sort_label' => $row['ref']
                            ),
                        'label' =>
                            array(
                                'label' => str::htmlentities($row['label']),
                                'sort_label' => $row['label']
                            ),
                        'size' =>
                            array(
                                'label' => str::htmlentities("{$ksize} ko"),
                                'sort_label' => '2_'.$row['size']
                            )
                    );

                $documents_values[$i]['values']['actions'] = array(
                    'label' => $actions,
                    'style' => 'text-align:right;'
                );

                $documents_values[$i]['description'] = '';

                if ($_SESSION['documents'][$documents_id]['mode'] == 'tofield')
                {
                    // Choix d'un fichier pour un champ (cible : identifiant du champ, et <cible>_id)
                    $documents_values[$i]['link'] = '#';
                    $documents_values[$i]['option'] = trim($funcAction('tofield', array('target' => $_SESSION['documents'][$documents_id]['target'], 'name' => $row['name'], 'id' => $row['id'])));
                }
                elseif ($_SESSION['documents'][$documents_id]['mode'] == 'tocallback')
                {
                    // Choix d'un fichier pour une fonction (cible : nom de la fonction, éventuellement pointé)
                    $documents_values[$i]['link'] = '#';
                    $documents_values[$i]['option'] = trim($funcAction('tocallback', array('target' => $_SESSION['documents'][$documents_id]['target'], 'name' => $row['name'], 'id' => $row['id'], 'url' => crypt::urlencode("admin-light.php?ploopi_op=documents_downloadfile&documentsfile_id={$row['md5id']}"), 'md5id' => $row['md5id'])));
                }
                else $documents_values[$i]['link'] = crypt::urlencode("admin-light.php?ploopi_op=documents_downloadfile&documentsfile_id={$row['md5id']}&attachement=".$_SESSION['documents'][$documents_id]['attachement']);

                $documents_values[$i]['style'] = '';

                $i++;
            }

            $skin->display_array(
                $documents_columns,
                $documents_values,
                "ploopi_documents_array_{$documents_id}",
                array(
                    'sortable' => true,
                    'orderby_default' => $_SESSION['documents'][$documents_id]['order_by'],
                    'sort_default' => $_SESSION['documents'][$documents_id]['sort'],
                    'limit' => $_SESSION['documents'][$documents_id]['limit'],
                    'height' => $_SESSION['documents'][$documents_id]['height']
                )
            );

            ?>
        </div>
        <?php
    }

}
