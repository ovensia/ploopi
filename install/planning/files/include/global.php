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
 * Fonctions, constantes, variables globales
 *
 * @package webedit
 * @subpackage global
 * @copyright Ovensia
 * @author Ovensia
 * @version  $Revision$
 * @modifiedby $LastChangedBy$
 * @lastmodified $Date$
 */

/**
 * Définition des constantes
 */

/**
 * Écrans prêts pour la Content-Security-Policy stricte (ploopi\csp::moduleready) : aucun
 * script ni gestionnaire en ligne, comportements par attributs data-* (js/actions.js
 * du socle, include/functions.js du module)
 */
define('_PLANNING_CSP', true);

/**
 * Le module n'écrit en session que par l'API du socle (ploopi\session::set() / del() /
 * setvar()) : ses écrans et ses opérations s'exécutent sans tenir le verrou de session
 * (ploopi\session::moduleready, cf. doc/developpement.md)
 */
define('_PLANNING_SESSION', true);

/**
 * Action : Ajout d'un événement
 */
define ('_PLANNING_ADD_EVENT',   10);

/**
 * Objet 'événement'
 */
define ('_PLANNING_OBJECT_EVENT',   1);


/**
 * Variables globales
 */

global $arrPlanningPeriodicity;

$arrPlanningPeriodicity =
    array(
        'day' => 'Quotidienne',
        'week' => 'Hebdomadaire',
        'month' => 'Mensuelle',
        'year' => 'Annuelle'
    );

global $arrPlanningSize;

$arrPlanningSize =
    array(
        '800x650',
        '1000x800',
        '1200x975'
    );

/**
 * Taille du calendrier : une des tailles proposées ($arrPlanningSize) ou « auto »,
 * dont la largeur est mesurée par le navigateur (ploopi.skin.autowidth, js/skin.js)
 * et transmise par planning_autowidth. Une taille inconnue revient à la taille par défaut :
 * « auto » sous un gabarit adaptatif (génération 4), la première taille proposée sinon.
 *
 * @param array $arrSearchPattern critères d'affichage (planning_size, planning_autowidth), par référence
 * @return array largeur et hauteur en pixels
 */

function planning_size(&$arrSearchPattern)
{
    global $arrPlanningSize;

    if (!isset($arrSearchPattern['planning_size']) || !in_array($arrSearchPattern['planning_size'], array_merge(array('auto'), $arrPlanningSize), true))
    {
        $objSkin = ploopi\skin::get();
        $arrSearchPattern['planning_size'] = ($objSkin && $objSkin->version() >= 4) ? 'auto' : $arrPlanningSize[0];
    }

    if ($arrSearchPattern['planning_size'] != 'auto') return array_map('intval', explode('x', $arrSearchPattern['planning_size']));

    // Largeur mesurée, bornée ; 800 tant que le navigateur ne l'a pas transmise
    $intWidth = empty($arrSearchPattern['planning_autowidth']) ? 800 : (int) $arrSearchPattern['planning_autowidth'];

    return array(min(max($intWidth, 280), 2400), 650);
}

/**
 * Retourne la liste des ressources disponibles (utilisateurs/groupes)
 *
 * @return array tableau contenant les ressources disponibles
 */

function planning_get_resources()
{
    $arrResource = array('user' => array(), 'group' => array());

    $arrWorkspaces = explode(',', ploopi\system::viewworkspaces());

    foreach($arrWorkspaces as $intIdWorkspace)
    {
        $objWorkspace = new ploopi\workspace();
        if ($objWorkspace->open($intIdWorkspace))
        {
            foreach($objWorkspace->getusers(true) as $arrUser)
            {
                $arrResource['user'][$arrUser['id']] = array(
                    'id' => $arrUser['id'],
                    'label' => "{$arrUser['lastname']} {$arrUser['firstname']}",
                    'color' => $arrUser['color']
                );
            }
            if (ploopi\param::get('planning_display_groups'))
            {
                foreach($objWorkspace->getgroups() as $arrGroup)
                {
                    $arrResource['group'][$arrGroup['id']] = array(
                        'id' => $arrGroup['id'],
                        'label' => $arrGroup['label'],
                        'color' => ''
                    );
                }
            }
        }
    }

    return $arrResource;
}

/**
 * Ressources postées par le formulaire d'un événement, réduites à celles qu'il propose
 * (planning_get_resources)
 *
 * @param mixed $mixResources tableau posté : type (user, group) => identifiants
 * @return array type => identifiants admis
 */
function planning_filter_resources($mixResources)
{
    $arrResult = array();
    if (!is_array($mixResources)) return $arrResult;

    foreach(planning_get_resources() as $strType => $arrAllowed)
    {
        if (empty($mixResources[$strType]) || !is_array($mixResources[$strType])) continue;
        foreach($mixResources[$strType] as $mixId) if (is_numeric($mixId) && isset($arrAllowed[(int) $mixId])) $arrResult[$strType][(int) $mixId] = (int) $mixId;
    }

    return $arrResult;
}

function planning_get_events($arrResources, $intTimepstpBegin = null, $intTimepstpEnd = null)
{
    $db = ploopi\db::get();

    $arrEvents = array();

    $arrWhere = array();

    $arrWhere['ed'][] = 'ed.id_event = e.id';
    if (!empty($intTimepstpBegin)) $arrWhere['ed'][] = "ed.timestp_end >= $intTimepstpBegin";
    if (!empty($intTimepstpEnd)) $arrWhere['ed'][] = "ed.timestp_begin <= $intTimepstpEnd";

    /**
     * Selection des événements (+ détails)
     */
    $db->query("
        SELECT      e.*,
                    ed.id as ed_id,
                    ed.timestp_begin,
                    ed.timestp_end

        FROM        ploopi_mod_planning_event e

        INNER JOIN  ploopi_mod_planning_event_detail ed
        ON          ".implode(' AND ', $arrWhere['ed'])."

        WHERE       e.id_module = {$_SESSION['ploopi']['moduleid']}
        AND         e.id_workspace IN (".ploopi\system::viewworkspaces().")

        ORDER BY    ed.timestp_begin, ed.timestp_end
    ");

    while ($row = $db->fetchrow())
    {
        if ($row['timestp_begin'] > $row['timestp_end'])
        {
            $intTs = $row['timestp_begin'];
            $row['timestp_begin'] = $row['timestp_end'];
            $row['timestp_end'] = $intTs;
        }

        $arrEvents[$row['ed_id']] = $row;
    }

    /**
     * Selection des ressources
     */
    if (!empty($arrEvents))
    {
        $db->query("
            SELECT      edr.*

            FROM        ploopi_mod_planning_event_detail_resource edr

            WHERE       edr.id_event_detail IN (".implode(',', array_keys($arrEvents)).")

            ORDER BY    edr.type_resource, edr.id_resource
        ");

        while ($row = $db->fetchrow())
        {
            $arrEvents[$row['id_event_detail']]['res'][$row['type_resource']][$row['id_resource']] = $row['id_resource'];
            /*$arrEvents[$row['id_event_detail']]['res'][] = array(
                'id_resource' => $row['id_resource'],
                'type_resource' => $row['type_resource']
            );*/
        }
    }

    /**
     * Filtrage en fonction des ressources
     */
    $arrFilteredEvents = array();

    foreach($arrEvents as $intIdEvent => $arrEvent)
    {
        if (isset($arrEvent['res']))
        {
            if ((isset($arrEvent['res']['group']) && isset($arrResources['group']) && count(array_intersect($arrEvent['res']['group'], $arrResources['group']))) || (isset($arrEvent['res']['user']) && isset($arrResources['user']) && count(array_intersect($arrEvent['res']['user'], $arrResources['user']))))
            {
                $arrFilteredEvents[$intIdEvent] = $arrEvent;
            }
        }
    }


    unset($arrEvents);
    unset($arrWhere);

    return $arrFilteredEvents;
}

/**
 * Lecture du cookie de recherche
 */

function planning_getcookie()
{
    $arrSearchPattern = array();

    /**
     * Le cookie est fourni par le client : il ne doit jamais produire d'objet.
     * allowed_classes à false n'en laisse sortir que des tableaux et des scalaires, ce qui
     * ferme l'injection d'objet PHP. La borne passée à gzuncompress() écarte par ailleurs
     * une archive-bombe, qu'un cookie de quelques octets suffit à construire.
     */
    ploopi\error::unset_handler();
    if (isset($_COOKIE["planning_request{$_SESSION['ploopi']['moduleid']}"]))
        $arrSearchPattern = @unserialize(@gzuncompress(@base64_decode($_COOKIE["planning_request{$_SESSION['ploopi']['moduleid']}"]), 1048576), array('allowed_classes' => false));
    ploopi\error::set_handler();

    if (!is_array($arrSearchPattern)) $arrSearchPattern = array();

    return $arrSearchPattern;
}

function planning_setcookie($arrSearchPattern)
{
    setcookie("planning_request{$_SESSION['ploopi']['moduleid']}", base64_encode(gzcompress(serialize($arrSearchPattern), 9)));
}

/**
 * L'événement figure-t-il dans le planning de l'utilisateur courant ?
 *
 * Même règle que planning_get_events() : l'instance courante, et un espace dont elle montre
 * les données (ploopi\system::viewworkspaces()). Un identifiant venu de la requête ne
 * désigne ni l'événement d'une autre instance, ni, dans une instance partagée, celui d'un
 * espace dont le planning n'est pas affiché.
 *
 * @param array $arrEvent champs de l'événement
 * @return boolean true si l'événement est visible
 */

function planning_event_isvisible($arrEvent)
{
    return isset($arrEvent['id_module'], $arrEvent['id_workspace'])
        && $arrEvent['id_module'] == $_SESSION['ploopi']['moduleid']
        && in_array((int) $arrEvent['id_workspace'], array_map('intval', explode(',', ploopi\system::viewworkspaces())), true);
}

/**
 * L'utilisateur courant peut-il modifier ou supprimer l'événement ?
 *
 * Règle de l'interface : l'action « ajouter un événement » (10) donne la main sur les
 * événements du planning, ceux qui y sont affichés (planning_event_isvisible).
 *
 * @param array $arrEvent champs de l'événement
 * @return boolean true si l'événement est modifiable
 */

function planning_event_ismodifiable($arrEvent)
{
    return ploopi\acl::isactionallowed(_PLANNING_ADD_EVENT) && planning_event_isvisible($arrEvent);
}

/**
 * Valeurs d'un formulaire destinées à setvalues(), réduites aux champs que ce formulaire
 * porte : une liste de champs admis, sans égard à la casse, comme les noms de colonnes en
 * SQL. La clé, le contexte (utilisateur, espace, instance) et l'état de traitement d'un
 * événement ne viennent pas de la requête.
 *
 * @param array $arrValues valeurs du formulaire ($_POST)
 * @param string $strPrefix préfixe des champs de l'objet
 * @param array $arrFields champs du formulaire (noms de colonnes, sans préfixe)
 * @return array valeurs préfixées des seuls champs admis
 */

function planning_form_values($arrValues, $strPrefix, $arrFields)
{
    $arrFiltered = array();
    $intPrefixLength = strlen($strPrefix);

    foreach ($arrValues as $strKey => $mixValue)
    {
        $strKey = (string) $strKey;
        $strField = strtolower(substr($strKey, $intPrefixLength));
        if (strncmp($strKey, $strPrefix, $intPrefixLength) === 0 && in_array($strField, $arrFields, true)) $arrFiltered[$strPrefix.$strField] = $mixValue;
    }

    return $arrFiltered;
}
?>
