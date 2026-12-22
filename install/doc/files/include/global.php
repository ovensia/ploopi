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
 * Fonctions, constantes, variables globales
 *
 * @package doc
 * @subpackage global
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

/**
 * Définition des constantes
 */

/**
 * Le module n'écrit en session que par ploopi\session::set() / del() / local() : ses écrans
 * et ses opérations s'exécutent sans tenir le verrou de session (cf. doc/developpement.md)
 */
define ('_DOC_SESSION', true);

define ('_DOC_TAB_PARSERS',     1);
define ('_DOC_TAB_INDEX',       2);
define ('_DOC_TAB_CLEAN_CACHE', 3);
define ('_DOC_TAB_STATS',       4);


define ('_DOC_ACTION_ADDFOLDER',    1);
define ('_DOC_ACTION_ADDFILE',      2);
define ('_DOC_ACTION_MODIFYFOLDER', 3);
define ('_DOC_ACTION_MODIFYFILE',   4);
define ('_DOC_ACTION_DELETEFOLDER', 5);
define ('_DOC_ACTION_DELETEFILE',   6);
define ('_DOC_ACTION_WORKFLOW_MANAGE',  7);
define ('_DOC_ACTION_WEBSERVICE',   8);
define ('_DOC_ACTION_ADMIN',        9);

define('_DOC_OBJECT_FOLDER',    1);
define('_DOC_OBJECT_FILE',      2);
define('_DOC_OBJECT_FILEDRAFT', 3);

define('_DOC_ERROR_MAXFILESIZE',        100);
define('_DOC_ERROR_FILENOTWRITABLE',    101);
define('_DOC_ERROR_EMPTYFILE',          102);

// Décompression d'un envoi : taille totale admise, en nombre de fichiers de taille maximale
define('_DOC_UNZIP_MAXFILES', 20);

// Dimension maximale d'une vignette, en pixels
define('_DOC_THUMBNAIL_MAXSIZE', 2000);

global $doc_arrDocViewableFormats;

// http://highlightjs.readthedocs.io/en/latest/css-classes-reference.html
$doc_arrDocViewableFormats =
    array(
        'pdf'   => 'iframe',
        'doc'   => 'iframe:unoconv',
        'odt'   => 'iframe:unoconv',
        'rtf'   => 'iframe:unoconv',
        'sxw'   => 'iframe:unoconv',
        'ltx'   => 'iframe:unoconv', // LaTeX
        'sdw'   => 'iframe:unoconv', // StarWriter

        'ppt'   => 'iframe:unoconv',
        'odp'   => 'iframe:unoconv',

        'xls'   => 'iframe:unoconv',
        'ods'   => 'iframe:unoconv',
        'sdc'   => 'iframe:unoconv',

        'odd'   => 'iframe:unoconv',
        'odg'   => 'iframe:unoconv',
        'eps'   => 'iframe:unoconv',
        'emf'   => 'iframe:unoconv',
        'tiff'  => 'iframe:unoconv',
        'tif'   => 'iframe:unoconv',
        'wmf'   => 'iframe:unoconv',
        'bmp'   => 'iframe:unoconv',

        'csv'   => 'div',
        'txt'   => 'div',
        'conf'  => 'highlighter:apache',
        'bat'   => 'highlighter:bat',
        'cmd'   => 'highlighter:cmd',
        'lua'   => 'highlighter:lua',
        'xml'   => 'highlighter:xml',
        'dtd'   => 'highlighter:dtd',
        'css'   => 'highlighter:css',
        'cs'    => 'highlighter:cs',
        'php'   => 'highlighter:php',
        'py'    => 'highlighter:py',
        'pl'    => 'highlighter:pl',
        'basic' => 'highlighter:basic',
        'c'     => 'highlighter:c',
        'cpp'   => 'highlighter:cpp',
        'php'   => 'highlighter:php',
        'php3'  => 'highlighter:php',
        'php4'  => 'highlighter:php',
        'php5'  => 'highlighter:php',
        'php7'  => 'highlighter:php',
        'java'  => 'highlighter:java',
        'jsp'   => 'highlighter:jsp',
        'js'    => 'highlighter:js',
        'json'  => 'highlighter:json',
        'vbs'   => 'highlighter:vbs',
        'rb'    => 'highlighter:rb',
        'rs'    => 'highlighter:rs',
        'diff'  => 'highlighter:diff',
        'patch' => 'highlighter:patch',
        'html'  => 'highlighter:html',
        'htm'   => 'highlighter:html',
        'rss'   => 'highlighter:rss',
        'bat'   => 'div',
        'sh'    => 'highlighter:sh',
        'bash'  => 'highlighter:sh',
        'mysql' => 'highlighter:sql',
        'sql'   => 'highlighter:sql',
        'md'    => 'highlighter:md',
        'jpg'   => 'iframe',
        'jpeg'  => 'iframe',
        'gif'   => 'iframe',
        'png'   => 'iframe',
        'svg'   => 'iframe',
        'aac'   => 'video',
        'mp3'   => 'video',
        'wav'   => 'video',
        'mp4'   => 'video',
        'h264'  => 'video',
        'h265'  => 'video',
        'webm'  => 'video',
        'ogv'   => 'video',
        'ogg'   => 'video',
        'mpg'   => 'video',
        'mpeg'  => 'video',
        'mov'   => 'video',
        'avi'   => 'video'
    );

/**
 * Retourne un identifiant unique pour l'upload des fichiers
 *
 * @return string guid
 */

function doc_guid()
{
    $workid = strtoupper(md5(session_id().md5(getmypid().uniqid(rand(),true).$_SERVER['SERVER_NAME'])));

    // hopefully conform to the spec, mark this as a random type
    // lets handle the version byte as a number
    $byte = hexdec( substr($workid,12,2) );
    $byte = $byte & hexdec('0f');
    $byte = $byte | hexdec('40');
    $workid = substr_replace($workid, strtoupper(dechex($byte)), 12, 2);

    // hopefully conform to the spec, mark this common variant
    // lets handle the variant
    $byte = hexdec( substr($workid,16,2) );
    $byte = $byte & hexdec('3f');
    $byte = $byte | hexdec('80');
    $workid = substr_replace($workid, strtoupper(dechex($byte)), 16, 2);

    // build a human readable version
    $wid = substr($workid, 0, 8).'-'
    .substr($workid, 8, 4).'-'
    .substr($workid,12, 4).'-'
    .substr($workid,16, 4).'-'
    .substr($workid,20,12);

    return $wid;
}

/**
 * Retourne le chemin de stockage des fichiers
 *
 * @param int $id_module identifiant du module
 * @param unknown_type $createpath
 * @return unknown
 */

function doc_getpath($id_module = -1, $createpath = false)
{
    if ($id_module == -1) $id_module = $_SESSION['ploopi']['moduleid'];

    $path = _PLOOPI_PATHDATA._PLOOPI_SEP."doc-{$id_module}";

    if ($createpath)
    {
        // test for existing _PLOOPI_PATHDATA path
        if (!is_dir(_PLOOPI_PATHDATA)) mkdir(_PLOOPI_PATHDATA);

        if ($path != '' && !is_dir($path)) mkdir($path);
    }

    return($path);
}

/**
 * Retourne le nombre d'éléments (fichiers/dossiers) d'un dossier
 *
 * @param int $id_folder identifiant du dossier
 * @return int nombre d'éléments
 */

function doc_countelements($id_folder)
{
    $db = ploopi\db::get();

    // L'identifiant vient souvent d'un champ de formulaire (id_folder) : entier, sans exception
    $id_folder = (int) $id_folder;

    $c = 0;

    $db->query("SELECT count(id) as c FROM ploopi_mod_doc_folder WHERE id_folder = {$id_folder}");
    if ($row = $db->fetchrow()) $c += $row['c'];

    $db->query("SELECT count(id) as c FROM ploopi_mod_doc_file WHERE id_folder = {$id_folder}");
    if ($row = $db->fetchrow()) $c += $row['c'];

    return($c);
}
/**
 * Chargement des partages en session (pour éviter les multiples rechargements)
 *
 * @param int $id_module identifiant du module
 *
 * @see ploopi_share_get
 * @see _DOC_OBJECT_FOLDER
 * @see _DOC_OBJECT_FILE
 */

function doc_getshare($id_module = -1)
{
    if ($id_module == -1) $id_module = $_SESSION['ploopi']['moduleid'];

    /**
     * La liste est relue une fois par requête : un partage retiré cesse aussitôt.
     */
    if (empty($GLOBALS['doc_arrShareLoaded'][$id_module]) || empty($_SESSION['doc'][$id_module]['share']))
    {
        $GLOBALS['doc_arrShareLoaded'][$id_module] = true;

        $arrDocShare = array('folders' => array(), 'files' => array());

        $objUser = new ploopi\user();
        if ($objUser->open($_SESSION['ploopi']['userid']))
        {
            $arrGroups = array_keys($objUser->getgroups(true));

            foreach(ploopi\share::get(-1, -1, -1, $id_module) as $sh)
            {
                if (($sh['type_share'] == 'user' && $sh['id_share'] == $_SESSION['ploopi']['userid']) || ($sh['type_share'] == 'group' && in_array($sh['id_share'], $arrGroups)))
                {
                    if ($sh['id_object'] == _DOC_OBJECT_FOLDER) $arrDocShare['folders'][] = $sh['id_record'];
                    if ($sh['id_object'] == _DOC_OBJECT_FILE) $arrDocShare['files'][] = $sh['id_record'];
                }

            }
        }

        // Valeur de travail de la requête, lue dans $_SESSION par les écrans : rien à enregistrer
        ploopi\session::local(array('doc', $id_module, 'share'), $arrDocShare);
    }
}

/**
 * Supprime le chargement des partages de la session
 *
 * @param int $id_module identifiant du module
 */

function doc_resetshare($id_module = -1)
{
    if ($id_module == -1) $id_module = $_SESSION['ploopi']['moduleid'];

    ploopi\session::local(array('doc', $id_module, 'share'), null);
    unset($GLOBALS['doc_arrShareLoaded'][$id_module]);
}

/**
 * Chargement des droits de validation en session (pour éviter les multiples rechargements)
 *
 * @param int $id_module identifiant du module
 *
 * @see ploopi_validation_get
 * @see _DOC_OBJECT_FOLDER
 */

function doc_getvalidation($id_module = -1)
{
    if ($id_module == -1) $id_module = $_SESSION['ploopi']['moduleid'];

    // Relue une fois par requête, comme les partages
    if (empty($GLOBALS['doc_arrValidationLoaded'][$id_module]) || empty($_SESSION['doc'][$id_module]['validation']))
    {
        $GLOBALS['doc_arrValidationLoaded'][$id_module] = true;

        $arrDocValidation = array('folders' => array());

        $objUser = new ploopi\user();
        if ($objUser->open($_SESSION['ploopi']['userid']))
        {
            $arrGroups = array_keys($objUser->getgroups(true));

            foreach(ploopi\validation::get(_DOC_OBJECT_FOLDER, '', $id_module) as $wf)
            {
                if (($wf['type_validation'] == 'user' && $wf['id_validation'] == $_SESSION['ploopi']['userid']) || ($wf['type_validation'] == 'group' && in_array($wf['id_validation'], $arrGroups))) $arrDocValidation['folders'][$wf['id_record']] = $wf['id_record'];
            }
        }

        ploopi\session::local(array('doc', $id_module, 'validation'), $arrDocValidation);
    }
}

/**
 * Supprime le chargement du validation de la session
 *
 * @param int $id_module identifiant du module
 */

function doc_resetvalidation($id_module = -1)
{
    if ($id_module == -1) $id_module = $_SESSION['ploopi']['moduleid'];

    ploopi\session::local(array('doc', $id_module, 'validation'), null);
    unset($GLOBALS['doc_arrValidationLoaded'][$id_module]);
}

/**
 * Retourne la taille maximale d'un fichier uploadable
 *
 * @return int taille maximale en ko
 *
 * @see _PLOOPI_MAXFILESIZE
 */
function doc_max_filesize()
{
    $ploopi_maxfilesize = sprintf('%d', _PLOOPI_MAXFILESIZE/1024);

    $upload_max_filesize =  intval(doc_return_bytes(ini_get('upload_max_filesize')), 10);
    $post_max_size = intval(doc_return_bytes(ini_get('post_max_size')), 10);
    return(min($upload_max_filesize, $post_max_size, $ploopi_maxfilesize));
}

/**
 * Retourne la taille maximale qu'un formulaire peut accepter en POST
 *
 * @return int taille maximale en ko
 */

function doc_max_formsize()
{
    return intval(doc_return_bytes(ini_get('post_max_size')), 10);
}


function doc_return_bytes($val) {
    $val = trim($val);
    $last = strtolower($val[strlen($val)-1]);
    if (!empty($last)) $val = substr($val, 0, -1);
    switch($last) {
        case 'g':
            $val *= 1024;
        case 'm':
            $val *= 1024;
        case 'k':
            $val *= 1024;
    }

    return $val;
}

/**
 * Vérifie qu'un enregistrement d'un objet est accessible dans un certain contexte par un utilisateur
 *
 * @param int $id_object identifiant de l'objet
 * @param string $id_record identifiant de l'enregistrement
 * @param int $id_module identifiant du module
 * @return boolean true si l'enregistrement est accessible
 *
 * @see _DOC_OBJECT_FOLDER
 * @see _DOC_OBJECT_FILE
 * @see _DOC_OBJECT_FILEDRAFT
 *
 * @see doc_getshare
 * @see doc_getvalidation
 */

function doc_record_isenabled($id_object, $id_record, $id_module)
{
    $enabled = false;

    if (ploopi\acl::isadmin()) return true;

    switch($id_object)
    {
        case _DOC_OBJECT_FOLDER:
            include_once './modules/doc/class_docfolder.php';

            $objFolder = new docfolder();
            if ($objFolder->open($id_record))
            {
                // Gestionnaire dans l'espace du dossier, sinon la règle d'accès du dossier (publication, espaces visibles, partage)
                $enabled = ploopi\acl::isactionallowed(_DOC_ACTION_ADMIN, $objFolder->fields['id_workspace'], $id_module) || doc_folder_isenabled($objFolder->fields, $id_module);
            }
        break;

        case _DOC_OBJECT_FILE:
            include_once './modules/doc/class_docfile.php';
            include_once './modules/doc/class_docfolder.php';

            $objFile = new docfile();
            if ($objFile->openmd5($id_record))
            {
                // Un document ne s'annonce (recherche, messages) qu'à qui peut l'ouvrir
                $enabled = ploopi\acl::isactionallowed(_DOC_ACTION_ADMIN, $objFile->fields['id_workspace'], $id_module) || doc_file_isenabled($objFile->fields, $id_module);
            }
        break;

        case _DOC_OBJECT_FILEDRAFT:
            include_once './modules/doc/class_docfiledraft.php';
            include_once './modules/doc/class_docfolder.php';

            // ok si propriétaire du fichier ou validateur du dossier
            $objFile = new docfiledraft();
            if ($objFile->openmd5($id_record))
            {
                if (ploopi\acl::isactionallowed(_DOC_ACTION_ADMIN, $objFile->fields['id_workspace'], $id_module) || $objFile->fields['id_user'] == $_SESSION['ploopi']['userid']) $enabled = true;
                else
                {
                    $objFolder = new docfolder();
                    if ($objFolder->open($objFile->fields['id_folder']))
                    {
                        doc_getvalidation($objFile->fields['id_module']);
                        $enabled = in_array($objFile->fields['id_folder'], $_SESSION['doc'][$objFile->fields['id_module']]['validation']['folders']);
                    }
                }
            }
        break;
    }

    return($enabled);
}

/**
 * Retourne la liste complète des dossiers sous forme d'un tableau
 * en prenant compte la vue de l'utilisateur (partages, etc.)
 *
 * @return array tableau des dossiers
 */
function doc_getfolders()
{
    $db = ploopi\db::get();

    $id_module = $_SESSION['ploopi']['moduleid'];
    $id_user = $_SESSION['ploopi']['userid'];

    $arrFolders =
        array(
            'list' => array(),
            'tree' => array()
        );

    // Charge les validations
    doc_getvalidation();

    // Charge les partages
    doc_getshare();

    $arrWhere = array();

    // Module
    $arrWhere['module'] = "f.id_module = {$id_module}";

    // Utilisateur "standard"
    if (!ploopi\acl::isadmin() && !ploopi\acl::isactionallowed(_DOC_ACTION_ADMIN))
    {
        // Publié (ou propriétaire)
        $arrWhere['published'] = '('.doc_folder_getsqlpublished($id_module)." OR f.id_user = {$id_user})";

        // Prioriétaire
        $arrWhere['visibility']['user'] = "f.id_user = {$id_user}";

        if (!empty($_SESSION['doc'][$_SESSION['ploopi']['moduleid']]['validation']['folders'])) $arrWhere['visibility']['wf'] = "f.id_folder IN (".implode(', ', $_SESSION['doc'][$_SESSION['ploopi']['moduleid']]['validation']['folders']).")";


        // Partagé
        if (!empty($_SESSION['doc'][$_SESSION['ploopi']['moduleid']]['share']['folders'])) $arrWhere['visibility']['shared'] = "(f.foldertype = 'shared' AND f.id IN (".implode(',', $_SESSION['doc'][$_SESSION['ploopi']['moduleid']]['share']['folders'])."))";
        // Public
        $arrWhere['visibility']['public'] = "(f.foldertype = 'public' AND f.id_workspace IN (".ploopi\system::viewworkspaces()."))";

        // Synthèse visibilité
        $arrWhere['visibility'] = '('.implode(' OR ', $arrWhere['visibility']).')';
    }

    $strWhere = implode(' AND ', $arrWhere);

    $result = $db->query("
        SELECT      f.id,
                    f.name,
                    f.foldertype,
                    f.readonly,
                    f.parents,
                    f.id_user,
                    f.id_module,
                    f.id_workspace,
                    f.published,
                    f.waiting_validation,
                    f.id_folder,
                    u.id as user_id,
                    u.login as user_login,
                    u.lastname as user_lastname,
                    u.firstname as user_firstname,
                    w.id as workspace_id,
                    w.label as workspace_label

        FROM        ploopi_mod_doc_folder f

        LEFT JOIN   ploopi_user u
        ON          f.id_user = u.id

        LEFT JOIN   ploopi_workspace w
        ON          f.id_workspace = w.id

        LEFT JOIN   ploopi_mod_doc_folder f_val
        ON          f_val.id = f.waiting_validation

        WHERE  {$strWhere}

        ORDER by f.name
    ");


    $arrFolders['list'][0] = array(
        'id' => 0,
        'name' => 'Racine',
        'foldertype' => 'private',
        'readonly' => 0,
        'parents' => '',
        'published' => 1,
        'waiting_validation' => 0,
        'id_folder' => -1,
        'id_user' => 0,
        'id_module' => $id_module,
        'id_workspace' => 0
    );

    $arrFolders['tree'][-1][] = 0;

    while ($fields = $db->fetchrow($result))
    {
        $fields['parents'] = '-1;'.str_replace(',', ';', $fields['parents']);

        $arrFolders['list'][$fields['id']] = $fields;
        $arrFolders['tree'][$fields['id_folder']][] = $fields['id'];
    }

    return $arrFolders;
}

/**
 * Retourne le treeview de navigation dans les dossiers
 *
 * @param array $arrFolder tableau contenant les dossiers
 * @return array tableau contenant la description du treeview
 */
function doc_gettreeview($arrFolders = array(), $strPrefix = '', $arrExcludes = null)
{
    $db = ploopi\db::get();

    $arrTreeview = array(
        'list' => array(),
        'tree' => array()
    );

    $strExcludes = isset($arrExcludes) ? implode(',', $arrExcludes) : '';

    foreach($arrFolders['list'] as $id => $fields)
    {
        if (empty($arrExcludes) || !in_array($id, $arrExcludes))
        {
            $strIco = 'ico_folder';
            $strClass = '';

            if ($fields['foldertype'] == 'shared') $strIco .= '_shared';
            if ($fields['foldertype'] == 'public') $strIco .= '_public';
            if ($fields['readonly']) $strIco .= '_locked';
            if (!$fields['published']) $strClass = 'doc_draft';

            // Mode standard, arbre de navigation
            if ($strPrefix == '')
            {
                $strId = $fields['id'];
                $strparents = preg_split('/;/', $fields['parents']);
                $strLink = ploopi\crypt::urlencode("admin.php?op=doc_browser&currentfolder={$fields['id']}");
                $strOnClick = '';
            }
            // Arbre de sélection
            else
            {
                // On ne propose que les dossiers qui ne sont pas en lecture seule

                $strId = $strPrefix.$fields['id'];
                $strparents = preg_split('/;/', $strPrefix.str_replace(';', ";{$strPrefix}", $fields['parents']));
                $strLink = 'javascript:void(0);';
                if ($id == 0 || !doc_folder_contentisreadonly($arrFolders['list'][$id]))
                {
                    // Nom : chaîne JavaScript (json_encode) dans un attribut HTML (htmlentities), affichée comme texte
                    $strOnClick = "jQuery('#docfolder_id_folder')[0].value='{$fields['id']}'; jQuery('#docfolder_id_folder_name').text(".ploopi\str::htmlentities(json_encode((string) $fields['name'], JSON_INVALID_UTF8_SUBSTITUTE))."); ploopi.popup.hide('doc_popup_folderselect');";
                }
                else
                {
                    $strOnClick = "alert('Vous ne disposez pas des autorisations requises');";
                }
            }

            $arrTreeview['list'][$strId] = array(
                'id' => $strId,
                'label' => $fields['name'],
                'description' => $fields['name'],
                'parents' => preg_split('/;/', $strPrefix.str_replace(';', ";{$strPrefix}", $fields['parents'])),
                'node_link' => '',
                'node_onclick' => "ploopi.skin.treeview_shownode('{$strId}', '".ploopi\crypt::queryencode("ploopi_op=doc_folder_detail&doc_folder_id={$fields['id']}&doc_prefix={$strPrefix}&doc_excludes={$strExcludes}")."', 'admin-light.php');",
                'link' => $strLink,
                'onclick' => $strOnClick,
                'icon' => "./modules/doc/img/{$strIco}.png",
                'class' => $strClass
            );


            $arrTreeview['tree'][$strPrefix.$fields['id_folder']][] = $strPrefix.$fields['id'];
        }
    }

    return($arrTreeview);
}

/**
 * Retourne un tableau contenant les règles de réécriture proposées par le module DOC
 *
 * @return array tableau contenant les règles de réécriture
 */
function doc_getrewriterules($inline = false)
{
    return array(
        'patterns' => array(
            '/[a-z\-]*.php\?ploopi_op=doc_file_download&docfile_md5id=([a-z0-9]{32})/',
            '/[a-z\-]*.php\?ploopi_op=doc_file_view&docfile_md5id=([a-z0-9]{32})/',
            // Flux RSS/Atom
            '/backend.php\?format=(rss|atom)&ploopi_moduleid=([0-9]*)&id_folder=([0-9]*)/'
        ),

        'replacements' => array(
            $inline ? 'inlinedocs/$1/<TITLE>.<EXT>' : 'documents/$1/<TITLE>.<EXT>',
            'media/$1/<TITLE>.<EXT>',
            // Flux RSS/Atom
            'doc/$1/<TITLE>-m$2f$3.<EXT>'
        )
    );
}

/**
 * Affichage des dossiers dans l'explorateur de fichiers appelé depuis FCK Editor
 *
 * @param array $arrFolders tableau contenant les dossiers à afficher
 * @param int $intIdFolder Identifiant du dossier à afficher
 * @param string $strPath Chemin complet du dossier
 */
function doc_fckexplorer_displayfolders(&$arrFolders, $intIdFolder = 0, $strPath = ' ')
{
    if (isset($arrFolders['tree'][$intIdFolder]))
    {
        foreach($arrFolders['tree'][$intIdFolder] as $intIdChild)
        {
            ?>
            <option value="<?php echo $intIdChild; ?>" label="<?php echo ploopi\str::htmlentities($arrFolders['list'][$intIdChild]['name']); ?>"><?php echo ploopi\str::htmlentities("{$strPath} / {$arrFolders['list'][$intIdChild]['name']}"); ?></option>
            <?php
            doc_fckexplorer_displayfolders($arrFolders, $intIdChild, "{$strPath} / {$arrFolders['list'][$intIdChild]['name']}");
        }
    }
}

/**
 * Retourne le moteur de rendu du format de document
 */
function doc_getrenderer($strExtension)
{
    global $doc_arrDocViewableFormats;
    $strExtension = strtolower($strExtension);

    return (in_array($strExtension, array_keys($doc_arrDocViewableFormats))) ? explode(':', $doc_arrDocViewableFormats[$strExtension]) : array('iframe');
}

/**
 * Indique si un objet de la GED (ligne de dossier, de fichier ou de brouillon) appartient
 * à l'instance du module.
 *
 * Les objets sont ouverts par un identifiant venu de la requête, alors que les droits
 * sont évalués sur l'instance courante : l'objet doit lui être rattaché.
 *
 * @param array $row ligne de ploopi_mod_doc_folder, _file ou _file_draft
 * @param int $id_module identifiant de l'instance (instance courante par défaut)
 * @return boolean true si l'objet appartient à l'instance
 */
function doc_incontext($row, $id_module = -1)
{
    if ($id_module == -1) $id_module = $_SESSION['ploopi']['moduleid'];

    return isset($row['id_module']) && (int) $row['id_module'] === (int) $id_module;
}

/**
 * Retourne la ligne d'un dossier, lue une seule fois par requête
 *
 * @param int $id_folder identifiant du dossier
 * @return array ligne de ploopi_mod_doc_folder, tableau vide si le dossier n'existe pas
 */
function doc_folder_getrow($id_folder)
{
    static $arrCache = array();

    $id_folder = (int) $id_folder;

    if (!isset($arrCache[$id_folder]))
    {
        $db = ploopi\db::get();
        $rs = $db->query("SELECT * FROM ploopi_mod_doc_folder WHERE id = {$id_folder}");
        $arrCache[$id_folder] = ($row = $db->fetchrow($rs)) ? $row : array();
    }

    return $arrCache[$id_folder];
}

/**
 * Dossiers en attente de publication dont le contenu reste caché à l'utilisateur courant :
 * ni les siens, ni ceux qu'il valide (validateur du dossier qui les porte).
 *
 * @param int $id_module identifiant de l'instance
 * @return array identifiants des dossiers
 */
function doc_folder_gethidden($id_module)
{
    static $arrCache = array();

    $id_module = (int) $id_module;
    $id_user = empty($_SESSION['ploopi']['userid']) ? 0 : (int) $_SESSION['ploopi']['userid'];

    if (!isset($arrCache[$id_module][$id_user]))
    {
        doc_getvalidation($id_module);
        $arrValidation = $_SESSION['doc'][$id_module]['validation']['folders'];

        $arrCache[$id_module][$id_user] = array();

        $db = ploopi\db::get();
        $rs = $db->query("SELECT id, id_folder, id_user FROM ploopi_mod_doc_folder WHERE published = 0 AND id_module = {$id_module}");
        while ($row = $db->fetchrow($rs))
        {
            if ($id_user && (int) $row['id_user'] === $id_user) continue;
            if (!in_array($row['id_folder'], $arrValidation)) $arrCache[$id_module][$id_user][] = (int) $row['id'];
        }
    }

    return $arrCache[$id_module][$id_user];
}

/**
 * Indique si un dossier est contenu, à quelque niveau que ce soit, dans un dossier en attente de
 * publication (doc_folder_gethidden) : son contenu attend la validation du parent.
 *
 * @param array $row ligne de ploopi_mod_doc_folder
 * @return boolean true si le dossier est caché par l'un de ses parents
 */
function doc_folder_ishidden($row)
{
    if (!isset($row['parents'])) $row += doc_folder_getrow(isset($row['id']) ? $row['id'] : 0);
    if (empty($row['parents']) || empty($row['id_module'])) return false;

    return (bool) array_intersect(array_map('intval', explode(',', $row['parents'])), doc_folder_gethidden($row['id_module']));
}

/**
 * Clause SQL des dossiers publiés, eux et tous leurs parents (même règle que doc_folder_ishidden)
 *
 * @param int $id_module identifiant de l'instance
 * @param string $strAlias alias de ploopi_mod_doc_folder
 * @return string clause, entre parenthèses
 */
function doc_folder_getsqlpublished($id_module, $strAlias = 'f')
{
    $strSql = "{$strAlias}.published = 1";
    foreach (doc_folder_gethidden($id_module) as $intId) $strSql .= " AND NOT FIND_IN_SET({$intId}, {$strAlias}.parents)";

    return "({$strSql})";
}

/**
 * Retourne true si le dossier n'est pas modifiable
 * Modifiable par l'admin sys, le rôle admin, le propriétaire, accessible + role sup
 * Un dossier d'une autre instance n'est jamais modifiable.
 */
function doc_folder_isreadonly($row, $action = null, $id_module = -1)
{
    if ($id_module == -1) $id_module = $_SESSION['ploopi']['moduleid'];

    if (!doc_incontext($row, $id_module)) return true;

    $booActionIsOk = is_null($action) || ploopi\acl::isactionallowed($action, -1, $id_module);

    return !(ploopi\acl::isadmin() || ploopi\acl::isactionallowed(_DOC_ACTION_ADMIN, -1, $id_module) || $row['id_user'] == $_SESSION['ploopi']['userid'] || (doc_folder_isenabled($row, $id_module) && $booActionIsOk));
}

/**
 * Retourne true si le dossier est accessible dans le contexte courant
 * Equivalent de la méthode doc->isEnabled
 * Un dossier d'une autre instance n'est jamais accessible.
 */
function doc_folder_isenabled($row, $id_module = -1)
{
    if ($id_module == -1) $id_module = $_SESSION['ploopi']['moduleid'];

    if (!doc_incontext($row, $id_module)) return false;

    // Propriétaire (jamais un visiteur anonyme), admin sys, rôle admin
    if ((!empty($_SESSION['ploopi']['userid']) && $row['id_user'] == $_SESSION['ploopi']['userid'])
        || ploopi\acl::isadmin()
        || ploopi\acl::isactionallowed(_DOC_ACTION_ADMIN, -1, $id_module)) return true;

    /**
     * Un dossier en attente de publication n'est visible, en plus, que des validateurs
     * du dossier qui le porte : c'est la règle des listes (explorateur, wsdoc).
     */
    if (empty($row['published']))
    {
        doc_getvalidation($id_module);

        return isset($row['id_folder']) && in_array($row['id_folder'], $_SESSION['doc'][$id_module]['validation']['folders']);
    }

    if (doc_folder_ishidden($row)) return false;

    doc_getshare($id_module);

    return  ($row['foldertype'] == 'public' && in_array($row['id_workspace'], explode(',', ploopi\system::viewworkspaces($id_module)))) // Public pour l'espace courant ?
            || ($row['foldertype'] == 'shared' &&  in_array($row['id'], $_SESSION['doc'][$id_module]['share']['folders'])); // Partagé pour l'utilisateur ?
}

/**
 * Retourne true si on ne peut pas écrire dans le dossier (ou dans la racine)
 * Un dossier d'une autre instance, ou que l'utilisateur ne voit pas, est en lecture seule.
 */
function doc_folder_contentisreadonly($row, $action = null, $id_module = -1)
{
    if ($id_module == -1) $id_module = $_SESSION['ploopi']['moduleid'];

    $booActionIsOk = is_null($action) || ploopi\acl::isactionallowed($action, -1, $id_module);

    $root = empty($row['id']);

    // Le dossier doit appartenir à l'instance et être visible de l'utilisateur
    if (!$root && !doc_folder_isenabled($row, $id_module)) return true;

    // On peut écrire dans le dossier si
    // - racine & le droit d'écrire dans la racine & actionOK
    // - pas racine & pas en lecture seule & actionOK
    // - propriétaire du dossier & actionOK
    // - admin du module
    // - super admin
    return !((((!$root && empty($row['readonly'])) || (!$root && $row['id_user'] == $_SESSION['ploopi']['userid']) || ($root && ploopi\param::get('doc_rootwritable', $id_module))) && $booActionIsOk) || ploopi\acl::isadmin() || ploopi\acl::isactionallowed(_DOC_ACTION_ADMIN, -1, $id_module));
}

/**
 * Retourne true si le fichier (ou le brouillon) est accessible dans l'instance : à son
 * propriétaire et aux gestionnaires, sinon à qui voit le dossier qui le porte. À la
 * racine, un utilisateur ne voit que ses propres fichiers.
 * Un fichier d'une autre instance n'est jamais accessible.
 */
function doc_file_isenabled($row, $id_module = -1)
{
    if ($id_module == -1) $id_module = $_SESSION['ploopi']['moduleid'];

    if (!doc_incontext($row, $id_module)) return false;

    // Propriétaire : un visiteur anonyme (identifiant 0) n'est propriétaire de rien
    $booProprietaire = !empty($_SESSION['ploopi']['userid']) && $row['id_user'] == $_SESSION['ploopi']['userid'];

    if (ploopi\acl::isadmin() || ploopi\acl::isactionallowed(_DOC_ACTION_ADMIN, -1, $id_module) || $booProprietaire) return true;

    if (empty($row['id_folder'])) return false;

    $arrFolder = doc_folder_getrow($row['id_folder']);

    return !empty($arrFolder) && doc_folder_isenabled($arrFolder, $id_module);
}

/**
 * Retourne true si l'utilisateur peut lire le fichier (ou le brouillon) : le dossier qui
 * le porte lui est visible (doc_isfolderallowed, dans l'instance du dossier), ou bien il
 * en est le propriétaire ou un gestionnaire de l'instance courante — seul cas possible
 * pour un fichier de la racine, qui n'a pas de dossier.
 */
function doc_file_isreadable($row)
{
    if (empty($row) || empty($row['id'])) return false;

    if (!empty($row['id_folder']) && doc_isfolderallowed(doc_folder_getrow($row['id_folder']))) return true;

    return doc_file_isenabled($row);
}

/**
 * Retourne true si l'utilisateur peut lire le brouillon : son propriétaire, les
 * validateurs du dossier où il attend sa publication et les gestionnaires de l'instance,
 * comme dans la liste de l'explorateur. Voir le dossier ne suffit pas : un brouillon
 * n'est pas encore un document du dossier.
 *
 * @param array $row ligne de ploopi_mod_doc_file_draft
 * @return boolean true si le brouillon est lisible
 */
function doc_draft_isreadable($row)
{
    if (empty($row) || empty($row['id']) || !doc_incontext($row)) return false;

    if (ploopi\acl::isadmin() || ploopi\acl::isactionallowed(_DOC_ACTION_ADMIN)) return true;

    if (!empty($_SESSION['ploopi']['userid']) && $row['id_user'] == $_SESSION['ploopi']['userid']) return true;

    doc_getvalidation();

    return in_array($row['id_folder'], $_SESSION['doc'][$_SESSION['ploopi']['moduleid']]['validation']['folders']);
}

/**
 * Retourne true si le fichier (ou le brouillon) n'est pas modifiable
 * Modifiable par l'admin sys, le rôle admin, le propriétaire, non readonly + role sup
 * dans un dossier visible de l'utilisateur. Un fichier d'une autre instance n'est jamais
 * modifiable.
 */

function doc_file_isreadonly($row, $action = null, $id_module = -1)
{
    if ($id_module == -1) $id_module = $_SESSION['ploopi']['moduleid'];

    if (!doc_incontext($row, $id_module)) return true;

    if (ploopi\acl::isadmin() || ploopi\acl::isactionallowed(_DOC_ACTION_ADMIN, -1, $id_module) || $row['id_user'] == $_SESSION['ploopi']['userid']) return false;

    $booActionIsOk = is_null($action) || ploopi\acl::isactionallowed($action, -1, $id_module);

    if (!$booActionIsOk || !empty($row['readonly'])) return true;

    /**
     * Le rôle ne vaut que pour un fichier que l'utilisateur peut atteindre
     * (doc_file_isenabled).
     */
    return !doc_file_isenabled($row, $id_module);
}

/**
 * Nom d'un document tel qu'il s'enregistre. Le nom vient du navigateur, d'une archive ou
 * d'un formulaire et peut servir à composer un chemin : ni séparateur, ni caractère de contrôle.
 *
 * @param string $strName nom fourni
 * @return string nom sans séparateur de chemin
 */
function doc_cleanfilename($strName)
{
    return preg_replace('@[/\\\\\x00-\x1F\x7F]@', '-', (string) $strName);
}

/**
 * Nom d'un document ou d'un dossier dans le titre et le texte d'un message, qui sont du
 * HTML : les chevrons sont remplacés, un nom n'y apporte ni balise ni lien.
 *
 * @param string $strName nom
 * @return string nom sans chevron
 */
function doc_ticketname($strName)
{
    return str_replace(array('<', '>'), array('‹', '›'), (string) $strName);
}

/**
 * Extension d'un document sur le disque. L'extension réelle reste en base (icône, rendu,
 * indexation) ; celle d'un fichier qu'un serveur web pourrait exécuter est neutralisée
 * (ploopi\fs::safe_extension), pour que sa protection ne repose pas sur le seul .htaccess.
 *
 * @param string $strExtension extension du document
 * @return string extension du fichier sur le disque
 */
function doc_diskextension($strExtension)
{
    $strExtension = preg_replace('@[^A-Za-z0-9]@', '', (string) $strExtension);
    $strSafe = ploopi\fs::safe_extension($strExtension);

    // Une extension admise garde sa casse : les fichiers déjà enregistrés aussi
    return $strSafe === strtolower($strExtension) ? $strExtension : $strSafe;
}

/**
 * Chemin d'un document sur le disque.
 *
 * @param string $strBase chemin sans extension
 * @param string $strExtension extension du document
 * @return string chemin complet ; celui d'un fichier enregistré avant la neutralisation des
 *     extensions (4.10.29), s'il existe
 */
function doc_diskpath($strBase, $strExtension)
{
    $strPath = $strBase.'.'.doc_diskextension($strExtension);

    if ($strPath !== "{$strBase}.{$strExtension}" && !file_exists($strPath) && file_exists("{$strBase}.{$strExtension}")) return "{$strBase}.{$strExtension}";

    return $strPath;
}

/**
 * Contenu d'un document texte, prêt à être affiché : en UTF-8, et échappé (il vient de
 * l'auteur du document et s'affiche dans la page de celui qui le lit).
 *
 * @param string $strPath chemin du fichier
 * @return string contenu échappé
 */
function doc_gettextcontent($strPath)
{
    $strContent = (string) file_get_contents($strPath);
    if (!mb_check_encoding($strContent, 'UTF-8')) $strContent = mb_convert_encoding($strContent, 'UTF-8', 'Windows-1252');

    return ploopi\str::htmlentities($strContent);
}

/**
 * Décompresse une archive ZIP dans un dossier de travail.
 *
 * Le nom d'une entrée ne sert jamais de chemin : chaque entrée est copiée sous un numéro, et
 * son nom, sans dossier, ne devient que le nom du document. Les tailles sont mesurées à la copie.
 *
 * @param string $strZip chemin de l'archive
 * @param string $strDest dossier de travail, existant
 * @param int $intMaxFile taille maximale d'un fichier, au-delà il est ignoré (0 : sans limite)
 * @param int $intMaxTotal taille totale maximale, au-delà l'archive est refusée (0 : sans limite)
 * @return array fichiers : array('name' => nom, 'path' => chemin, 'size' => taille)
 */
function doc_unzip($strZip, $strDest, $intMaxFile = 0, $intMaxTotal = 0)
{
    $arrFiles = array();
    $intTotal = 0;

    $objZip = new ZipArchive();
    if ($objZip->open($strZip) !== true) return $arrFiles;

    for ($intNum = 0; $intNum < $objZip->numFiles; $intNum++)
    {
        $arrStat = $objZip->statIndex($intNum);

        // Dossier, fichier vide ou trop grand : ignoré
        if ($arrStat === false || empty($arrStat['size']) || ($intMaxFile && $arrStat['size'] > $intMaxFile)) continue;

        $arrPath = explode('/', str_replace('\\', '/', $arrStat['name']));
        $strName = end($arrPath);
        if ($strName === '' || $strName === '.' || $strName === '..') continue;

        $resIn = $objZip->getStream($arrStat['name']);
        if ($resIn === false) continue;

        // Un octet de plus que la limite suffit à constater le dépassement
        $intLimit = $intMaxFile ? $intMaxFile + 1 : -1;
        if ($intMaxTotal) $intLimit = $intLimit < 0 ? $intMaxTotal - $intTotal + 1 : min($intLimit, $intMaxTotal - $intTotal + 1);

        $strPath = $strDest._PLOOPI_SEP.$intNum;
        $resOut = fopen($strPath, 'wb');
        $intSize = $resOut === false ? 0 : (int) stream_copy_to_stream($resIn, $resOut, $intLimit < 0 ? null : $intLimit);
        fclose($resIn);
        if ($resOut !== false) fclose($resOut);

        $intTotal += $intSize;

        if ($intMaxTotal && $intTotal > $intMaxTotal)
        {
            ploopi\error::syslog(LOG_WARNING, "doc : archive refusée, plus de {$intMaxTotal} octets une fois décompressée");
            $arrFiles = array();
            break;
        }

        if (!$intSize || ($intMaxFile && $intSize > $intMaxFile)) continue;

        $arrFiles[] = array('name' => $strName, 'path' => $strPath, 'size' => $intSize);
    }

    $objZip->close();

    return $arrFiles;
}

/**
 * Circuit de validation d'un dossier, pour l'utilisateur courant.
 *
 * @param int $id_folder identifiant du dossier réel de l'objet (0 = racine, sans validateur)
 * @param int $id_module identifiant de l'instance (instance courante par défaut)
 * @return array 'draft' : true si un dépôt attend une validation (le dossier a des
 *     validateurs et l'utilisateur n'en est pas un) ; 'users' : validateurs, groupes compris
 */
function doc_getworkflow($id_folder, $id_module = -1)
{
    $arrWorkflow = array('draft' => false, 'users' => array());

    $id_folder = (int) $id_folder;
    if (!$id_folder) return $arrWorkflow;

    $objUser = new ploopi\user();
    $arrGroups = $objUser->open($_SESSION['ploopi']['userid']) ? $objUser->getgroups(true) : array();

    $booValidator = false;
    $arrValidation = ploopi\validation::get(_DOC_OBJECT_FOLDER, $id_folder, $id_module);

    foreach ($arrValidation as $row)
    {
        if ($row['type_validation'] == 'user')
        {
            if ($row['id_validation'] == $_SESSION['ploopi']['userid']) $booValidator = true;
            $arrWorkflow['users'][] = $row['id_validation'];
        }

        if ($row['type_validation'] == 'group')
        {
            if (isset($arrGroups[$row['id_validation']])) $booValidator = true;
            $objGroup = new ploopi\group();
            if ($objGroup->open($row['id_validation'])) $arrWorkflow['users'] = array_merge($arrWorkflow['users'], array_keys($objGroup->getusers()));
        }
    }

    $arrWorkflow['draft'] = !empty($arrValidation) && !$booValidator;

    return $arrWorkflow;
}

/**
 * Envoie une demande de validation aux validateurs d'un dossier.
 *
 * @param string $strType « document » ou « dossier »
 * @param string $strName nom de l'objet
 * @param string $id_record enregistrement lié au message : md5id du brouillon, ou dossier où attend le dossier
 * @param array $arrUsers identifiants des validateurs
 * @param int $id_module identifiant de l'instance (instance courante par défaut)
 */
function doc_sendvalidation($strType, $strName, $id_record, $arrUsers, $id_module = -1)
{
    // Le message porte l'instance et le type de module de la session : un webservice n'y est pas forcément
    $arrContext = array();
    if ($id_module != -1 && $id_module != $_SESSION['ploopi']['moduleid'])
    {
        foreach (array('moduleid', 'moduletypeid') as $strKey) $arrContext[$strKey] = isset($_SESSION['ploopi'][$strKey]) ? $_SESSION['ploopi'][$strKey] : 0;
        ploopi\session::local(array('ploopi', 'moduleid'), (int) $id_module);
        ploopi\session::local(array('ploopi', 'moduletypeid'), (int) $_SESSION['ploopi']['modules'][$id_module]['id_module_type']);
    }

    $strName = doc_ticketname($strName);
    $strModule = $_SESSION['ploopi']['modules'][$_SESSION['ploopi']['moduleid']]['label'];

    ploopi\session::set(array('ploopi', 'tickets', 'users_selected'), $arrUsers);
    ploopi\ticket::send(
        "Demande de validation du {$strType} <strong>\"{$strName}\"</strong> (module {$strModule})",
        "Ceci est un message automatique envoyé suite à une demande de validation du {$strType} \"{$strName}\" du module {$strModule}<br /><br />Vous pouvez accéder à ce {$strType} pour le valider en cliquant sur le lien ci-dessous.",
        true,
        0,
        _DOC_OBJECT_FILEDRAFT,
        $id_record,
        $strName
    );

    foreach ($arrContext as $strKey => $mixValue) ploopi\session::local(array('ploopi', $strKey), $mixValue);
}

/**
 * Résout un chemin relatif fourni par la requête dans le dossier partagé du serveur
 * (_PLOOPI_PATHSHARED, dépôt de fichiers « depuis le serveur »).
 *
 * Le chemin doit désigner un fichier situé réellement sous le dossier partagé.
 *
 * @param string $strRelatif chemin relatif au dossier partagé
 * @return string|false chemin réel du fichier, false s'il sort du dossier partagé ou n'existe pas
 */
function doc_sharedfile_realpath($strRelatif)
{
    if (!is_string($strRelatif) || $strRelatif === '') return false;

    $strRacine = realpath(_PLOOPI_PATHSHARED);
    $strReel = realpath(_PLOOPI_PATHSHARED.$strRelatif);

    if ($strRacine === false || $strReel === false || !is_file($strReel)) return false;
    if (strpos($strReel, rtrim($strRacine, '/').'/') !== 0) return false;

    return $strReel;
}

/**
 * Indique si un dossier de la GED est visible par l'utilisateur courant.
 *
 * Reproduit la clause de visibilité que class_docapi.php et block.php appliquent à
 * leurs requêtes :
 *
 *     (published = 1 OR id_user = <moi>)
 *     AND (   id_user = <moi>
 *          OR (foldertype = 'shared' AND id IN (<dossiers partagés en session>))
 *          OR (foldertype = 'public' AND id_workspace IN (viewworkspaces(module))) )
 *
 * Les opérations de op.php la contournaient : doc_file_view et doc_file_download ne
 * regardaient que foldertype, doc_image_get ne regardait rien du tout.
 *
 * @param array $arrFolder ligne de ploopi_mod_doc_folder
 * @return boolean true si le dossier est visible
 */

function doc_isfolderallowed($arrFolder)
{
    if (empty($arrFolder) || empty($arrFolder['id'])) return false;

    $intModuleId = isset($arrFolder['id_module']) ? (int)$arrFolder['id_module'] : 0;
    $intUserId   = isset($_SESSION['ploopi']['userid']) ? (int)$_SESSION['ploopi']['userid'] : 0;

    /**
     * viewworkspaces() lit le mode de vue de l'instance dans la session : une instance
     * que la session ne connaît pas ne donne accès à rien. Échec fermé.
     */
    if (empty($_SESSION['ploopi']['modules'][$intModuleId])) return false;

    $booProprietaire = $intUserId && (int)$arrFolder['id_user'] === $intUserId;

    // Un dossier non publié n'est visible que de son propriétaire
    if (empty($arrFolder['published']) && !$booProprietaire) return false;

    if ($booProprietaire) return true;

    // Ni un dossier publié contenu dans un dossier qui ne l'est pas
    if (doc_folder_ishidden($arrFolder)) return false;

    if ($arrFolder['foldertype'] == 'shared')
        return !empty($_SESSION['doc'][$intModuleId]['share']['folders'])
            && in_array((int)$arrFolder['id'], array_map('intval', $_SESSION['doc'][$intModuleId]['share']['folders']), true);

    if ($arrFolder['foldertype'] == 'public')
        return in_array((int)$arrFolder['id_workspace'], array_map('intval', explode(',', ploopi\system::viewworkspaces($intModuleId))), true);

    return false;
}

/**
 * Indique si un dossier public de la GED est accessible par un lien public.
 *
 * Plus restrictif que doc_isfolderallowed() : seuls les dossiers de type « public »
 * sont concernés, un lien public n'ayant pas vocation à exposer un dossier partagé ni
 * un dossier personnel. Le cloisonnement par espace s'applique.
 *
 * @param array $arrFolder ligne de ploopi_mod_doc_folder
 * @return boolean true si le dossier est joignable par un lien public
 */

function doc_ispublicfolder($arrFolder)
{
    if (empty($arrFolder) || $arrFolder['foldertype'] != 'public') return false;

    return doc_isfolderallowed($arrFolder);
}

?>
