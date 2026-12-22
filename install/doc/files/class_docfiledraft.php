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
 * Gestion des brouillons (fichiers en attente de validation)
 *
 * @package doc
 * @subpackage file
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

/**
 * Classe d'accès à la table ploopi_mod_doc_file_draft.
 * Gère l'enregistrement physique, la publication.
 *
 * @package doc
 * @subpackage file
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

class docfiledraft extends ploopi\data_object
{
    var $oldname;
    var $tmpfile;
    var $sharedfile;

    /**
     * Constructeur de la classe
     *
     * @return docfiledraft
     */

    function __construct()
    {
        parent::__construct('ploopi_mod_doc_file_draft');
        $this->fields['timestp_create'] = ploopi\date::createtimestamp();

        $this->oldname = '';
        $this->tmpfile = null;
        $this->sharedfile = null;
    }

    /**
     * Ouvre un brouillon de document avec son identifiant MD5
     *
     * @param string $md5id identifiant MD5 du document
     * @return boolean true si le document a été ouvert
     */

    function openmd5($md5id)
    {
        $db = ploopi\db::get();

        $db->query("SELECT id FROM ploopi_mod_doc_file_draft WHERE md5id = '".$db->addslashes($md5id)."'");
        if ($fields = $db->fetchrow()) return(parent::open($fields['id']));
        else return(false);
    }


    /**
     * Enregistre le brouillon de document
     *
     * @return int numéro d'erreur
     *
     * @see _DOC_ERROR_EMPTYFILE
     * @see _DOC_ERROR_FILENOTWRITABLE
     * @see _DOC_ERROR_MAXFILESIZE
     * @see _PLOOPI_MAXFILESIZE
     */

    function save()
    {
        $db = ploopi\db::get();
        $error = 0;
        if (isset($this->fields['folder'])) unset($this->fields['folder']);

        if (!isset($this->oldname)) $this->oldname = '';

        if (isset($this->fields['name'])) $this->fields['name'] = doc_cleanfilename($this->fields['name']);

        if ($this->new) // insert
        {
            if ($this->tmpfile == 'none' && $this->sharedfile == null) $error = _DOC_ERROR_EMPTYFILE;

            if ($this->fields['size'] > _PLOOPI_MAXFILESIZE && $this->sharedfile == null) $error = _DOC_ERROR_MAXFILESIZE;

            if (!$error)
            {
                $this->fields['extension'] = preg_replace('@[^A-Za-z0-9]@', '', (string)substr(strrchr($this->fields['name'], "."),1));

                $id = parent::save();

                $this->fields['md5id'] = bin2hex(random_bytes(16));

                parent::save();

                $basepath = $this->getbasepath();
                $filepath = $this->getfilepath();

                if (file_exists($filepath) && !is_writable($filepath)) $error = _DOC_ERROR_FILENOTWRITABLE;

                if (!$error && is_writable($basepath))
                {
                    if ($this->sharedfile != null)
                    {
                        if (!copy($this->sharedfile, $filepath)) $error = _DOC_ERROR_FILENOTWRITABLE;
                    }
                    elseif ($this->tmpfile != null)
                    {
                        if (!rename($this->tmpfile, $filepath)) $error = _DOC_ERROR_FILENOTWRITABLE;
                    }

                    if (!$error)
                    {
                        chmod($filepath, 0640);
                    }
                }
                else $error = _DOC_ERROR_FILENOTWRITABLE;
            }

        }

        return($error);
    }

    /**
     * Retourne le chemin physique de stockage des documents et le crée s'il n'existe pas
     *
     * @return string chemin physique de stockage des documents
     *
     * @see doc_getpath
     */
    function getbasepath()
    {
        $basepath = doc_getpath($this->fields['id_module'])._PLOOPI_SEP.'drafts'._PLOOPI_SEP.$this->fields['id'];
        ploopi\fs::makedir($basepath);
        return($basepath);
    }

    /**
     * Retourne le chemin physique de stockage du document
     *
     * @return string chemin physique de stockage du document
     */

    function getfilepath()
    {
        return doc_diskpath($this->getbasepath()._PLOOPI_SEP.$this->fields['id'], $this->fields['extension']);
    }

    /**
     * Publie un brouillon de document et supprime le brouillon.
     *
     * Un brouillon rattaché à un document (id_docfile) en devient la nouvelle version, sous
     * le même identifiant public. Si ce document a été supprimé, ou déplacé dans un dossier
     * dont le validateur du brouillon ne répond pas, le brouillon se publie comme un
     * nouveau document.
     *
     * @see docfile
     */

    function publish()
    {
        include_once './modules/doc/class_docfile.php';

        $docfile = new docfile();

        if ($this->fields['id_docfile'] && $docfile->open($this->fields['id_docfile'])
            && $docfile->fields['id_folder'] == $this->fields['id_folder'] && $docfile->fields['id_module'] == $this->fields['id_module'])
        {
            $docfile->createhistory();
            $docfile->fields['name'] = $this->fields['name'];
            $docfile->fields['size'] = $this->fields['size'];
            $docfile->fields['description'] = $this->fields['description'];
            $docfile->fields['readonly'] = $this->fields['readonly'];
            $docfile->fields['extension'] = $this->fields['extension'];
            $docfile->fields['id_user_modify'] = $this->fields['id_user_modify'];
            $docfile->fields['timestp_modify'] = $this->fields['timestp_create'];
            $docfile->draftfile = $this->getfilepath();
            $error = $docfile->save();
        }
        else
        {
            $docfile = new docfile();
            $docfile->fields = $this->fields;
            unset($docfile->fields['id']);
            unset($docfile->fields['id_docfile']);
            $docfile->fields['timestp_modify'] = $docfile->fields['timestp_create'];
            $docfile->fields['version'] = 1;
            $docfile->draftfile = $this->getfilepath();
            $error = $docfile->save();
        }

        // Le brouillon porte le seul exemplaire du contenu tant qu'il n'est pas publié
        if (!$error) $this->delete();
    }

}
