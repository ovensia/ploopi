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
 * @author Stéphane Escaich
 * @version  $Revision$
 * @modifiedby $LastChangedBy$
 * @lastmodified $Date$
 */

/**
 * Définition des constantes
 */

/**
 * Action : Gérer les types de ressources
 */
define ('_BOOKING_ACTION_ADMIN_TYPERESOURCE',   10);

/**
 * Action : Gérer les ressources
 */
define ('_BOOKING_ACTION_ADMIN_RESOURCE',       11);

/**
 * Action : Gérer les validations
 */
define ('_BOOKING_ACTION_VALIDATE',             20);

/**
 * Action : Faire une demande
 */
define ('_BOOKING_ACTION_ASKFOREVENT',          30);


global $arrBookingPeriodicity;

$arrBookingPeriodicity =
    array(
        'day' => 'Quotidienne',
        'week' => 'Hebdomadaire',
        'month' => 'Mensuelle',
        'year' => 'Annuelle'
    );

global $arrBookingSize;

$arrBookingSize =
    array(
        '800x500',
        '1000x625',
        '1200x750'
    );

/**
 * Taille du planning des réservations : une des tailles proposées ($arrBookingSize) ou
 * « auto », dont la largeur est mesurée par le navigateur (ploopi.skin.autowidth,
 * js/skin.js) et transmise par booking_autowidth. Une taille inconnue revient à la
 * taille par défaut : « auto » sous un gabarit adaptatif (génération 4), la première
 * taille proposée sinon.
 *
 * @param array $arrSearchPattern critères d'affichage (booking_size, booking_autowidth), par référence
 * @return array largeur et hauteur en pixels
 */

function booking_size(&$arrSearchPattern)
{
    global $arrBookingSize;

    if (!isset($arrSearchPattern['booking_size']) || !in_array($arrSearchPattern['booking_size'], array_merge(array('auto'), $arrBookingSize), true))
    {
        $objSkin = ploopi\skin::get();
        $arrSearchPattern['booking_size'] = ($objSkin && $objSkin->version() >= 4) ? 'auto' : $arrBookingSize[0];
    }

    if ($arrSearchPattern['booking_size'] != 'auto') return array_map('intval', explode('x', $arrSearchPattern['booking_size']));

    // Largeur mesurée, bornée ; 800 tant que le navigateur ne l'a pas transmise
    $intWidth = empty($arrSearchPattern['booking_autowidth']) ? 800 : (int) $arrSearchPattern['booking_autowidth'];

    return array(min(max($intWidth, 280), 2400), 500);
}

global $arrBookingColor;

$arrBookingColor =
    array(
        'validated' => '#66ff66',
        'canceled'  => '#ff8844',
        'deleted'  => '#ff4444',
        'unknown' => '#ffff88'
    );


/**
 * Renvoie la liste des espaces de travail fils
 *
 * @param int $idw identifiant de l'espace de travail parent
 * @return array tableau des espaces fils : array('list' => array(), 'tree' => array())
 */

function booking_get_workspaces($idw = 0)
{
    $db = ploopi\db::get();

    if (!$idw) $idw = $_SESSION['ploopi']['workspaceid'];

    $objWorkspace = new ploopi\workspace();
    $objWorkspace->open($idw);
    $idw = (int) $idw;
    // 'parents' est relu de la base : seuls ses identifiants entiers entrent dans la requête
    $parents = implode(';', array_merge(ploopi\system::parentids($objWorkspace->fields['parents']), array($idw)));

    $arrWorkspaces = array(
        'list' => array(),
        'tree' => array()
    );

    // on recherche les groupes dont on est le groupe père (les fils en fait) et qui ont accès au module
    $result = $db->query("
        SELECT  w.*
        FROM    ploopi_workspace w,
                ploopi_module_workspace mw
        WHERE   (w.parents = '{$parents}' OR w.parents LIKE '{$parents};%' OR w.id = {$idw})
        AND     w.id = mw.id_workspace
        AND     mw.id_module = {$_SESSION['ploopi']['moduleid']}
        ORDER   BY w.depth, w.label
    ");

    // et on les trie pour les afficher sous forme d'un arbre
    while ($fields = $db->fetchrow($result))
    {
        $fields['children'] = 0;

        $arrWorkspaces['list'][$fields['id']] = $fields;

        // astuce pour trouver le premier noeud
        if (empty($arrWorkspaces['tree'])) $arrWorkspaces['tree'][0][] = $fields['id'];
        else $arrWorkspaces['tree'][$fields['id_workspace']][] = $fields['id'];

        // mise à jour du nombre de fils pour chaque espace
        $parent = $fields['id_workspace'];
        while (isset($arrWorkspaces['list'][$parent]))
        {
            $arrWorkspaces['list'][$parent]['children']++;
            $parent = $arrWorkspaces['list'][$parent]['id_workspace'];
        }
    }
    // si le groupe de l'utilisateur connecté a des groupes fils, ont doit en trouver la liste dans $workspaces['tree'][$_SESSION['ploopi']['workspaceid']]

    return($arrWorkspaces);
}

/**
 * Affiche l'arborescence des espaces fils avec des cases à cocher
 *
 * @param array $arrWorkspaces tableau des espaces
 * @param string $fieldname nom du champ à utiliser dans les checkbox
 * @param int $widsel identifiant de l'espace sélectionné
 * @param int $wid identifiant du noeud (espace) courant
 * @return string code html de l'arbre
 */

function booking_display_workspaces(&$arrWorkspaces, $fieldname, &$widsel = array(), $wid = 0)
{
    $treeview = '';

    if (!empty($arrWorkspaces['tree'][$wid]))
    {
        foreach($arrWorkspaces['tree'][$wid] as $wid_child)
        {
            //$checked = ($widsel == $wid_child) ? 'checked' : '';
            $checked = (in_array($wid_child, $widsel)) ? 'checked' : '';

            $subtree = booking_display_workspaces($arrWorkspaces, $fieldname, $widsel, $wid_child);

            $has_children = !empty($arrWorkspaces['tree'][$wid_child]);

            $is_opened = false;
            if (!empty($widsel))
            {
                foreach($widsel as $wsel)
                {
                    $parents = preg_split('/;/', $arrWorkspaces['list'][$wsel]['parents']);
                    $is_opened = $is_opened || (in_array($wid_child, $parents));
                    /*
                    $parents = preg_split('/;/', $arrWorkspaces['list'][$widsel]['parents']);
                    $is_opened = (in_array($wid_child, $parents));
                    */
                }
            }

            if ($has_children)
            {
                $link_start = "<a style=\"display:block;margin-left:20px;padding-left:4px;\" id=\"booking_tnode_{$wid_child}\" href=\"#\" data-ploopi-switchdisplay=\"booking_subtree_{$wid_child}\">";
                $link_stop = "</a>";
            }
            else
            {
                $link_start = "<div style=\"margin-left:20px;padding-left:4px;\">";
                $link_stop = "</div>";
            }

            $display = ($is_opened) ? 'block' : 'none';

            $option = (empty($arrWorkspaces['list'][$wid_child]['children'])) ? '' : " <sub>({$arrWorkspaces['list'][$wid_child]['children']})</sub>";

            $treeview .=    "
                            <div style=\"clear:both;line-height:20px;\">
                                <div style=\"float:left;width:20px;\"><input type=\"checkbox\" name=\"{$fieldname}\" value=\"{$wid_child}\" {$checked}></div>
                                    {$link_start}
                                    {$arrWorkspaces['list'][$wid_child]['label']}{$option}
                                    {$link_stop}
                            </div>
                            <div style=\"display:{$display};background:url(./modules/booking/img/line.gif) 3px 0 repeat-y;\" id=\"booking_subtree_{$wid_child}\">
                                <div style=\"margin-left:20px;\">
                                {$subtree}
                                </div>
                            </div>
                            ";
        }
    }

    return $treeview;
}


/**
 * Retourne les resources actives
 *
 * @param boolean $strict true si on ne veut que les resources gérées par l'espace courant
 * @param int $moduleid identifiant du module
 * @param int $moduleid identifiant de l'espace de travail
 * @return array tableau des resources actives
 */

function booking_get_resources($strict = false, $moduleid = -1, $workspaceid = -1)
{
    $db = ploopi\db::get();

    if ($moduleid == -1) $moduleid = $_SESSION['ploopi']['moduleid'];
    if ($workspaceid == -1) $workspaceid = $_SESSION['ploopi']['workspaceid'];

    $arrResources = array();

    if (!$strict || ploopi\acl::isactionallowed(_BOOKING_ACTION_VALIDATE, $workspaceid, $moduleid))
    {
        // Recherche des resources actives
        $db->query("
            SELECT      r.*,
                        rt.name as rt_name,
                        w.label as w_label

            FROM        (ploopi_mod_booking_resource r,
                        ploopi_mod_booking_resourcetype rt)

            LEFT JOIN   ploopi_workspace w
            ON          w.id = r.id_workspace

            WHERE       r.id_resourcetype = rt.id
            AND         r.active = 1
            AND         rt.active = 1
            AND         r.id_module = {$moduleid}

            GROUP BY    r.id

            ORDER BY    rt_name, name
        ");

        while ($row = $db->fetchrow()) $arrResources[$row['id']] = $row;

        // Récupération des espaces gestionnaires
        $db->query("
            SELECT      r.id,
                        w.id as w_id

            FROM        (ploopi_mod_booking_resource r,
                        ploopi_mod_booking_resourcetype rt,
                        ploopi_mod_booking_resource_workspace rw,
                        ploopi_workspace w)

            WHERE       r.id_resourcetype = rt.id
            AND         r.active = 1
            AND         rt.active = 1
            AND         rw.id_resource = r.id
            AND         w.id = rw.id_workspace
            AND         r.id_module = {$moduleid}

            ORDER BY    r.id, w.depth
        ");

        while ($row = $db->fetchrow())
        {
            $arrResources[$row['id']]['workspaces'][$row['w_id']] = $row['w_id'];
        }


        foreach($arrResources as $key => $res)
        {
            // Une ressource peut n'être rattachée à aucun espace gestionnaire : in_array() sur null est fatal en PHP 8
            $booWorkspaceValidator = !empty($res['workspaces']) && in_array($workspaceid, $res['workspaces']);

            // Validateur oui/non ?
            $arrResources[$key]['validator'] = ($booWorkspaceValidator && ploopi\acl::isactionallowed(_BOOKING_ACTION_VALIDATE)) ? 1 : 0;

            // Application du filtre "strict" : On ne renvoit que les ressources gérées par l'espace courant
            if ($strict && !$booWorkspaceValidator) unset($arrResources[$key]);
        }
    }

    return $arrResources;
}

/**
 * Retourne les événements
 *
 * @param mixed $mixId identifiant de la ressource (entier/tableau d'entier)
 * @param boolean $extended true si la fonction doit retourne des informations complémentaires sur les événements
 * @param boolean $strict true si la fonction ne doit renvoyer que des éléments validés
 * @param int $validated vaut 0 : indéterminé, 1 : validé, -1 : refusé ou null
 * @param int $managed vaut 0 (non traité) ou 1 (traité) ou null
 * @param string $object objet de la recherche
 * @param string $requestedby initiateur de la demande de réservation
 * @param string $from date de début de la recherche
 * @param string $to date de fin de la recherche
 * @param int $moduleid identifiant du module
 * @return array tableau des événements
 */

function booking_get_events($mixId = null, $extended = false, $strict = false, $validated = null, $managed = null, $object = '', $requestedby = '', $from = '', $to = '', $moduleid = -1)
{
    $db = ploopi\db::get();

    if ($moduleid == -1) $moduleid = $_SESSION['ploopi']['moduleid'];

    $arrResources = booking_get_resources(true, $moduleid);

    $arrWhere = array();

    // Les identifiants de ressources viennent de la requête ou d'un cookie : typés en entiers
    if (is_array($mixId)) $arrWhere[] = ' e.id_resource IN ('.(empty($mixId) ? '0' : implode(',', array_map('intval', $mixId))).')';
    elseif (is_numeric($mixId)) $arrWhere[] = " e.id_resource = '{$mixId}'";

    switch($validated)
    {
        case '0':   $arrWhere[] = " ed.canceled = 0 AND ed.validated = 0 "; break;
        case '1':   $arrWhere[] = " ed.validated = 1 "; break;
        case '-1':  $arrWhere[] = " ed.canceled = 1 "; break;
    }

    // On cherche les événements de l'utilisateur courant (sauf si pas connecté) et ceux qui sont validés et ceux dont l'utilisateur gère la resource :
    $arrWhereDetail = array();

    if ($_SESSION['ploopi']['modules'][$moduleid]['booking_eventfilter']) // Option du module permettant de passer outre le filtrage
    {
        if ($_SESSION['ploopi']['connected']) $arrWhereDetail[] = "e.id_user = {$_SESSION['ploopi']['userid']}";
        if (!$strict) $arrWhereDetail[] = 'ed.validated = 1';
    }
    else
    {
        $arrWhereDetail[] = 'ed.canceled != 1';
    }

    if (!empty($arrResources)) $arrWhereDetail[] = "e.id_resource IN (".implode(',', array_keys($arrResources)).")";
    if (!empty($arrWhereDetail)) $arrWhere[] = '('.implode(' OR ', $arrWhereDetail).')';

    // Recherche des événements
    if ($extended)
    {
        if ($managed == '1' || $managed == '0') $arrWhere[] = " e.managed = '".$db->addslashes($managed)."' ";
        if ($object != '') $arrWhere[] = " e.object LIKE '%".$db->addslashes($object)."%' ";
        if ($requestedby != '') $arrWhere[] = " (u.lastname LIKE '%".$db->addslashes($requestedby)."%' OR u.firstname LIKE '%".$db->addslashes($requestedby)."%' OR w.label LIKE '%".$db->addslashes($requestedby)."%')";
        if ($from != '') $arrWhere[] = " (ed.timestp_begin >= '".ploopi\date::local2timestamp($from)."' OR ed.timestp_end >= '".ploopi\date::local2timestamp($from)."') ";
        if ($to != '') $arrWhere[] = " (ed.timestp_begin <= '".substr(ploopi\date::local2timestamp($to), 0, 8)."235959' OR ed.timestp_end <= '".substr(ploopi\date::local2timestamp($to), 0, 8)."235959') ";

        $strWhere = ' AND '.implode(' AND ', $arrWhere);

        $db->query($sql = "
            SELECT      e.*,
                        ed.id as ed_id,
                        ed.timestp_begin,
                        ed.timestp_end,
                        ed.validated,
                        ed.canceled,
                        r.color,
                        r.reference,
                        r.name as r_name,
                        rt.name as rt_name,
                        w.label as w_label,
                        u.firstname as u_firstname,
                        u.lastname as u_lastname,
                        GROUP_CONCAT(DISTINCT s.name SEPARATOR ', ') as subresources

            FROM        ploopi_mod_booking_event e

            INNER JOIN  ploopi_mod_booking_event_detail ed ON e.id = ed.id_event
            INNER JOIN  ploopi_mod_booking_resource r ON e.id_resource = r.id
            INNER JOIN  ploopi_mod_booking_resourcetype rt ON r.id_resourcetype = rt.id

            LEFT JOIN   ploopi_mod_booking_event_subresource es ON es.id_event = e.id
            LEFT JOIN   ploopi_mod_booking_subresource s ON s.id = es.id_subresource

            LEFT JOIN   ploopi_workspace w ON e.id_workspace = w.id
            LEFT JOIN   ploopi_user u ON e.id_user = u.id

            WHERE       e.id_module = {$moduleid}
            {$strWhere}

            GROUP BY    ed.id
            ORDER BY    ed.timestp_begin, ed.timestp_end
        ");

    }
    else
    {
        $strWhere = ' AND '.implode(' AND ', $arrWhere);

        $db->query("
            SELECT      e.*,
                        ed.id as ed_id,
                        ed.timestp_begin,
                        ed.timestp_end,
                        ed.validated,
                        ed.canceled,
                        r.color,
                        r.reference

            FROM        ploopi_mod_booking_event e

            INNER JOIN  ploopi_mod_booking_event_detail ed ON e.id = ed.id_event
            INNER JOIN  ploopi_mod_booking_resource r ON e.id_resource = r.id

            WHERE       e.id_module = {$moduleid}
            {$strWhere}

            ORDER BY    ed.timestp_begin, ed.timestp_end
        ");
    }

    return $db->getarray();
}
/**
 * Cases des sous-ressources d'une réservation, rendues côté serveur : celles de la
 * ressource choisie sont affichées, les autres masquées (booking_resource_onchange les
 * affiche au changement de ressource). Remplace la liste construite en JavaScript à
 * partir d'un JSON posé par un script en ligne, qui insérait les noms en HTML.
 *
 * @param array $arrSubresources sous-ressources actives (lignes de ploopi_mod_booking_subresource)
 * @param int $intIdResource ressource choisie
 * @param array $arrChecked sous-ressources cochées
 * @return string HTML
 */
function booking_subresources_html($arrSubresources, $intIdResource, $arrChecked = array())
{
    $strHtml = '';
    foreach ($arrSubresources as $row)
    {
        $intId = (int) $row['id'];
        $strHtml .= '<p class="ploopi_checkbox" data-booking-sr="'.((int) $row['id_resource']).'"'.($row['id_resource'] == $intIdResource ? '' : ' style="display:none;"').'>'
            .'<label for="booking_sr_'.$intId.'">'.ploopi\str::htmlentities($row['name']).':</label>'
            .'<input type="checkbox" name="booking_sr[]" value="'.$intId.'" id="booking_sr_'.$intId.'"'.(in_array($intId, $arrChecked) ? ' checked="checked"' : '').' />'
            .'</p>';
    }

    return $strHtml;
}

/**
 * Indique si un objet du module (type de ressource, ressource, sous-ressource, demande)
 * appartient à une instance. À appeler après un open() réussi : un objet ouvert par un
 * identifiant venu de la requête peut être celui d'une autre instance du module.
 *
 * @param ploopi\data_object $objObject objet ouvert
 * @param int $intIdModule identifiant de l'instance, par défaut l'instance courante
 * @return boolean true si l'objet appartient à l'instance
 */
function booking_in_module($objObject, $intIdModule = -1)
{
    if ($intIdModule == -1) $intIdModule = $_SESSION['ploopi']['moduleid'];

    return isset($objObject->fields['id_module']) && is_numeric($objObject->fields['id_module'])
        && (int) $objObject->fields['id_module'] === (int) $intIdModule;
}

/**
 * L'espace courant peut-il gérer une demande (valider, refuser, déverrouiller, supprimer) ?
 *
 * Il y faut l'action « gérer les validations » (20) sur l'instance de la demande, et que
 * l'espace courant soit un espace gestionnaire de la ressource demandée, comme dans la
 * fenêtre et dans booking_get_resources() : une instance partagée entre plusieurs espaces
 * confie chaque ressource aux siens. À appeler après un open() réussi.
 *
 * @param booking_event $objEvent demande
 * @param int $intIdModule identifiant de l'instance, par défaut l'instance courante
 * @return boolean true si la demande est gérable depuis l'espace courant
 */
function booking_event_can_manage($objEvent, $intIdModule = -1)
{
    if ($intIdModule == -1) $intIdModule = $_SESSION['ploopi']['moduleid'];

    if (!booking_in_module($objEvent, $intIdModule) || !ploopi\acl::isactionallowed(_BOOKING_ACTION_VALIDATE, $_SESSION['ploopi']['workspaceid'], (int) $intIdModule)) return false;

    include_once './modules/booking/classes/class_booking_resource_workspace.php';

    $objResourceWorkspace = new booking_resource_workspace();

    return (bool) $objResourceWorkspace->open((int) $objEvent->fields['id_resource'], (int) $_SESSION['ploopi']['workspaceid']);
}

/**
 * Valeurs d'un formulaire destinées à setvalues(), réduites aux champs que ce formulaire
 * porte. Une liste de champs admis, plutôt qu'une liste de champs
 * interdits : une colonne ajoutée plus tard n'est pas ouverte par défaut. Les noms de
 * colonnes ne sont pas sensibles à la casse en SQL : la comparaison ne l'est pas non plus.
 *
 * @param array $arrValues valeurs du formulaire ($_POST)
 * @param string $strPrefix préfixe des champs de l'objet
 * @param array $arrFields champs du formulaire (noms de colonnes, sans préfixe)
 * @return array valeurs préfixées des seuls champs admis
 */
function booking_form_values($arrValues, $strPrefix, $arrFields)
{
    $arrFiltered = array();
    $intPrefixLength = strlen($strPrefix);

    foreach ($arrValues as $strKey => $mixValue)
    {
        $strKey = (string) $strKey;
        if (strncmp($strKey, $strPrefix, $intPrefixLength) === 0 && in_array(strtolower(substr($strKey, $intPrefixLength)), $arrFields, true)) $arrFiltered[$strPrefix.strtolower(substr($strKey, $intPrefixLength))] = $mixValue;
    }

    return $arrFiltered;
}

/**
 * Parmi des identifiants venus de la requête, ne retient que les sous-ressources de la
 * ressource indiquée : une demande ne porte que sur les sous-ressources de sa ressource,
 * donc de son instance.
 *
 * @param mixed $mixIds identifiants transmis (tableau attendu)
 * @param int $intIdResource identifiant de la ressource
 * @return array identifiants (entiers) des sous-ressources de la ressource
 */
function booking_filter_subresources($mixIds, $intIdResource)
{
    $arrIds = array();
    if (is_array($mixIds)) foreach ($mixIds as $mixId) if (is_numeric($mixId) && (int) $mixId > 0) $arrIds[(int) $mixId] = (int) $mixId;

    if (empty($arrIds) || !is_numeric($intIdResource)) return array();

    $db = ploopi\db::get();

    $rs = $db->query("
        SELECT  id
        FROM    ploopi_mod_booking_subresource
        WHERE   id_resource = ".((int) $intIdResource)."
        AND     id IN (".implode(',', $arrIds).")
    ");

    $arrFiltered = array();
    while ($row = $db->fetchrow($rs)) $arrFiltered[] = (int) $row['id'];

    return $arrFiltered;
}

/**
 * Écrans prêts pour la Content-Security-Policy stricte (ploopi\csp::moduleready) : aucun
 * script ni gestionnaire en ligne, comportements par attributs data-* (js/actions.js
 * du socle, include/functions.js du module)
 */
define('_BOOKING_CSP', true);

/**
 * Le module n'écrit en session que par l'API du socle (ploopi\session::set() / del()) :
 * ses écrans et ses opérations s'exécutent sans tenir le verrou de session
 * (ploopi\session::moduleready, cf. doc/developpement.md)
 */
define('_BOOKING_SESSION', true);
?>
