<?php
/*
    Copyright (c) 2007-2018 Ovensia
    Copyright (c) 2010 HeXad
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
 * Gestion des formulaires
 *
 * @package forms
 * @subpackage form
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */


/**
 * Autres dépendances
 */

include_once './modules/forms/classes/formsField.php';
include_once './modules/forms/classes/formsGraphic.php';
include_once './modules/forms/classes/formsGroup.php';
include_once './modules/forms/classes/formsBooleanParser.php';
include_once './modules/forms/classes/formsArithmeticParser.php';

/**
 * Classe d'accès à la table ploopi_mod_forms_form
 *
 * @package forms
 * @subpackage form
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

class formsForm extends ploopi\data_object
{
    /**
     * Tableau des champs du formulaire
     * @var array
     */

    private $_arrFields;

    /**
     * Tableau des champs et séparateurs du formulaire
     * @var array
     */

    private $_arrFieldsWithSep;

    /**
     * @var Nom de la table associée au formulaire
     */
    private $_strTablename = null;

    private static $_arrOperators = array(
        'eq' => '=',
        'gt' => '>',
        'lt' => '<',
        'ge' => '>=',
        'le' => '<=',
        'ne' => '<>'
    );

    /**
     * Champs statiques d'un formulaire (date de validation, utilisateur, groupe, ip)
     */

    private static $_arrStaticFields = array();

    private static function _initStaticFields()
    {
        if (empty(self::$_arrStaticFields))
        {
            ploopi\module::init('forms');
            self::$_arrStaticFields = array(
                'date_validation' => _FORMS_DATEVALIDATION,
                'user_login' => _FORMS_USER,
                'workspace_label' => _FORMS_WORKSPACE,
                'ip' => _FORMS_IP
            );
        }
    }

    /**
     * Traduit une date FR au format XLS (timestamp unix)
     */

    private static function _dateFrToXls($strDate)
    {

        if (empty($strDate)) return '';

        $arrDate = explode(' ', $strDate);
        $intTs = ploopi\date::timestamp2unixtimestamp(ploopi\date::local2timestamp($arrDate[0], isset($arrDate[1]) ? $arrDate[1] : '00:00:00'));

        return empty($intTs) ? '' : $intTs;
    }

    /**
     * Retourne le nom de la variable pour le stockage temporaire des données (cookie/session)
     */

    public static function getVarName($intIdForm) { return sprintf("form_values_%d_%d", $intIdForm, $_SESSION['ploopi']['userid']); }

    /**
     * Retourne les champs statiques du formulaire
     * @return array tableau contenant les champs
     */

    public static function getStaticFields()
    {
        self::_initStaticFields();
        return self::$_arrStaticFields;
    }

    /**
     * Constructeur de la classe
     *
     * @return form
     */

    public function __construct()
    {
        parent::__construct('ploopi_mod_forms_form');
        self::_initStaticFields();
        $this->_arrFields = null;
        $this->_arrFieldsWithSep = null;
    }

    /**
     * Gère le clone
     */

    public function __clone()
    {
        // Stock ancien ID
        $intOldId = $this->fields['id'];
        $strOldTableName = $this->getDataTableName();

        // Personnalisation du clone
        $this->new = true;
        $this->fields['label'] = 'Clone de '.$this->fields['label'];
        $this->fields['id'] = null;
        $this->fields['viewed'] = 0;

        // Enregistrement du clone pour récupérer une nouvel ID
        $this->save();

        // Correspondances de clones
        $arrGroups = array();
        $arrFields = array();

        // Clonage des groupes
        $objDoc = new ploopi\data_object_collection('formsGroup');
        $objDoc->add_where('id_form = %d', $intOldId);
        foreach($objDoc->get_objects() as $obj)
        {
            $objClone = clone $obj;
            $objClone->fields['id_form'] = $this->fields['id'];
            $objClone->save();

            $arrGroups[$obj->fields['id']] = $objClone;
        }

        // Clonage des champs
        $objDoc = new ploopi\data_object_collection('formsField');
        $objDoc->add_where('id_form = %d', $intOldId);
        $objDoc->add_orderby('position');
        foreach($objDoc->get_objects() as $obj)
        {
            $objClone = clone $obj;
            $objClone->fields['id_form'] = $this->fields['id'];

            // Récupération du bon groupe (le clone)
            if (isset($arrGroups[$objClone->fields['id_group']])) $objClone->fields['id_group'] = $arrGroups[$objClone->fields['id_group']]->fields['id'];
            $objClone->quicksave();

            $arrFields[$obj->fields['id']] = $objClone;
        }

        // Clonage des graphiques
        $objDoc = new ploopi\data_object_collection('formsGraphic');
        $objDoc->add_where('id_form = %d', $intOldId);
        foreach($objDoc->get_objects() as $obj)
        {
            $objClone = clone $obj;
            $objClone->fields['id_form'] = $this->fields['id'];

            // Récupération des bons champs (clones)
            for ($i=1;$i<=5;$i++) if (isset($arrFields[$objClone->fields["line{$i}_field"]])) $objClone->fields["line{$i}_field"] = $arrFields[$objClone->fields["line{$i}_field"]]->fields['id'];

            $objClone->save();
        }

        // Il faut impacter la composition des groupes avec les nouveaux champs
        foreach($arrGroups as $objGroup)
        {
            $arrConditions = $objGroup->getConditions();
            foreach($arrConditions as $key => $row) if (isset($arrFields[$arrConditions[$key]['field']])) $arrConditions[$key]['field'] = $arrFields[$arrConditions[$key]['field']]->fields['id'];

            $objGroup->fields['conditions'] = ploopi\crypt::serialize($arrConditions);
            $objGroup->save();
        }
    }

    /**
     * Enregistre le formulaire
     *
     * @return int indentifiant du formulaire
     */

    public function save($booUpdateTable = true)
    {
        $booIsNew = $this->isnew();

        $res = parent::save();

        if ($booIsNew && $booUpdateTable) $this->generateTable();
        $this->updateMetabase();

        return $res;
    }

    /**
     * Enregistre le formulaire sans traitement
     *
     * @return int indentifiant du formulaire
     */

    public function quicksave() { return parent::save(); }

    /**
     * Supprime le formulaire
     */

    public function delete()
    {
        // Suppression des champs du formulaire
        foreach($this->getFields(true) as $objField) $objField->delete();

        // Suppression des graphiques du formulaire
        foreach($this->getGraphics() as $objGraphic) $objGraphic->delete();

        // Suppression des groupes du formulaire
        foreach($this->getGroups() as $objGroup) $objGroup->delete();

        // Suppression de la métabase associée
        $this->removeMetabase();

        // Suppression de la représentation physique du formulaire
        $this->_dropTable();

        // Suppression de la représentation conceptuelle du formulaire
        return parent::delete();
    }

    /**
     * Retourne une liste d'identifiants d'espaces de travail.
     * Application de la vue aux données d'un formulaire.
     */

    public function viewWorkspaces()
    {

        switch($this->fields['option_view'])
        {
            default:
            case 'private':
                $strWorkspaces = $_SESSION['ploopi']['workspaceid'];
            break;

            case 'desc':
                if (isset($_SESSION['ploopi']['workspaces'][$_SESSION['ploopi']['workspaceid']]['parents'])) $arrWorkspaces = explode(';',$_SESSION['ploopi']['workspaces'][$_SESSION['ploopi']['workspaceid']]['parents']);
                else $arrWorkspaces = array();
                $arrWorkspaces[] = $_SESSION['ploopi']['workspaceid'];
                $strWorkspaces = implode(',', $arrWorkspaces);
            break;

            case 'asc':
                $objWorkspace = new ploopi\workspace();
                $objWorkspace->open($_SESSION['ploopi']['workspaceid']);
                $arrWorkspaces = array_keys($objWorkspace->getChildren());
                $arrWorkspaces[] = $_SESSION['ploopi']['workspaceid'];
                $strWorkspaces = implode(',', $arrWorkspaces);
            break;

            case 'global':
                $strWorkspaces = '';
            break;
        }

        return $strWorkspaces;
    }

    /**
     * Initialise le nom utilisé pour la table physique
     */

    private function _setDataTableName()
    {
        $this->_strTablename = sprintf("form_%d_%d", $this->fields['id_module'], $this->fields['id']);
    }

    /**
     * Retourne le nom utilisé pour la table physique
     */

    public function getDataTableName()
    {
        $this->_setDataTableName();
        return $this->_strTablename;
    }

    /**
     * Retourne la liste des graphiques
     *
     * @return array tableau des graphiques indexés par les identifiants
     */

    public function getGraphics()
    {
        $objDOC = new ploopi\data_object_collection('formsGraphic');
        $objDOC->add_where('id_form = %d', $this->fields['id']);
        return $objDOC->get_objects(true);
    }

    /**
     * Retourne la liste des groupes
     *
     * @return array tableau des groupes indexés par les identifiants
     */

    public function getGroups()
    {
        $objDOC = new ploopi\data_object_collection('formsGroup');
        $objDOC->add_where('id_form = %d', $this->fields['id']);
        return $objDOC->get_objects(true);
    }

    /**
     * Retourne la liste des champs du formulaire
     *
     * @param boolean $booWidthSep true si on souhaite récupérer également les séparateurs
     * @return array tableau des champs indexés par les identifiants
     */

    public function getFields($booNotOnlyFields = false)
    {
        if ($booNotOnlyFields)
        {
            if (is_null($this->_arrFieldsWithSep))
            {
                $objDOC = new ploopi\data_object_collection('formsField');
                $objDOC->add_where('id_form = %d', $this->fields['id']);
                $objDOC->add_orderby('position');

                $this->_arrFieldsWithSep = $objDOC->get_objects(true);
            }

            return $this->_arrFieldsWithSep;
        }
        else
        {
            if (is_null($this->_arrFields))
            {
                $objDOC = new ploopi\data_object_collection('formsField');
                $objDOC->add_where('id_form = %d', $this->fields['id']);
                $objDOC->add_where('`separator` = 0');
                $objDOC->add_where('`html` = 0');
                $objDOC->add_where('`captcha` = 0');
                $objDOC->add_orderby('position');

                $this->_arrFields = $objDOC->get_objects(true);
            }

            return $this->_arrFields;
        }
    }

    /**
     * Retourne les titres de colonnes
     * @return array titres de colonnes
     */

    public function getTitles()
    {
        // Tableau des titres de colonnes
        $arrTitles = array();

        foreach(self::$_arrStaticFields as $strKey => $strValue)
        {
            $booDisplay = false;
            switch($strKey)
            {
                case 'date_validation':
                    $booDisplay = ($this->fields['option_displaydate']);
                break;

                case 'user_login':
                    $booDisplay = ($this->fields['option_displayuser']);
                break;

                case 'workspace_label':
                    $booDisplay = ($this->fields['option_displaygroup']);
                break;

                case 'ip':
                    $booDisplay = ($this->fields['option_displayip']);
                break;
            }

            $arrTitles[$strKey] = array('label' => $strValue, 'exportview' => $booDisplay, 'arrayview' => $booDisplay, 'wceview' => false, 'adminonly' => false, 'type' => '', 'format' => 'string');
        }

        foreach($this->getFields() as $strKey => $objField)
        {
            $arrTitles[$strKey] = array(
                'label' => $objField->fields['name'],
                'exportview' => $objField->fields['option_exportview'],
                'arrayview' => $objField->fields['option_arrayview'],
                'wceview' => $objField->fields['option_wceview'],
                'adminonly' => $objField->fields['option_adminonly'],
                'type' => $objField->fields['type'],
                'format' => $objField->fields['format']
            );
        }

        return $arrTitles;
    }


    /**
     * Retourne le nombre de lignes du formulaire en fonction du filtre saisie par jour/utilisateur
     * @return int nombre de lignes du formulaire
     */

    public function getNumRowsOnly()
    {
        if (!$this->fields['option_onlyone'] && !$this->fields['option_onlyoneday']) return 0;

        $objQuery = new ploopi\query_select();
        $objQuery->add_select('count(*) as c');
        $objQuery->add_from($this->getDataTableName());

        if ($this->fields['option_onlyone']) $objQuery->add_where('user_id = %d', $_SESSION['ploopi']['userid']);
        if ($this->fields['option_onlyoneday']) $objQuery->add_where('LEFT(date_validation,8) = %s', substr(ploopi\date::createtimestamp(), 0, 8));

        return current($objQuery->execute()->getarray(true));
    }


    /**
     * Retourne le nombre de lignes du formulaire en fonction de la visibilité de l'utilisateur sur les données
     * @param boolean $booWorkspaceFilter true si on souhaite appliquer le filtrage par espace de travail
     * @return int nombre de lignes du formulaire
     */

    public function getNumRows($booWorkspaceFilter = false)
    {
        $objQuery = new ploopi\query_select();
        $objQuery->add_select('count(*) as c');
        $objQuery->add_from($this->getDataTableName());

        /**
         * Filtrage en fonction de la vue du module sur les espaces
         */
        if ($booWorkspaceFilter)
        {
            $arrWorkspaces = $this->viewWorkspaces();
            if (!empty($arrWorkspaces)) $objQuery->add_where('workspace_id IN (%e)', array($arrWorkspaces));
        }

        return current($objQuery->execute()->getarray(true));
    }

    /**
     * Génère l'objet "ploopi_query" contenant la requête SQL permettant de lire les données du formulaire dans la base de données
     * @param boolean $booWorkspaceFilter true si on souhaite appliquer le filtrage par espace de travail
     * @param boolean $booBackupFilter true si on souhaite appliquer l'archivage des données
     * @param array $arrFilter tableau permettant d'appliquer un filtre de recherche
     * @param array $arrOrderBy tableau permettant de définir le tri
     * @param integer $intNumPage numéro de la page à afficher
     * @param boolean $booFieldNamesAsKey true pour utiliser les noms de champs comme clé du tableau de données
     * @return ploopi_query la requête préparée
     */

    public function getQuery($booWorkspaceFilter = false, $booBackupFilter = false, $arrFilter = array(), $arrOrderBy = array(), $intNumPage = 0, $booFieldNamesAsKey = false, $booExport = false, $booRawData = false, $booDelete = false)
    {
        // L'utilisateur est admin ?
        $booIsAdmin = ploopi\acl::isactionallowed(_FORMS_ACTION_ADMIN, -1, $this->fields['id_module']);

        /**
         * Tableau contenant les champs du formulaire
         */
        $arrObjField = $this->getFields();

        /**
         * Structure de base de la requête de consultation des données du formulaire
         */
        $objQuery = $booDelete ? new ploopi\query_delete() : new ploopi\query_select();

        $objQuery->add_from('`'.$this->getDataTableName().'` rec');

        /**
         * Suppression : seulement les réponses que l'utilisateur pourrait supprimer une à une
         * (@see isRecordEditable)
         */
        if ($booDelete && !ploopi\acl::isadmin())
        {
            switch($this->fields['option_modify'])
            {
                case 'user':
                    $objQuery->add_where('rec.`user_id` = %d', $_SESSION['ploopi']['userid']);
                break;

                case 'group':
                    $objQuery->add_where('rec.`workspace_id` = %d', $_SESSION['ploopi']['workspaceid']);
                break;

                case 'all':
                break;

                default:
                    $objQuery->add_where('1 = 0');
                break;
            }
        }

        // Requête de suppression : pas besoin de sélectionner les champs
        if (!$booDelete)
        {
            /**
             * Attention, si booExport = true, on adapte la requête pour ne récupérer que les champs exportables (pour ne pas retraiter les données ensuite)
             */

            // Seul l'admin peut exporter le champ ID, par contre on en a besoin en visu
            if (!$booExport || ploopi\acl::isactionallowed(_FORMS_ACTION_ADMIN, -1, $this->fields['id_module'])) $objQuery->add_select('rec.`#id` as `id`');

            // Les données brutes (graphiques) ont toujours besoin de la date de réponse : les
            // graphiques chronologiques étaient vides sans l'option « afficher la date »
            if ($booExport || $booRawData || $this->fields['option_displaydate'])
            {
                if ($booRawData) $objQuery->add_select('rec.`date_validation`');
                else $objQuery->add_select("CONCAT(SUBSTRING(rec.`date_validation`, 7, 2), '/', SUBSTRING(rec.`date_validation`, 5, 2), '/', SUBSTRING(rec.`date_validation`, 1, 4), ' ', SUBSTRING(rec.`date_validation`, 9, 2), ':', SUBSTRING(rec.`date_validation`, 11, 2), ':', SUBSTRING(rec.`date_validation`, 13, 2)) as `date_validation`");
            }

            /**
             * Construction des jointures sur les champs statiques (ip, user, etc...)
             */
            $objQuery->add_select('rec.`user_id`');

            if ($booExport || $this->fields['option_displayuser'])
            {

                $objQuery->add_leftjoin('ploopi_user pu ON pu.id = rec.user_id');
                $objQuery->add_select('pu.login as `user_login`');
                $objQuery->add_select('pu.firstname as `user_firstname`');
                $objQuery->add_select('pu.lastname as `user_lastname`');
            }

            $objQuery->add_select('rec.`workspace_id`');

            if ($booExport || $this->fields['option_displaygroup'])
            {
                $objQuery->add_leftjoin('ploopi_workspace pw ON pw.id = rec.workspace_id');
                $objQuery->add_select('pw.label as `workspace_label`');
                $objQuery->add_select('pw.code as `workspace_code`');
            }

            if ($booExport || $this->fields['option_displayip']) $objQuery->add_select('rec.`ip`');
        }



        /**
         * Filtrage en fonction de la vue du module sur les espaces
         */
        if ($booWorkspaceFilter)
        {
            $arrWorkspaces = $this->viewWorkspaces();
            if (!empty($arrWorkspaces)) $objQuery->add_where('workspace_id IN (%e)', array($arrWorkspaces));
        }

        /**
         * Filtrage en fonction des paramètres d'archivage
         */
        if ($booBackupFilter)
        {
            if (empty($_SESSION['forms'][$this->fields['id']]['unlockbackup']))
            {
                foreach($this->_getBackupLimits() as $strLimit) $objQuery->add_where('rec.date_validation >= %s', $strLimit);
            }
        }



        if (!$booDelete)
        {
            /**
             * Sélection des champ
             */

            foreach($arrObjField as $objField)
            {
                // Choix de la colonne en fonction de critères multiples
                // 1. Export ou affichage + visibilité
                // 2. Droit admin (les données brutes ne servent qu'au calcul des graphiques)
                if ($objField->fields[$booExport ? 'option_exportview' : 'option_arrayview'] && ($booIsAdmin || $booRawData || !$objField->fields['option_adminonly']))
                {
                    $strAlias = $booFieldNamesAsKey ? $objField->fields['fieldname'] : $objField->fields['id'];
                    // Traitement spécial des données DATE
                    // Pas l'idéal de faire ça au niveau SQL mais permet d'éviter un post traitement
                    if ($objField->fields['format'] == 'date')
                        $strSelect = $booRawData ? "IF(rec.`{$objField->fields['fieldname']}` = 0, '', CONCAT(rec.`{$objField->fields['fieldname']}`, '000000'))" : "IF(rec.`{$objField->fields['fieldname']}` = 0, '', CONCAT(SUBSTRING(rec.`{$objField->fields['fieldname']}`,7,2), '/', SUBSTRING(rec.`{$objField->fields['fieldname']}`,5,2), '/', SUBSTRING(rec.`{$objField->fields['fieldname']}`,1,4)))";
                    else
                        $strSelect = "rec.`{$objField->fields['fieldname']}`";

                    // Ajout du select
                    $objQuery->add_select("{$strSelect} as `{$strAlias}`");
                }
            }
        }
        else $objQuery->add_delete('rec');

        /**
         * Application du filtre utilisateur
         */
        foreach($arrFilter as $strIdField => $arrFieldFilter)
        {
            foreach($arrFieldFilter as $row)
            {
                $strFieldName = '';

                // On stocke la valeur du filtre dans un tableau (pour traitement générique)
                switch($row['op'])
                {
                    case 'in':
                        // Découpage sur la caractère ","
                        $arrValues = explode(',', $row['value']);
                    break;

                    case 'between':
                        // Découpage sur la caractère ";"
                        $arrValues = explode(';', $row['value']);
                        // Contrôle du nombre de valeurs (2 attendues)
                        if (sizeof($arrValues) < 2) $arrValues[1] = '';
                    break;

                    default:
                        $arrValues = array($row['value']);
                    break;
                }

                if (is_numeric($strIdField)) // Filtre sur champ dynamique du formulaire
                {
                    // Champ réservé aux administrateurs : ni filtre, ni tri
                    if (isset($arrObjField[$strIdField]) && ($booIsAdmin || !$arrObjField[$strIdField]->fields['option_adminonly']))
                    {
                        $strFieldName = "rec.`{$arrObjField[$strIdField]->fields['fieldname']}`";

                        /**
                         * Traitement spécial sur les données du filtre en fonction du format du champ
                         * Par exemple, si l'utilisateur saisit une date, on la transforme
                         */
                        switch ($arrObjField[$strIdField]->fields['format'])
                        {
                            case 'date':
                                foreach($arrValues as $key => $null) $arrValues[$key] = substr(ploopi\date::local2timestamp($arrValues[$key]), 0, 8);
                            break;

                            case 'time':
                                /**
                                 * @todo : time format
                                 */
                            break;

                        }
                    }

                }
                else // Filtre sur champ statique (ip, user, etc...)
                {
                    switch($strIdField)
                    {
                        case 'user_login': $strFieldName = 'rec.`user_login`'; break;
                        case 'workspace_label': $strFieldName = 'rec.`workspace_label`'; break;
                        case 'ip': $strFieldName = 'rec.`ip`'; break;
                        case 'date_validation':
                            $strFieldName = 'rec.`date_validation`';
                            foreach($arrValues as $key => $value)
                            {
                                $arrDT = explode(' ', $value);
                                // Date et heure
                                if (sizeof($arrDT) >= 2) $arrValues[$key] = ploopi\date::local2timestamp($arrDT[0], $arrDT[1]);
                                // Date seule
                                else
                                {
                                    $arrValues[$key] = ploopi\date::local2timestamp($arrDT[0]);
                                    // Cas particulier: recherche exacte sur date seule
                                    if ($row['op'] == '=')
                                    {
                                        $row['op'] = 'begin';
                                        $arrValues[$key] = substr($arrValues[$key], 0, 8);
                                    }
                                }
                            }
                        break;
                        default: $strFieldName = ''; break;
                    }
                }

                // Intégration du filtre dans la requête SQL
                if (!empty($strFieldName))
                {
                    switch($row['op'])
                    {
                        case '=':
                        case '>':
                        case '<':
                        case '>=':
                        case '<=':
                        case '<>':
                            $objQuery->add_where("{$strFieldName} {$row['op']} %s", $arrValues[0]);
                        break;

                        case 'eq':
                        case 'gt':
                        case 'lt':
                        case 'ge':
                        case 'le':
                        case 'ne':
                            $objQuery->add_where("{$strFieldName} ".self::$_arrOperators[$row['op']]." %s", $arrValues[0]);
                        break;

                        case 'in':
                            $objQuery->add_where("{$strFieldName} in (%t)", array($arrValues));
                        break;

                        case 'between':
                            $objQuery->add_where("{$strFieldName} between %s and %s", $arrValues);
                        break;

                        case 'begin':
                            $objQuery->add_where("{$strFieldName} like %s", "{$arrValues[0]}%");
                        break;

                        case 'like':
                            $objQuery->add_where("{$strFieldName} like %s", "%{$arrValues[0]}%");
                        break;

                        default:
                            // Filtre inapplicable : il n'élargit pas une suppression
                            if ($booDelete) $objQuery->add_where('1 = 0');
                        break;
                    }
                }
                elseif ($booDelete) $objQuery->add_where('1 = 0');
            }
        }



        if (!$booDelete)
        {

            /**
             * Application du critère de tri
             */

            foreach($arrOrderBy as $strIdField => $strWay)
            {
                if (is_numeric($strIdField)) // Filtre sur champ dynamique du formulaire
                {
                    // Même règle que pour le filtre
                    $strFieldName = isset($arrObjField[$strIdField]) && ($booIsAdmin || !$arrObjField[$strIdField]->fields['option_adminonly']) ? "rec.`{$arrObjField[$strIdField]->fields['fieldname']}`" : '';
                }
                else // Filtre sur champ statique (ip, user, etc...)
                {
                    switch($strIdField)
                    {
                        case 'user_login': $strFieldName = 'rec.`user_login`'; break;
                        case 'workspace_label': $strFieldName = 'rec.`workspace_label`'; break;
                        case 'date_validation': $strFieldName = 'rec.`date_validation`'; break;
                        case 'ip': $strFieldName = 'rec.`ip`'; break;
                        default: $strFieldName = ''; break;
                    }
                }


                if ($strFieldName != '' && in_array($strWay, array('ASC', 'DESC'))) $objQuery->add_orderby("{$strFieldName} {$strWay}");
            }

            /**
             * Application de la clause LIMIT
             */

            if (!empty($this->fields['nbline']) && !empty($intNumPage) && is_numeric($this->fields['nbline']) && is_numeric($intNumPage))
            {
                $intLimitStart = ($intNumPage-1)*$this->fields['nbline'];

                $objQuery->add_limit("{$intLimitStart}, {$this->fields['nbline']}");
            }
        }

        return $objQuery;
    }



    /**
     * Retourne toutes les données brutes du formulaire
     * @return array données du formulaire
     */

    public function getRawData()
    {
        $arrData = array();

        // Lecture des champs du formulaire
        $arrObjFields = $this->getFields();

        // Lecture des données
        $objQuery = new ploopi\query_select();
        $objQuery->add_from('`'.$this->getDataTableName().'` rec');
        $objQuery->add_orderby('`#id`');

        $objRs = $objQuery->execute();

        while ($row = $objRs->fetchrow()) {

            foreach($arrObjFields as $objField) {
                $arrData[$row['#id']]['C'.$objField->fields['position']] = $row[$objField->fields['fieldname']];
            }
        }

        return $arrData;
    }

    /**
     * Retourne les données filtrées du formulaire ainsi que le nombre de ligne (avec filtre, toutes pages comprises)
     * @param boolean $booWorkspaceFilter true si on souhaite appliquer le filtrage par espace de travail
     * @param boolean $booBackupFilter true si on souhaite appliquer l'archivage des données
     * @param array $arrFilter tableau permettant d'appliquer un filtre de recherche
     * @param array $arrOrderBy tableau permettant de définir le tri
     * @param integer $intNumPage numéro de la page à afficher
     * @param boolean $booFieldNamesAsKey true pour utiliser les noms de champs comme clé du tableau de données
     * @return array données du formulaire
     */

    public function getData($booWorkspaceFilter = false, $booBackupFilter = false, $arrFilter = array(), $arrOrderBy = array(), $intNumPage = 0, $booFieldNamesAsKey = false, $booExport = false, $booRawData = false, $booDelete = false)
    {
        /**
         * Construction de la requête
         * @var ploopi_query
         */
        $objQuery = $this->getQuery($booWorkspaceFilter, $booBackupFilter, $arrFilter, $arrOrderBy, $intNumPage, $booFieldNamesAsKey, $booExport, $booRawData, $booDelete);


        if ($booDelete)
        {
            $objQuery->execute();
            return null;
        }

        /**
         * Requête spéciale pour compter les enregistrements (sans "limit")
         * @var ploopi_query
         */
        $objCount = clone $objQuery;
        $objCount->remove_select();
        $objCount->add_select('count(*) as c');
        $objCount->remove_limit();

        /**
         * Retourne les données de la page sélectionnée et le nombre d'enregistrement total
         */
        return array($objQuery->execute()->getArray(), current($objCount->execute()->getarray(true)));
    }

    /**
     * Suppression des données selon le filtre utilisateur
     */
    public function deleteData()
    {
        ploopi\session::set(array('forms', $this->fields['id']), array());
        ploopi\session::setvar('filter', null);
        ploopi\session::setvar('formfilter', null);

        $this->prepareData(false, false, false, false, true);

        // Doit on recalculer les données ? (uniquement si agrégat)
        $booCalculation = false;
        $booAggregate = false;

        foreach($this->getFields() as $objField)
        {
            if ($objField->fields['type'] == 'calculation')
            {
                $booCalculation = true;

                // On va détecter si le calcul fait appel à un agrégat (dans ce cas il faut recalculer toutes les données du formulaire)
                $objParser = new formsArithmeticParser($objField->fields['formula']);

                // Extraction des variables de l'expression
                $arrVars = $objParser->getVars();

                // Pour chaque variable attendue dans l'expression
                foreach($arrVars as $strVar)
                {
                    // Analyse de la variable
                    if (preg_match('/C([0-9]+)_?([A-Z]{0,3})/', $strVar, $arrMatches) > 0)
                    {
                        if (!empty($arrMatches[2])) $booAggregate = true;
                    }
                }
            }
        }

        if ($booAggregate) $this->calculate();
    }


    /**
     * Suppression des données plus anciennes qu'une date
     */
    public function deleteToDate($intTs)
    {
        $objQuery = new ploopi\query_delete();
        $objQuery->add_from('`'.$this->getDataTableName().'`');
        $objQuery->add_where('`date_validation` <= %d', $intTs);
        $objQuery->execute();
    }


    /**
     * Prépare les données du formulaire et les retourne.
     * Récupère les paramètres de la page, prépare la session, configuration du filtre de recherche et du tri.
     * @param boolean $booUnlockPageLimit
     * @return array
     */

    public function prepareData($booUnlockPageLimit = false, $booFieldNamesAsKey = false, $booExport = false, $booRawData = false, $booDelete = false)
    {
        $ploopi_op = isset($_REQUEST['ploopi_op']) ? $_REQUEST['ploopi_op'] : (isset($_REQUEST['op']) ? $_REQUEST['op'] : '');

        // GET GPC
        if (isset($_GET['reset']))
        {
            ploopi\session::set(array('forms', $this->fields['id']), array());
            ploopi\session::setvar('filter', null);
            ploopi\session::setvar('formfilter', null);
        }
        if (isset($_GET['page'])) ploopi\session::set(array('forms', $this->fields['id'], 'page'), $_GET['page']);
        if (isset($_GET['orderby'])) ploopi\session::set(array('forms', $this->fields['id'], 'orderby'), $_GET['orderby']);
        if (isset($_GET['option'])) ploopi\session::set(array('forms', $this->fields['id'], 'option'), $_GET['option']);
        // La case « Afficher les enregistrements archivés » fait partie du filtre
        if (isset($_REQUEST['unlockbackup']) && ploopi\acl::isactionallowed(_FORMS_ACTION_FILTER)) ploopi\session::set(array('forms', $this->fields['id'], 'unlockbackup'), $_REQUEST['unlockbackup']);

        // VERIF SESSION
        if (!isset($_SESSION['forms'][$this->fields['id']]['page']) || $ploopi_op == 'forms_filter') ploopi\session::set(array('forms', $this->fields['id'], 'page'), 1);
        if (!isset($_SESSION['forms'][$this->fields['id']]['orderby'])) ploopi\session::set(array('forms', $this->fields['id'], 'orderby'), 'date_validation');
        if (!isset($_SESSION['forms'][$this->fields['id']]['option'])) ploopi\session::set(array('forms', $this->fields['id'], 'option'), ($_SESSION['forms'][$this->fields['id']]['orderby'] == 'datevalidation') ? 'DESC' : '');
        if (!isset($_SESSION['forms'][$this->fields['id']]['unlockbackup'])) ploopi\session::set(array('forms', $this->fields['id'], 'unlockbackup'), 0);

        /**
         * Récupération du filtre de recherche
         */

        $arrFilter = array();
        $arrFormFilter = array();

        if (ploopi\acl::isactionallowed(_FORMS_ACTION_FILTER))
        {
            if ($ploopi_op != 'forms_filter') // Lecture session
            {
                $arrFilter = ploopi\session::getvar('filter');
                if (!is_array($arrFilter)) $arrFilter = array();

                // Tableau spécifique pour le formulaire
                $arrFormFilter = ploopi\session::getvar('formfilter');
                if (!is_array($arrFormFilter)) $arrFormFilter = array();
            }

            $intI = 1;
            while (isset($_POST["filter_value_{$intI}"]) && $_POST["filter_value_{$intI}"] != '')
            {
                $arrFormFilter[$intI] = array('field' => $_POST["filter_field_{$intI}"], 'op' => $_POST["filter_op_{$intI}"], 'value' => $_POST["filter_value_{$intI}"]);
                $arrFilter[$_POST["filter_field_{$intI}"]][] = array('op' => $_POST["filter_op_{$intI}"], 'value' => $_POST["filter_value_{$intI}"]);
                $intI++;
            }

            ploopi\session::setvar('filter', $arrFilter);
            ploopi\session::setvar('formfilter', $arrFormFilter);
        }

        /**
         * Récupération du critère de tri
         */
        $arrOrderBy = array();
        $arrOrderBy[$_SESSION['forms'][$this->fields['id']]['orderby']] = $_SESSION['forms'][$this->fields['id']]['option'];

        /**
         * Sélection page
         */

        if ($this->fields['nbline'] > 0 && !$booUnlockPageLimit) list($arrData, $intNumRows) = $this->getData(true, true, $arrFilter, $arrOrderBy, $_SESSION['forms'][$this->fields['id']]['page'], $booFieldNamesAsKey, $booExport, $booRawData, $booDelete);
        else list($arrData, $intNumRows) = $this->getData(true, true, $arrFilter, $arrOrderBy, 0, $booFieldNamesAsKey, $booExport, $booRawData, $booDelete);

        return array($arrData, $intNumRows, $arrFormFilter);
    }

    /**
     * Affiche les données du tableau dans un format bureautique (csv, xls, xml, html)
     * @param string $strFormat format souhaité (csv, xls, xml, html)
     */

    public function export($strFormat, $booExport = true)
    {
        set_time_limit(300);

        // Lecture des données
        list($arrData) = $this->prepareData(true, true, $booExport, false);

        // Suppression de la colonne 'id' pour l'impression (autorisé en export)
        if (!$booExport && !empty($arrData))
        {
            foreach(array_keys($arrData) as $strKey)
            {
                unset($arrData[$strKey]['id']);
                unset($arrData[$strKey]['user_id']);
                unset($arrData[$strKey]['user_firstname']);
                unset($arrData[$strKey]['user_lastname']);
                unset($arrData[$strKey]['workspace_id']);
                unset($arrData[$strKey]['workspace_code']);
            }
        }


        // Le format vient de la requête (forms_export_format) : il entre dans un nom de
        // fichier, un entête HTTP et une commande unoconv — lettres et chiffres seulement
        $strFormat = preg_replace('@[^a-z0-9]@', '', strtolower((string)$strFormat));

        $strFileName = "export.{$strFormat}";

        header('Content-Type: ' . ploopi\fs::getmimetype($strFileName));
        header('Content-Disposition: attachment; Filename="'.$strFileName.'"');
        header('Cache-Control: private');
        header('Pragma: private');

        ploopi\buffer::clean();

        switch($strFormat)
        {
            case 'csv':
                // Lecture des paramètres CSV
                $strFormat = ploopi\param::get('forms_export_csvextension', $this->fields['id_module']);
                $strFieldSep = str_replace('(tab)',"\t", (string) ploopi\param::get('forms_export_fieldseparator', $this->fields['id_module']));
                $strLineSep = str_replace(array('(cr)', '(lf)'), array("\r", "\n"), (string) ploopi\param::get('forms_export_lineseparator', $this->fields['id_module']));
                $strTextSep = ploopi\param::get('forms_export_textseparator', $this->fields['id_module']);

                if (empty($strFormat)) $strFormat = 'csv';
                if (empty($strFieldSep)) $strFieldSep = ',';
                if (empty($strLineSep)) $strLineSep = "\n";
                if (empty($strTextSep)) $strTextSep = '"';

                $arrOptions = array(
                    'strFieldSep' => $strFieldSep,
                    'strLineSep' => $strLineSep,
                    'strTextSep' => $strTextSep,
                );

                // Un champ non présenté à la saisie reste nul en base
                echo ploopi\arr::tocsv(ploopi\arr::map('strval', $arrData), $arrOptions);
            break;

            case 'xlsx':
            case 'xls':
            case 'ods':
            case 'pdf':


                // Options d'export
                $arrOptions = array(
                    'landscape' => $this->fields['export_landscape'] == 1,
                    'fitpage_width' => $this->fields['export_fitpage_width'] == 1,
                    'fitpage_height' => $this->fields['export_fitpage_height'] == 1,
                    'setborder' => $this->fields['export_border'] == 1
                );

                if ($booExport)
                {
                    // Préparation du document XLS, colonnes statiques
                    $arrTitles = array(
                        'id' => array('type' => 'integer', 'width' => 10),
                        'date_validation' => array('type' => 'datetime', 'width' => 20),
                        'ip' => array('type' => 'string', 'width' => 15),
                        'user_id' => array('type' => 'integer', 'width' => 10),
                        'user_login' => array('type' => 'string', 'width' => 15),
                        'user_firstname' => array('type' => 'string', 'width' => 15),
                        'user_lastname' => array('type' => 'string', 'width' => 15),
                        'workspace_id' => array('type' => 'integer', 'width' => 10),
                        'workspace_label' => array('type' => 'string', 'width' => 15),
                        'workspace_code' => array('type' => 'string', 'width' => 15),
                    );
                }
                else
                {
                    // Préparation du document XLS, colonnes statiques
                    $arrTitles = array(
                        'date_validation' => array('type' => 'datetime', 'width' => 20, 'title' => 'Date de Validation'),
                        'ip' => array('type' => 'string', 'width' => 15, 'title' => 'Adresse IP'),
                        'user_login' => array('type' => 'string', 'width' => 15, 'title' => 'Utilisateur'),
                        'workspace_label' => array('type' => 'string', 'width' => 15, 'title' => 'Espace'),
                    );
                }

                // Attribution des types de colonnes (colonnes dynamiques)
                foreach($this->getFields() as $strKey => $objField)
                {
                    switch($objField->fields['format'])
                    {
                        case 'float':
                            $strType = 'float';
                        break;

                        case 'integer':
                            $strType = 'integer';
                        break;

                        case 'date':
                            $strType = 'date';
                        break;

                        case 'time':
                            $strType = 'time';
                        break;

                        default:
                            $strType = 'string';
                        break;
                    }

                    $arrTitles[$objField->fields['fieldname']] = array('type' => $strType, 'width' => empty($objField->fields['export_width']) ? null : $objField->fields['export_width'] );
                }

                // Attribution des libellés de colonnes (impression uniquement) (colonnes dynamiques)
                if (!$booExport) foreach($this->getFields() as $strKey => $objField) $arrTitles[$objField->fields['fieldname']]['title'] = $objField->fields['name'];

                // Traitement des dates XLS
                $arrFields = $this->getFields();
                foreach(array_keys($arrData) as $strKey)
                {
                    if (isset($arrData[$strKey]['date_validation'])) $arrData[$strKey]['date_validation'] = self::_dateFrToXls($arrData[$strKey]['date_validation']);
                    foreach($arrFields as $objField)
                    {
                        if ($objField->fields['format'] == 'date') if (isset($arrData[$strKey][$objField->fields['fieldname']])) $arrData[$strKey][$objField->fields['fieldname']] = self::_dateFrToXls($arrData[$strKey][$objField->fields['fieldname']]);
                    }
                }


                // Détermination du type mime du format demandé
                switch($strFormat)
                {
                    case 'xlsx':
                        $arrOptions['writer'] = 'excel2007';
                        echo ploopi\arr::toexcel($arrData, true, 'document.xlsx', 'Feuille', $arrTitles, $arrOptions);
                        die();
                    break;

                    case 'xls':
                        $arrOptions['writer'] = 'excel5';
                        echo ploopi\arr::toexcel($arrData, true, 'document.xls', 'Feuille', $arrTitles, $arrOptions);

                    break;

                    default:
                        if (ploopi\param::get('system_unoconv', _PLOOPI_MODULE_SYSTEM) != '')
                        {
                            $strUnoconv = ploopi\param::get('system_unoconv', _PLOOPI_MODULE_SYSTEM);
                            if (file_exists($strUnoconv)) {

                                // Fichier temporaire
                                $strTmpPath = _PLOOPI_PATHDATA.'/tmp';
                                $strTmpFile = $strTmpPath.'/'.uniqid().'.'.$strFormat;
                                $strTmpXls = $strTmpPath.'/'.uniqid().'.xlsx';
                                ploopi\fs::makedir($strTmpPath);

                                // Génération XLS + Conversion
                                $arrOptions = [
                                    'writer' => 'excel2007',
                                    'tofile' => true
                                ];

                                ploopi\arr::toexcel($arrData, true, $strTmpXls, 'Feuille', $arrTitles, $arrOptions);

                                if (file_exists($strTmpXls)) {
                                    exec($cmd = escapeshellarg($strUnoconv).' -f '.escapeshellarg($strFormat).' -o '.escapeshellarg($strTmpFile).' '.escapeshellarg($strTmpXls));
                                    if (file_exists($strTmpFile)) {
                                        echo file_get_contents($strTmpFile);
                                        unlink($strTmpFile);
                                    }
                                }
                            }
                        }
                    break;
                }

            break;

            case 'xml':
                echo ploopi\arr::toxml($arrData);
            break;

            case 'html':
                echo ploopi\arr::tohtml($arrData);
            break;

            default:
                ploopi\system::kill();
            break;
        }

        header('Content-Length: '.ob_get_length());

        ploopi\system::kill();

    }


    /**
     * Suppression de la table liée au formulaire
     */

    private function _dropTable()
    {
        $db = ploopi\db::get();

        $db->query("DROP TABLE IF EXISTS `".$this->getDataTableName()."`");
    }

    /**
     * Génération de la table liée au formulaire (nouveau formulaire)
     */

    public function generateTable()
    {
        $db = ploopi\db::get();

        $this->_setDataTableName();

        /**
         * Suppression de la table si elle existe déjà
         */

        $this->_dropTable();


        /**
         * Création de la table
         */

        // Traitement des champs par défaut
        $arrDefaultFields = array(
            '#id' => 'INT( 10 ) UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY', //INT(10) DEFAULT 0',
            'date_validation' => 'BIGINT(14) DEFAULT 0',
            'ip' => "VARCHAR(16) DEFAULT ''",
            'user_id' => 'INT(10) UNSIGNED DEFAULT 0',
            'user_login' => "VARCHAR(255) DEFAULT ''",
            'user_firstname' => "VARCHAR(255) DEFAULT ''",
            'user_lastname' => "VARCHAR(255) DEFAULT ''",
            'workspace_id' => 'INT(10) UNSIGNED DEFAULT 0',
            'workspace_label' => "VARCHAR(255) DEFAULT ''",
            'workspace_code' => "VARCHAR(255) DEFAULT ''"
        );

        $arrSqlFields = array();
        $arrSqlIndexes = array();

        foreach($arrDefaultFields as $strFieldName => $strType)
        {
            /**
             * Ajout du champ
             */
            $arrSqlFields[] = "`{$strFieldName}` {$strType} ";

            /**
             * Ajout de l'index
             */
            if ($strFieldName != '#id') $arrSqlIndexes[] = "ALTER TABLE `{$this->_strTablename}` ADD INDEX ( `{$strFieldName}` )";
        }


        // Traitement des champs dynamiques
        foreach($this->getFields() as $intId => $objField)
        {
            /**
             * Création du nom physique pour le champ
             */
            $objField->save(false);

            /**
             * Ajout du champ
             */
            $arrSqlFields[] = "`{$objField->fields['fieldname']}` ".$objField->getSqlType();

            /**
             * Ajout de l'index
             */
            $arrSqlIndexes[] = "ALTER TABLE `{$this->_strTablename}` ADD INDEX ( `{$objField->fields['fieldname']}` )";
        }

        $db->query("CREATE TABLE `{$this->_strTablename}` (".implode(', ', $arrSqlFields).") ENGINE=InnoDB;");

        /**
         * Création des indexes
         */
        foreach($arrSqlIndexes as $strSql) $db->query($strSql);
    }

    /**
     * Crée un export physique des données du formulaire (uniquement utile pour la transition entre 2.5 et 3.0)
     */

    public function exportToTable()
    {
        $db = ploopi\db::get();

        $this->generateTable();

        /**
         * Insertion des données en injection directe
         */

        $db->query("INSERT INTO `{$this->_strTablename}` ".$this->getQuery(false, false, array(), array(), 0, true)->get_sql());
    }


    public function removeMetabase()
    {
        $objModule = new ploopi\module();
        if (!$objModule->open($this->fields['id_module'])) return;

        $this->_setDataTableName();

        $objQuery = new ploopi\query_delete();
        $objQuery->add_from('ploopi_mb_schema');
        $objQuery->add_where('tablesrc = %s', $this->_strTablename);
        $objQuery->add_where('id_module_type = %d', $objModule->fields['id_module_type']);
        $objQuery->execute();

        $objQuery = new ploopi\query_delete();
        $objQuery->add_from('ploopi_mb_relation');
        $objQuery->add_where('tablesrc = %s', $this->_strTablename);
        $objQuery->add_where('id_module_type = %d', $objModule->fields['id_module_type']);
        $objQuery->execute();

        $objQuery = new ploopi\query_delete();
        $objQuery->add_from('ploopi_mb_field');
        $objQuery->add_where('tablename = %s', $this->_strTablename);
        $objQuery->add_where('id_module_type = %d', $objModule->fields['id_module_type']);
        $objQuery->execute();

        $objQuery = new ploopi\query_delete();
        $objQuery->add_from('ploopi_mb_table');
        $objQuery->add_where('name = %s', $this->_strTablename);
        $objQuery->add_where('id_module_type = %d', $objModule->fields['id_module_type']);
        $objQuery->execute();

    }

    /**
     * Met à jour les données de la métabase pour le formulaire
     */

    public function updateMetabase()
    {
        $objModule = new ploopi\module();
        if (!$objModule->open($this->fields['id_module'])) return;

        $this->_setDataTableName();

        $this->removeMetabase();

        $intIdModType = $_SESSION['ploopi']['modules'][$this->fields['id_module']]['id_module_type'];

        $objMbTable = new ploopi\mb_table();
        $objMbTable->fields['name'] = $this->_strTablename;
        $objMbTable->fields['label'] = $this->fields['label'];
        $objMbTable->fields['visible'] = 1;
        $objMbTable->fields['id_module_type'] = $objModule->fields['id_module_type'];
        $objMbTable->save();

        // Relations avec user/workspace
        $objMbSchema = new ploopi\mb_schema();
        $objMbSchema->fields['tablesrc'] = $this->_strTablename;
        $objMbSchema->fields['tabledest'] = 'ploopi_user';
        $objMbSchema->fields['id_module_type'] = $objModule->fields['id_module_type'];
        $objMbSchema->save();

        $objMbRelation = new ploopi\mb_relation();
        $objMbRelation->fields['tablesrc'] = $this->_strTablename;
        $objMbRelation->fields['fieldsrc'] = 'user_id';
        $objMbRelation->fields['tabledest'] = 'ploopi_user';
        $objMbRelation->fields['fielddest'] = 'id';
        $objMbRelation->fields['id_module_type'] = $objModule->fields['id_module_type'];
        $objMbRelation->save();

        $objMbSchema = new ploopi\mb_schema();
        $objMbSchema->fields['tablesrc'] = $this->_strTablename;
        $objMbSchema->fields['tabledest'] = 'ploopi_workspace';
        $objMbSchema->fields['id_module_type'] = $objModule->fields['id_module_type'];
        $objMbSchema->save();

        $objMbRelation = new ploopi\mb_relation();
        $objMbRelation->fields['tablesrc'] = $this->_strTablename;
        $objMbRelation->fields['fieldsrc'] = 'workspace_id';
        $objMbRelation->fields['tabledest'] = 'ploopi_workspace';
        $objMbRelation->fields['fielddest'] = 'id';
        $objMbRelation->fields['id_module_type'] = $objModule->fields['id_module_type'];
        $objMbRelation->save();

        $arrFields = $this->getFields();

        foreach($arrFields as $objField)
        {
            if (!in_array($objField->fields['name'], array('user_id', 'workspace_id')))
            {
                //$objField->save(false);

                $objMbField = new ploopi\mb_field();
                $objMbField->fields['tablename'] = $this->_strTablename;
                $objMbField->fields['name'] = $objField->fields['fieldname'];
                $objMbField->fields['label'] = $objField->fields['name'];

                switch($objField->fields['type'])
                {
                    case 'text':
                        switch($objField->fields['format'])
                        {
                            case 'integer':
                                $objMbField->fields['type'] = 'int(10)';
                            break;

                            case 'float':
                                $objMbField->fields['type'] = 'double';
                            break;

                            case 'date':
                                $objMbField->fields['type'] = 'int(8)';
                            break;

                            case 'time':
                                $objMbField->fields['type'] = 'varchar(10)';
                            break;

                            default:
                                $objMbField->fields['type'] = 'varchar(255)';
                            break;
                        }
                    break;

                    case 'textarea':
                        $objMbField->fields['type'] = 'text';
                    break;

                    case 'autoincrement':
                        $objMbField->fields['type'] = 'int(10)';
                    break;

                    case 'color':
                        $objMbField->fields['type'] = 'varchar(16)';
                    break;

                    case 'tablelink':
                        // Ouverture du champ lié
                        $objLinkedField = new formsField();
                        if ($objLinkedField->open($objField->fields['values']))
                        {
                            // Ouverture du formulaire lié
                            $objLinkedForm = new formsForm();
                            if ($objLinkedForm->open($objLinkedField->fields['id_form']))
                            {
                                // Sauvegarde de la relation
                                $objMbSchema = new ploopi\mb_schema();
                                if (!$objMbSchema->open($this->_strTablename, $objLinkedForm->getDataTableName(), $intIdModType))
                                {
                                    $objMbSchema->fields['tablesrc'] = $this->_strTablename;
                                    $objMbSchema->fields['tabledest'] = $objLinkedForm->getDataTableName();
                                    $objMbSchema->fields['id_module_type'] = $intIdModType;
                                    $objMbSchema->save();
                                }

                                $objMbRelation = new ploopi\mb_relation();
                                $objMbRelation->fields['tablesrc'] = $this->_strTablename;
                                $objMbRelation->fields['fieldsrc'] = $objField->fields['fieldname'];
                                $objMbRelation->fields['tabledest'] = $objLinkedForm->getDataTableName();
                                $objMbRelation->fields['fielddest'] = $objLinkedField->fields['fieldname'];
                                $objMbRelation->fields['id_module_type'] = $intIdModType;
                                $objMbRelation->save();
                            }
                        }
                    break;

                    default:
                        $objMbField->fields['type'] = 'varchar(255)';
                    break;
                }

                $objMbField->fields['visible'] = '1';
                $objMbField->fields['id_module_type'] = $intIdModType;
                $objMbField->save();
            }
        }
    }

    /**
     * Inclusion de la feuille de style du formulaire
     */
    public function includeCss($booPrint = false)
    {
        $template_body = ploopi\loader::get_template();

        $strCssTemplate = (!empty($this->fields['model']) && file_exists("./modules/forms/templates/{$this->fields['model']}/style.css")) ? $this->fields['model'] : 'default';

        $template_body->assign_block_vars('module_css', array(
            'PATH' => "./modules/forms/templates/{$strCssTemplate}/style.css",
        ));

        if ($booPrint)
        {
            $template_body->assign_block_vars('module_css', array(
                'PATH' => "./modules/forms/templates/{$strCssTemplate}/print.css",
            ));
        }
    }

    /**
     * Rendu du formulaire (front/back/preview)
     * @param $intIdRecord
     * @param $strRenderMode : 'modify', 'view', 'preview'
     * @param $booIncludeCss (true/false)
     * @param $booDisplay (true/false)
     */
    public function render($intIdRecord = null, $strRenderMode = 'modify', $booIncludeCss = true, $booDisplay = true)
    {
        // Identifiant du formulaire
        $strFormId = 'forms_form_'.$this->fields['id'];

        // Panel par défaut (numéro page)
        $intDefaultPanel = 1;

        // L'utilisateur est admin ?
        $booIsAdmin = ploopi\acl::isactionallowed(_FORMS_ACTION_ADMIN, -1, $this->fields['id_module']);

        // Contenu du formulaire
        $arrFieldsContent = array();

        // Ouverture de l'enregistrement lié
        if (!empty($intIdRecord) && is_numeric($intIdRecord))
        {
            $objRecord = new formsRecord($this);
            if ($objRecord->open($intIdRecord))
            {
                // Enregistrement existant, on charge les données
                foreach($this->getFields() as $objField)
                {
                    $objRecord->fields[$objField->fields['fieldname']];

                    $arrFieldsContent[$objField->fields['id']] = explode('||', (string)$objRecord->fields[$objField->fields['fieldname']]);

                    if ($objField->fields['format'] == 'date') $arrFieldsContent[$objField->fields['id']][0] = empty($arrFieldsContent[$objField->fields['id']][0]) ? '' : current(ploopi\date::timestamp2local("{$arrFieldsContent[$objField->fields['id']][0]}000000"));

                    if ($objField->fields['type'] == 'calculation') $arrFieldsContent[$objField->fields['id']][0] .= " (calculé lors de l'enregistrement)";
                }
            }
            else unset($objRecord);
        }

        // Chargement des valeurs par défaut (nouvel enregistrement ou erreur)
        if (empty($objRecord))
        {
            foreach($this->getFields() as $objField)
            {
                switch($objField->fields['type'])
                {
                    case 'autoincrement':
                        $arrFieldsContent[$objField->fields['id']][0] = ($objField->getAggregate('max')+1).' (à valider)';
                    break;

                    case 'calculation':
                        $arrFieldsContent[$objField->fields['id']][0] = "(calculé lors de l'enregistrement)";
                    break;

                    default:
                        $arrFieldsContent[$objField->fields['id']] = explode('||', $objField->fields['defaultvalue']);

                        switch($arrFieldsContent[$objField->fields['id']][0])
                        {
                            case '=date()':
                                $localdate = ploopi\date::timestamp2local(ploopi\date::createtimestamp());
                                $arrFieldsContent[$objField->fields['id']][0] = $localdate['date'];
                            break;

                            case '=time()':
                                $localdate = ploopi\date::timestamp2local(ploopi\date::createtimestamp());
                                $arrFieldsContent[$objField->fields['id']][0] = $localdate['time'];
                            break;
                        }

                    break;
                }
            }
        }


        // Chargement du cookie uniquement sur nouvel enregistrement ou lors de l'impression
        if (empty($objRecord) || $strRenderMode == 'print')
        {
            // Lecture du cookie s'il existe
            $strVarName = self::getVarName($this->fields['id']).'_'.($strRenderMode == 'print' ? 'print' : 'save');

            if (!empty($_COOKIE[$strVarName]))
            {

                $arrValues = array();

                ploopi\error::unset_handler();
                if (isset($_COOKIE[$strVarName])) $arrValues = ploopi\arr::map(function($v) { return mb_convert_encoding($v, 'ISO-8859-1', 'UTF-8'); }, json_decode(gzuncompress(ploopi\crypt::base64_decode($_COOKIE[$strVarName])), true));
                ploopi\error::set_handler();

                foreach($arrValues as $intFieldId => $strValue) if (is_numeric($intFieldId)) $arrFieldsContent[$intFieldId] = explode('||', $strValue);

                // Écrit dans un script de la page : un entier, quoi que porte le cookie
                if (isset($arrValues['panel']) && is_numeric($arrValues['panel'])) $intDefaultPanel = (int) $arrValues['panel'];
            }
        }

        // Options du formulaire
        $arrFormOptions = array(
            'class' => 'forms_form',
            'onsubmit' => "return ploopi.{$strFormId}_validate(this);"
        );

        switch($strRenderMode)
        {
            case 'modify':
                $strUrl = ploopi\crypt::urlencode("admin.php?ploopi_op=forms_reply_save&forms_id={$this->fields['id']}");
                if (!empty($objRecord)) $strUrl .= "&forms_record_id={$intIdRecord}";
            break;

            case 'view':
            case 'print':
                $strUrl = '';
                $arrFormOptions['onsubmit'] = 'return false;';
            break;

            case 'preview':
                $strUrl = '';
                $arrFormOptions['onsubmit'] = 'return false;';
            break;

            case 'frontoffice':
                if ($this->fields['typeform'] != 'cms') return false;

                global $articleid;
                global $headingid;

                $arrUrlParams = array();

                if (!empty($headingid)) $arrUrlParams[] = "headingid={$headingid}";
                if (!empty($articleid)) $arrUrlParams[] = "articleid={$articleid}";
                if (isset($_REQUEST['webedit_mode']) && in_array($_REQUEST['webedit_mode'], array('edit', 'render'), true)) $arrUrlParams[] = "webedit_mode={$_REQUEST['webedit_mode']}";
                $arrUrlParams[] = "ploopi_op=forms_reply_save";
                $arrUrlParams[] = "forms_id={$this->fields['id']}";

                $strUrl = ploopi\crypt::urlencode('index.php?'.implode('&',$arrUrlParams));
            break;

        }

        $arrFormOptions['style'] = $this->fields['style'];

        // Accès en modification ?
        $booModify = $strRenderMode == 'modify' || $strRenderMode == 'frontoffice';

        // Instanciation de l'objet formulaire (affichage)
        $objForm = new ploopi\form(
            $strFormId,
            $strUrl,
            'post',
            $arrFormOptions
        );

        $strDesc = $this->fields['description'] == '' ? '' : '<p>'.ploopi\str::nl2br(ploopi\str::htmlentities($this->fields['description'])).'</p>';
        $objForm->addField( new ploopi\form_html('<h1>'.ploopi\str::nl2br(ploopi\str::htmlentities($this->fields['label'])).$strDesc.'</h1>') );

        /**
         * Pré-traitement nécessaire pour les liaisons multiples de champs liés à des formulaires (en français : listes imbriquées)
         * Il faut détecter si plusieurs champs pointent vers des champs différents de la même table
         */
        $arrLinkedFields = array();

        foreach($this->getFields(true) as $objField)
        {
            if ($objField->fields['type'] == 'tablelink')
            {
                // "values" contient l'id du champ lié
                if ($objLinkedField = formsField::openLinked($objField->fields['values']))
                {
                    $arrLinkedFields['fields'][$objField->fields['values']] = $objLinkedField;
                    $arrLinkedFields['forms'][$objLinkedField->fields['id_form']][(int)$objField->fields['id']] = (int)$objField->fields['values'];
                }
            }
        }

        /**
         * Utile pour remplir les champs du formulaire en modification
         */
        $arrParams = array();
        $objPanel = null;

        // Panels qui vont servir de support pour le multi-page
        $arrPanels = array();

        // Groupes conditionnels
        $arrGroups = array();

        // Focus sur le premier champ (on va y stocker le nom du champ)
        $strFocus = '';

        // Hors backoffice (page publique ou son impression), seuls les champs visibles en frontoffice sont rendus
        $booPublic = $strRenderMode == 'frontoffice' || $_SESSION['ploopi']['mode'] != 'backoffice';

        // Pour chaque champs du formulaire
        foreach($this->getFields(true) as $objField)
        {
            if (!$booPublic || $objField->fields['option_wceview'] == 1) {
                // Regroupement des champs par groupes conditionnels
                if (!empty($objField->fields['id_group'])) $arrGroups[$objField->fields['id_group']][] = $objField->fields['id'];

                if ($objField->fields['option_pagebreak'] || is_null($objPanel))
                {
                    $intS = sizeof($arrPanels);

                    $arrPanels[] = 'panel_'.($intS+1);
                    $arrOptions = array('style' => '');
                    if ($objField->fields['option_pagebreak']) $arrOptions['style'] .= 'page-break-before:always;';
                    if ($intS) $arrOptions['style'] .= 'display:none;';

                    $objForm->addPanel($objPanel = new ploopi\form_panel($arrPanels[$intS], 'Page '.($intS+1), $arrOptions));
                }

                if ($objField->fields['separator'])
                {
                    $strStyle = empty($objField->fields['interline']) ? '' : "margin-top:{$objField->fields['interline']}px;";
                    $strDesc = $objField->fields['description'] == '' ? '' : '<p>'.ploopi\str::nl2br(ploopi\str::htmlentities($objField->fields['description'])).'</p>';

                    $objPanel->addField( new ploopi\form_html('<h'.$objField->fields['separator_level'].' id="field_'.$objField->fields['id'].'_form" style="'.$strStyle.$objField->fields['style_form'].'">'.ploopi\str::nl2br(ploopi\str::htmlentities($objField->fields['name'])).$strDesc.'</h'.$objField->fields['separator_level'].'>') );
                }
                elseif ($objField->fields['html'])
                {
                    $strStyle = empty($objField->fields['interline']) ? '' : "margin-top:{$objField->fields['interline']}px;";

                    $objPanel->addField( new ploopi\form_html('<div class="xhtml" id="field_'.$objField->fields['id'].'_form" style="'.$strStyle.'">'.$objField->fields['xhtmlcontent_cleaned'].'</div>') );
                }
                elseif ($objField->fields['option_formview'] && (!$objField->fields['option_adminonly'] || $booIsAdmin))
                {
                    if($objField->fields['captcha'])
                    {
                        $objPanel->addField( new ploopi\form_html('<div>Les CAPTCHAs ne sont pas gérés</div>') );
                    }
                    else
                    {
                        $strFieldType = '';
                        $strDataType = 'string';
                        $intMaxLength = 255;

                        // Requis ? car général :
                        $booRequired = $objField->fields['option_needed'] == 1;
                        // Exceptions :
                        if ($objField->fields['type'] == 'file' && current($arrFieldsContent[$objField->fields['id']]) != '') $booRequired = false;

                        $arrOptions = array(
                            'required' => $booRequired,
                            'description' => ploopi\str::nl2br(ploopi\str::htmlentities($objField->fields['description'])),
                            'style' => $objField->fields['style_field'],
                            'style_form' => (empty($objField->fields['interline']) ? '' : "margin-top:{$objField->fields['interline']}px;") . $objField->fields['style_form'],
                            'class_form' => 'field'
                        );

                        // Le champ fait partie d'un groupe conditionnel ? Si oui, on ne l'affiche pas
                        if ($objField->fields['id_group'] != 0) $arrOptions['style_form'] .= "display:none;";

                        // Traitement automatique (sauvegarde des données) sur l'événement onchange
                        $arrOptions['onchange'] = "ploopi.{$strFormId}_onchange();";

                        if (!$booModify) $arrOptions['disabled'] = true;

                        switch($objField->fields['type'])
                        {
                            case 'text':
                                if (empty($strFocus)) $strFocus = 'field_'.$objField->fields['id'];

                                switch($objField->fields['format'])
                                {
                                    case 'integer':
                                        $strFieldType = 'input:text';
                                        $strDataType = 'int';
                                        $intMaxLength = 10;
                                    break;

                                    case 'float':
                                        $strFieldType = 'input:text';
                                        $strDataType = 'float';
                                        $intMaxLength = 16;
                                    break;

                                    case 'date':
                                        $strFieldType = 'input:text';
                                        $strDataType = 'date';
                                        $intMaxLength = 10;
                                    break;

                                    case 'time':
                                        $strFieldType = 'input:text';
                                        $strDataType = 'time';
                                        $intMaxLength = 5;
                                    break;

                                    case 'email':
                                        $strFieldType = 'input:text';
                                        $strDataType = 'email';
                                        $intMaxLength = 255;
                                    break;

                                    default:
                                        $strFieldType = 'input:text';
                                        $strDataType = 'string';
                                        $intMaxLength = 255;
                                    break;
                                }
                            break;

                            case 'tablelink':
                                /**
                                  * On ne doit afficher les données que si le lien est unique vers la table ou si c'est le premier champ lié
                                  * (les valeurs des autres champs sont déterminées en fonction des choix déjà effectués sur les précédents champs)
                                  */
                                if (isset($arrLinkedFields['fields'][$objField->fields['values']]))
                                {
                                    if (empty($strFocus)) $strFocus = 'field_'.$objField->fields['id'];

                                    $objLinkedField = $arrLinkedFields['fields'][$objField->fields['values']];

                                    // Initialisation de la liste des paramètres vers le formulaire X
                                    if (!isset($arrParams[$objLinkedField->fields['id_form']])) $arrParams[$objLinkedField->fields['id_form']] = array();

                                    // Lecture des valeurs du champs lié en fonction des paramètres déjà saisis
                                    $arrValues = array('' => '') + $objLinkedField->getValues($arrParams[$objLinkedField->fields['id_form']]);

                                    // Mise à jour des paramètres déjà saisis pour le prochain champ imbriqué dans la boucle
                                    $arrParams[$objLinkedField->fields['id_form']][$objLinkedField->fields['fieldname']] = current($arrFieldsContent[$objField->fields['id']]);

                                    $arrOptions['onchange'] .= "forms_field_tablelink_onchange({$objField->fields['id']}, ".json_encode(array_keys($arrLinkedFields['forms'][$objLinkedField->fields['id_form']])).",'".ploopi\crypt::urlencode('admin-light.php?ploopi_op=forms_tablelink_values')."');";

                                    $objPanel->addField( new ploopi\form_select(
                                        $objField->fields['name'],
                                        $arrValues,
                                        current($arrFieldsContent[$objField->fields['id']]),
                                        'field_'.$objField->fields['id'],
                                        'field_'.$objField->fields['id'],
                                        $arrOptions
                                    ));
                                }
                            break;

                            case 'color':
                                if (empty($strFocus)) $strFocus = 'field_'.$objField->fields['id'];

                                $arrValues = explode('||',$objField->fields['values']);
                                $arrSelectOptions = array();
                                $arrSelectOptions[] = new ploopi\form_select_option('', '');
                                foreach($arrValues as $strValue) $arrSelectOptions[] = new ploopi\form_select_option(' ', $strValue, null, array('style' => "background-color:{$strValue}"));
                                $arrOptions['onchange'] .= "this.style.backgroundColor = this[this.selectedIndex].style.backgroundColor;";

                                $objPanel->addField( new ploopi\form_select(
                                    $objField->fields['name'],
                                    $arrSelectOptions,
                                    current($arrFieldsContent[$objField->fields['id']]),
                                    'field_'.$objField->fields['id'],
                                    'field_'.$objField->fields['id'],
                                    $arrOptions
                                ));
                            break;

                            case 'select':
                                if (empty($strFocus)) $strFocus = 'field_'.$objField->fields['id'];

                                $arrValues = explode('||',$objField->fields['values']);
                                $arrValues = empty($arrValues) ? array() : array_combine($arrValues, $arrValues);

                                $objPanel->addField( new ploopi\form_select(
                                    $objField->fields['name'],
                                    array('' => '') + $arrValues,
                                    current($arrFieldsContent[$objField->fields['id']]),
                                    'field_'.$objField->fields['id'],
                                    'field_'.$objField->fields['id'],
                                    $arrOptions
                                ));
                            break;

                            case 'checkbox':
                                $arrValues = explode('||',$objField->fields['values']);

                                $objPanel->addField( new ploopi\form_checkbox_list(
                                    $objField->fields['name'],
                                    array_combine($arrValues, $arrValues),
                                    $arrFieldsContent[$objField->fields['id']],
                                    'field_'.$objField->fields['id'],
                                    'field_'.$objField->fields['id'],
                                    $arrOptions
                                ));
                            break;

                            case 'radio':
                                $arrValues = explode('||',$objField->fields['values']);
                                $objPanel->addField( new ploopi\form_radio_list(
                                    $objField->fields['name'],
                                    array_combine($arrValues, $arrValues),
                                    current($arrFieldsContent[$objField->fields['id']]),
                                    'field_'.$objField->fields['id'],
                                    'field_'.$objField->fields['id'],
                                    $arrOptions
                                ));
                            break;

                            case 'textarea':
                                if (empty($strFocus)) $strFocus = 'field_'.$objField->fields['id'];

                                $objPanel->addField( new ploopi\form_field(
                                    'textarea',
                                    $objField->fields['name'],
                                    current($arrFieldsContent[$objField->fields['id']]),
                                    'field_'.$objField->fields['id'],
                                    'field_'.$objField->fields['id'],
                                    $arrOptions + array(
                                        'autocorrect' => false,
                                        'autocapitalize' => false,
                                        'spellcheck' => false
                                    )
                                ));
                            break;

                            case 'file':
                                if (empty($strFocus)) $strFocus = 'field_'.$objField->fields['id'];

                                $objPanel->addField( new ploopi\form_field(
                                    'input:file',
                                    $objField->fields['name'],
                                    current($arrFieldsContent[$objField->fields['id']]),
                                    'field_'.$objField->fields['id'],
                                    'field_'.$objField->fields['id'],
                                    $arrOptions
                                ));
                            break;

                            case 'autoincrement':
                                $strFieldType = 'input:text';
                                $strDataType = 'string';
                                $arrOptions['disabled'] = true;
                                $arrOptions['required'] = false;
                            break;

                            case 'calculation':
                                $strFieldType = 'input:text';
                                $strDataType = 'string';
                                $arrOptions['disabled'] = true;
                                $arrOptions['required'] = false;
                            break;

                            case 'color':
                                $strFieldType = 'input:text';
                                $strDataType = 'color';
                            break;

                            default:
                                $strFieldType = 'input:text';
                                $strDataType = 'string';
                            break;
                        }

                        switch($strFieldType)
                        {
                            case 'input:text':
                                if (!empty($objField->fields['maxlength'])) $intMaxLength = $objField->fields['maxlength'];

                                $objPanel->addField( new ploopi\form_field(
                                    'input:text',
                                    ploopi\str::htmlentities($objField->fields['name']),
                                    isset($arrFieldsContent[$objField->fields['id']]) ? current($arrFieldsContent[$objField->fields['id']]) : '',
                                    'field_'.$objField->fields['id'],
                                    'field_'.$objField->fields['id'],
                                    $arrOptions + array(
                                        'datatype' => $strDataType,
                                        'maxlength' => $intMaxLength,
                                        'autocomplete' => false,
                                        'autocorrect' => false,
                                        'autocapitalize' => false,
                                        'spellcheck' => false
                                    )
                                ));
                            break;
                        }
                    }
                }
            }
        }

        switch($strRenderMode)
        {
            case 'modify':
            case 'frontoffice':
                if ($strRenderMode != 'frontoffice')
                {
                    $objForm->addButton( new ploopi\form_button('input:button', 'Retour', null, null, array('onclick' => "document.location.href='".ploopi\crypt::urlencode("admin.php?op=forms_viewreplies&forms_id={$this->fields['id']}")."';")) );
                }

                //$objForm->addButton( new ploopi\form_button('input:reset', 'Réinitialiser', null, null, array('style' => 'margin-right:10px;') ) );
                $objForm->addButton( new ploopi\form_button('input:button', 'Réinitialiser', null, null, array('style' => 'margin-right:10px;', 'onclick' => "document.location.reload();")) );
                $objForm->addButton( new ploopi\form_button('input:button', 'Imprimer', null, null, array('onclick' => "ploopi.{$strFormId}_quicksave('print'); ploopi.openwin('".ploopi\crypt::urlencode("index-light.php?ploopi_op=forms_print&forms_id={$this->fields['id']}&record_id={$intIdRecord}")."', 800, 600);")) );
            break;

            case 'view':
                $objForm->addButton( new ploopi\form_button('input:button', 'Retour', null, null, array('onclick' => "document.location.href='".ploopi\crypt::urlencode("admin.php?op=forms_viewreplies&forms_id={$this->fields['id']}")."';")) );
                $objForm->addButton( new ploopi\form_button('input:button', 'Imprimer', null, null, array('onclick' => "ploopi.{$strFormId}_quicksave('print'); ploopi.openwin('".ploopi\crypt::urlencode("index-light.php?ploopi_op=forms_print&forms_id={$this->fields['id']}&record_id={$intIdRecord}")."', 800, 600);")) );
            break;

            case 'preview':
                $objForm->addButton( new ploopi\form_button('input:button', 'Retour', null, null, array('onclick' => "ploopi.popup.hide('forms_preview');")) );
            break;
        }

        /**
         * Gestion des groupes conditionnels
         */

        $strJsCond = "ploopi.{$strFormId}_checkgroup = function(g) {\nswitch(g) { ";
        $strJsGroup = '';

        $arrFields = $this->getFields();

        // Tout ce qui entre dans ce script est soit un entier, soit pris dans une liste fermée, soit encodé par json_encode
        $arrJsOperators = array(
            '=' => '==', 'eq' => '==', '>' => '>', 'gt' => '>', '>=' => '>=', 'ge' => '>=',
            '<' => '<', 'lt' => '<', '<=' => '<=', 'le' => '<=', '<>' => '!=', 'ne' => '!='
        );

        foreach($arrGroups as $intIdGroup => $rowGroup)
        {
            $intIdGroup = (int) $intIdGroup;

            foreach($rowGroup as $intIdField)
            {
                $strJsGroup .= "\n$('#field_{$intIdField}_form')[0].style.display = ploopi.{$strFormId}_checkgroup({$intIdGroup}) ? 'block' : 'none';";
            }

            $strJsCond .= "\ncase {$intIdGroup}:";

            $objGroup = new formsGroup();
            $objGroup->open($intIdGroup);
            $arrConditions = $objGroup->getConditions();

            if (!empty($arrConditions))
            {
                foreach($arrConditions as $key => $row)
                {
                    if (!is_numeric($key) || !is_array($row)) continue;
                    $key = (int) $key;

                    if (empty($row['field']) && empty($row['op']))
                    {
                        $strJsCond .= "\nvar C{$key} = true;";
                    }
                    elseif (!is_numeric($row['field']) || !isset($arrFields[$row['field']]))
                    {
                        // Champ supprimé, ou qui n'est pas de ce formulaire
                        $strJsCond .= "\nvar C{$key} = false;";
                    }
                    else
                    {
                        $row['field'] = (int) $row['field'];
                        $objFieldVar = $arrFields[$row['field']];

                        // Stockage des valeurs du formulaire pour les variables concernées par la condition
                        $strJsCond .= "\nvar V{$key} = new Array();";
                        switch($objFieldVar->fields['type'])
                        {
                            case 'radio':
                                $strJsCond .= "\nfor (i=0; i<$('#{$strFormId}')[0]['field_{$row['field']}'].length;i++) if ($('#{$strFormId}')[0]['field_{$row['field']}'][i].checked) V{$key}.push( forms_removeaccents($('#{$strFormId}')[0]['field_{$row['field']}'][i].value).toUpperCase() );";
                            break;

                            case 'checkbox':
                                $strJsCond .= "\nfor (i=0; i<$('#{$strFormId}')[0]['field_{$row['field']}[]'].length;i++) if ($('#{$strFormId}')[0]['field_{$row['field']}[]'][i].checked) V{$key}.push( forms_removeaccents($('#{$strFormId}')[0]['field_{$row['field']}[]'][i].value).toUpperCase() );";
                            break;

                            default:
                                $strJsCond .= "\nV{$key}.push( forms_removeaccents($('#{$strFormId}')[0].field_{$row['field']}.value).toUpperCase() );";
                            break;
                        }

                        $strValue = isset($row['value']) && is_scalar($row['value']) ? strtoupper(ploopi\str::convertaccents((string) $row['value'])) : '';

                        $strJsCond .= "\nvar C{$key} = false;";
                        $strJsCond .= "\nfor (i=0;i<V{$key}.length;i++) {";

                        if (empty($row['op'])) $row['op'] = '=';

                        switch($row['op'])
                        {
                            // Traité comme une chaîne (pas de sens en numérique)
                            case 'begin':
                                $strJsCond .= "C{$key} = C{$key} || (V{$key}[i].indexOf(".self::jsValue($strValue).") == 0);";
                            break;

                            // Traité comme une chaîne (pas de sens en numérique)
                            case 'like':
                                $strJsCond .= "C{$key} = C{$key} || (V{$key}[i].indexOf(".self::jsValue($strValue).") != -1);";
                            break;

                            case 'between':
                                $arrValues = array_map('trim', explode(',', $strValue));
                                if (sizeof($arrValues) == 2)
                                {
                                    switch($objFieldVar->fields['format'])
                                    {
                                        case 'integer':
                                            $strJsCond .= "C{$key} = C{$key} || (V{$key}[i] >= parseInt(".self::jsValue($arrValues[0]).", 10) && V{$key}[i] <= parseInt(".self::jsValue($arrValues[1]).", 10));";
                                        break;

                                        case 'float':
                                            $strJsCond .= "C{$key} = C{$key} || (V{$key}[i] >= parseFloat(".self::jsValue($arrValues[0]).", 10) && V{$key}[i] <= parseFloat(".self::jsValue($arrValues[1]).", 10));";
                                        break;

                                        default:
                                            $strJsCond .= "C{$key} = C{$key} || (V{$key}[i] >= ".self::jsValue($arrValues[0])." && V{$key}[i] <= ".self::jsValue($arrValues[1]).");";
                                        break;
                                    }
                                }
                            break;

                            case 'in':
                                foreach(array_map('trim', explode(',', $strValue)) as $strValue)
                                {
                                    switch($objFieldVar->fields['format'])
                                    {
                                        case 'integer':
                                            $strJsCond .= "C{$key} = C{$key} || (V{$key}[i] == parseInt(".self::jsValue($strValue).", 10));";
                                        break;

                                        case 'float':
                                            $strJsCond .= "C{$key} = C{$key} || (V{$key}[i] == parseFloat(".self::jsValue($strValue).", 10));";
                                        break;

                                        default:
                                            $strJsCond .= "C{$key} = C{$key} || (V{$key}[i] == ".self::jsValue($strValue).");";
                                        break;
                                    }
                                }
                            break;

                            // Les opérateurs de base
                            default:
                                $row['op'] = is_string($row['op']) && isset($arrJsOperators[$row['op']]) ? $arrJsOperators[$row['op']] : '==';

                                switch($objFieldVar->fields['format'])
                                {
                                    case 'integer':
                                        $strJsCond .= "C{$key} = C{$key} || (V{$key}[i] {$row['op']} parseInt(".self::jsValue($strValue).", 10));";
                                    break;

                                    case 'float':
                                        $strJsCond .= "C{$key} = C{$key} || (V{$key}[i] {$row['op']} parseFloat(".self::jsValue($strValue).", 10));";
                                    break;

                                    default:
                                        $strJsCond .= "C{$key} = C{$key} || (V{$key}[i] {$row['op']} ".self::jsValue($strValue).");";
                                    break;
                                }
                            break;
                        }

                        $strJsCond .= "}";
                    }
                }
            }

            // Test de l'expression booléenne
            try {
                $objParser = new formsBooleanParser($objGroup->fields['formula']);
                $strJsCond .= "\nreturn ".str_replace(array('&', '|'), array(' && ', ' || '), $objParser->getExpression()).';';
            }
            catch (Exception $e) { echo '<br /><strong>'.$e->getMessage().'</strong>'; }

            $strJsCond .= "\nbreak;";


        }
        $strJsCond .= "\n}\n}";

        $objForm->addJs("
            ploopi.currentpanel = 1;
            ploopi.nbpanel = ".sizeof($arrPanels).";

            ploopi.{$strFormId}_quicksave = function(mode) {
                query = $('#{$strFormId}').serialize();
                query += (query == '' ? '' : '&')+'".ploopi\crypt::queryencode("ploopi_xhr=1&ploopi_op=forms_quicksave&forms_form_id={$this->fields['id']}")."&forms_mode='+mode+'&forms_panel='+ploopi.currentpanel;
                ploopi.xhr.send('admin-light.php', query, false, false, 'POST');
            };

            {$strJsCond}

            // Vérification des groupes
            ploopi.{$strFormId}_checkgroups = function() {
                {$strJsGroup}
            };

            // Changement de valeur dans un champ
            ploopi.{$strFormId}_onchange = function() {
                ploopi.{$strFormId}_checkgroups();
            };

            // Sélection du bon panel au chargement
            jQuery(function() {
                $('#{$strFocus}')[0].focus();
                ploopi.{$strFormId}_checkgroups();
            });

        ");


        /**
         * Gestion du multipage
         */

        if (sizeof($arrPanels) > 1)
        {
            // Code JS pour cacher tous les panels
            $strJsHidePanels = '';

            // Code JS du switch des fonctions de validation des panels
            $strJsSwitch = '';

            $objForm->addButton( new ploopi\form_button('input:button', 'Précédent', null, "{$strFormId}_btn_prev", array('style' => 'margin-left:2px;font-weight:bold;display:none;', 'onclick' => "ploopi.{$strFormId}_prevpanel();")) );


            // Pour chaque panel, on affiche un bouton et on prépare le code JS
            foreach($arrPanels as $intNum => $strPanelId)
            {
                $intId = $intNum+1;

                $arrOptions = array(
                    'onclick' => "ploopi.{$strFormId}_switchpanel('{$intId}');"
                );

                if ($intNum == 0) $arrOptions['class'] = 'selected';

                $strJsHidePanels .= "$('#{$strPanelId}')[0].style.display='none';";

                if ($this->fields['option_multidisplaypages'])
                {
                    $objForm->addButton( new ploopi\form_button('input:button', 'Page '.($intNum+1), null, "{$strFormId}_btn_{$intId}", $arrOptions ) );
                    $strJsHidePanels .= " $('#{$strFormId}_btn_{$intId}')[0].className = '';";
                }

                $strJsSwitch .= "\ncase {$intId}: return ploopi.{$strFormId}_{$strPanelId}_validate(form); break;";
            }

            $objForm->addButton( new ploopi\form_button('input:button', 'Suivant', null, "{$strFormId}_btn_next", array('style' => 'margin-left:2px;font-weight:bold;', 'onclick' => "ploopi.{$strFormId}_nextpanel();")) );

            $objForm->addJs("
                // Switch de panel avec vérification des données
                ploopi.{$strFormId}_switchpanel = function(panel, save) {
                    if (typeof(save) == 'undefined') save = true;

                    for (p = 1; p < panel ; p++)
                    {
                        if (!ploopi.{$strFormId}_validate_panel($('#{$strFormId}')[0], p))
                        {
                            this.{$strFormId}_selectpanel(p);
                            return;
                        }
                    }

                    this.{$strFormId}_selectpanel(panel, save);
                };

                // Sélection d'un panel par le numéro de page + sauvegarde des données
                ploopi.{$strFormId}_selectpanel = function(panel, save) {
                    if (typeof(save) == 'undefined') save = true;

                    {$strJsHidePanels}

                    $('#{$strFormId}_btn_prev')[0].style.display = panel>1 ? 'block' : 'none';
                    $('#{$strFormId}_btn_next')[0].style.display = panel<this.nbpanel ? 'block' : 'none';

                    if ($('#{$strFormId}_btn_'+panel).length) $('#{$strFormId}_btn_'+panel)[0].className = 'selected';
                    if ($('#{$strFormId}_btn_submit').length) $('#{$strFormId}_btn_submit')[0].style.display = panel == this.nbpanel ? 'block' : 'none';

                    $('#panel_'+panel)[0].style.display='block';
                    this.currentpanel = panel;

                    if (save) ploopi.{$strFormId}_quicksave('save');
                };

                // Panel suivant
                ploopi.{$strFormId}_nextpanel = function() {
                    if (ploopi.{$strFormId}_validate_panel($('#{$strFormId}')[0], this.currentpanel))
                    {
                        panel = parseInt(this.currentpanel, 10) + 1;
                        if (panel > this.nbpanel) panel = this.nbpanel;
                        this.{$strFormId}_selectpanel(panel);
                    }
                };

                // Panel précédent
                ploopi.{$strFormId}_prevpanel = function() {
                    panel = parseInt(this.currentpanel, 10) - 1;
                    if (panel < 1) panel = 1;
                    this.{$strFormId}_selectpanel(panel);
                };

                // Validation d'un panel uniquement
                ploopi.{$strFormId}_validate_panel = function(form, p) {
                    switch(p)
                    {
                        {$strJsSwitch}
                    }

                    return true;
                }

                // Validation du formulaire (écrase la fonction d'origine de la classe form)
                ploopi.{$strFormId}_validate = function(form) {
                    for (p = 1; p <= ploopi.nbpanel ; p++)
                    {
                        if (!ploopi.{$strFormId}_validate_panel(form, p))
                        {
                            ploopi.{$strFormId}_switchpanel(p);
                            return false;
                        }
                    }

                    return true;
                };


                // Sélection du bon panel au chargement
                jQuery(function() {
                    ploopi.{$strFormId}_switchpanel({$intDefaultPanel}, false);
                });

            ");
        }


        switch($strRenderMode)
        {
            case 'modify':
            case 'frontoffice':
                if (sizeof($arrPanels) > 1 && !$this->fields['option_multidisplaysave'])
                {
                    $objForm->addButton( new ploopi\form_button('input:submit', 'Enregistrer', null, "{$strFormId}_btn_submit", array('style' => 'margin-left:2px;display:none;')) );
                }
                else
                {
                    $objForm->addButton( new ploopi\form_button('input:submit', 'Enregistrer', null, null, array('style' => 'margin-left:2px;')) );
                }
            break;
        }



        if ($booIncludeCss) $this->includeCss();

        if ($booDisplay) echo $objForm->render();
        else return $objForm->render();
    }


    /**
     * Retourne le nombre de pages du formulaire
     * @return int Nombre de pages
     */
    public function getNbPanels()
    {
        $intNb = 0;

        // Pour chaque champs du formulaire
        foreach($this->getFields(true) as $objField) if ($objField->fields['option_pagebreak'] || $intNb == 0) $intNb++;

        return $intNb;
    }


    /**
     * Recherche si le formulaire contient un captcha
     *
     * @return boolean True si form contient un captcha sinon false
     */

    public function captchainform()
    {
        $db = ploopi\db::get();

        $select = "SELECT id FROM ploopi_mod_forms_field WHERE id_form = {$this->fields['id']} AND captcha = 1";

        $sqlCaptchaInForm = $db->query($select);

        return ($db->numrows($sqlCaptchaInForm) > 0);
    }

    /**
     * Indique si un formulaire est publié à l'instant précis
     * @return boolean true si le formulaire est publié
     */
    public function isPublished()
    {
        $intTsToday = ploopi\date::createtimestamp();

        return ($this->fields['pubdate_start'] <= $intTsToday || empty($this->fields['pubdate_start'])) && ($this->fields['pubdate_end'] >= $intTsToday || empty($this->fields['pubdate_end']));
    }

    /**
     * Ouvre un formulaire à condition qu'il appartienne à l'instance de module donnée.
     *
     * Les traitements désignent le formulaire par son seul identifiant, et les droits
     * sont évalués sur l'instance courante : sans ce contrôle, les droits détenus sur
     * une instance s'étendraient aux formulaires de toutes les autres.
     *
     * @param mixed $mixId identifiant du formulaire
     * @param int $intModuleId instance de module, par défaut l'instance courante
     * @return formsForm|false le formulaire, ou false s'il n'existe pas ou relève d'une autre instance
     */

    public static function openInModule($mixId, $intModuleId = null)
    {
        if (empty($mixId) || !is_numeric($mixId)) return false;

        if (is_null($intModuleId)) $intModuleId = isset($_SESSION['ploopi']['moduleid']) ? $_SESSION['ploopi']['moduleid'] : 0;

        $objForm = new self();
        if (!$objForm->open($mixId) || $objForm->fields['id_module'] != $intModuleId) return false;

        return $objForm;
    }

    /**
     * Encode une valeur pour le script d'une page (chaîne JavaScript, sans séquence qui ferme la balise)
     *
     * @param string $strValue valeur
     * @return string littéral JavaScript, guillemets compris
     */

    private static function jsValue($strValue)
    {
        return json_encode($strValue, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * Indique si l'utilisateur courant accède au formulaire en backoffice : formulaire publié et
     * non réservé aux administrateurs du module, sauf pour ces derniers.
     *
     * @return boolean true si le formulaire est accessible
     */

    public function isAccessible()
    {
        return ploopi\acl::isactionallowed(_FORMS_ACTION_ADMIN, -1, $this->fields['id_module']) || ($this->isPublished() && !$this->fields['option_adminonly']);
    }

    /**
     * Retourne les dates de réponse en deçà desquelles les données sont archivées
     *
     * @return array dates au format YmdHis
     */

    private function _getBackupLimits()
    {
        $arrLimits = array();

        if ($this->fields['autobackup'] > 0) $arrLimits[] = ploopi\date::timestamp_add(ploopi\date::createtimestamp(), 0, 0, 0, 0, -$this->fields['autobackup']);
        if (!empty($this->fields['autobackup_date'])) $arrLimits[] = ploopi\date::timestamp_add($this->fields['autobackup_date'], 0, 0, 0, 0, 1, 0);

        return $arrLimits;
    }

    /**
     * Indique si l'utilisateur courant voit une réponse : mêmes conditions que la liste des
     * réponses (espaces visibles et archivage, @see getQuery).
     *
     * @param array $arrRecord la réponse (au moins workspace_id et date_validation)
     * @return boolean true si la réponse est visible
     */

    public function isRecordVisible($arrRecord)
    {
        if (ploopi\acl::isadmin()) return true;

        $strWorkspaces = $this->viewWorkspaces();
        if (!empty($strWorkspaces) && !in_array((int)$arrRecord['workspace_id'], array_map('intval', preg_split('/[;,]/', $strWorkspaces)), true)) return false;

        if (empty($_SESSION['forms'][$this->fields['id']]['unlockbackup']))
        {
            foreach($this->_getBackupLimits() as $strLimit) if ($arrRecord['date_validation'] < $strLimit) return false;
        }

        return true;
    }

    /**
     * Ouvre une réponse du formulaire, si l'utilisateur courant la voit
     *
     * @param mixed $mixId identifiant de la réponse
     * @return formsRecord|false
     */

    public function openVisibleRecord($mixId)
    {
        include_once './modules/forms/classes/formsRecord.php';

        $objRecord = new formsRecord($this);

        return !empty($mixId) && is_numeric($mixId) && $objRecord->open($mixId) && $this->isRecordVisible($objRecord->fields) ? $objRecord : false;
    }

    /**
     * Indique si un champ est présenté à la saisie : mêmes conditions que le rendu du formulaire
     * (@see render). Un champ non présenté n'est ni lu dans la requête, ni effacé.
     *
     * @param formsField $objField champ du formulaire
     * @param boolean $booPublic true hors backoffice
     * @return boolean true si l'auteur de la requête a pu remplir le champ
     */

    public function isFieldEditable($objField, $booPublic)
    {
        if (!$objField->fields['option_formview']) return false;
        if ($booPublic && $objField->fields['option_wceview'] != 1) return false;
        if ($objField->fields['option_adminonly'] && !ploopi\acl::isactionallowed(_FORMS_ACTION_ADMIN, -1, $this->fields['id_module'])) return false;

        return $objField->fields['type'] != 'tablelink' || formsField::openLinked($objField->fields['values']) !== false;
    }

    /**
     * Indique si l'utilisateur courant peut modifier ou supprimer une réponse : il doit la voir,
     * puis selon l'option « modifiable par » du formulaire et le droit demandé.
     *
     * @param array $arrRecord la réponse (au moins user_id, workspace_id et date_validation)
     * @param int $intAction _FORMS_ACTION_ADDREPLY pour modifier, _FORMS_ACTION_DELETE pour supprimer
     * @return boolean true si l'opération est permise
     */

    public function isRecordEditable($arrRecord, $intAction)
    {
        if (ploopi\acl::isadmin()) return true;

        if (!ploopi\acl::isactionallowed($intAction, -1, $this->fields['id_module']) || !$this->isRecordVisible($arrRecord)) return false;

        switch($this->fields['option_modify'])
        {
            case 'user':
                return $arrRecord['user_id'] == $_SESSION['ploopi']['userid'];

            case 'group':
                return $arrRecord['workspace_id'] == $_SESSION['ploopi']['workspaceid'];

            case 'all':
                return true;
        }

        return false;
    }

    /**
     * Recalcule toutes les valeurs de champs calculés (appelé notamment lors de la modification de formule d'un champ calculé, ou lors de l'insertion d'un enregistrement contenant un champ calculé)
     */

    public function calculate()
    {
        set_time_limit(0);

        // Lecture des champs du formulaire
        $arrObjFields = $this->getFields();
        $arrObjFieldsCalc = $this->getFields();

        // Tri des champs par position
        $arrFieldsByPos = array();
        foreach($arrObjFields as $objField) $arrFieldsByPos[$objField->fields['position']] = $objField;

        // Variables issues d'agrégats (à calculer)
        $arrStaticVariables = array();

        // Chargement de l'ensemble des données brutes (donc non calculées) du formulaire
        $arrData = $this->getRawData();


        // Traitement du formulaire, colonne par colonne
        foreach($arrObjFields as $objField)
        {
            // On ne s'intéresse qu'aux colonnes calculées
            if ($objField->fields['type'] == 'calculation') {

                // Pour chaque ligne de données
                foreach($arrData as $intId => $row) {

                    $arrVariables = $row;

                    try {
                        // Interprétation du calcul
                        $objParser = new formsArithmeticParser($objField->fields['formula']);

                        // Extraction des variables de l'expression
                        $arrVars = $objParser->getVars();

                        // Pour chaque variable attendue dans l'expression
                        foreach($arrVars as $strVar)
                        {
                            if (isset($arrStaticVariables[$strVar])) $arrVariables[$strVar] = $arrStaticVariables[$strVar];
                            else
                            {
                                // Analyse de la variable
                                if (preg_match('/C([0-9]+)_?([A-Z]{0,3})/', $strVar, $arrMatches) > 0)
                                {
                                    // $arrMatches[1] => position du champ
                                    // $arrMatches[2] => agrégat (optionnel)
                                    if (!empty($arrMatches[2])) // Ca nous intéresse, il faut calculer l'agrégat
                                    {
                                        $arrVariables[$strVar] = $arrStaticVariables[$strVar] = $arrFieldsByPos[$arrMatches[1]]->getAggregate($arrMatches[2]);
                                    }
                                }
                            }
                        }

                        $objParser = new formsArithmeticParser($objField->fields['formula'], $arrVariables);

                        // Mise à jour du tableau de données
                        $arrData[$intId]['C'.$objField->fields['position']] = $objParser->getVal();

                        // Enregistrement de la valeur modifiée en base de données (obligatoire pour le calcul des agrégats)
                        $objRecord = new formsRecord($this);
                        if ($objRecord->open($intId))
                        {
                            $objRecord->fields[$objField->fields['fieldname']] = $arrData[$intId]['C'.$objField->fields['position']];
                            $objRecord->save();
                        }
                    }
                    // Throwable : une fonction appelée avec trop peu de valeurs (champ vide) lève une Error
                    catch(\Throwable $e) { }
                }
            }
        }
    }
}
?>
