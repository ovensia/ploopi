<?php
/*
    Copyright (c) 2007-2016 Ovensia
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
 * @package wiki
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
 * Action : MODIFIER
 */

define ('_WIKI_ACTION_PAGE_MODIFY',     10);

/**
 * Action : RENOMMER
 */

define ('_WIKI_ACTION_PAGE_RENAME',     11);

/**
 * Action : SUPPRIMER
 */

define ('_WIKI_ACTION_PAGE_DELETE',     12);

/**
 * Action : LOCKER
 */

define ('_WIKI_ACTION_PAGE_LOCK',       20);

/**
 * Action : DELOCKER
 */

define ('_WIKI_ACTION_PAGE_UNLOCK',     21);

/**
 * Objet : PAGE
 */

define ('_WIKI_OBJECT_PAGE',            1);


/**
 * Traitement des liens internes par expression régulière
 *
 * @param array $arrMatches Tableau des correspondances
 * @return string lien modifié
 *
 * @see wiki_render
 */
function wiki_internal_links($arrMatches, $intIdModule = null)
{
    if (empty($intIdModule)) $intIdModule = $_SESSION['ploopi']['moduleid'];

    if (!empty($arrMatches[1]))
    {
        $strPageId = ploopi\str::iso8859_clean(ploopi\str::html_entity_decode(strip_tags($arrMatches[1])));

        $objWikiPage = new wiki_page();
        if ($objWikiPage->open($strPageId, $intIdModule))
        {
            $strLinkClass = 'wiki_link';
            $strTitle = 'Ouvrir la page &laquo; '.ploopi\str::htmlentities($strPageId).' &raquo;';
            $strOp = '';
        }
        else
        {
            $strLinkClass = 'wiki_link_notfound';
            $strTitle = 'Créer la page &laquo; '.ploopi\str::htmlentities($strPageId).' &raquo;';
            $strOp = 'op=wiki_page_modify&';
        }


        return '<span class="'.$strLinkClass.'"><a title="'.$strTitle.'" href="'.ploopi\crypt::urlencode_trusted("admin.php?{$strOp}wiki_page_id=".urlencode($strPageId)).'">'.$arrMatches[1].'</a><img src="./modules/wiki/img/ico_link.png" /></span>';
    }

    return '';
}

/**
 * Assainit une URL destinée à un attribut href.
 *
 * wiki_links() réémettait l'URL telle quelle : la valeur venait de la sortie de Textile,
 * captée par une expression rationnelle gourmande, et pouvait donc refermer l'attribut ou
 * porter un schéma actif.
 *
 * @param string $strUrl URL captée
 * @return string URL échappée, ou '#' si son schéma n'est pas admis
 *
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */
function wiki_safe_url($strUrl)
{
    // Décodage préalable, sans quoi « java&#115;cript: » passerait au travers du contrôle
    $strUrl = trim(html_entity_decode((string)$strUrl, ENT_QUOTES, 'UTF-8'));

    if ($strUrl === '') return '#';

    // Une ancre reste locale
    if ($strUrl[0] === '#') return ploopi\str::htmlentities($strUrl);

    // Une URL relative ne porte pas de schéma ; les autres sont limitées aux schémas inertes
    $strScheme = strtolower((string)parse_url($strUrl, PHP_URL_SCHEME));

    if ($strScheme !== '' && !in_array($strScheme, array('http', 'https', 'ftp', 'ftps', 'mailto'))) return '#';

    return ploopi\str::htmlentities($strUrl);
}

/**
 * Traitement des liens externes et ancres (href) par expression regulière
 *
 * @param array $arrMatches Tableau des correspondances
 * @return string lien modifié
 *
 * @see wiki_render
 */
function wiki_links($arrMatches)
{
    if (sizeof($arrMatches) == 3)
    {
        switch($arrMatches[1][0]) // On regarde le 1er caractère du lien
        {
            case '#': // cas particulier : ancre
                return '<span class="wiki_link_ext"><a title="Aller à l\'ancre &laquo; '.ploopi\str::htmlentities(strip_tags($arrMatches[2])).' &raquo;" href="'.wiki_safe_url($arrMatches[1]).'">'.$arrMatches[2].'</a><img src="./modules/wiki/img/ico_link_anchor.png" /></span>';
            break;

            default: // autres cas : liens externes
                return '<span class="wiki_link_ext"><a title="Ouvrir le lien externe &laquo; '.ploopi\str::htmlentities(strip_tags($arrMatches[1])).' &raquo;" href="'.wiki_safe_url($arrMatches[1]).'">'.$arrMatches[2].'</a><img src="./modules/wiki/img/ico_link_ext.png" /></span>';
            break;

        }
    }

    return '';
}

/**
 * Fonction de callback pour la création de liens sur les adresse email
 */

function wiki_make_links_cb($arrMatches)
{
    return stripslashes((strlen($arrMatches[4]) > 0 ? $arrMatches[1].'<a href="mailto:'.$arrMatches[3].'">'.$arrMatches[3].'</a>' : $arrMatches[1].$arrMatches[3]));
}

/**
 * Rend les liens simples et les adresses de courriel cliquables
 *
 * @param string $text le texte à traiter
 * @return string le texte modifié
 */
function wiki_make_links($strContent)
{
    // Liens
    $strContent = preg_replace('@(^|([^\'":!<>]\s*))([hf][tps]{2,4}:\/\/[^\s<>"\'()]{4,})@mi', '$2<a href="$3">$3</a>', $strContent);

    // Adresses email
    $strContent = preg_replace_callback ('/(^|([\s]))(([_A-Za-z0-9-]+)(\\.[_A-Za-z0-9-]+)*@([A-Za-z0-9-]+)(\\.[A-Za-z0-9-]+)*)/mi', 'wiki_make_links_cb', $strContent);

    return $strContent;
}

/**
 * Purifie le HTML produit par Textile.
 *
 * Textile produit du HTML à partir de son propre balisage : le résultat est purifié à son tour.
 *
 * La configuration diffère de celle de str::htmlpurifier() sur ce que Textile produit
 * légitimement : identifiants (ancres, notes de bas de page), numéro de départ des listes,
 * alignement des images, styles posés par {…}, hôtes internes comportant un souligné.
 *
 * @param string $strContent HTML produit par Textile
 * @return string HTML sûr
 *
 * @see wiki_render
 *
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */
function wiki_purify_output($strContent)
{
    static $objPurifier = null;

    if (is_null($objPurifier))
    {
        $strCachePath = _PLOOPI_PATHDATA._PLOOPI_SEP.'cache';
        if (!file_exists($strCachePath)) ploopi\fs::makedir($strCachePath);

        $objConfig = \HTMLPurifier_Config::createDefault();
        $objConfig->set('Cache.SerializerPath', $strCachePath);
        $objConfig->set('Core.EscapeNonASCIICharacters', true);
        $objConfig->set('Core.AllowHostnameUnderscore', true);
        $objConfig->set('HTML.Doctype', 'XHTML 1.0 Transitional');
        $objConfig->set('HTML.TidyLevel', 'none');
        $objConfig->set('Attr.EnableID', true);
        $objConfig->set('Attr.ID.HTML5', true);
        $objConfig->set('CSS.AllowTricky', true);
        $objConfig->set('CSS.Proprietary', true);

        $objPurifier = new \HTMLPurifier($objConfig);
    }

    $strContent = $objPurifier->purify($strContent);

    /**
     * Les traitements qui suivent remplacent [[…]] et {{{…}}} par du HTML :
     */
    return preg_replace_callback('/<[^>]+>/', function($arrMatches) {
        return str_replace(array('[[', ']]', '{{{'), array('&#91;&#91;', '&#93;&#93;', '&#123;&#123;&#123;'), $arrMatches[0]);
    }, $strContent);
}

/**
 * Rendu de la page via le moteur de rendu Textile
 *
 * @param string $strContent chaîne brute utilisant la syntaxe Wiki Textile
 * @return string contenu HTML
 *
 * @see wiki_internal_links
 * @see wiki_links
 */
function wiki_render($strContent, $cbInternalLinks = 'wiki_internal_links')
{
    /**
     * Le contenu d'une page est saisi sous le préfixe fck_, qui l'exempte du filtre
     * d'entrée (@see security::filtervar). Le moteur Textile, lui, laisse passer le HTML
     * brut : la page est donc purifiée pour tous ses lecteurs, frontoffice compris.
     *
     * Première purification, sur la source : le balisage Textile est du texte et la
     * traverse sans changement. Elle couvre ainsi les pages déjà enregistrées. La seconde
     * porte sur le HTML que Textile produit (@see wiki_purify_output).
     *
     * @see str::htmlpurifier
     */
    $strContent = ploopi\str::htmlpurifier($strContent);

    $objTextile = new \Netcarver\Textile\Parser();

    // Pré-traitement du formatage de code
    // Extraction des zones à formater
    preg_match_all('@(<code[^>]*class="([a-z0-9]*)"[^>]*>(.*?)</code>)@si', $strContent, $arrMatches);

    $arrSearch = array();
    $arrReplace = array();
    $arrHighlight = array();

    foreach($arrMatches[0] as $intKey => $strRaw)
    {
        $arrSearch[] = $strRaw;
        $arrReplace[] = '{{{highlight'.sizeof($arrReplace).'}}}';
        $arrHighlight[] = wiki_highlight($arrMatches[3][$intKey], $arrMatches[2][$intKey]);
    }

    $strContent = wiki_make_links(str_replace($arrSearch, $arrReplace, $strContent));
    //$strContent = str_replace($arrSearch, $arrReplace, $strContent);

    // Renderer textile
    $strTextile = mb_convert_encoding($objTextile->parse(mb_convert_encoding($strContent, 'UTF-8', 'ISO-8859-1')), 'ISO-8859-1', 'UTF-8');

    // Avant les liens et la coloration, que le module produit lui-même
    $strTextile = wiki_purify_output($strTextile);

    // Traitement des liens externes
    $strTextile = preg_replace_callback ('/<a[^>]*href="(.*)"[^>]*>(.*)<\/a>/i', 'wiki_links', $strTextile);
    // Traitement des liens internes
    $strTextile = preg_replace_callback ('/\[\[(.*)\]\]/i', $cbInternalLinks, $strTextile);

    // Post-traitement du formatage de code
    $strTextile = str_replace($arrReplace, $arrHighlight, $strTextile);

    return $strTextile;
}


/**
 * Génère la mise en forme du code source inséré
 * @param string $strContent contenu à mettre en forme
 * @param string $strFormat formattage à utiliser (php, c, java, etc...)
 */
function wiki_highlight($strContent, $strFormat = 'php')
{
    $arrAllowedFormats = array('cpp', 'css', 'diff', 'html', 'java', 'sql', 'ruby', 'php', 'xml', 'sh');

    $strLines = implode('<br />', range(1, count(explode("\n", $strContent))));

    /*
    if (in_array($strFormat, $arrAllowedFormats))
    {
        require_once 'Text/Highlighter.php';
        require_once 'Text/Highlighter/Renderer/Html.php';
        $objHL = Text_Highlighter::factory($strFormat);
        $objHL->setRenderer(new Text_Highlighter_Renderer_Html());
        $strContent = $objHL->highlight($strContent);
    }
    else $strContent = '<pre>'.ploopi\str::nl2br(ploopi\str::htmlentities($strContent)).'</pre>';
    */

    $strContent = ploopi\str::htmlentities($strContent, null, null, false);

    return "<div class=\"hl-content\"><table><tr><td class=\"hl-num\">\n$strLines\n</td><td class=\"hl-src\"><pre><code class=\"{$strFormat}\">{$strContent}</code></pre></td></tr></table></div>";
}


/**
 * Retourne un tableau contenant les règles de réécriture proposées par le module WIKI
 *
 * @return array tableau contenant les règles de réécriture
 */
function wiki_getrewriterules()
{

//     if ($booRewriteRuleFound = (preg_match('/wiki\/(.*)-(h([0-9]*)){0,1}(a([0-9]*)){0,1}\/(.*)\.html/', $arrParsedURI['path'], $arrMatches) == 1))

    return array(
        'patterns' => array(
            '/index.php\?headingid=([0-9]*)&articleid=([0-9]*)&wikipageid=(.*)/'
        ),
        'replacements' => array(
            'wiki/<FOLDERS><TITLE>-h$1a$2/$3.<EXT>',
        )
    );
}

/**
 * Génére une URL de page pour le frontoffice
 * en fonction du contexte courant (rubriques, page, ...)
 */
function wiki_generatefronturl($strPageId, $intHeadingId, $intArticleId, $strArticleTitle, $arrParents) { return ploopi\str::urlrewrite("index.php?headingid={$intHeadingId}&articleid={$intArticleId}&wikipageid=".ploopi\str::rawurlencode($strPageId), wiki_getrewriterules(), $strArticleTitle, $arrParents); }


/**
 * Recherche dans l'objet
 * Retourne les occurences
 */
function wiki_object_search($strQueryString, $rowObject)
{
    return $arrRelevance = ploopi\search_index::search($strQueryString, _WIKI_OBJECT_PAGE, null, $rowObject['id_module']);
}

/**
 * Résultat de recherche dans l'objet
 * Met à jour le template
 */
function wiki_object_searchresult($template_body, $rowResult, $objArticle, $arrHeadings)
{
    include_once './modules/wiki/classes/class_wiki_page.php';

    $objWikiPage = new wiki_page();
    if (!$objWikiPage->open($rowResult['id_record'], $rowResult['id_module'])) return false;

    $arrParents = array();
    if (isset($arrHeadings['list'][$objArticle->fields['id_heading']])) foreach(explode(';', $arrHeadings['list'][$objArticle->fields['id_heading']]['parents']) as $hid_parent) if (isset($arrHeadings['list'][$hid_parent])) $arrParents[] = $arrHeadings['list'][$hid_parent]['label'];

    $link = wiki_generatefronturl($rowResult['id_record'], $objArticle->fields['id_heading'], $objArticle->fields['id'], $objArticle->fields['metatitle'], $arrParents);

    $template_body->assign_block_vars('switch_search.result',
        array(
            'RELEVANCE' => sprintf("%.02f", $rowResult['relevance']),
            'TITLE' => ploopi\str::htmlentities($rowResult['id_record']),
            'TITLE_RAW' => $rowResult['id_record'],
            'AUTHOR' => ploopi\str::htmlentities($objArticle->fields['author']),
            'AUTHOR_RAW' => $objArticle->fields['author'],
            'EXTRACT' => '',
            'METATITLE' => ploopi\str::htmlentities($rowResult['id_record']),
            'METATITLE_RAW' => $rowResult['id_record'],
            'METAKEYWORDS' => ploopi\str::htmlentities($objArticle->fields['metakeywords']),
            'METAKEYWORDS_RAW' => $objArticle->fields['metakeywords'],
            'METADESCRIPTION' => ploopi\str::htmlentities($objArticle->fields['metadescription']),
            'METADESCRIPTION_RAW' => $objArticle->fields['metadescription'],
            'DATE' => ($objArticle->fields['timestp']!='') ? current(ploopi\date::timestamp2local($objArticle->fields['timestp'])) : '',
            'SIZE' => sprintf("%.02f", strlen($objWikiPage->fields['content'])/1024),
            'LINK' => $link,
            'SHORT_LINK' => ploopi\str::cut($link, 50, 'middle')
        )
    );

    return true;
}

/**
 * Écrans prêts pour la Content-Security-Policy stricte (ploopi\csp::moduleready)
 */
define('_WIKI_CSP', true);

/**
 * Le module n'écrit en session que par l'API du socle (ploopi\session::set() / del() /
 * setvar()) : ses écrans et ses opérations s'exécutent sans tenir le verrou de session
 * (ploopi\session::moduleready, cf. doc/developpement.md)
 */
define('_WIKI_SESSION', true);
