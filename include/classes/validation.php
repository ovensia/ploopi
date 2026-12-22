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
 * Gestion de la couche validation (table ploopi_validation)
 *
 * @package ploopi
 * @subpackage validation
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

class validation extends data_object
{
    /**
     * Constructeur de la classe
     */

    public function __construct()
    {
        parent::__construct('ploopi_validation','id');
    }

    /**
     * Génère l'identifiant d'un bloc de validateur
     *
     * @param int $id_object identifiant de l'objet
     * @param string $id_record identifiant de l'enregistrement
     * @param int $id_module identifiant du module
     *
     * @return string identifiant du bloc
     */

    public static function generateid($id_object = -1, $id_record = -1, $id_module = -1)
    {
        if ($id_module == -1) $id_module = $_SESSION['ploopi']['moduleid'];

        return md5("{$id_object}_{$id_record}_{$id_module}");
    }


    /**
     * Insère le bloc de sélection des validateurs pour un enregistrement d'un objet
     *
     * @param int $id_object identifiant de l'objet
     * @param string $id_record identifiant de l'enregistrement
     * @param int $id_module identifiant du module
     * @param unknown_type $id_action identifiant de l'action requise
     */

    public static function selectusers($id_object = 0, $id_record = '', $id_module = -1, $id_action = -1, $strTitle = null, $strForceValidationId = null)
    {
        $db = db::get();

        if ($id_module == -1) $id_module = $_SESSION['ploopi']['moduleid'];

        if (is_null($strTitle)) $strTitle = 'Validateurs';

        $strValidationId = is_null($strForceValidationId) ? self::generateid($id_object, $id_record, $id_module) : $strForceValidationId;

        session::set(array('ploopi', 'validation', $strValidationId), array('users_selected' => array(), 'groups_selected' => array()));

        $db->query("
            SELECT  id_validation, type_validation
            FROM    ploopi_validation
            WHERE   id_object = {$id_object}
            AND     id_record = '".$db->addslashes((string) $id_record)."'
            AND     id_module = '".$db->addslashes($id_module)."'
        ");

        while ($row = $db->fetchrow())
        {
            switch($row['type_validation'])
            {
                case 'user':
                    session::set(array('ploopi', 'validation', $strValidationId, 'users_selected', $row['id_validation']), $row['id_validation']);
                break;

                case 'group':
                    session::set(array('ploopi', 'validation', $strValidationId, 'groups_selected', $row['id_validation']), $row['id_validation']);
                break;
            }
        }

        // ploopi4 : recherche et sélection en pastilles (ploopi\userselect)
        if (userselect::modern())
        {
            userselect::form('validation', $strValidationId, $strTitle, 'ploopi_validation_userfilter_'.$strValidationId, crypt::queryencode("ploopi_op=validation_search_users&validation_id={$strValidationId}&id_action={$id_action}"), crypt::queryencode("ploopi_op=validation_select_user&validation_id={$strValidationId}"), 'Aucune accréditation');
            return;
        }

        ?>
        <a class="ploopi_validation_title" href="#" data-ploopi-switchdisplay="ploopi_validation_<?php echo $strValidationId; ?>">
            <p class="ploopi_va">
                <img src="<?php echo "{$_SESSION['ploopi']['template_path']}/img/validation/validation.png"; ?>">
                <span><?php echo $strTitle; ?></span>
            </p>
        </a>
        <div id="ploopi_validation_<?php echo $strValidationId; ?>" style="display:block;">
            <div class="ploopi_validation_search_form">
                <p class="ploopi_va">
                    <span>Recherche groupes/utilisateurs:&nbsp;</span>
                    <input type="text" id="ploopi_validation_userfilter_<?php echo $strValidationId; ?>" class="text" data-ploopi-enterclick="ploopi_validation_search_<?php echo $strValidationId; ?>">
                    <img id="ploopi_validation_search_<?php echo $strValidationId; ?>" data-ploopi-search="div_validation_search_result_<?php echo $strValidationId; ?>" data-ploopi-query="<?php echo str::htmlentities(crypt::queryencode("ploopi_op=validation_search_users&validation_id={$strValidationId}&id_action={$id_action}")); ?>" data-ploopi-field="ploopi_validation_userfilter_<?php echo $strValidationId; ?>" data-ploopi-param="ploopi_validation_userfilter" style="border:0px;cursor:pointer;" src="<?php echo "{$_SESSION['ploopi']['template_path']}/img/validation/search.png"; ?>">
                </p>
            </div>
            <div id="div_validation_search_result_<?php echo $strValidationId; ?>"></div>

            <div class="ploopi_validation_title">Sélection actuelle :</div>
            <div class="ploopi_validation_authorizedlist" id="div_validation_users_selected_<?php echo $strValidationId; ?>"<?php if (!empty($_SESSION['ploopi']['validation'][$strValidationId])) echo ' data-ploopi-load="'.str::htmlentities(crypt::queryencode("ploopi_op=validation_select_user&validation_id={$strValidationId}")).'"'; ?>>
            <?php if (empty($_SESSION['ploopi']['validation'][$strValidationId]['users_selected'])) echo 'Aucune accrédidation'; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Enregistre les validateurs pour un enregistrement d'un objet
     *
     * @param int $id_object identifiant de l'objet
     * @param string $id_record identifiant de l'enregistrement
     * @param int $id_module identifiant du module
     * @param string $strForceValidationId identifiant du bloc
     */

    public static function add($id_object = 0, $id_record = '', $id_module = -1, $strForceValidationId = null)
    {
        $db = db::get();

        if ($id_module == -1) $id_module = $_SESSION['ploopi']['moduleid'];

        $strValidationId = is_null($strForceValidationId) ? self::generateid($id_object, $id_record, $id_module) : $strForceValidationId;

        $db->query("DELETE FROM ploopi_validation WHERE id_object = {$id_object} AND id_record = '".$db->addslashes($id_record)."' AND id_module = {$id_module}");

        if (!empty($_SESSION['ploopi']['validation'][$strValidationId]['users_selected']))
        {
            foreach($_SESSION['ploopi']['validation'][$strValidationId]['users_selected'] as $id_user)
            {
                $validation = new self();
                $validation->fields =
                    array(
                        'id_module' => $id_module,
                        'id_record' => $id_record,
                        'id_object' => $id_object,
                        'type_validation' => 'user',
                        'id_validation' => $id_user
                    );
                $validation->save();

            }
        }

        if (!empty($_SESSION['ploopi']['validation'][$strValidationId]['groups_selected']))
        {
            foreach($_SESSION['ploopi']['validation'][$strValidationId]['groups_selected'] as $id_group)
            {
                $validation = new self();
                $validation->fields =
                    array(
                        'id_module' => $id_module,
                        'id_record' => $id_record,
                        'id_object' => $id_object,
                        'type_validation' => 'group',
                        'id_validation' => $id_group
                    );
                $validation->save();

            }
        }

        session::del(array('ploopi', 'validation', $strValidationId));
    }

    /**
     * Renvoie les informations de validation en fonction d'un utilisateur, d'un objet ou d'un enregistrement
     *
     * @param int $id_object identifiant de l'objet
     * @param string/array $id_record identifiant de l'enregistrement
     * @param int $id_module identifiant du module
     * @param int/array $id_val identifiant de l'utilisateur ou du groupe (omis ou 0 : tous). Une valeur
     *        vide ('', null, tableau vide), comme l'identifiant d'un visiteur anonyme, ne désigne
     *        personne : le résultat est vide, et non la liste de tous les validateurs
     * @param string $type_val type de validateur (user/group)
     * @return array validation
     */

    public static function get($id_object = 0, $id_record = '', $id_module = -1, $id_val = 0, $type_val = 'user')
    {
        $db = db::get();

        if ($id_module == -1) $id_module = $_SESSION['ploopi']['moduleid'];

        if ($id_val === '' || $id_val === null || $id_val === array()) return array();

        $id_val = is_array($id_val) ? array_map('intval', $id_val) : (int) $id_val;

        $sql =  "SELECT * FROM ploopi_validation WHERE id_module = {$id_module}";
        if ($id_object != 0) $sql .= " AND id_object = {$id_object}";
        if ($id_record != '')
        {
            if(is_array($id_record))
            {
                $value = '\'0';
                foreach($id_record as $id) $value .= '\',\''.$db->addslashes($id);
                $value .= '\'';

                $sql .= " AND id_record IN ({$value})";
            }
            else
                $sql .= " AND id_record = '".$db->addslashes($id_record)."'";
        }

        if (!empty($id_val))
        {
            if(is_array($id_val))
            {
                $id_val = implode(',',$id_val);
                switch($type_val)
                {
                    case 'user' : $sql .= " AND id_validation IN ({$id_val}) AND type_validation = 'user'"; break;
                    case 'group' : $sql .= " AND id_validation IN ({$id_val}) AND type_validation = 'group'"; break;
                }
            }
            else
            {
                switch($type_val)
                {
                    case 'user' : $sql .= " AND id_validation = {$id_val} AND type_validation = 'user'"; break;
                    case 'group' : $sql .= " AND id_validation = {$id_val} AND type_validation = 'group'"; break;
                }
            }
        }

        $db->query($sql);

        return($db->getarray());
    }

    /**
     * Supprime les informations de validation attachées à un objet/enregistrement/utilisateur
     *
     * @param int $id_object identifiant de l'objet
     * @param string $id_record identifiant de l'enregistrement
     * @param int $id_module identifiant du module
     * @param int $id_val identifiant de l'utilisateur ou du groupe
     * @param string $type_val type de validateur (user/group)
     */
    public static function remove($id_object = 0, $id_record = '', $id_module = -1, $id_val = 0, $type_val = 'user')
    {
        $db = db::get();

        if ($id_module == -1) $id_module = $_SESSION['ploopi']['moduleid'];

        $sql = "DELETE FROM ploopi_validation WHERE id_module = {$id_module}";
        if ($id_object != 0) $sql .= " AND id_object = {$id_object}";
        if ($id_record != '') $sql .= " AND id_record = '".$db->addslashes($id_record)."'";
        if ($id_val != 0)
        {
            switch($type_val)
            {
                case 'user' : $sql .= " AND id_validation = ".(int) $id_val." AND type_validation = 'user'"; break;
                case 'group' : $sql .= " AND id_validation = ".(int) $id_val." AND type_validation = 'group'"; break;
            }
        }

        $db->query($sql);
    }

}
