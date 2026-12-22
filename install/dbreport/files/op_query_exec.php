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
 * Exécution d'une requête + export dans le format demandé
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

include_once './modules/dbreport/classes/class_dbreport_query.php';

// Requête ouverte et contrôlée par op.php : l'identifiant n'est pas relu ici
if (isset($_REQUEST['dbreport_format']) && is_string($_REQUEST['dbreport_format']) && isset($objDbreportQuery) && !is_null($objDbreportQuery))
{
    $objDbrQuery = $objDbreportQuery;
    $intCacheLifetime = ploopi\param::get('dbreport_cache_lifetime');

    // Formats de dbreport_query::export() ; les liens de la liste les donnent en majuscules
    $strFormat = strtolower($_REQUEST['dbreport_format']);
    if (!in_array($strFormat, array('sql', 'html', 'xls', 'xlsx', 'ods', 'odt', 'pdf', 'csv', 'json', 'json_opt', 'xml', 'ser', 'txt'), true)) ploopi\system::kill('Format inconnu');

    if (!$objDbrQuery->generate($_REQUEST)) ploopi\system::kill();

    // Traitement spécial CSV
    // PAS DE MISE EN CACHE
    // Spécial gros fichiers
    if ($strFormat == 'csv' && empty($objDbrQuery->fields['transformation'])) $objDbrQuery->export_raw_csv();

    $strFileName = "dbreport.{$strFormat}";

    // Instanciation du cache fichier (id unique en fonction de la requête)
    $objCache = new ploopi\cache($objDbrQuery->getcacheid()."/{$strFileName}", $intCacheLifetime);

    // Cache existe ?
    if (!$objCache->start())
    {
        // Gestion interne d'un cache de données indépendant du cache sur le fichier
        if ($strFormat != 'sql') $objDbrQuery->exec($intCacheLifetime);
        $objDbrQuery->export($strFormat, null, false);

        // Mise en cache du fichier
        $objCache->end();
    }

    // En-têtes hors du cache
    dbreport_query::setheaders($strFormat, $strFileName);
}
ploopi\system::kill();
?>
