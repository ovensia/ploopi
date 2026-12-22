<?php
/*
    Copyright (c) 2007-2018 Ovensia
    Copyright (c) 2009-2010 HeXad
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
 * Interface d'administration du module
 *
 * @package webedit
 * @subpackage admin
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 *
 * @global int $headingid identifiant de la rubrique sélectionnée
 * @global int $articleid identifiant de l'article sélectionné
 */

/**
 * Initialisation du module
 */
ploopi\module::init('webedit');

/**
 * Comme le menu « Gestion du contenu » : au moins une action sur l'instance
 */
if (!ploopi\acl::isactionallowed(-1)) ploopi\output::redirect('admin.php?ploopi_action=public');

global $article_status;
global $heading_sortmodes;

$op = (empty($_REQUEST['op'])) ? '' : $_REQUEST['op'];
$menu = (empty($_REQUEST['webedit_menu'])) ? '' : $_REQUEST['webedit_menu'];

switch($menu)
{
    case 'stats':
        if (ploopi\acl::isactionallowed(_WEBEDIT_ACTION_STATS)) include_once './modules/webedit/stats.php';
    break;

    case 'reindex':
        if (ploopi\acl::isactionallowed(_WEBEDIT_ACTION_REINDEX)) include_once './modules/webedit/reindex.php';
    break;

    default:
        /**
         * Inclusion des classes du module
         */
        include_once './modules/webedit/class_article.php';
        include_once './modules/webedit/class_article_comment.php';
        include_once './modules/webedit/class_heading.php';
        include_once './modules/webedit/class_heading_subscriber.php';

        global $headingid;
        global $articleid;

        if (isset($_GET['type'])) ploopi\session::set(array('webedit', $_SESSION['ploopi']['moduleid'], 'type'), $_GET['type']);

        if (isset($_POST['webedit_display_type'])) ploopi\session::set(array('webedit', $_SESSION['ploopi']['moduleid'], 'display_type'), $_POST['webedit_display_type']);

        // heading id
        if (!empty($_GET['headingid']) && (is_numeric($_GET['headingid']) || $_GET['headingid'] == 'b'))
        {
            ploopi\session::set(array('webedit', $_SESSION['ploopi']['moduleid'], 'headingid'), $_GET['headingid']);
            ploopi\session::set(array('webedit', $_SESSION['ploopi']['moduleid'], 'articleid'), '');
        }

        // article id
        if (!empty($_GET['articleid']) && is_numeric($_GET['articleid']))
        {
            ploopi\session::set(array('webedit', $_SESSION['ploopi']['moduleid'], 'articleid'), $_GET['articleid']);
        }

        if (!isset($_SESSION['webedit'][$_SESSION['ploopi']['moduleid']]['type'])) ploopi\session::set(array('webedit', $_SESSION['ploopi']['moduleid'], 'type'), 'draft');
        if (!isset($_SESSION['webedit'][$_SESSION['ploopi']['moduleid']]['headingid'])) ploopi\session::set(array('webedit', $_SESSION['ploopi']['moduleid'], 'headingid'), '');
        if (!isset($_SESSION['webedit'][$_SESSION['ploopi']['moduleid']]['articleid'])) ploopi\session::set(array('webedit', $_SESSION['ploopi']['moduleid'], 'articleid'), '');
        if (!isset($_SESSION['webedit'][$_SESSION['ploopi']['moduleid']]['treeview_display'])) ploopi\session::set(array('webedit', $_SESSION['ploopi']['moduleid'], 'treeview_display'), 'block');
        if (!isset($_SESSION['webedit'][$_SESSION['ploopi']['moduleid']]['display_type'])) ploopi\session::set(array('webedit', $_SESSION['ploopi']['moduleid'], 'display_type'), $_SESSION['ploopi']['modules'][$_SESSION['ploopi']['moduleid']]['display_type']);

        $type = $_SESSION['webedit'][$_SESSION['ploopi']['moduleid']]['type'];
        $headingid = $_SESSION['webedit'][$_SESSION['ploopi']['moduleid']]['headingid'];
        $articleid = $_SESSION['webedit'][$_SESSION['ploopi']['moduleid']]['articleid'];
        $display_type = $_SESSION['webedit'][$_SESSION['ploopi']['moduleid']]['display_type'];

        // Une rubrique d'une autre instance est inconnue ici : aucune action ne porte sur elle
        if (is_numeric($headingid) && !webedit_openheading($headingid)) $headingid = '';

        // Champs que proposent les formulaires d'article et de bloc : seuls repris à l'enregistrement
        $arrChampsArticle = array('reference', 'title', 'metatitle', 'metakeywords', 'metadescription', 'author', 'version', 'visible', 'comments_allowed', 'disabledfilter', 'tags', 'status', 'timestp', 'timestp_published', 'timestp_unpublished');
        $arrChampsBloc = array('title', 'author', 'version', 'disabledfilter', 'status', 'timestp');
        if (ploopi\acl::isadmin()) array_push($arrChampsBloc, 'width', 'height');

        switch($op)
        {
            // ===============
            // GLOBAL Actions
            // ===============
            case 'heading_addroot':
                if (ploopi\acl::isactionallowed(_WEBEDIT_ACTION_CATEGORY_EDIT))
                {

                    $heading_new = new webedit_heading();

                    $select = "Select max(position) as maxpos from ploopi_mod_webedit_heading WHERE id_heading = 0 AND id_module = {$_SESSION['ploopi']['moduleid']}";
                    ploopi\db::get()->query($select);
                    $fields = ploopi\db::get()->fetchrow();
                    $maxpos = $fields['maxpos'];
                    if (!is_numeric($maxpos)) $maxpos = 0;
                    $heading_new->fields['position'] = $maxpos+1;

                    $heading_new->fields['label'] = "Racine {$heading_new->fields['position']}";
                    $heading_new->fields['id_heading'] = 0;
                    $heading_new->fields['parents'] = 0;
                    $heading_new->fields['depth'] = 1;
                    $heading_new->setuwm();

                    $headingid = $heading_new->save();

                    ploopi\user_action_log::record(_WEBEDIT_ACTION_CATEGORY_EDIT, $headingid);

                    ploopi\output::redirect("admin.php?headingid={$headingid}");
                }
                else ploopi\output::redirect('admin.php');
            break;

            case 'heading_addnew':
                $heading = new webedit_heading();
                if ((ploopi\acl::isactionallowed(_WEBEDIT_ACTION_CATEGORY_EDIT) || webedit_isEditor($headingid)) && is_numeric($headingid) && $heading->open($headingid))
                {
                    $heading_new = new webedit_heading();
                    $heading_new->fields['label'] = "Sous rubrique de '{$heading->fields['label']}'";
                    $heading_new->fields['id_heading'] = $headingid;
                    $heading_new->fields['parents'] = "{$heading->fields['parents']};{$headingid}";
                    $heading_new->fields['depth'] = $heading->fields['depth']+1;

                    $select = "Select max(position) as maxpos from ploopi_mod_webedit_heading WHERE id_heading = {$headingid}";
                    ploopi\db::get()->query($select);
                    $fields = ploopi\db::get()->fetchrow();
                    $maxpos = $fields['maxpos'];
                    if (!is_numeric($maxpos)) $maxpos = 0;
                    $heading_new->fields['position'] = $maxpos+1;

                    $heading_new->setuwm();

                    $headingid = $heading_new->save();

                    /* DEBUT ABONNEMENT */

                    // on construit la liste des objets parents (y compris l'objet courant)
                    $arrHeadingList = preg_split('/;/', "{$heading->fields['parents']};{$heading->fields['id']}");

                    // on cherche la liste des abonnés à chacun des objets pour construire une liste globale d'abonnés
                    $arrUsers = array();
                    foreach ($arrHeadingList as $intObjectId)
                        $arrUsers += ploopi\subscription::getusers(_WEBEDIT_OBJECT_HEADING, $intObjectId, array(_WEBEDIT_ACTION_CATEGORY_EDIT));

                    // on envoie le ticket de notification d'action sur l'objet
                    ploopi\subscription::notify(_WEBEDIT_OBJECT_HEADING, $heading->fields['id'], _WEBEDIT_ACTION_CATEGORY_EDIT, $heading->fields['label'], array_keys($arrUsers), 'Cet objet à été créé');

                    /* FIN ABONNEMENT */

                    ploopi\user_action_log::record(_WEBEDIT_ACTION_CATEGORY_EDIT, $headingid);

                    ploopi\output::redirect("admin.php?headingid={$headingid}");
                }
                else ploopi\output::redirect('admin.php');
            break;

            case 'heading_save':
                if (ploopi\acl::isactionallowed(_WEBEDIT_ACTION_CATEGORY_EDIT) || webedit_isEditor($headingid))
                {
                    if ($headingid == 'b') // Blocs
                    {
                        /* DEBUT ABONNEMENT */
                        $arrUsers = ploopi\subscription::getusers(_WEBEDIT_OBJECT_HEADING, $headingid, array(_WEBEDIT_ACTION_CATEGORY_EDIT));
                        // on envoie le ticket de notification d'action sur l'objet
                        ploopi\subscription::notify(_WEBEDIT_OBJECT_HEADING, 'b', _WEBEDIT_ACTION_CATEGORY_EDIT, 'Blocs', array_keys($arrUsers), 'Cet objet à été modifié');
                        /* FIN ABONNEMENT */

                        webedit_saveaccreditations($headingid);
                    }
                    else
                    {
                        $heading = new webedit_heading();
                        if (is_numeric($headingid) && $heading->open($headingid))
                        {
                            $newposition = intval($_POST['head_position']);

                            if ($newposition != $heading->fields['position']) // nouvelle position définie
                            {
                                // contrôle de position (on vérifie que la position proposée est possible)
                                if ($newposition < 1) $newposition = 1;
                                else
                                {
                                    $select = "Select max(position) as maxpos from ploopi_mod_webedit_heading where id_heading = {$heading->fields['id_heading']} AND id_module = {$_SESSION['ploopi']['moduleid']}";
                                    ploopi\db::get()->query($select);
                                    $fields = ploopi\db::get()->fetchrow();
                                    if ($newposition > $fields['maxpos']) $newposition = $fields['maxpos'];
                                }

                                // mise à jour des positions
                                if ($newposition > $heading->fields['position'])
                                {
                                    ploopi\db::get()->query("UPDATE ploopi_mod_webedit_heading SET position = position - 1 WHERE position BETWEEN ".($heading->fields['position']+1)." AND {$newposition} AND id_heading = {$heading->fields['id_heading']} AND id != {$heading->fields['id']} AND id_module = {$_SESSION['ploopi']['moduleid']}");
                                }
                                else
                                {
                                    ploopi\db::get()->query("UPDATE ploopi_mod_webedit_heading SET position = position + 1 WHERE position BETWEEN {$newposition} AND ".($heading->fields['position']-1)." AND id_heading = {$heading->fields['id_heading']} AND id != {$heading->fields['id']} AND id_module = {$_SESSION['ploopi']['moduleid']}");
                                }

                                // Mise à jour de la nouvelle position.
                                $heading->fields['position'] = $newposition;
                            }

                            $arrChampsRubrique = array('label', 'description', 'template', 'color', 'posx', 'posy', 'content_type', 'url', 'url_window', 'visible', 'feed_enabled', 'subscription_enabled', 'sortmode', 'free1', 'free2');
                            // Identifiant d'article, ou de rubrique précédé de h
                            if (isset($_POST['webedit_heading_linkedpage']) && is_string($_POST['webedit_heading_linkedpage']) && preg_match('/^(h?[0-9]+)?\z/', $_POST['webedit_heading_linkedpage'])) $arrChampsRubrique[] = 'linkedpage';
                            // Comme à l'écran : la confidentialité et les partages relèvent de l'action « accès »
                            $booGestionAcces = ploopi\acl::isactionallowed(_WEBEDIT_ACTION_ACCESS_MANAGE);
                            if ($booGestionAcces) array_push($arrChampsRubrique, 'private', 'private_visible');

                            webedit_setvalues($heading, 'webedit_heading_', $arrChampsRubrique);

                            // Contrôle si pas de boucle infinie en redirection de page/rubrique
                            if(!empty($_POST['webedit_heading_linkedpage']) && webedit_ctrl_infinite_loops_redirect($headingid,$_POST['webedit_heading_linkedpage'])) $heading->fields['linkedpage'] = 0;

                            if (empty($_POST['webedit_heading_visible'])) $heading->fields['visible'] = 0;
                            if (empty($_POST['webedit_heading_url_window'])) $heading->fields['url_window'] = 0;
                            if ($booGestionAcces && empty($_POST['webedit_heading_private'])) $heading->fields['private'] = 0;
                            if ($booGestionAcces && empty($_POST['webedit_heading_private_visible'])) $heading->fields['private_visible'] = 0;

                            if (empty($_POST['webedit_heading_feed_enabled'])) $heading->fields['feed_enabled'] = 0;
                            if (empty($_POST['webedit_heading_subscription_enabled'])) $heading->fields['subscription_enabled'] = 0;

                            $heading->save();

                            /* DEBUT ABONNEMENT */

                            // on construit la liste des objets parents (y compris l'objet courant)
                            $arrHeadingList = preg_split('/;/', "{$heading->fields['parents']};{$heading->fields['id']}");

                            // on cherche la liste des abonnés à chacun des objets pour construire une liste globale d'abonnés
                            $arrUsers = array();
                            foreach ($arrHeadingList as $intObjectId)
                                $arrUsers += ploopi\subscription::getusers(_WEBEDIT_OBJECT_HEADING, $intObjectId, array(_WEBEDIT_ACTION_CATEGORY_EDIT));

                            // on envoie le ticket de notification d'action sur l'objet
                            ploopi\subscription::notify(_WEBEDIT_OBJECT_HEADING, $heading->fields['id'], _WEBEDIT_ACTION_CATEGORY_EDIT, $heading->fields['label'], array_keys($arrUsers), 'Cet objet à été modifié');

                            /* FIN ABONNEMENT */

                            // Enregistrement des partages si la rubrique est privée
                            if ($booGestionAcces)
                            {
                                if (!$heading->fields['private']) ploopi\session::del(array('ploopi', 'share', 'users_selected'));
                                ploopi\share::add(_WEBEDIT_OBJECT_HEADING, $heading->fields['id']);
                            }

                            webedit_saveaccreditations($heading->fields['id']);
                        }
                    }

                    if (_PLOOPI_SQL_LAYER == 'mysqli') {
                        ploopi\db::get()->multiplequeries("
                            SET @pos:=0;
                            SET @heading:=0;

                            DROP TABLE IF EXISTS heading_pos;
                            CREATE TEMPORARY TABLE heading_pos AS
                            SELECT id, position, id_heading, IF(id_heading!=@heading, @pos:=1, @pos:=@pos+1) as newpos, IF(id_heading!=@heading, @heading:=id_heading, 0) as nan
                            FROM ploopi_mod_webedit_heading
                            WHERE id_heading != 0
                            ORDER BY id_heading, position;

                            UPDATE ploopi_mod_webedit_heading h, heading_pos hp
                            SET h.position = hp.newpos
                            WHERE h.id = hp.id;

                            DROP TABLE IF EXISTS heading_pos;
                        ");
                    }

                    ploopi\output::redirect("admin.php?headingid={$headingid}");
                }
                else ploopi\output::redirect('admin.php');

            break;

            case 'heading_delete':
                $heading = new webedit_heading();

                // Pour rédacteur on verif qu'on est pas à la racine du redacteur en controlant si il est bien rédacteur du heading parents (ou plus loin)
                if ($heading->open($headingid) && (ploopi\acl::isactionallowed(_WEBEDIT_ACTION_CATEGORY_EDIT) || (webedit_isEditor($headingid) && webedit_isEditor($heading->fields['id_heading']))))
                {
                    if (!($heading->fields['id_heading'] == 0 && $heading->fields['position'] == 1))
                    {
                        /* DEBUT ABONNEMENT */

                        // on construit la liste des objets parents (y compris l'objet courant)
                        $arrHeadingList = preg_split('/;/', "{$heading->fields['parents']};{$heading->fields['id']}");

                        // on cherche la liste des abonnés à chacun des objets pour construire une liste globale d'abonnés
                        $arrUsers = array();
                        foreach ($arrHeadingList as $intObjectId)
                            $arrUsers += ploopi\subscription::getusers(_WEBEDIT_OBJECT_HEADING, $intObjectId, array(_WEBEDIT_ACTION_CATEGORY_EDIT));

                        // on envoie le ticket de notification d'action sur l'objet
                        ploopi\subscription::notify(_WEBEDIT_OBJECT_HEADING, $heading->fields['id'], _WEBEDIT_ACTION_CATEGORY_EDIT, $heading->fields['label'], array_keys($arrUsers), 'Cet objet à été supprimé');

                        /* FIN ABONNEMENT */

                        $heading->delete();
                        ploopi\user_action_log::record(_WEBEDIT_ACTION_CATEGORY_EDIT, $headingid);
                        ploopi\output::redirect("admin.php?headingid={$heading->fields['id_heading']}");
                    }
                    else ploopi\output::redirect('admin.php');
                }
                else ploopi\output::redirect('admin.php');
            break;

            case 'article_selectfile':
                include_once './modules/webedit/admin_imagegalery.php';
            break;

            case 'bloc_save':
                $article = new webedit_article('draft');
                $booNouveau = empty($_POST['articleid']) || !is_numeric($_POST['articleid']) || !$article->open($_POST['articleid']);

                // Un bloc de l'instance, et le droit sur les blocs, quelle que soit la rubrique en session
                if ($type == 'draft' && webedit_isarticleallowed('b') && ($booNouveau || ($article->fields['id_module'] == $_SESSION['ploopi']['moduleid'] && $article->fields['id_heading'] == 0)))
                {
                    $headingid = 'b';

                    $tablename = 'ploopi_mod_webedit_article_draft';

                    $strTypeTicket = '';

                    // nouveau bloc ?
                    if ($booNouveau)
                    {
                        $strTypeTicket = 'new';
                        $article->init_description();
                        unset($article->fields['id']);
                        $article->setuwm();
                        $article->fields['id_heading'] = 0; // Bloc
                    }

                    /*
                     * On envoie un ticket pour validation si :
                     * brouillon + statut en attente + modification de statut
                     *
                     * Note : l'envoi est effectué plus bas, après avoir cherché la liste des validateurs
                     */
                    $sendtickets =
                        (
                                $type == 'draft'
                            &&  $_POST['webedit_article_status'] == 'wait'
                            &&  $article->fields['status'] != $_POST['webedit_article_status']
                        );

                    // article modifiable, on enregistre les nouvelles données
                    if ($article->fields['status'] != 'wait')
                    {
                        webedit_setvalues($article, 'webedit_article_', $arrChampsBloc);

                        if (isset($_POST['fck_webedit_article_content'])) $article->fields['content'] = $_POST['fck_webedit_article_content'];

                        $article->fields['timestp'] = ploopi\date::local2timestamp($_POST['webedit_article_timestp']);

                        $article->fields['lastupdate_timestp'] = ploopi\date::createtimestamp();
                        $article->fields['lastupdate_id_user'] = $_SESSION['ploopi']['userid'];

                        if (empty($_POST['webedit_article_disabledfilter'])) $article->fields['disabledfilter'] = 0;

                    }
                    else webedit_setvalues($article, 'webedit_article_', $arrChampsBloc);

                    // récupère les validateurs
                    $arrWfUsers = array('group' => array(), 'user' => array());
                    $arrWfUsersOnly = array(); // utilisateurs uniquement (groupes compris)
                    $arrWf = ploopi\validation::get(_WEBEDIT_OBJECT_HEADING, $headingid);
                    $intWfHeadingId = $headingid;

                    $objUser = new ploopi\user();
                    $objUser->open($_SESSION['ploopi']['userid']);
                    $arrGroups = $objUser->getgroups(true);

                    $booWfVal = false;
                    foreach($arrWf as $value)
                    {
                        if ($value['type_validation'] == 'user' && $value['id_validation'] == $_SESSION['ploopi']['userid']) $booWfVal = true;
                        if ($value['type_validation'] == 'group' && isset($arrGroups[$value['id_validation']])) $booWfVal = true;

                        $arrWfUsers[$value['type_validation']][] = $value['id_validation'];

                        if ($value['type_validation'] == 'user') $arrWfUsersOnly[] = $value['id_validation'];
                        if ($value['type_validation'] == 'group')
                        {
                            $objGroup = new ploopi\group();
                            if ($objGroup->open($value['id_validation'])) $arrWfUsersOnly = array_merge($arrWfUsersOnly, array_keys($objGroup->getusers()));
                        }
                    }

                    $articleid = $article->save();

                    // action "publier" et l'utilisateur est un validateur => OK
                    if (isset($_POST['publish']) && ($booWfVal || ploopi\acl::isadmin()))
                    {
                        $strTypeTicket = ($article->publish()) ? 'published_new' : 'published';

                        ploopi\user_action_log::record(_WEBEDIT_ACTION_ARTICLE_PUBLISH, $articleid);
                    }


                    /* DEBUT ABONNEMENT (BACKOFFICE && FRONTOFFICE) */

                    // on construit la liste des objets parents (y compris l'objet courant)
                    $arrHeadingList[] = $headingid;

                    switch($strTypeTicket)
                    {
                        case 'new':
                            $strMsg = 'Cet objet à été créé';
                            $intActionId = _WEBEDIT_ACTION_ARTICLE_EDIT;
                        break;

                        case 'published':
                        case 'published_new':
                            $strMsg = 'Cet objet à été publié';
                            $intActionId = _WEBEDIT_ACTION_ARTICLE_PUBLISH;
                        break;

                        default:
                            $strMsg = 'Cet objet à été modifié';
                            $intActionId = _WEBEDIT_ACTION_ARTICLE_EDIT;
                        break;
                    }

                    // on cherche la liste des abonnés à chacun des objets pour construire une liste globale d'abonnés
                    $arrUsers = ploopi\subscription::getusers(_WEBEDIT_OBJECT_HEADING, $headingid, array($intActionId));
                    $arrUsers += ploopi\subscription::getusers(_WEBEDIT_OBJECT_ARTICLE_ADMIN, $articleid, array($intActionId));

                    // on envoie le ticket de notification d'action sur l'objet
                    ploopi\subscription::notify(_WEBEDIT_OBJECT_ARTICLE_ADMIN, $articleid, $intActionId, $article->fields['title'], array_keys($arrUsers), $strMsg);

                    /* FIN ABONNEMENT */

                    // on envoie un ticket de demande de validation si l'utilisateur n'est pas un validateur
                    if ($sendtickets && !$booWfVal)
                    {
                        ploopi\session::set(array('ploopi', 'tickets', 'users_selected'), $arrWfUsersOnly);
                        ploopi\ticket::send("Demande de validation de l'article <strong>\"{$article->fields['title']}\"</strong> (module {$_SESSION['ploopi']['modules'][$_SESSION['ploopi']['moduleid']]['label']})", "Ceci est un message automatique envoyé suite à une demande de validation de l'article \"{$article->fields['title']}\" du module {$_SESSION['ploopi']['modules'][$_SESSION['ploopi']['moduleid']]['label']}<br /><br />Vous pouvez accéder à cet article pour le valider en cliquant sur le lien ci-dessous.", true, 0, _WEBEDIT_OBJECT_ARTICLE_ADMIN, $article->fields['id'], $article->fields['title']);
                    }

                    if (!empty($_POST['articleid'])) ploopi\user_action_log::record(_WEBEDIT_ACTION_ARTICLE_EDIT, $articleid);
                    else ploopi\user_action_log::record(_WEBEDIT_ACTION_ARTICLE_EDIT, $articleid);


                    ploopi\output::redirect("admin.php?op=bloc_modify&articleid={$articleid}");
                }
                else ploopi\output::redirect('admin.php');
            break;

            case 'article_save':

                $article = new webedit_article('draft');
                $booNouveau = empty($_POST['articleid']) || !is_numeric($_POST['articleid']) || !$article->open($_POST['articleid']);

                /**
                 * Le droit porte sur la rubrique réelle de l'article (celle de la session pour un
                 * nouvel article), dans l'instance courante. Un bloc s'enregistre par bloc_save.
                 */
                $intRubrique = is_numeric($booNouveau ? $headingid : $article->fields['id_heading']) ? (int) ($booNouveau ? $headingid : $article->fields['id_heading']) : 0;

                if ($type == 'draft' && $intRubrique > 0 && webedit_isarticleallowed($intRubrique) && ($booNouveau || $article->fields['id_module'] == $_SESSION['ploopi']['moduleid']))
                {
                    $tablename = 'ploopi_mod_webedit_article_draft';

                    $strTypeTicket = '';

                    // Rubrique de destination : à défaut de droit sur elle, l'article reste où il est
                    if (isset($_POST['webedit_article_id_heading']) && is_numeric($_POST['webedit_article_id_heading']) && (int) $_POST['webedit_article_id_heading'] > 0 && webedit_isarticleallowed((int) $_POST['webedit_article_id_heading'])) $intRubrique = (int) $_POST['webedit_article_id_heading'];

                    // article existant ?
                    if (!$booNouveau)
                    {
                        // modification de la rubrique parent
                        // => modification de la position de l'article et des autres articles de la rubrique courante
                        if ($intRubrique != $article->fields['id_heading'])
                        {
                            // on recherche la nouvelle position de l'article dans sa nouvelle rubrique
                            $select = "Select max(position) as maxpos from {$tablename} WHERE id_heading = {$intRubrique}";
                            ploopi\db::get()->query($select);
                            $fields = ploopi\db::get()->fetchrow();
                            $maxpos = $fields['maxpos'];
                            if (!is_numeric($maxpos)) $maxpos = 0;

                            // on remonte les articles de la rubrique actuelle
                            ploopi\db::get()->query("UPDATE {$tablename} SET position = position - 1 WHERE position > {$article->fields['position']} AND id_heading = {$article->fields['id_heading']}");

                            // on affecte la nouvelle position et la nouvelle rubrique à l'article
                            $article->fields['position'] = $maxpos+1;
                            $article->fields['id_heading'] = $intRubrique;
                        }
                        else // si la rubrique parent n'est pas modifiée
                        {
                            // modification de la position d'un article
                            if (isset($_POST['webedit_art_position']))
                            {
                                $newposition = intval($_POST['webedit_art_position']);

                                if ($newposition != $article->fields['position']) // nouvelle position définie
                                {
                                    // Contrôle min/max
                                    if ($newposition < 1) $newposition = 1;
                                    else
                                    {
                                        $select = "Select max(position) as maxpos from {$tablename} WHERE id_heading = {$intRubrique}";
                                        ploopi\db::get()->query($select);
                                        $fields = ploopi\db::get()->fetchrow();
                                        if ($newposition > $fields['maxpos']) $newposition = $fields['maxpos'];
                                    }

                                    // Impact autres articles
                                    if ($newposition > $article->fields['position'])
                                    {
                                        ploopi\db::get()->query("UPDATE {$tablename} SET position = position-1 WHERE position BETWEEN ".($article->fields['position']+1)." AND {$newposition} AND id_heading = {$article->fields['id_heading']} AND id != {$article->fields['id']}");
                                    }
                                    else
                                    {
                                        ploopi\db::get()->query("UPDATE {$tablename} SET position = position+1 WHERE position BETWEEN {$newposition} AND ".($article->fields['position']-1)." AND id_heading = {$article->fields['id_heading']} AND id != {$article->fields['id']}");
                                    }

                                    // Mise à jour de la nouvelle position.
                                    $article->fields['position'] = $newposition;
                                }
                            }
                        }
                    }
                    else // nouvel article
                    {
                        $strTypeTicket = 'new';

                        $article->init_description();
                        $article->setuwm();
                        $select = "Select max(position) as maxpos from {$tablename} WHERE id_heading = {$intRubrique}";
                        ploopi\db::get()->query($select);
                        $fields = ploopi\db::get()->fetchrow();
                        $maxpos = $fields['maxpos'];
                        if (!is_numeric($maxpos)) $maxpos = 0;
                        unset($article->fields['id']);
                        $article->fields['position'] = $maxpos+1;
                        $article->fields['id_heading'] = $intRubrique;
                    }

                    /*
                     * On envoie un ticket pour validation si :
                     * brouillon + statut en attente + modification de statut
                     *
                     * Note : l'envoi est effectué plus bas, après avoir cherché la liste des validateurs
                     */
                    $sendtickets =
                        (
                                $type == 'draft'
                            &&  $_POST['webedit_article_status'] == 'wait'
                            &&  $article->fields['status'] != $_POST['webedit_article_status']
                        );

                    // article modifiable, on enregistre les nouvelles données
                    if ($article->fields['status'] != 'wait')
                    {
                        webedit_setvalues($article, 'webedit_article_', $arrChampsArticle);

                        if (isset($_POST['fck_webedit_article_headcontent'])) $article->fields['headcontent'] = $_POST['fck_webedit_article_headcontent'];
                        if (isset($_POST['fck_webedit_article_content'])) $article->fields['content'] = $_POST['fck_webedit_article_content'];

                        $article->fields['timestp'] = ploopi\date::local2timestamp($_POST['webedit_article_timestp']);

                        if (!empty($_POST['webedit_article_timestp_published'])) $article->fields['timestp_published'] = ploopi\date::local2timestamp($_POST['webedit_article_timestp_published']);
                        if (!empty($_POST['webedit_article_timestp_unpublished'])) $article->fields['timestp_unpublished'] = ploopi\date::local2timestamp($_POST['webedit_article_timestp_unpublished']);

                        $article->fields['lastupdate_timestp'] = ploopi\date::createtimestamp();
                        $article->fields['lastupdate_id_user'] = $_SESSION['ploopi']['userid'];

                        if (empty($_POST['webedit_article_disabledfilter'])) $article->fields['disabledfilter'] = 0;
                        if (empty($_POST['webedit_article_visible'])) $article->fields['visible'] = 0;
                        if (empty($_POST['webedit_article_comments_allowed'])) $article->fields['comments_allowed'] = 0;

                    }
                    else {
                        webedit_setvalues($article, 'webedit_article_', $arrChampsArticle);
                        if (!empty($_POST['webedit_article_timestp_published'])) $article->fields['timestp_published'] = ploopi\date::local2timestamp($_POST['webedit_article_timestp_published']);
                        if (!empty($_POST['webedit_article_timestp_unpublished'])) $article->fields['timestp_unpublished'] = ploopi\date::local2timestamp($_POST['webedit_article_timestp_unpublished']);
                        if (!empty($_POST['webedit_article_timestp'])) $article->fields['timestp'] = ploopi\date::local2timestamp($_POST['webedit_article_timestp']);
                    }


                    // récupère les validateurs de la rubrique où l'article est publié
                    $arrWfUsers = array('group' => array(), 'user' => array());
                    $arrWfUsersOnly = array(); // utilisateurs uniquement (groupes compris)
                    $arrWf = ploopi\validation::get(_WEBEDIT_OBJECT_HEADING, $intRubrique);
                    $intWfHeadingId = $intRubrique;

                    $objHeading = new webedit_heading();
                    $objHeading->open($intRubrique);

                    if (empty($arrWf)) // pas de validateur pour cette rubrique, on recherche sur les parents
                    {
                        $arrParents = explode(';', $objHeading->fields['parents']);
                        for ($i = sizeof($arrParents)-1; $i >= 0; $i--)
                        {
                            $arrWf = ploopi\validation::get(_WEBEDIT_OBJECT_HEADING, $arrParents[$i]);
                            if (!empty($arrWf))
                            {
                                $intWfHeadingId = $arrParents[$i];
                                break;
                            }
                        }
                    }

                    $objUser = new ploopi\user();
                    $objUser->open($_SESSION['ploopi']['userid']);
                    $arrGroups = $objUser->getgroups(true);

                    $booWfVal = false;
                    foreach($arrWf as $value)
                    {
                        if ($value['type_validation'] == 'user' && $value['id_validation'] == $_SESSION['ploopi']['userid']) $booWfVal = true;
                        if ($value['type_validation'] == 'group' && isset($arrGroups[$value['id_validation']])) $booWfVal = true;

                        $arrWfUsers[$value['type_validation']][] = $value['id_validation'];

                        if ($value['type_validation'] == 'user') $arrWfUsersOnly[] = $value['id_validation'];
                        if ($value['type_validation'] == 'group')
                        {
                            $objGroup = new ploopi\group();
                            if ($objGroup->open($value['id_validation'])) $arrWfUsersOnly = array_merge($arrWfUsersOnly, array_keys($objGroup->getusers()));
                        }
                    }

                    // action "publier" et l'utilisateur est un validateur => OK
                    if (isset($_POST['publish']) && ($booWfVal || ploopi\acl::isadmin()))
                    {
                        $strTypeTicket = ($article->publish()) ? 'published_new' : 'published';

                        ploopi\user_action_log::record(_WEBEDIT_ACTION_ARTICLE_PUBLISH, $articleid);

                    }

                    $articleid = $article->save();

                    /* DEBUT ABONNEMENT (BACKOFFICE && FRONTOFFICE) */

                    // on construit la liste des objets parents (y compris l'objet courant)
                    $arrHeadingList = array_map('intval', explode(';', "{$objHeading->fields['parents']};{$objHeading->fields['id']}"));

                    switch($strTypeTicket)
                    {
                        case 'new':
                            $strMsg = 'Cet objet à été créé';
                            $intActionId = _WEBEDIT_ACTION_ARTICLE_EDIT;
                        break;

                        case 'published':
                        case 'published_new':
                            $strMsg = 'Cet objet à été publié';
                            $intActionId = _WEBEDIT_ACTION_ARTICLE_PUBLISH;

                            // Gestion des abonnés frontoffice
                            $sql =  "
                                    SELECT  *
                                    FROM    ploopi_mod_webedit_heading_subscriber
                                    WHERE   id_module = {$_SESSION['ploopi']['moduleid']}
                                    AND     id_heading IN (".implode(',', webedit_subscription_headings($intRubrique)).")
                                    AND     validated = 1
                                    ";

                            ploopi\db::get()->query($sql);

                            $from = array();
                            $from[] =
                                array(
                                    'name' => $_SERVER['HTTP_HOST'],
                                    'address' => (empty($_SESSION['ploopi']['user']['email'])) ? trim(current(explode(',', _PLOOPI_ADMINMAIL))) : $_SESSION['ploopi']['user']['email']
                                );

                            // envoi d'un mail à chaque abonné
                            while ($row = ploopi\db::get()->fetchrow())
                            {
                                switch($strTypeTicket)
                                {
                                    case 'published':
                                        $mail_title = "{$_SERVER['HTTP_HOST']} : modification d'un article";
                                        $mail_content = "Bonjour,\n\nvous recevez ce message car vous êtes abonné au site {$_SERVER['HTTP_HOST']}.\n\nL'article intitulé \"{$article->fields['title']}\" a été modifié.\n\nVous pouvez le consulter en cliquant sur ce lien : "._PLOOPI_BASEPATH."/".$article->geturl();
                                    break;

                                    case 'published_new':
                                        $mail_title = "{$_SERVER['HTTP_HOST']} : publication d'un article";
                                        $mail_content = "Bonjour,\n\nvous recevez ce message car vous êtes abonné au site {$_SERVER['HTTP_HOST']}.\n\nUn nouvel article intitulé \"{$article->fields['title']}\" a été publié.\n\nVous pouvez le consulter en cliquant sur ce lien : "._PLOOPI_BASEPATH."/".$article->geturl();
                                    break;
                                }

                                $mail_content .= "\n\nVous pouvez vous désabonner en cliquant sur le lien suivant : "._PLOOPI_BASEPATH.'/'.ploopi\str::urlrewrite('index.php?ploopi_op=webedit_unsubscribe&subscription_token='.webedit_subscription_token('u', $_SESSION['ploopi']['moduleid'], 0, $row['email']), webedit_getrewriterules());

                                ploopi\mail::send($from, $row['email'], $mail_title, $mail_content, null, null, null, null, false);
                            }
                        break;

                        default:
                            $strMsg = 'Cet objet à été modifié';
                            $intActionId = _WEBEDIT_ACTION_ARTICLE_EDIT;
                        break;
                    }

                    // on cherche la liste des abonnés à chacun des objets pour construire une liste globale d'abonnés
                    $arrUsers = array();
                    foreach ($arrHeadingList as $intObjectId)
                        $arrUsers += ploopi\subscription::getusers(_WEBEDIT_OBJECT_HEADING, $intObjectId, array($intActionId));

                    $arrUsers += ploopi\subscription::getusers(_WEBEDIT_OBJECT_ARTICLE_ADMIN, $articleid, array($intActionId));

                    // on envoie le ticket de notification d'action sur l'objet
                    ploopi\subscription::notify(_WEBEDIT_OBJECT_ARTICLE_ADMIN, $articleid, $intActionId, $article->fields['title'], array_keys($arrUsers), $strMsg);

                    /* FIN ABONNEMENT */

                    // on envoie un ticket de demande de validation si l'utilisateur n'est pas un validateur
                    if ($sendtickets && !$booWfVal)
                    {
                        ploopi\session::set(array('ploopi', 'tickets', 'users_selected'), $arrWfUsersOnly);
                        ploopi\ticket::send("Demande de validation de l'article <strong>\"{$article->fields['title']}\"</strong> (module {$_SESSION['ploopi']['modules'][$_SESSION['ploopi']['moduleid']]['label']})", "Ceci est un message automatique envoyé suite à une demande de validation de l'article \"{$article->fields['title']}\" du module {$_SESSION['ploopi']['modules'][$_SESSION['ploopi']['moduleid']]['label']}<br /><br />Vous pouvez accéder à cet article pour le valider en cliquant sur le lien ci-dessous.", true, 0, _WEBEDIT_OBJECT_ARTICLE_ADMIN, $article->fields['id'], $article->fields['title']);
                    }

                    if (!empty($_POST['articleid'])) ploopi\user_action_log::record(_WEBEDIT_ACTION_ARTICLE_EDIT, $articleid);
                    else ploopi\user_action_log::record(_WEBEDIT_ACTION_ARTICLE_EDIT, $articleid);

                    if (_PLOOPI_SQL_LAYER == 'mysqli') {
                        ploopi\db::get()->multiplequeries("
                            SET @pos:=0;
                            SET @heading:=0;

                            DROP TABLE IF EXISTS article_pos;
                            CREATE TEMPORARY TABLE article_pos AS
                            SELECT id, position, id_heading, IF(id_heading!=@heading, @pos:=1, @pos:=@pos+1) as newpos, IF(id_heading!=@heading, @heading:=id_heading, 0) as nan
                            FROM ploopi_mod_webedit_article_draft
                            WHERE id_heading != 0
                            ORDER BY id_heading, position;

                            UPDATE ploopi_mod_webedit_article_draft ad, article_pos ap
                            SET ad.position = ap.newpos
                            WHERE ad.id = ap.id;

                            SET @pos:=0;
                            SET @heading:=0;

                            DROP TABLE IF EXISTS article_pos;
                            CREATE TEMPORARY TABLE article_pos AS
                            SELECT id, position, id_heading, IF(id_heading!=@heading, @pos:=1, @pos:=@pos+1) as newpos, IF(id_heading!=@heading, @heading:=id_heading, 0) as nan
                            FROM ploopi_mod_webedit_article
                            WHERE id_heading != 0
                            ORDER BY id_heading, position;

                            UPDATE ploopi_mod_webedit_article ad, article_pos ap
                            SET ad.position = ap.newpos
                            WHERE ad.id = ap.id;

                            DROP TABLE IF EXISTS article_pos;
                        ");
                    }

                    ploopi\output::redirect("admin.php?op=article_modify&articleid={$articleid}");
                }
                else ploopi\output::redirect('admin.php');
            break;

            case 'article_delete':
                if ($type == 'draft' && !empty($_GET['articleid']) && is_numeric($_GET['articleid']))
                {
                    // Le droit porte sur la rubrique de l'article, dans l'instance courante
                    if (($article = webedit_openarticle($type, $_GET['articleid'])) && webedit_isarticleallowed($article->fields['id_heading'], false))
                    {

                        /* DEBUT ABONNEMENT */

                        $objHeading = new webedit_heading();
                        // Un bloc n'a pas de rubrique
                        if (!$objHeading->open($article->fields['id_heading'])) $objHeading->init_description();

                        // on construit la liste des objets parents (y compris l'objet courant)
                        $arrHeadingList = preg_split('/;/', "{$objHeading->fields['parents']};{$objHeading->fields['id']}");

                        // on cherche la liste des abonnés à chacun des objets pour construire une liste globale d'abonnés
                        $arrUsers = array();
                        foreach ($arrHeadingList as $intObjectId)
                            $arrUsers += ploopi\subscription::getusers(_WEBEDIT_OBJECT_HEADING, $intObjectId, array(_WEBEDIT_ACTION_ARTICLE_EDIT, _WEBEDIT_ACTION_ARTICLE_PUBLISH));

                        $arrUsers += ploopi\subscription::getusers(_WEBEDIT_OBJECT_ARTICLE_ADMIN, $_GET['articleid'], array(_WEBEDIT_ACTION_ARTICLE_EDIT, _WEBEDIT_ACTION_ARTICLE_PUBLISH));

                        // on envoie le ticket de notification d'action sur l'objet
                        ploopi\subscription::notify(_WEBEDIT_OBJECT_ARTICLE_ADMIN, $articleid, _WEBEDIT_ACTION_ARTICLE_EDIT, $article->fields['title'], array_keys($arrUsers), 'Cet objet à été supprimé');

                        /* FIN ABONNEMENT */

                        $article->delete();
                        ploopi\user_action_log::record(_WEBEDIT_ACTION_ARTICLE_EDIT, $_GET['articleid']);
                    }
                }
                ploopi\output::redirect('admin.php');
            break;

            case 'display_iframe':
                include_once './modules/webedit/display.php';
            break;

            // ===============
            // INTERFACE
            // ===============

            default :

                if ($op == 'article_modify')
                {
                    if ($article = webedit_openarticle($type, $articleid))
                    {
                       $headingid = $article->fields['id_heading'] ? $article->fields['id_heading'] : 'b';
                       ploopi\session::set(array('webedit', $_SESSION['ploopi']['moduleid'], 'headingid'), $headingid);
                    }
                    else
                    {
                        $type = 'draft';
                        ploopi\session::set(array('webedit', $_SESSION['ploopi']['moduleid'], 'type'), $type);
                        if ($article = webedit_openarticle($type, $articleid))
                        {
                            $headingid = $article->fields['id_heading'] ? $article->fields['id_heading'] : 'b';
                            ploopi\session::set(array('webedit', $_SESSION['ploopi']['moduleid'], 'headingid'), $headingid);
                        }
                        else // article inconnu
                        {
                            ploopi\output::redirect('admin.php');
                        }
                    }

                    if ($headingid == 'b') $op = 'bloc_modify';
                }
                // bloc inconnu
                elseif ($op == 'bloc_modify' && !webedit_openarticle('draft', $articleid)) ploopi\output::redirect('admin.php');

                echo ploopi\skin::get()->create_pagetitle(ploopi\str::htmlentities($_SESSION['ploopi']['modulelabel']));
                echo ploopi\skin::get()->open_simplebloc('Gestion du contenu');

                ?>
                <div id="webedit_header">
                    <form action="<?php echo ploopi\crypt::urlencode('admin.php?op='.$op); ?>" method="post" id="webedit_form_display_type">
                        <input type="hidden" name="webedit_display_type" id="webedit_display_type" value="<?php echo $display_type; ?>" />

                        <p class="ploopi_checkbox" style="float:right;margin-left:6px;" onclick="javascript:webedit_switch_display_type('advanced');">
                            <img src="./modules/webedit/img/radio-<?php echo ($display_type == 'advanced') ? 'on' : 'off'; ?>.png" /><span>&nbsp;Avancé</span>
                        </p>

                        <p class="ploopi_checkbox" style="float:right;margin-left:6px;" onclick="javascript:webedit_switch_display_type('beginner');">
                            <img src="./modules/webedit/img/radio-<?php echo ($display_type == 'beginner') ? 'on' : 'off'; ?>.png" /><span>&nbsp;Simplifié</span>
                        </p>

                        <p class="ploopi_va" style="float:right;">
                            <span>Affichage : </span>
                        </p>
                    </form>

                    <p class="ploopi_va" style="float:left;cursor:pointer;" onclick="javascript:ploopi.switchdisplay('webedit_tree');ploopi.switchdisplay('webedit_article_options');ploopi.xhr.send('admin-light.php', 'ploopi_env='+_PLOOPI_ENV+'&ploopi_op=webedit_switchdisplay_treeview&display='+ploopi.getelem('webedit_tree').style.display, true);">
                        <img title="Afficher/Cacher l'arborescence des rubriques" alt="Afficher/Cacher l'arborescence des rubriques" src="./modules/webedit/img/fullscreen.png">
                        <span>Afficher/Cacher l'arborescence des rubriques</span>
                    </p>
                </div>

                <div style="clear:both;">
                    <div class="webedit_tree" id="webedit_tree" style="display:<?php echo $_SESSION['webedit'][$_SESSION['ploopi']['moduleid']]['treeview_display']; ?>;">
                        <div class="webedit_tree_padding" style="">
                            <?php
                            $headings = webedit_getheadings();
                            $articles = webedit_getarticles();
                            $blocs = webedit_getarticles(-1, true);

                            if ((empty($headingid) || !isset($headings['list'][$headingid])) && $headingid != 'b')
                            {
                                $headingid = $headings['tree'][0][0];
                                ploopi\session::set(array('webedit', $_SESSION['ploopi']['moduleid'], 'headingid'), $headingid);
                            }

                            $treeview = webedit_gettreeview($headings, $articles);

                            // Ajout manuel d'un menu "Blocs"
                            $node = array(
                                'id' => 'hb',
                                'label' => 'Blocs',
                                'description' => 'Blocs',
                                'parents' => array('h0'),
                                'node_link' => '',
                                'node_onclick' => "ploopi.skin.treeview_shownode('hb', '".ploopi\crypt::queryencode("ploopi_op=webedit_detail_heading&hid=r0&option=")."', 'admin-light.php')",
                                'link' => ploopi\crypt::urlencode("admin.php?headingid=b"),
                                'onclick' => '',
                                'icon' => './modules/webedit/img/blocs.png'
                            );

                            $treeview['list']['r0'] = $node;
                            $treeview['tree']['h0'][] = 'r0';

                            // Ajout menu des blocs (articles déguisés) dans le menu "Blocs"
                            foreach($blocs['list'] as $article)
                            {
                                $status = ($article['status'] == 'wait') ? '<sup style="margin-left:2px;color:#ff0000;font-weight:bold;">*</sup>' : '';
                                $dateok = ($article['date_ok']) ? '' : '<sup style="margin-left:2px;color:#ff0000;font-weight:bold;">~</sup>';

                                $node =
                                    array(
                                        'id' => 'a'.$article['id'],
                                        'label' => empty($article['title']) ? '<em>(vide)</em>' : $article['title'],
                                        'status' => $status.$dateok,
                                        'description' => $article['metadescription'],
                                        'parents' => array('h0', 'hb'),
                                        'node_link' => '',
                                        'node_onclick' => '',
                                        'link' => ploopi\crypt::urlencode("admin.php?headingid=b&op=bloc_modify&articleid={$article['id']}"),
                                        'onclick' => '',
                                        'icon' => "./modules/webedit/img/doc{$article['new_version']}.png"
                                    );

                                $treeview['list']['a'.$article['id']] = $node;
                                $treeview['tree']['hb'][] = 'a'.$article['id'];
                            }

                            $node_id = (!empty($articleid)) ? "a{$articleid}" : "h{$headingid}";
                            echo ploopi\skin::get()->display_treeview($treeview['list'], $treeview['tree'], $node_id);
                            ?>
                        </div>
                        <div id="webedit_legende">
                            <p class="ploopi_va" style="padding-bottom:4px;">
                                <span><strong>Légende:</strong></span>
                            </p>
                            <p class="ploopi_va" style="margin-top:2px;">
                                <img src="./modules/webedit/img/base.png"><span style="margin-left:4px;">Racine</span>
                            </p>
                            <p class="ploopi_va" style="margin-top:2px;">
                                <img src="./modules/webedit/img/folder.png"><span style="margin-left:4px;">Rubrique</span>
                            </p>
                            <p class="ploopi_va" style="margin-top:2px;">
                                <img src="./modules/webedit/img/blocs.png"><span style="margin-left:4px;">Blocs</span>
                            </p>
                            <p class="ploopi_va" style="margin-top:2px;">
                                <img src="./modules/webedit/img/doc0.png"><span style="margin-left:4px;">Article publié</span>
                            </p>
                            <p class="ploopi_va" style="margin-top:2px;">
                                <img src="./modules/webedit/img/doc1.png"><span style="margin-left:4px;">Article modifié / déplacé</span>
                            </p>
                            <p class="ploopi_va" style="margin-top:2px;">
                                <img src="./modules/webedit/img/doc2.png"><span style="margin-left:4px;">Article non publié</span>
                            </p>
                            <p class="ploopi_va" style="margin-top:2px;">
                                <span style="width:16px;text-align:center;color:#ff0000;font-weight:bold;">*</span><span style="margin-left:4px;">Attente de validation</span>
                            </p>
                            <p class="ploopi_va" style="margin-top:2px;">
                                <span style="width:16px;text-align:center;color:#ff0000;font-weight:bold;">~</span><span style="margin-left:4px;">Hors ligne</span>
                            </p>
                        </div>
                    </div>
                    <div class="webedit_main">
                        <div class="webedit_main2">
                        <?php
                        if ($op == 'article_addnew' || $op == 'article_modify') include_once './modules/webedit/admin_article.php';
                        elseif ($op == 'bloc_addnew' || $op == 'bloc_modify') include_once './modules/webedit/admin_bloc.php';
                        elseif($headingid == 'b') include_once './modules/webedit/admin_blocs.php';
                        else include_once './modules/webedit/admin_heading.php';
                        ?>
                        </div>
                    </div>
                </div>
                <?php
                echo ploopi\skin::get()->close_simplebloc();
            break;
        }
    break;
}
