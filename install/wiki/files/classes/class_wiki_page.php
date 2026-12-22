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
 * Gestion des pages
 *
 * @package wiki
 * @subpackage page
 * @copyright Ovensia
 * @author Ovensia
 * @version  $Revision$
 * @modifiedby $LastChangedBy$
 * @lastmodified $Date$
 */

/**
 * Inclusion de la classe wiki_page_history
 */
include_once './modules/wiki/classes/class_wiki_page_history.php';

/**
 * Classe d'accès à la table 'ploopi_mod_wiki_page'
 *
 * @package wiki
 * @subpackage page
 * @author Ovensia
 * @copyright Ovensia
 */

class wiki_page extends ploopi\data_object
{
    protected $strEventPrefix = 'wiki.page';
    protected $arrEventFields = array('id', 'content', 'tags', 'locked', 'revision');


    private $objPageHistory;

    /**
     * Constructeur de la classe
     *
     * @return wiki_page
     */

    public function __construct()
    {
        parent::__construct(
            'ploopi_mod_wiki_page',
            'id',
            'id_module'
        );

        $this->objPageHistory = null;
    }

    /**
     * Ouvre une page
     *
     * @param string $strIdPage identifiant de la page
     * @param int $intIdModule identifiant du module (optionnel, par défaut le module courant)
     *
     * @return boolean true si la page existe
     */
    public function open(...$args)
    {
        $strIdPage = $args[0];
        $intIdModule = isset($args[1]) ? $args[1] : null;

        if (!parent::open($strIdPage, is_null($intIdModule) ? $_SESSION['ploopi']['moduleid'] : $intIdModule))
        {
            parent::init_description();
            $this->fields['content'] = "h1. {$strIdPage}";
            return false;
        }
        else
        {
            $this->objPageHistory = new wiki_page_history();
            $this->objPageHistory->fields['content'] = $this->fields['content'];
            $this->objPageHistory->fields['id_page'] = $this->fields['id'];
            $this->objPageHistory->fields['revision'] = $this->fields['revision'];
            $this->objPageHistory->fields['ts_modified'] = $this->fields['ts_modified'];
            $this->objPageHistory->fields['id_user'] = $this->fields['id_user'];
            $this->objPageHistory->fields['id_workspace'] = $this->fields['id_workspace'];
            $this->objPageHistory->fields['id_module'] = $this->fields['id_module'];
        }

        return true;
    }

    /**
     * Enregistre la page et l'historique de modification
     */
    public function save()
    {
        if (!ploopi\events::enabled()) return $this->save_page();
        return ploopi\db::get()->transaction(function () { return $this->save_page(); });
    }

    private function save_page()
    {
        if ($this->isnew())
        {
            $this->fields['ts_created'] = ploopi\date::createtimestamp();
            $this->fields['ts_modified'] = $this->fields['ts_created'];
            if (empty($this->fields['id_module'])) parent::setuwm();
            // L'historique d'une page supprimée sous ce nom est conservé : la numérotation le prolonge
            $this->fields['revision'] = $this->last_revision($this->fields['id']) + 1;
        }
        else
        {
            if (!is_null($this->objPageHistory)) $this->objPageHistory->save();

            $this->fields['ts_modified'] = ploopi\date::createtimestamp();
            $this->fields['revision']++;
            parent::setuwm();
        }

        $this->index();

        return parent::save();
    }

    /**
     * Redirige les liens de cette page vers une autre page qui a été renommée. Une page qui
     * ne contient aucun lien vers la page renommée n'est pas modifiée.
     *
     * @param string $strOldId ancien id de la page renommée
     * @param string $strNewId nouvel id de la page renommée
     *
     * @return boolean true si la page a pu être enregistrée
     */
    public function redirectLinks($strOldId, $strNewId)
    {
        if (!ploopi\events::enabled()) return $this->redirect_links($strOldId, $strNewId);
        return ploopi\db::get()->transaction(function () use ($strOldId, $strNewId) { return $this->redirect_links($strOldId, $strNewId); });
    }

    private function redirect_links($strOldId, $strNewId)
    {
        $strContent = self::replace_links($this->fields['content'], $strOldId, $strNewId);
        if ($strContent === $this->fields['content']) return true;

        $this->fields['content'] = $strContent;
        $this->index();
        return parent::save();
    }

    /**
     * Remplace les liens internes [[ancien]] par [[nouveau]] dans un contenu. Le lien est lu
     * comme au rendu (@see wiki_internal_links) : le contenu enregistré porte des entités.
     */
    private static function replace_links($strContent, $strOldId, $strNewId)
    {
        $strOldId = mb_strtolower(ploopi\str::iso8859_clean($strOldId));
        $strLink = '[['.ploopi\str::htmlentities($strNewId).']]';

        return preg_replace_callback('/\[\[(.*?)\]\]/', function ($arrMatches) use ($strOldId, $strLink) {
            $strId = ploopi\str::iso8859_clean(ploopi\str::html_entity_decode(strip_tags($arrMatches[1])));
            return mb_strtolower($strId) === $strOldId ? $strLink : $arrMatches[0];
        }, $strContent);
    }

    /**
     * Retourne le dernier numéro de révision historisé sous un nom de page, 0 s'il n'y en a pas
     */
    private function last_revision($strIdPage)
    {
        $db = ploopi\db::get();

        $db->query("
            SELECT  MAX(revision) as revision
            FROM    ploopi_mod_wiki_page_history
            WHERE   id_page = '".$db->addslashes($strIdPage)."'
            AND     id_module = ".(int)$this->fields['id_module']
        );
        $row = $db->fetchrow();

        return empty($row['revision']) ? 0 : (int)$row['revision'];
    }

    /**
     * Ouvre une révision de la page, si l'utilisateur courant peut la lire.
     *
     * L'historique d'une page supprimée est conservé. Il n'est lisible que par qui peut
     * supprimer une page ; il en va de même, si une page est recréée sous ce nom, des
     * révisions antérieures à sa création.
     *
     * @param string $strIdPage identifiant de la page (la page peut ne plus exister)
     * @param int $intRevision numéro de révision
     *
     * @return wiki_page_history|false
     */
    public function openRevision($strIdPage, $intRevision)
    {
        $objRevision = new wiki_page_history();
        if (!$objRevision->open($strIdPage, $intRevision)) return false;

        if (ploopi\acl::isactionallowed(_WIKI_ACTION_PAGE_DELETE)) return $objRevision;

        return !$this->isnew() && $objRevision->fields['ts_modified'] >= $this->fields['ts_created'] && $objRevision->fields['revision'] >= $this->first_revision() ? $objRevision : false;
    }

    /**
     * Retourne le numéro de la première révision de cette page-ci. Les révisions antérieures sont celles d'une
     * page supprimée qui portait ce nom : la page les a rejointes par renommage, et sa date de création, plus
     * ancienne que les leurs, ne suffit pas à les écarter.
     *
     * La première révision d'une page est datée de sa création ; 0 si elle n'est pas dans l'historique.
     */
    private function first_revision()
    {
        $db = ploopi\db::get();

        $db->query("
            SELECT  MIN(revision) as revision
            FROM    ploopi_mod_wiki_page_history
            WHERE   id_page = '".$db->addslashes($this->fields['id'])."'
            AND     id_module = ".(int)$this->fields['id_module']."
            AND     ts_modified = ".(int)$this->fields['ts_created']
        );
        $row = $db->fetchrow();

        return empty($row['revision']) ? 0 : (int)$row['revision'];
    }

    /**
     * Vérouille la page et l'enregistre sans mettre à jour l'historique des modifications
     *
     * @param $booLock boolean true si la page doit être vérouillée
     *
     * @return boolean true si la page a pu être enregistrée
     */
    public function lock($booLock = true)
    {
        $this->fields['locked'] = $booLock;
        return parent::save();
    }

    /**
     * Retourne l'historique des modification de la page dans un tableau, limité aux
     * révisions que l'utilisateur courant peut lire (@see openRevision)
     *
     * @return array tableau contenant l'historique des modifications
     */
    public function getHistory()
    {
        if ($this->isnew()) return array();

        $db = ploopi\db::get();

        $strCreated = ploopi\acl::isactionallowed(_WIKI_ACTION_PAGE_DELETE) ? '' : 'AND ph.ts_modified >= '.(int)$this->fields['ts_created'].' AND ph.revision >= '.$this->first_revision();

        $db->query("
            SELECT      ph.*, u.lastname, u.firstname, u.login
            FROM        ploopi_mod_wiki_page_history ph
            LEFT JOIN   ploopi_user u ON u.id = ph.id_user
            WHERE       ph.id_page = '".$db->addslashes($this->fields['id'])."'
            AND         ph.id_module = {$this->fields['id_module']}
            {$strCreated}
            ORDER BY    ph.revision DESC
        ");

        return $db->getarray();
    }

    /**
     * Renomme une page, redirige éventuellement les liens depuis d'autres pages vers cette page
     *
     * @param string $strNewId nouvel identifiant de la page
     * @param boolean $booRedirectLinks true si les liens vers cette page doivent être redirigés
     *
     * @return boolean true si la page a pu être enregistrée
     */
    public function rename($strNewId, $booRedirectLinks)
    {
        if (!ploopi\events::enabled()) return $this->rename_page($strNewId, $booRedirectLinks);
        return ploopi\db::get()->transaction(function () use ($strNewId, $booRedirectLinks) { return $this->rename_page($strNewId, $booRedirectLinks); });
    }

    private function rename_page($strNewId, $booRedirectLinks)
    {
        $db = ploopi\db::get();

        $strOldId = $this->fields['id'];

        $this->remove_index();

        // Renommer l'historique, à la suite de celui d'une page supprimée qui portait le nouveau nom
        $intShift = $this->last_revision($strNewId);
        $this->fields['revision'] += $intShift;
        $this->objPageHistory->fields['revision'] = $this->fields['revision'];
        $db->query("UPDATE ploopi_mod_wiki_page_history SET id_page = '".$db->addslashes($strNewId)."', revision = revision + {$intShift} WHERE id_page = '".$db->addslashes($this->fields['id'])."' AND id_module = {$this->fields['id_module']}");

        // Renommer les liens vers le nouvel ID, dans cette page et dans les autres pages non verrouillées du module
        if ($booRedirectLinks)
        {
            $this->fields['content'] = self::replace_links($this->fields['content'], $strOldId, $strNewId);

            $rs = $db->query("SELECT id FROM ploopi_mod_wiki_page WHERE id_module = {$this->fields['id_module']} AND id != '".$db->addslashes($strOldId)."' AND locked = 0");
            while ($row = $db->fetchrow($rs))
            {
                $objWikiPage = new wiki_page();
                if ($objWikiPage->open($row['id'], $this->fields['id_module'])) $objWikiPage->redirectLinks($strOldId, $strNewId);
            }
        }

        // Renommer la page
        $this->objPageHistory->fields['id_page'] = $this->fields['id'] = $strNewId;

        return $this->save();
    }


    public function remove_index()
    {
        ploopi\search_index::remove(_WIKI_OBJECT_PAGE, $this->fields['id'], $this->fields['id_module']);
    }

    /**
     * Ajoute la page à l'index de recherche
     */
    public function index()
    {
        $this->remove_index();
        ploopi\search_index::add(_WIKI_OBJECT_PAGE, $this->fields['id'], $this->fields['id'], strip_tags(ploopi\str::html_entity_decode(wiki_render($this->fields['content']))), $this->fields['id'], true, $this->fields['ts_created'], $this->fields['ts_modified']);
    }
}
