<?php
/*
 Copyright (c) 2007-2018 Ovensia
 Copyright (c) 2009 HeXad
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
 * Affichage du backend des pages publiées en frontoffice
 *
 * @package webedit
 * @subpackage backend
 * @copyright Ovensia, HeXad
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

$strbackendtype = isset($_GET['backendtype']) ? $_GET['backendtype'] : '';

switch ($strbackendtype)
{
    case 'tagcloud3D':
        /**
         * Génération du fichier XML pour le nuage de tags en fonction des articles publiés
         */

        /**
         * L'identifiant d'instance vient de l'URL et entre dans les requêtes : il doit être
         * entier. Brut, il permettait à un visiteur anonyme d'injecter du SQL.
         */
        if (!isset($_GET['ploopi_moduleid']) || !ctype_digit((string)$_GET['ploopi_moduleid']))
        {
            ploopi\output::h404();
            ploopi\system::kill();
        }
        $intModuleId = (int)$_GET['ploopi_moduleid'];

        // Instance de webedit rattachée à l'espace servi, comme par include/backend.php
        $intWorkspaceId = $_SESSION['ploopi']['workspaceid'];
        if (!isset($_SESSION['ploopi']['workspaces'][$intWorkspaceId]['modules'], $_SESSION['ploopi']['modules'][$intModuleId]['moduletype'])
            || $_SESSION['ploopi']['modules'][$intModuleId]['moduletype'] != 'webedit'
            || !in_array($intModuleId, array_map('intval', $_SESSION['ploopi']['workspaces'][$intWorkspaceId]['modules']), true))
        {
            ploopi\output::h404();
            ploopi\system::kill();
        }

        $objCache = new ploopi\cache('tagcloud3D-m'.$intModuleId.'.xml', 300);

        // Vidage du buffer
        ploopi\buffer::clean();

        if (!$objCache->start())
        {
            include_once './modules/webedit/include/global.php';

            $today = ploopi\date::createtimestamp();

            $strBasePath = _PLOOPI_BASEPATH;
            if (substr($strBasePath, -1) != '/') $strBasePath .= '/';

            // récupération des rubriques
            $arrHeadings = webedit_getheadings($intModuleId);

            $sql =  "
                    SELECT      t.tag, a.id_heading
                    FROM        ploopi_mod_webedit_tag t

                    INNER JOIN  ploopi_mod_webedit_article_tag at
                    ON          at.id_tag = t.id

                    INNER JOIN  ploopi_mod_webedit_article a
                    ON          at.id_article = a.id

                    WHERE       t.id_module = {$intModuleId}
                    AND         (a.timestp_published <= $today OR a.timestp_published = 0)
                    AND         (a.timestp_unpublished >= $today OR a.timestp_unpublished = 0)
                    ";

            ploopi\db::get()->query($sql);

            $arrTags = array();
            while ($row = ploopi\db::get()->fetchrow())
            {
                /**
                 * Le nuage est public, et mis en cache pour tous : aucune étiquette de
                 * rubrique privée, quelle que soit la session qui le génère (cf. sitemap).
                 */
                if (isset($arrHeadings['list'][$row['id_heading']]) && !$arrHeadings['list'][$row['id_heading']]['private'])
                {
                    $strTag = strtolower(ploopi\str::convertaccents($row['tag']));
                    if (!isset($arrTags[$strTag])) $arrTags[$strTag] = 0;
                    $arrTags[$strTag]++;
                }
            }

            // Tri en fonction du nombre d'apparition du tag
            arsort($arrTags);

            // Valeur max d'apparition
            $intMax = current($arrTags);

            // Calcul de la taille d'affichage de chaque tag
            $intMinSize = 8;
            foreach($arrTags as $strTag => &$row)
            {
                $row = array(
                    'nb' => $row,
                    'size' => round(25 * $row / $intMax)
                );

                if ($row['size'] < $intMinSize) $row['size'] = $intMinSize;
            }

            echo '<tags>';

            foreach ($arrTags as $strTag => $arrTag)
            {
                $link = $strBasePath.ploopi\str::urlrewrite("index.php?query_tag={$strTag}", webedit_getrewriterules());
                echo '<a href="'.$link.'" title="'.$strTag.'" rel="tag" style="font-size: '.$arrTag['size'].'pt;" >'.ploopi\str::htmlentities($strTag).'</a>';
            }
            echo '</tags>';

            $objCache->end();
        }

        header('Content-Type: text/xml');
        ploopi\system::kill();
        break;

    case 'feedRssAtom' :

        /**
         * Le format et la rubrique viennent de l'URL et nomment le cache : seuls deux formats
         * et les rubriques de l'instance sont admis.
         */
        $format = (isset($_REQUEST['format']) && $_REQUEST['format'] === 'rss') ? 'rss' : 'atom';

        ploopi\module::init('webedit', false, false, false);

        // récupération des rubriques
        $arrHeadings = webedit_getheadings();

        $intHeadingId = 0;
        if (isset($_REQUEST['headingid']))
        {
            if (!is_string($_REQUEST['headingid']) || !ctype_digit($_REQUEST['headingid']) || !isset($arrHeadings['list'][(int)$_REQUEST['headingid']]))
            {
                ploopi\output::h404();
                ploopi\system::kill();
            }
            $intHeadingId = (int)$_REQUEST['headingid'];
        }

        // Mise en cache
        // L'instance entre dans l'identifiant : deux sites d'une installation ne partagent pas leurs flux
        $objCache = new ploopi\cache($format.'-m'.$_SESSION['ploopi']['moduleid'].($intHeadingId ? "-h{$intHeadingId}" : '').'.xml', 300);

        // Vidage du buffer
        ploopi\buffer::clean();

        if (!$objCache->start())
        {
            $intTsToday = ploopi\date::createtimestamp();

            $feed_title = '';
            $feed_description = '';
            $feed_author = '';

            $objWorkspace = new ploopi\workspace();
            if ($objWorkspace->open($_SESSION['ploopi']['workspaceid'])) {
                // Titre du flux : celui de l'espace, à défaut son libellé
                $feed_title = $objWorkspace->fields['title'] != '' ? $objWorkspace->fields['title'] : $objWorkspace->fields['label'];
                $feed_description = $objWorkspace->fields['meta_description'];
                $feed_author = $objWorkspace->fields['meta_author'];
            }

            // Si une rubrique est définie, le flux porte le titre de la rubrique
            if ($intHeadingId)
            {
                $arrHeading = $arrHeadings['list'][$intHeadingId];
                $strLignee = ploopi\db::get()->addslashes("{$arrHeading['parents']};{$intHeadingId}");
                $where = "AND (heading.id = {$intHeadingId} OR heading.parents = '{$strLignee}' OR heading.parents LIKE '{$strLignee};%')";

                // Le flux est public : celui d'une rubrique privée, vide, n'en livre ni le libellé ni la description
                if (!$arrHeading['private'])
                {
                    $feed_title = trim(trim($feed_title.' - '.$arrHeading['label'], ' -'));
                    $feed_description = $arrHeading['description'];
                }
            }
            else // sinon du site
            {
                $where = '';
            }

            // ploopi\feed échappe lui-même les valeurs : les passer brutes
            $feed = new ploopi\feed($format == 'rss' ? ploopi\feed::RSS : ploopi\feed::ATOM);
            $feed->setTitle($feed_title);
            $feed->setLink(_PLOOPI_BASEPATH);
            $feed->setDescription($feed_description);
            $feed->setAuthor($feed_author);


            $select = "
                SELECT      article.id_heading, article.metatitle, article.title, article.id, article.metakeywords, article.timestp, article.metadescription
                FROM        ploopi_mod_webedit_article article,
                            ploopi_mod_webedit_heading heading
                WHERE       article.id_module = {$_SESSION['ploopi']['moduleid']}
                AND         article.id_heading = heading.id
                AND         heading.feed_enabled = 1
                {$where}
                AND         (article.timestp_published <= {$intTsToday} OR article.timestp_published = 0)
                AND         (article.timestp_unpublished >= {$intTsToday} OR article.timestp_unpublished = 0)
                ORDER BY    article.timestp DESC
                LIMIT       0,10
            ";

            ploopi\db::get()->query($select);

            while ($article = ploopi\db::get()->fetchrow())
            {
                if (!$arrHeadings['list'][$article['id_heading']]['private'])
                {
                    if (empty($article['metatitle'])) $article['metatitle'] = $article['title'];

                    $arrParents = array();
                    if (isset($arrHeadings['list'][$article['id_heading']])) foreach(preg_split('/;/', $arrHeadings['list'][$article['id_heading']]['parents']) as $hid_parent) if (isset($arrHeadings['list'][$hid_parent])) $arrParents[] = $arrHeadings['list'][$hid_parent]['label'];

                    $url = ploopi\str::urlrewrite("index.php?headingid={$article['id_heading']}&articleid={$article['id']}", webedit_getrewriterules(), "{$article['metatitle']} {$article['metakeywords']}", $arrParents);

                    $feed->addItem(
                        $article['title'],
                        _PLOOPI_BASEPATH.'/'.$url,
                        ploopi\date::timestamp2unixtimestamp($article['timestp']),
                        ploopi\str::nl2br(ploopi\str::htmlentities($article['metadescription']))
                    );
                }
            }

            // Génération du flux
            echo $feed->render();

            $objCache->end();
        }

        header('Content-Type: text/xml');
        ploopi\system::kill();
        break;

    default:
        break;
}

?>
