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
 * Opérations du module dbreport
 *
 * @package dbreport
 * @subpackage op
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Stéphane Escaich
 * @version  $Revision$
 * @modifiedby $LastChangedBy$
 * @lastmodified $Date$
 */

/**
 * On vérifie qu'on est bien dans le module dbreport.
 */

if (ploopi\acl::ismoduleallowed('dbreport'))
{
    /**
     * Contrôle d'accès à la requête visée, commun à toutes les opérations.
     *
     * Les opérations reçoivent l'identifiant d'une requête, directement ou par l'un de ses
     * champs ou l'une de ses tables. Sans ce contrôle, elles ouvraient la requête de
     * n'importe quelle instance ou espace, et une requête verrouillée se modifiait sans
     * l'action de verrouillage. Lecture : requête visible ; écriture : requête modifiable
     * (cf. include/global.php).
     *
     * Chaque identifiant est lu une seule fois, dans la source de l'opération (corps POST
     * pour les fenêtres ouvertes en POST, URL pour les autres), et les objets ouverts ici
     * sont ceux que les opérations traitent : $objDbreportQuery, $objDbreportField et
     * $objDbreportTable (cf. dbreport_request_id).
     */
    $arrDbreportOpsLecture = array(
        'dbreport_query_modify', 'dbreport_query_export', 'dbreport_query_exec', 'dbreport_query_clone',
        'dbreport_chart_generate', 'dbreport_queryfield_add', 'dbreport_queryfield_modify', 'dbreport_querytable_add',
    );
    $arrDbreportOpsEcriture = array(
        'dbreport_query_save', 'dbreport_query_delete', 'dbreport_transformation_save', 'dbreport_chart_save',
        'dbreport_queryfield_save', 'dbreport_queryfield_delete', 'dbreport_queryfield_position',
        'dbreport_querytable_save', 'dbreport_querytable_delete', 'dbreport_queryrelation_modify',
    );

    // Fenêtres ouvertes en POST (data-ploopi-method="POST") : identifiants dans le corps
    $arrDbreportOpsPost = array(
        'dbreport_query_modify', 'dbreport_query_export', 'dbreport_queryfield_add', 'dbreport_queryfield_modify', 'dbreport_querytable_add',
    );

    $booDbreportEcriture = in_array($ploopi_op, $arrDbreportOpsEcriture, true);

    // Identifiants reçus et objets contrôlés : null pour une opération qui n'en reçoit pas
    $intDbreportQueryId = $intDbreportFieldId = $intDbreportTableId = null;
    $objDbreportQuery = $objDbreportField = $objDbreportTable = null;

    if ($booDbreportEcriture || in_array($ploopi_op, $arrDbreportOpsLecture, true))
    {
        ploopi\module::init('dbreport', false, false, false);
        include_once './modules/dbreport/classes/class_dbreport_query.php';
        include_once './modules/dbreport/classes/class_dbreport_queryfield.php';
        include_once './modules/dbreport/classes/class_dbreport_querytable.php';

        $booDbreportPost = in_array($ploopi_op, $arrDbreportOpsPost, true);
        $intDbreportQueryId = dbreport_request_id('dbreport_query_id', $booDbreportPost);
        $intDbreportFieldId = dbreport_request_id('dbreport_queryfield_id', $booDbreportPost);
        $intDbreportTableId = dbreport_request_id('dbreport_querytable_id', $booDbreportPost);

        // Identifiant invalide, ou différent d'une source à l'autre
        if ($intDbreportQueryId === false || $intDbreportFieldId === false || $intDbreportTableId === false) ploopi\system::kill();

        // Requêtes concernées : identifiant direct, ou requête parente d'un champ ou d'une table
        $arrDbreportIds = array();
        if (!is_null($intDbreportQueryId)) $arrDbreportIds[] = $intDbreportQueryId;

        if (!is_null($intDbreportFieldId))
        {
            $objDbreportField = new dbreport_queryfield();
            if (!$objDbreportField->open($intDbreportFieldId)) ploopi\system::kill();
            $arrDbreportIds[] = (int) $objDbreportField->fields['id_query'];
        }

        if (!is_null($intDbreportTableId))
        {
            $objDbreportTable = new dbreport_querytable();
            if (!$objDbreportTable->open($intDbreportTableId)) ploopi\system::kill();
            $arrDbreportIds[] = (int) $objDbreportTable->fields['id_query'];
        }

        // Un champ ou une table se traite dans sa propre requête : celle annoncée doit être la sienne
        $arrDbreportIds = array_unique($arrDbreportIds);
        if (!is_null($intDbreportQueryId) && sizeof($arrDbreportIds) > 1) ploopi\system::kill();

        foreach ($arrDbreportIds as $intDbreportId)
        {
            $objDbrCheck = new dbreport_query();
            if (!$objDbrCheck->open($intDbreportId)) ploopi\system::kill();

            $booDbreportAutorise = $booDbreportEcriture ? dbreport_query_ismodifiable($objDbrCheck->fields) : dbreport_query_isvisible($objDbrCheck->fields);
            if (!$booDbreportAutorise) ploopi\system::kill();

            if ($intDbreportId === $intDbreportQueryId) $objDbreportQuery = $objDbrCheck;
        }
    }

    switch($ploopi_op)
    {
        // Popup d'ajout/modif d'une requête
        case 'dbreport_query_add':
        case 'dbreport_query_modify':
            ploopi\module::init('dbreport',false, false, false);

            if (!ploopi\acl::isactionallowed(dbreport::_ACTION_MANAGE)) ploopi\system::logout();

            include_once './include/classes/form.php';
            include_once './include/classes/query.php';
            include_once './modules/dbreport/classes/class_dbreport_query.php';

            $objDbrQuery = new dbreport_query();
            $strUrl = "admin-light.php?ploopi_op=dbreport_query_save";

            if ($ploopi_op == 'dbreport_query_modify' && !is_null($objDbreportQuery))
            {
                $objDbrQuery = $objDbreportQuery;
                $strUrl .= "&dbreport_query_id={$intDbreportQueryId}";

                // Recherche des modules sélectionnés pour la requête
                $objQuery = new ploopi\query_select();
                $objQuery->add_select('id_module_type');
                $objQuery->add_from('ploopi_mod_dbreport_query_module_type');
                $objQuery->add_where('id_query = %d', $intDbreportQueryId);
                $objRs = $objQuery->execute();
                $arrModuleSel = $objRs->getarray(true);

                // Récupération des modules utilisés dans la requête
                $objQuery = new ploopi\query_select();
                $objQuery->add_select('DISTINCT mbt.id_module_type, 1 as active');
                $objQuery->add_from('ploopi_mod_dbreport_querytable drt');
                $objQuery->add_from('ploopi_mb_table mbt');
                $objQuery->add_where('drt.id_query = %d', $intDbreportQueryId);
                $objQuery->add_where('drt.tablename = mbt.name');
                $objRs = $objQuery->execute();
                $arrActiveModuleTypes = $objRs->getarray(true);

                $strTitle = "Modification d'une requête";
            }
            else
            {
                $objDbrQuery->init_description();
                $arrModuleSel = array();
                $arrActiveModuleTypes = array();

                $strTitle = "Création d'une nouvelle requête";
            }

            $objForm = new ploopi\form( 'dbreport_form_query_add', ploopi\crypt::urlencode($strUrl), 'post', array('legend' => '* Champs obligatoires', 'style' => 'border-bottom:1px solid #aaa;background:#f8f8f8;padding:4px;') );
            $objForm->addField( new ploopi\form_field('input:text', 'Libellé:', $objDbrQuery->fields['label'], 'dbreport_query_label', null, array('required' => true)) );

            if (ploopi\acl::isactionallowed(dbreport::_ACTION_LOCK))
                $objForm->addField( new ploopi\form_checkbox('Verrouiller:', '1', $objDbrQuery->fields['locked'], 'dbreport_query_locked') );

            // Panel "Modules dispos"
            $objForm->addPanel($objPanel = new ploopi\form_panel('dbreport_panel_modules', 'Modules disponibles', array('style' => 'margin:0 4px;')));

            // Recherche des modules dispos (métabase)
            $objQuery = new ploopi\query_select();
            $objQuery->add_select('distinct(mt.id), mt.label');
            $objQuery->add_from('ploopi_mb_table mbt');
            $objQuery->add_from('ploopi_module_type mt');
            $objQuery->add_where('mbt.id_module_type = mt.id');
            $objQuery->add_orderby('mt.label');
            $objRs = $objQuery->execute();

            // Affichage des cases à cocher pour chaque module
            while ($row = $objRs->fetchrow())
            {
                $objPanel->addField( new ploopi\form_checkbox("{$row['label']}:", $row['id'], in_array($row['id'], $arrModuleSel), '_dbreport_query_id_module_type[]', "dbreport_query_id_module_type_{$row['id']}", array('disabled' => isset($arrActiveModuleTypes[$row['id']]))));

                // Module utilisé : cas particulier, il faut ajouter un champ hidden pour "compenser" la propriété "disabled" de la checkbox précédente
                if (isset($arrActiveModuleTypes[$row['id']])) $objPanel->addField( new ploopi\form_hidden($row['id'], '_dbreport_query_id_module_type[]') );
            }

            // Panel "Requête"

            $objForm->addPanel($objPanel = new ploopi\form_panel('dbreport_panel_query', 'Requête', array('style' => 'margin:0 4px;')));
            $objPanel->addField( new ploopi\form_field('input:text', 'Nombre de lignes max:', $objDbrQuery->fields['rowlimit'], 'dbreport_query_rowlimit') );

            // Panel "WebService" (modification uniquement)
            if (!$objDbrQuery->isnew())
            {

                $objForm->addPanel($objPanel = new ploopi\form_panel('dbreport_panel_webservice', 'Webservice', array('style' => 'margin:0 4px;')));
                $objPanel->addField( new ploopi\form_checkbox('Activé:', '1', $objDbrQuery->fields['ws_activated'], 'dbreport_query_ws_activated') );
                $objPanel->addField( new ploopi\form_field('input:text', 'Identifiant unique:', $objDbrQuery->fields['ws_id'], 'dbreport_query_ws_id') );
                $objPanel->addField( new ploopi\form_field('input:text', 'Code d\'accès:', $objDbrQuery->fields['ws_code'], 'dbreport_query_ws_code') );
                $objPanel->addField( new ploopi\form_field('input:text', 'IP autorisée:', $objDbrQuery->fields['ws_ip'], 'dbreport_query_ws_ip') );
                if ($objDbrQuery->fields['ws_id'] != '')
                {
                    $strWsUri = ploopi\str::htmlentities($objDbrQuery->getwsuri());
                    $objPanel->addField( new ploopi\form_text('URI:', "<a href=\"{$strWsUri}\" target=\"_blank\">{$strWsUri}</a>") );
                }
            }

            $objForm->addButton( new ploopi\form_button('input:reset', 'Réinitialiser') );
            $objForm->addButton( new ploopi\form_button('input:submit', 'Enregistrer', null, null, array('style' => 'margin-left:2px;')) );

            ploopi\system::kill(ploopi\skin::get()->create_popup($strTitle, $objForm->render(), $ploopi_op));
        break;

        // Enregistrement d'une requête
        case 'dbreport_query_save':
            ploopi\module::init('dbreport',false, false, false);

            if (!ploopi\acl::isactionallowed(dbreport::_ACTION_MANAGE)) ploopi\system::logout();

            include_once './include/classes/query.php';
            include_once './modules/dbreport/classes/class_dbreport_query.php';
            include_once './modules/dbreport/classes/class_dbreport_query_module_type.php';

            // Champs de la fenêtre seulement ; le verrou, avec l'action qui le permet
            $arrDbreportFields = array('label', 'rowlimit', 'ws_activated', 'ws_id', 'ws_code', 'ws_ip');
            if (ploopi\acl::isactionallowed(dbreport::_ACTION_LOCK)) $arrDbreportFields[] = 'locked';

            // Requête contrôlée plus haut, ou nouvelle requête : setvalues() ne peut pas en changer
            // l'identifiant, le corps POST ne porte que celui de l'URL (cf. dbreport_request_id)
            $objDbrQuery = is_null($objDbreportQuery) ? new dbreport_query() : $objDbreportQuery;
            $strDbreportWsId = isset($objDbrQuery->fields['ws_id']) ? $objDbrQuery->fields['ws_id'] : '';
            $objDbrQuery->setvalues(dbreport_form_values($_POST, 'dbreport_query_', $arrDbreportFields), 'dbreport_query_');

            // Identifiant de webservice unique sur l'instance de Ploopi (getData refuse le doublon)
            $strDbreportError = '';
            if (!empty($objDbrQuery->fields['ws_id']) && $objDbrQuery->fields['ws_id'] !== $strDbreportWsId)
            {
                $objCol = new ploopi\data_object_collection('dbreport_query');
                $objCol->add_where('ws_id = %s', $objDbrQuery->fields['ws_id']);
                $objCol->add_where('id != %d', $objDbrQuery->isnew() ? 0 : $objDbrQuery->fields['id']);
                if (sizeof($objCol->get_objects()))
                {
                    $objDbrQuery->fields['ws_id'] = $strDbreportWsId;
                    $strDbreportError = '&dbreport_error=ws_id';
                }
            }

            if (!isset($_POST['dbreport_query_ws_activated'])) $objDbrQuery->fields['ws_activated'] = 0;
            if (ploopi\acl::isactionallowed(dbreport::_ACTION_LOCK) && !isset($_POST['dbreport_query_locked'])) $objDbrQuery->fields['locked'] = 0;
            $objDbrQuery->setuwm();
            $objDbrQuery->save();

            // Suppression des modules associés à la requêtes
            $objQuery = new ploopi\query_delete();
            $objQuery->add_from('ploopi_mod_dbreport_query_module_type');
            $objQuery->add_where('id_query = %d', $objDbrQuery->fields['id']);
            $objQuery->execute();

            if (!empty($_POST['_dbreport_query_id_module_type']) && is_array($_POST['_dbreport_query_id_module_type']))
            {
                foreach($_POST['_dbreport_query_id_module_type'] as $intModuleType)
                {
                    $objDbrQMT = new dbreport_query_module_type();
                    $objDbrQMT->fields['id_query'] = $objDbrQuery->fields['id'];
                    $objDbrQMT->fields['id_module_type'] = $intModuleType;
                    $objDbrQMT->save();
                }
            }
            ploopi\output::redirect("admin.php?dbreport_op=query_modify&dbreport_query_id={$objDbrQuery->fields['id']}{$strDbreportError}");
        break;

        // Suppression d'une requête
        case 'dbreport_query_delete':
            ploopi\module::init('dbreport',false, false, false);

            if (!ploopi\acl::isactionallowed(dbreport::_ACTION_MANAGE)) ploopi\system::logout();

            include_once './modules/dbreport/classes/class_dbreport_query.php';

            // Requête contrôlée plus haut : c'est elle, et elle seule, qui est supprimée
            if (!is_null($objDbreportQuery)) $objDbreportQuery->delete();

            ploopi\output::redirect('admin.php');
        break;


        // Enregistrement d'une transformation
        case 'dbreport_transformation_save':
            ploopi\module::init('dbreport',false, false, false);

            if (!ploopi\acl::isactionallowed(dbreport::_ACTION_MANAGE)) ploopi\system::logout();

            include_once './modules/dbreport/classes/class_dbreport_query.php';

            // Requête contrôlée plus haut, ou nouvelle requête : setvalues() ne peut pas en changer
            // l'identifiant, le corps POST ne porte que celui de l'URL (cf. dbreport_request_id)
            $objDbrQuery = is_null($objDbreportQuery) ? new dbreport_query() : $objDbreportQuery;
            $objDbrQuery->setvalues(dbreport_form_values($_POST, 'dbreport_query_', array('transformation', 'pivot_x', 'pivot_y', 'pivot_val')), 'dbreport_query_');
            if (!isset($_POST['dbreport_query_transformation'])) $objDbrQuery->fields['transformation'] = '';
            $objDbrQuery->setuwm();
            $objDbrQuery->save();

            ploopi\output::redirect("admin.php?dbreport_op=query_modify&dbreport_query_id={$objDbrQuery->fields['id']}#dbreport_trans");
        break;

        // Enregistrement d'un graphique
        case 'dbreport_chart_save':
            ploopi\module::init('dbreport',false, false, false);

            if (!ploopi\acl::isactionallowed(dbreport::_ACTION_MANAGE)) ploopi\system::logout();

            include_once './modules/dbreport/classes/class_dbreport_query.php';

            // Requête contrôlée plus haut, ou nouvelle requête : setvalues() ne peut pas en changer
            // l'identifiant, le corps POST ne porte que celui de l'URL (cf. dbreport_request_id)
            $objDbrQuery = is_null($objDbreportQuery) ? new dbreport_query() : $objDbreportQuery;
            // Réglages du graphique seulement (colonnes chart et chart_*)
            $objDbrQuery->setvalues(dbreport_form_values($_POST, 'dbreport_query_', array('chart'), 'chart_'), 'dbreport_query_');
            // Traitement des checkboxes
            foreach(array('chart_legend_display', 'chart_indexes_display', 'chart_interlaced_display', 'chart_animation') as $strCheckbox)
                if (!isset($_POST["dbreport_query_{$strCheckbox}"]))
                    $objDbrQuery->fields[$strCheckbox] = 0;

            if (isset($_POST["fck_dbreport_query_chart_tooltip_format"])) {
                $objDbrQuery->fields['chart_tooltip_format'] = $_POST["fck_dbreport_query_chart_tooltip_format"];
            }
            if (isset($_POST["fck_dbreport_query_chart_indexes_format"])) {
                $objDbrQuery->fields['chart_indexes_format'] = $_POST["fck_dbreport_query_chart_indexes_format"];
            }


            $objDbrQuery->setuwm();
            $objDbrQuery->save();

            ploopi\output::redirect("admin.php?dbreport_op=query_modify&dbreport_query_id={$objDbrQuery->fields['id']}#dbreport_chart");
        break;


        // Génération d'un graphique
        case 'dbreport_chart_generate':
            include_once './modules/dbreport/op_chart_generate.php';
        break;


        // Popup d'ajout d'un champ dans une requête
        case 'dbreport_queryfield_add':
            ploopi\module::init('dbreport',false, false, false);

            if (!ploopi\acl::isactionallowed(dbreport::_ACTION_MANAGE)) ploopi\system::logout();

            include_once './modules/dbreport/op_queryfield_add.php';
        break;

        // Ajout d'une sélection de champs dans une requête
        case 'dbreport_queryfield_save':
            ploopi\module::init('dbreport',false, false, false);

            if (!ploopi\acl::isactionallowed(dbreport::_ACTION_MANAGE)) ploopi\system::logout();

            include_once './modules/dbreport/classes/class_dbreport_query.php';
            include_once './modules/dbreport/classes/class_dbreport_queryfield.php';

            if (!is_null($objDbreportQuery))
            {
                $objDbrQuery = $objDbreportQuery;

                if (!empty($_POST['dbreport_fieldnames']) && is_array($_POST['dbreport_fieldnames']))
                {
                    foreach ($_POST['dbreport_fieldnames'] as $strFieldName)
                    {
                        // « table.champ » proposé par le formulaire : champ visible de la métabase, d'une table de la requête
                        if (!is_string($strFieldName) || substr_count($strFieldName, '.') != 1) continue;
                        $key = explode('.', $strFieldName);
                        if (!dbreport_field_isallowed($objDbrQuery->fields['id'], $key[0], $key[1])) continue;

                        $objDbrQueryField = new dbreport_queryfield();

                        $objMbField = new ploopi\mb_field();
                        $objMbField->open($key[0],$key[1]);

                        $objDbrQueryField->fields['tablename'] = $key[0];
                        $objDbrQueryField->fields['fieldname'] = $key[1];
                        $objDbrQueryField->fields['label'] = $objMbField->fields['label'];
                        $objDbrQueryField->fields['id_query'] = $objDbrQuery->fields['id'];
                        $objDbrQueryField->fields['visible'] = 1;
                        $objDbrQueryField->save();
                    }
                }
                else
                {
                    if (!is_null($objDbreportField) && $objDbreportField->fields['id_query'] == $objDbrQuery->fields['id'])
                    {
                        $objDbrQueryField = $objDbreportField;

                        // Colonnes du formulaire seulement : table, champ et requête ne se changent pas
                        // (sinon un champ masqué de la métabase, ou une autre requête, était visé)
                        $arrDbreportFieldValues = array();
                        foreach (array('label', 'function', 'function_group', 'visible', 'sort', 'criteria', 'type_criteria', 'or', 'type_or', 'intervals', 'operation', 'position', 'series') as $strDbreportKey)
                        {
                            if (isset($_POST["dbreport_queryfield_{$strDbreportKey}"]) && is_scalar($_POST["dbreport_queryfield_{$strDbreportKey}"])) $arrDbreportFieldValues["dbreport_queryfield_{$strDbreportKey}"] = (string) $_POST["dbreport_queryfield_{$strDbreportKey}"];
                        }

                        // Valeurs entrant dans le SQL : fonctions contrôlées, listes fermées pour le reste
                        $booDbreportRefus = false;
                        foreach (array('function', 'function_group') as $strDbreportKey)
                        {
                            if (isset($arrDbreportFieldValues["dbreport_queryfield_{$strDbreportKey}"]) && !dbreport::isFunctionAllowed($arrDbreportFieldValues["dbreport_queryfield_{$strDbreportKey}"]))
                            {
                                unset($arrDbreportFieldValues["dbreport_queryfield_{$strDbreportKey}"]);
                                $booDbreportRefus = true;
                            }
                        }
                        foreach (array('type_criteria' => dbreport::getCriterias(), 'type_or' => dbreport::getCriterias(), 'operation' => dbreport::getOperations(), 'sort' => dbreport::getSorts()) as $strDbreportKey => $arrDbreportAllowed)
                        {
                            $strDbreportPost = "dbreport_queryfield_{$strDbreportKey}";
                            if (isset($arrDbreportFieldValues[$strDbreportPost]) && $arrDbreportFieldValues[$strDbreportPost] !== '' && !isset($arrDbreportAllowed[$arrDbreportFieldValues[$strDbreportPost]])) unset($arrDbreportFieldValues[$strDbreportPost]);
                        }
                        $objDbrQueryField->setvalues($arrDbreportFieldValues, 'dbreport_queryfield_');
                        $objDbrQueryField->save();
                        if ($booDbreportRefus) ploopi\output::redirect("admin.php?dbreport_op=query_modify&dbreport_query_id={$intDbreportQueryId}&dbreport_function_refused=1#dbreport_fields");
                    }
                }

                ploopi\output::redirect("admin.php?dbreport_op=query_modify&dbreport_query_id={$intDbreportQueryId}#dbreport_fields");
            }

            ploopi\output::redirect('admin.php');
        break;

        case 'dbreport_queryfield_modify':
            ploopi\module::init('dbreport',false, false, false);

            if (!ploopi\acl::isactionallowed(dbreport::_ACTION_MANAGE)) ploopi\system::logout();

            include_once './modules/dbreport/op_queryfield_modify.php';
        break;

        // Suppression d'un champ dans une requête
        case 'dbreport_queryfield_delete':
            ploopi\module::init('dbreport',false, false, false);

            if (!ploopi\acl::isactionallowed(dbreport::_ACTION_MANAGE)) ploopi\system::logout();

            include_once './modules/dbreport/classes/class_dbreport_queryfield.php';

            // Champ contrôlé plus haut, par sa requête
            if (!is_null($objDbreportField)) $objDbreportField->delete();

            if (!is_null($intDbreportQueryId)) ploopi\output::redirect("admin.php?dbreport_op=query_modify&dbreport_query_id={$intDbreportQueryId}#dbreport_fields");
            ploopi\output::redirect('admin.php');
        break;

        // Modification de la position d'un champ
        case 'dbreport_queryfield_position':
            ploopi\module::init('dbreport',false, false, false);

            if (!ploopi\acl::isactionallowed(dbreport::_ACTION_MANAGE)) ploopi\system::logout();

            include_once './include/classes/query.php';
            include_once './modules/dbreport/classes/class_dbreport_query.php';
            include_once './modules/dbreport/classes/class_dbreport_queryfield.php';

            if (!is_null($objDbreportQuery))
            {
                // Champ contrôlé plus haut : c'est un champ de cette requête
                if (isset($_GET['dbreport_fieldposition']) && !is_null($objDbreportField))
                {
                    $objDbrQueryField = $objDbreportField;

                    $objQuery = new ploopi\query_select();
                    $objQuery->add_select('MIN(position) AS minposition, MAX(position) as maxposition');
                    $objQuery->add_from('ploopi_mod_dbreport_queryfield');
                    $objQuery->add_where('id_query = %d', $intDbreportQueryId);
                    $row = $objQuery->execute()->fetchrow();

                    if ($_GET['dbreport_fieldposition'] == 'lower')
                    {
                        $intLimitPos = $row['maxposition'];
                        $intMove = 1;
                    }
                    else
                    {
                        $intLimitPos = $row['minposition'];
                        $intMove = -1;
                    }

                    if ($intLimitPos != $objDbrQueryField->fields['position']) // ce n'est pas le dernier champ
                    {
                        // élément 1 qu'on va remplacer
                        $objQuery = new ploopi\query_update();
                        $objQuery->add_from('ploopi_mod_dbreport_queryfield');
                        $objQuery->add_set('position = 0');
                        $objQuery->add_where('position = %d AND id_query = %d', array($objDbrQueryField->fields['position'] + $intMove, $intDbreportQueryId));
                        $objQuery->execute();

                        // on déplace l'élément 2 vers le bas
                        $objQuery = new ploopi\query_update();
                        $objQuery->add_from('ploopi_mod_dbreport_queryfield');
                        $objQuery->add_set('position = %d', $objDbrQueryField->fields['position'] + $intMove);
                        $objQuery->add_where('position = %d AND id_query = %d', array($objDbrQueryField->fields['position'], $intDbreportQueryId));
                        $objQuery->execute();

                        // on remet l'élément 1 à la place du 2
                        $objQuery = new ploopi\query_update();
                        $objQuery->add_from('ploopi_mod_dbreport_queryfield');
                        $objQuery->add_set('position = %d', $objDbrQueryField->fields['position']);
                        $objQuery->add_where('position = 0 AND id_query = %d', $intDbreportQueryId);
                        $objQuery->execute();

                        // Mise à jour de la requête
                        $objDbreportQuery->save();
                    }
                }

                ploopi\output::redirect("admin.php?dbreport_op=query_modify&dbreport_query_id={$intDbreportQueryId}#dbreport_fields");
            }

            ploopi\output::redirect('admin.php');
        break;

        // Popup d'ajout d'une table dans une requête
        case 'dbreport_querytable_add':
            ploopi\module::init('dbreport',false, false, false);

            if (!ploopi\acl::isactionallowed(dbreport::_ACTION_MANAGE)) ploopi\system::logout();

            include_once './modules/dbreport/op_querytable_add.php';
        break;

        // Ajout d'une sélection de table dans une requête
        case 'dbreport_querytable_save':
            ploopi\module::init('dbreport',false, false, false);

            if (!ploopi\acl::isactionallowed(dbreport::_ACTION_MANAGE)) ploopi\system::logout();

            include_once './modules/dbreport/classes/class_dbreport_query.php';
            include_once './modules/dbreport/classes/class_dbreport_querytable.php';
            include_once './modules/dbreport/classes/class_dbreport_queryrelation.php';

            if (!is_null($objDbreportQuery))
            {
                $objDbrQuery = $objDbreportQuery;

                $arrTableNames = !isset($_POST['dbreport_tablenames']) ? array() : (is_array($_POST['dbreport_tablenames']) ? $_POST['dbreport_tablenames'] : array($_POST['dbreport_tablenames']));

                foreach ($arrTableNames as $strTableName)
                {
                    // Table proposée par le formulaire : visible dans la métabase, d'un module de la requête
                    if (!dbreport_table_isallowed($objDbrQuery->fields['id'], $strTableName)) continue;

                    // Sélection des tables de la requête (pour chercher les relations avec les tables qu'on ajoute
                    $objQuery = new ploopi\query_select();
                    $objQuery->add_select('tablename');
                    $objQuery->add_from('ploopi_mod_dbreport_querytable');
                    $objQuery->add_where('id_query = %d', $objDbrQuery->fields['id']);
                    $arrTables = $objQuery->execute()->getarray(true);

                    // Sélection des relations en rapport avec la table qu'on ajoute
                    $objQuery = new ploopi\query_select();
                    $objQuery->add_from('ploopi_mb_relation mbr');
                    $objQuery->add_where('(mbr.tablesrc = %1$s AND mbr.tabledest IN (%2$t)) OR (mbr.tabledest = %1$s AND mbr.tablesrc IN (%2$t))', array($strTableName, implode(',', $arrTables)));
                    $objRs = $objQuery->execute();

                    // Enregistrement des relations propres à la requête
                    while($row = $objRs->fetchrow())
                    {
                        $objDbrQueryRelation = new dbreport_queryrelation();
                        $objDbrQueryRelation->fields['tablename_src'] = $row['tablesrc'];
                        $objDbrQueryRelation->fields['fieldname_src'] = $row['fieldsrc'];
                        $objDbrQueryRelation->fields['tablename_dest'] = $row['tabledest'];
                        $objDbrQueryRelation->fields['fieldname_dest'] = $row['fielddest'];
                        $objDbrQueryRelation->fields['id_query'] = $objDbrQuery->fields['id'];
                        $objDbrQueryRelation->save();
                    }

                    // Ajout de la table à la requête
                    $objDbrQueryTable = new dbreport_querytable();
                    $objDbrQueryTable->fields['tablename'] = $strTableName;
                    $objDbrQueryTable->fields['id_query'] = $objDbrQuery->fields['id'];
                    $objDbrQueryTable->save();
                }

                ploopi\output::redirect("admin.php?dbreport_op=query_modify&dbreport_query_id={$objDbrQuery->fields['id']}");
            }
            ploopi\output::redirect('admin.php');
        break;

        // Suppression d'une table dans la requête
        case 'dbreport_querytable_delete':
            ploopi\module::init('dbreport',false, false, false);

            if (!ploopi\acl::isactionallowed(dbreport::_ACTION_MANAGE)) ploopi\system::logout();

            include_once './modules/dbreport/classes/class_dbreport_query.php';
            include_once './modules/dbreport/classes/class_dbreport_querytable.php';

            if (!is_null($objDbreportQuery))
            {
                // Table contrôlée plus haut : c'est une table de cette requête
                if (!is_null($objDbreportTable)) $objDbreportTable->delete();

                ploopi\output::redirect("admin.php?dbreport_op=query_modify&dbreport_query_id={$intDbreportQueryId}");
            }

            ploopi\output::redirect('admin.php');
        break;


        // Exécution de la requête
        case 'dbreport_query_exec':
            include_once './modules/dbreport/op_query_exec.php';
        break;

        case 'dbreport_queryrelation_modify':
            ploopi\module::init('dbreport',false, false, false);

            if (!ploopi\acl::isactionallowed(dbreport::_ACTION_MANAGE)) ploopi\system::logout();

            include_once './modules/dbreport/classes/class_dbreport_query.php';
            include_once './modules/dbreport/classes/class_dbreport_queryrelation.php';

            $objDbrQueryRelation = new dbreport_queryrelation();

            if (!is_null($objDbreportQuery))
            {
                $objDbrQuery = $objDbreportQuery;

                if (isset($_GET['dbreport_queryrelation_src']) && isset($_GET['dbreport_queryrelation_dest']))
                {
                   list($strTableSrc, $strFieldSrc) = explode(',', $_GET['dbreport_queryrelation_src']);
                   list($strTableDest, $strFieldDest) = explode(',', $_GET['dbreport_queryrelation_dest']);

                   // Relation de la requête contrôlée : sa clé commence par l'identifiant de la requête
                   if ($objDbrQueryRelation->open($objDbrQuery->fields['id'], $strTableSrc, $strFieldSrc, $strTableDest, $strFieldDest)) {
                       if (isset($_GET['dbreport_queryrelation_active'])) $objDbrQueryRelation->fields['active'] = empty($_GET['dbreport_queryrelation_active']) ? 0 : 1;
                       if (isset($_GET['dbreport_queryrelation_type_join']) && in_array($_GET['dbreport_queryrelation_type_join'], array('inner', 'left', 'right'), true)) $objDbrQueryRelation->fields['type_join'] = $_GET['dbreport_queryrelation_type_join'];
                       $objDbrQueryRelation->save();
                   }
                }
                ploopi\output::redirect("admin.php?dbreport_op=query_modify&dbreport_query_id={$objDbrQuery->fields['id']}");
            }
            ploopi\output::redirect("admin.php");

        break;

        case 'dbreport_query_clone':
            ploopi\module::init('dbreport',false, false, false);

            if (!ploopi\acl::isactionallowed(dbreport::_ACTION_MANAGE)) ploopi\system::logout();

            include_once './modules/dbreport/classes/class_dbreport_query.php';

            if (!is_null($objDbreportQuery))
            {
                // Clonage objet et dépendances
                $objDbrQueryClone = clone $objDbreportQuery;
                ploopi\output::redirect("admin.php?dbreport_op=query_modify&dbreport_query_id={$objDbrQueryClone->fields['id']}");
            }

            ploopi\output::redirect('admin.php');
        break;

        case 'dbreport_query_export':
            ploopi\module::init('dbreport',false, false, false);
            include_once './modules/dbreport/classes/class_dbreport_query.php';

            ob_start();

            if (!is_null($objDbreportQuery))
            {
                $objDbrQuery = $objDbreportQuery;
                ?>
                <div style="padding:2px;">
                    <form action="<?php echo ploopi\crypt::urlencode("admin-light.php?ploopi_op=dbreport_query_exec&dbreport_query_id={$intDbreportQueryId}"); ?>" method="post">
                    <?php
                    // Lecture des paramètres de la requête
                    $arrParams = $objDbrQuery->getparams();

                    // La requête requiert des paramètres
                    if (!empty($arrParams))
                    {
                        ?>
                        <div style="padding:2px;"><b>Paramètres :</b></div>
                        <div class="ploopi_form">
                        <?php
                        foreach($arrParams as $strParam => $arrParam)
                        {
                            ?>
                            <p>
                                <label><?php echo ploopi\str::htmlentities($strParam.' ('.$arrParam['label'].')'); ?>:</label>
                                <input type="text" class="text" name="<?php echo ploopi\str::htmlentities($strParam); ?>"  value="%"  />
                            </p>
                            <?php
                        }
                        ?></div><?php
                    }
                    ?>

                    <div style="padding:2px;"><b>Choix du format :</b></div>
                    <div style="width:49%;float:left;">
                        <p class="ploopi_checkbox ploopi_checkbox_zone" style="padding:2px;" data-checkbox="dbreport_format_ods">
                            <input type="radio" class="radio" name="dbreport_format" id="dbreport_format_ods" value="ods" />
                            <img src="./modules/dbreport/img/mime/ods.png" />
                            <strong>ODS</strong><span>&nbsp;(OpenOffice Calc &#174;)</span>
                        </p>
                        <p class="ploopi_checkbox ploopi_checkbox_zone" style="padding:2px;" data-checkbox="dbreport_format_xls">
                            <input type="radio" class="radio" name="dbreport_format" id="dbreport_format_xls" value="xls" />
                            <img src="./modules/dbreport/img/mime/xls.png" />
                            <strong>XLS</strong><span>&nbsp;(Microsoft Excel &#174;)</span>
                        </p>
                        <p class="ploopi_checkbox ploopi_checkbox_zone" style="padding:2px;" data-checkbox="dbreport_format_xlsx">
                            <input type="radio" class="radio" name="dbreport_format" id="dbreport_format_xlsx" value="xlsx" />
                            <img src="./modules/dbreport/img/mime/xls.png" />
                            <strong>XLSX</strong><span>&nbsp;(Microsoft Excel &#174;)</span>
                        </p>
                        <p class="ploopi_checkbox ploopi_checkbox_zone" style="padding:2px;" data-checkbox="dbreport_format_csv">
                            <input type="radio" class="radio" name="dbreport_format" id="dbreport_format_csv" value="csv" checked />
                            <img src="./modules/dbreport/img/mime/csv.png" />
                            <strong>CSV</strong><span style="color:red;">&nbsp;(RECOMMANDE)</span>
                        </p>
                    </div>
                    <div style="width:51%;float:right;">
                        <p class="ploopi_checkbox ploopi_checkbox_zone" style="padding:2px;" data-checkbox="dbreport_format_pdf">
                            <input type="radio" class="radio" name="dbreport_format" id="dbreport_format_pdf" value="pdf" />
                            <img src="./modules/dbreport/img/mime/pdf.png" />
                            <strong>PDF</strong><span>&nbsp;(Adobe Acrobat &#174;)</span>
                        </p>
                        <p class="ploopi_checkbox ploopi_checkbox_zone" style="padding:2px;" data-checkbox="dbreport_format_html">
                            <input type="radio" class="radio" name="dbreport_format" id="dbreport_format_html" value="html" />
                            <img src="./modules/dbreport/img/mime/html.png" />
                            <strong>HTML</strong><span>&nbsp;(HyperText Markup Language)</span>
                        </p>
                        <!--p class="ploopi_checkbox ploopi_checkbox_zone" style="padding:2px;" data-checkbox="dbreport_format_odt">
                            <input type="radio" class="radio" name="dbreport_format" id="dbreport_format_odt" value="odt" />
                            <img src="./modules/dbreport/img/mime/odt.png" />
                            <strong>ODT</strong><span>&nbsp;(OpenOffice Writer &#174;)</span>
                        </p-->
                        <p class="ploopi_checkbox ploopi_checkbox_zone" style="padding:2px;" data-checkbox="dbreport_format_xml">
                            <input type="radio" class="radio" name="dbreport_format" id="dbreport_format_xml" value="xml" />
                            <img src="./modules/dbreport/img/mime/xml.png" />
                            <strong>XML</strong><span>&nbsp;(eXtensible Markup Language)</span>
                        </p>
                        <p class="ploopi_checkbox ploopi_checkbox_zone" style="padding:2px;" data-checkbox="dbreport_format_json">
                            <input type="radio" class="radio" name="dbreport_format" id="dbreport_format_json" value="json" />
                            <img src="./modules/dbreport/img/mime/json.png" />
                            <strong>JSON</strong><span>&nbsp;(JavaScript Object Notation)</span>
                        </p>
                    </div>

                    <div style="clear:both;padding:2px;text-align:right;">
                        <input type="button" class="button" value="Annuler" data-ploopi-popup-hide="dbreport_query_export_popup"/>
                        <input type="submit" class="button" value="Générer" />
                    </div>
                    </form>
                </div>
                <?php
            }

            $strContent = ob_get_contents();
            ob_end_clean();

            echo ploopi\skin::get()->create_popup('Génération du résultat', $strContent, 'dbreport_query_export_popup');

            ploopi\system::kill();
        break;
    }
}
