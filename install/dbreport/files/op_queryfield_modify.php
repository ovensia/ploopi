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
 * Popup de modification d'un champs dans une requête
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

ploopi\module::init('dbreport');

include_once './include/classes/form.php';
include_once './modules/dbreport/classes/class_dbreport_queryfield.php';

// Champ ouvert et contrôlé par op.php, par sa requête : les identifiants ne sont pas relus ici
if (isset($objDbreportField) && !is_null($objDbreportField))
{
    $objDbrQueryField = $objDbreportField;
    $objForm = new ploopi\form(
        'dbreport_queryfield_modify_form',
        ploopi\crypt::urlencode("admin-light.php?ploopi_op=dbreport_queryfield_save&dbreport_query_id={$objDbrQueryField->fields['id_query']}&dbreport_queryfield_id={$objDbrQueryField->fields['id']}")
    );

    $objForm->addField( new ploopi\form_text('Table/Champ:', "{$objDbrQueryField->fields['tablename']} . {$objDbrQueryField->fields['fieldname']}", null, null, array('style' => 'font-weight:bold;')));
    $objForm->addField( new ploopi\form_field('input:text', 'Intitulé/Alias:<br /><em>(doit être unique)</em>', $objDbrQueryField->fields['label'], 'dbreport_queryfield_label', 'dbreport_queryfield_label') );
    $objForm->addField( new ploopi\form_field('input:text', 'Position', $objDbrQueryField->fields['position'], 'dbreport_queryfield_position', 'dbreport_queryfield_position', array('style' => 'width:50px;')));
    //$objForm->addField( new ploopi\form_field('input:text', 'date:', '', 'xx', 'xx', array('datatype' => 'date')) );

    $objForm->addField( new ploopi\form_select('Fonctions de chaînes:<br /><em><a target="_new" href="http://dev.mysql.com/doc/refman/5.0/fr/string-functions.html">Documentation</a></em>', array('' => '(Sélectionnez une fonction à ajouter)') + array_combine(dbreport::getFunctions('string'), dbreport::getFunctions('string')), '', null, 'dbreport_queryfield_functionlist', array('dataset' => array('ploopi-action' => 'dbreport_functionlist', 'ploopi-on' => 'change'))) );
    $objForm->addField( new ploopi\form_select('Fonctions de dates:<br /><em><a target="_new" href="http://dev.mysql.com/doc/refman/5.0/fr/date-and-time-functions.html">Documentation</a></em>', array('' => '(Sélectionnez une fonction à ajouter)') + array_combine(dbreport::getFunctions('date'), dbreport::getFunctions('date')), '', null, 'dbreport_queryfield_functionlist', array('dataset' => array('ploopi-action' => 'dbreport_functionlist', 'ploopi-on' => 'change'))) );
    $objForm->addField( new ploopi\form_select('Fonctions mathématiques:<br /><em><a target="_new" href="http://dev.mysql.com/doc/refman/5.0/fr/mathematical-functions.html">Documentation</a></em>', array('' => '(Sélectionnez une fonction à ajouter)') + array_combine(dbreport::getFunctions('math'), dbreport::getFunctions('math')), '', null, 'dbreport_queryfield_functionlist', array('dataset' => array('ploopi-action' => 'dbreport_functionlist', 'ploopi-on' => 'change'))) );
    $objForm->addField( new ploopi\form_field('textarea', 'Fonction appliquée:<br /><em>(avant groupement)</em>', $objDbrQueryField->fields['function'], 'dbreport_queryfield_function', 'dbreport_queryfield_function') );

    $objForm->addField( new ploopi\form_field('textarea', 'Fonction appliquée:<br /><em>(après groupement)</em>', $objDbrQueryField->fields['function_group'], 'dbreport_queryfield_function_group', 'dbreport_queryfield_function_group') );

    $objForm->addField( new ploopi\form_select('Opération:', array('' => '(Aucune opération)') + dbreport::getOperations(), $objDbrQueryField->fields['operation'], 'dbreport_queryfield_operation', 'dbreport_queryfield_operation', array('style' => 'width:200px;', 'dataset' => array('ploopi-action' => 'dbreport_toggle', 'ploopi-on' => 'change', 'ploopi-args' => '["dbreport_queryfield_intervals", "intervals"]'))) );
    $objForm->addField( new ploopi\form_field('input:text', 'Intervalles', $objDbrQueryField->fields['intervals'], 'dbreport_queryfield_intervals', 'dbreport_queryfield_intervals', array('style_form' => $objDbrQueryField->fields['operation'] == 'intervals' ? 'display:block;' : 'display:none')) );

    $objForm->addField( new ploopi\form_select('Tri:', array('' => '(Aucun tri)') + dbreport::getSorts(), $objDbrQueryField->fields['sort'], 'dbreport_queryfield_sort', 'dbreport_queryfield_sort', array('style' => 'width:150px;')) );
    $objForm->addField( new ploopi\form_select('Afficher:', array(1 => 'Oui', 0 => 'Non'), $objDbrQueryField->fields['visible'], 'dbreport_queryfield_visible', 'dbreport_queryfield_visible', array('style' => 'width:100px;')) );

    $objForm->addField( new ploopi\form_select('Filtre:', array('' => '(Aucun critère)') + dbreport::getCriterias(), $objDbrQueryField->fields['type_criteria'], 'dbreport_queryfield_type_criteria', 'dbreport_queryfield_type_criteria', array('style' => 'width:150px;', 'dataset' => array('ploopi-action' => 'dbreport_toggle', 'ploopi-on' => 'change', 'ploopi-args' => '["dbreport_queryfield_criteria"]'))) );
    $objForm->addField( new ploopi\form_field('input:text', '<em>Valeur du filtre:<br />(ou nom du paramètre pour le webservice. Ex:@param)</em>', $objDbrQueryField->fields['criteria'], 'dbreport_queryfield_criteria', 'dbreport_queryfield_criteria', array('style_form' => $objDbrQueryField->fields['type_criteria'] == '' ? 'display:none;' : 'display:block')) );

    $objForm->addField( new ploopi\form_select('Filtre (Ou):', array('' => '(Aucun critère)') + dbreport::getCriterias(), $objDbrQueryField->fields['type_or'], 'dbreport_queryfield_type_or', 'dbreport_queryfield_type_or', array('style' => 'width:150px;', 'dataset' => array('ploopi-action' => 'dbreport_toggle', 'ploopi-on' => 'change', 'ploopi-args' => '["dbreport_queryfield_or"]'))) );
    $objForm->addField( new ploopi\form_field('input:text', '<em>Valeur du filtre:<br />(ou nom du paramètre pour le webservice. Ex:@param)</em>', $objDbrQueryField->fields['or'], 'dbreport_queryfield_or', 'dbreport_queryfield_or', array('style_form' => $objDbrQueryField->fields['type_or'] == '' ? 'display:none;' : 'display:block')) );

    //$objForm->addField( new ploopi\form_select('Série continue:', array(1 => 'Oui', 0 => 'Non'), $objDbrQueryField->fields['series'], 'dbreport_queryfield_series', 'dbreport_queryfield_series') );

    $objForm->addButton( new ploopi\form_button('input:reset', 'Réinitialiser') );
    $objForm->addButton( new ploopi\form_button('input:submit', 'Enregistrer', null, null, array('style' => 'margin-left:2px;')) );

    ploopi\system::kill(ploopi\skin::get()->create_popup('Modification d\'un champ de la requête', $objForm->render(), 'dbreport_queryfield_modify'));
}

ploopi\system::kill();

?>
