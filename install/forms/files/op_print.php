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
 * Export des données d'un formulaire aux formats XLS et CSV
 *
 * @package forms
 * @subpackage public
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 *
 * @see ploopi\buffer::clean
 */

/**
 * On supprime tous les buffers autres que le buffer principal et on vide le buffer principal
 */

ploopi\buffer::clean();

include_once './modules/forms/classes/formsForm.php';

// Le formulaire doit relever de l'instance courante, sur laquelle le droit d'exporter a été vérifié
$objForm = formsForm::openInModule(isset($_GET['forms_id']) ? $_GET['forms_id'] : null);

if (empty($_GET['forms_export_format']) || !$objForm || !$objForm->isAccessible()) ploopi\system::kill();

$objForm->export($_GET['forms_export_format'], false);

ploopi\system::kill();
?>
