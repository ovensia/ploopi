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
 * Gestion des objets de la metabase (table ploopi_mb_object)
 *
 * @package ploopi
 * @subpackage metabase
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

class mb_object extends data_object
{
    /**
     * Constructeur de la classe
     */

    public function __construct()
    {
        parent::__construct('ploopi_mb_object', 'id', 'id_module_type');
    }

    /**
     * Paramètres d'URL menant à un enregistrement, d'après le script déclaré par le module
     * (mb.xml : <IDRECORD>, <IDMODULE>, <IDWORKSPACE>).
     *
     * L'identifiant d'enregistrement est encodé : il reste la valeur d'un seul paramètre.
     *
     * @param string $strScript script de l'objet
     * @param string $strIdRecord identifiant de l'enregistrement
     * @param int $intIdModule identifiant de l'instance de module
     * @param int $intIdWorkspace identifiant de l'espace
     * @return string paramètres encodés, à faire suivre à crypt::urlencode() ou à échapper dans un attribut
     */

    public static function getscript($strScript, $strIdRecord, $intIdModule, $intIdWorkspace)
    {
        return str_replace(
            array('<IDRECORD>', '<IDMODULE>', '<IDWORKSPACE>'),
            array(rawurlencode((string) $strIdRecord), (int) $intIdModule, (int) $intIdWorkspace),
            (string) $strScript
        );
    }
}
