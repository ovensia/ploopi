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
 * Gestion des utilisateurs (table ploopi_user)
 *
 * @package ploopi
 * @subpackage user
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

class user extends data_object
{
    /**
     * Empreinte factice, au même coût que les vraies : vérifiée pour un identifiant
     * inconnu, elle égalise la durée d'une connexion refusée.
     */
    const DUMMY_HASH = '$2y$12$884uenfF3VmhQ7iydkgQG.ajZ/yDjSkUENZi7MAPYFrYy4HCNLjFC';

    /**
     * Coût de bcrypt (12 : recommandation courante, défaut de PHP 8.4)
     */
    const BCRYPT_COST = 12;

    protected $strEventPrefix = 'user';
    protected $arrEventFields = array('login', 'firstname', 'lastname', 'email', 'disabled');

    /**
     * Sauvegarde du précédent mot de passe pour détection de modification
     *
     * @var string
     */

    private $_strPreviousPassword = '';

    /**
     * Constructeur de la classe
     */

    public function __construct()
    {
        parent::__construct('ploopi_user');
        $this->fields['date_creation'] = date::createtimestamp();
    }

    /**
     * Ouverture utilisateur
     * @param int $id identifiant de l'utilisateur
     * @return boolean true si l'utilisateur existe
     */

    public function open(...$args) {

        $booOpened = parent::open($args);

        if ($booOpened) $this->_strPreviousPassword = $this->fields['password'];

        return $booOpened;
    }

    /**
     * Enregistrement utilisateur
     * @return int identifiant de l'utilisateur
     */

    public function save() {

        if ($this->isnew()) {
            $this->fields['login'] = trim($this->fields['login']);
        }

        // Couleur écrite dans les styles des écrans (planning, profil) : un code ou un nom de couleur, rien d'autre
        if (isset($this->fields['color']) && !preg_match('/^(#?[0-9a-f]{3,8}|[a-z]{3,30})\z/i', (string) $this->fields['color'])) $this->fields['color'] = '';

        // Modification de mot de passe ?
        if ($this->_strPreviousPassword != $this->fields['password']) {
            $this->fields['password_last_update'] = date::createtimestamp();
            // Changé dans sa propre session : celle-ci reste ouverte, les autres se ferment
            if (!$this->isnew() && isset($_SESSION['ploopi']['userid']) && $this->fields['id'] == $_SESSION['ploopi']['userid']) session::set(array('ploopi', 'login_ts'), $this->fields['password_last_update']);
        }

        return parent::save();
    }

    /**
     * Supprime l'utilisateur et les données associées : validation, param, share, annotation, subscription, etc..
     */

    public function delete()
    {
        if (!events::enabled()) return $this->delete_user();
        return db::get()->transaction(function () { return $this->delete_user(); });
    }

    private function delete_user()
    {
        $db = db::get();

        $db->query("DELETE FROM ploopi_validation WHERE type_validation = 'user' AND id_validation = {$this->fields['id']}");
        $db->query("DELETE FROM ploopi_share WHERE type_share = 'user' AND id_share = {$this->fields['id']}");
        $db->query("DELETE FROM ploopi_tag WHERE id_user = {$this->fields['id']}");
        $db->query("DELETE FROM ploopi_annotation WHERE id_user = {$this->fields['id']}");
        $db->query("DELETE FROM ploopi_param_user WHERE id_user = {$this->fields['id']}");
        $db->query("DELETE FROM ploopi_workspace_user_role WHERE id_user = {$this->fields['id']}");
        $db->query("DELETE FROM ploopi_group_user WHERE id_user = {$this->fields['id']}");
        $db->query("DELETE FROM ploopi_subscription WHERE id_user = {$this->fields['id']}");

        $select = "SELECT * FROM ploopi_workspace_user WHERE id_user = {$this->fields['id']}";
        $rs = $db->query($select);
        while($fields = $db->fetchrow($rs))
        {
            $workspace_user = new workspace_user();
            $workspace_user->open($fields['id_workspace'], $fields['id_user']);
            $workspace_user->delete();
        }

        $this->deletephoto();

        parent::delete();
    }

    /**
     * Supprime la photo associée à l'utilisateur
     */
    public function deletephoto()
    {
        $strPhotoPath = $this->getphotopath();

        if (file_exists($strPhotoPath)) unlink($strPhotoPath);
    }

    /**
     * Retourne un tableau contenant les espaces auxquels l'utilisateur est (plus ou moins directement) rattaché
     *
     * @param boolean $lite true si la fonction ne doit renvoyer que le nom des espaces
     * @return array tableau d'espaces
     */

    public function getworkspaces($lite = false)
    {
        /**
         * 1. Récupére les groupes auxquels l'utilisateur est rattaché.
         * 2. A partir des groupes, récupère les espaces auxquels les groupes sont rattachés directement ou pas (on regarde les parents).
         * 3. Récupère les espaces auxquels l'utilisateur est directement rattaché.
         */

        $db = db::get();

        $workspaces = array();

        // on récupère l'ensemble des groupes d'utilisateurs et leurs parents
        $groups = $this->getgroups();

        if (sizeof($groups))
        {
            $parents = array();

            foreach($groups as $org)
            {
                $parents = array_merge($parents, system::parentids($org['parents']));
                $parents[] = (int) $org['id'];
            }

            $parents = array_unique($parents);

            $groups = implode("','", $parents);

            $select =   "
                        SELECT      w.*,
                                    wg.id_group,
                                    wg.adminlevel

                        FROM        ploopi_workspace w

                        INNER JOIN  ploopi_workspace_group wg ON wg.id_workspace = w.id

                        WHERE       wg.id_group IN ('{$groups}')
                        ";

            $result = $db->query($select);

            while ($fields = $db->fetchrow($result))
            {
                if ($lite) $workspaces[$fields['id']] = $fields['label'];
                else
                {
                    if (empty($workspaces[$fields['id']])) $workspaces[$fields['id']] = $fields;
                    else $workspaces[$fields['id']]['adminlevel'] = max($workspaces[$fields['id']]['adminlevel'], $fields['adminlevel']);

                    $workspaces[$fields['id']]['groups'][] = $fields['id_group'];
                }

            }
        }

        $select =   "
                    SELECT      w.*,
                                wu.adminlevel

                    FROM        ploopi_workspace w

                    INNER JOIN  ploopi_workspace_user wu ON wu.id_workspace = w.id

                    WHERE       wu.id_user = {$this->fields['id']}

                    ORDER BY    w.depth, id
                    ";

        $result = $db->query($select);

        while ($fields = $db->fetchrow($result))
        {
            if ($lite) $workspaces[$fields['id']] = $fields['label'];
            else
            {
                if (empty($workspaces[$fields['id']])) $workspaces[$fields['id']] = $fields;
                else $workspaces[$fields['id']]['adminlevel'] = max($workspaces[$fields['id']]['adminlevel'], $fields['adminlevel']);
            }
        }

        return $workspaces;
    }

    /**
     * Retourne un tableau contenant les groupes auxquels l'utilisateur est rattaché
     *
     * @param boolean $lite true si la fonction ne doit renvoyer que le nom des groupes
     * @return array tableau de groupes
     */

    public function getgroups($lite = false)
    {
        $db = db::get();

        module::init('system', false, false, false);

        $select =   "
            SELECT      g.*
            FROM        ploopi_group g
            INNER JOIN  ploopi_group_user gu ON gu.id_group = g.id
            WHERE       gu.id_user = {$this->fields['id']}
            ORDER BY    g.depth ASC
        ";

        $result = $db->query($select);

        $groups = array();
        while ($fields = $db->fetchrow($result))
        {
            // group 0 = virtual group SYSTEM
            if ($fields['id'] == _SYSTEM_SYSTEMADMIN) $fields['label'] = _SYSTEM_LABEL_SYSTEM;

            if ($lite) $groups[$fields['id']] = $fields['label'];
            else $groups[$fields['id']] = $fields;
        }

        return $groups;
    }

    /**
     * Attache l'utilisateur à un groupe
     *
     * @param int $groupid identifiant du groupe
     */

    public function attachtogroup($groupid)
    {
        $db = db::get();

        $group_user = new group_user();
        $group_user->fields['id_user'] = $this->fields['id'];
        $group_user->fields['id_group'] = $groupid;
        $group_user->save();
    }

    /**
     * Attache l'utilisateur à un espace de travail
     *
     * @param unknown_type $workspaceid
     */

    public function attachtoworkspace($workspaceid)
    {
        $db = db::get();

        $workspace_user = new workspace_user();
        $workspace_user->fields['id_user'] = $this->fields['id'];
        $workspace_user->fields['id_workspace'] = $workspaceid;
        $workspace_user->save();

        // search for modules
        $select =   "
                    SELECT  m.id, m.label, mt.label as moduletype
                    FROM    ploopi_module_workspace mg,
                            ploopi_module m,
                            ploopi_module_type mt
                    WHERE   mg.id_workspace = {$workspaceid}
                    AND     mg.id_module = m.id
                    AND     m.id_module_type = mt.id
                    ";

        $db->query($select);
        while ($fields = $db->fetchrow())
        {
            $admin_userid = $this->fields['id'];
            $admin_workspaceid = $workspaceid;
            $admin_moduleid = $fields['id'];

            echo "<br /><strong>« ".str::htmlentities($fields['label'])." »</strong> (".str::htmlentities($fields['moduletype']).")<br />";
            if (file_exists("./modules/{$fields['moduletype']}/include/admin_user_create.php")) include "./modules/{$fields['moduletype']}/include/admin_user_create.php";
        }

    }

    /**
     * Retourne un tableau des actions autorisées pour cet utilisateur.
     * $actions[id_workspace][id_module][$fields['id_action']]
     *
     * @param array $arrActions tableau d'actions déjà existant (optionnel)
     * @param boolean $booWithGroups true si la méthode doit renvoyer les actions des groupes de l'utilisateurs (optionnel, false par défaut)
     * @return array tableau des actions
     */

    public function getactions($arrActions = null, $booWithGroups = false)
    {
        $db = db::get();

        $result = $db->query("
            SELECT      ploopi_workspace_user_role.id_workspace,
                        ploopi_role_action.id_action,
                        ploopi_role.id_module
            FROM        ploopi_role_action,
                        ploopi_role,
                        ploopi_workspace_user_role
            WHERE       ploopi_workspace_user_role.id_role = ploopi_role.id
            AND         ploopi_role.id = ploopi_role_action.id_role
            AND         ploopi_workspace_user_role.id_user = {$this->fields['id']}
            AND         EXISTS (
                            SELECT  1
                            FROM    ploopi_workspace_user
                            WHERE   ploopi_workspace_user.id_user = ploopi_workspace_user_role.id_user
                            AND     ploopi_workspace_user.id_workspace = ploopi_workspace_user_role.id_workspace
                        )
        ");

        while ($fields = $db->fetchrow($result)) $arrActions[$fields['id_workspace']][$fields['id_module']][$fields['id_action']] = true;

        if ($booWithGroups)
        {
            foreach ($this->getgroups() as $arrGroup)
            {
                $objGroup = new group();
                if ($objGroup->open($arrGroup['id']))
                {
                    $arrActions = $objGroup->getactions($arrActions);
                }
            }
        }

        return $arrActions;
    }

    /**
     * Retourne un tableau contenant les utilisateurs "visibles" par l'utilisateur
     *
     * @return tableau d'utilisateurs
     */

    public function getusersgroup()
    {
        $db = db::get();
        $usrlist=array();
        // récupération de ts les espaces de travail
        $workspaces = array_keys($this->getworkspaces());

        // récupération de ceux qui sont attachés directement à ceuxci
         $select =  "
                    SELECT      ploopi_workspace_user.id_user
                    FROM        ploopi_workspace_user
                    WHERE       ploopi_workspace_user.id_workspace in (".implode(",",$workspaces).")";

        $result = $db->query($select);

        while ($fields = $db->fetchrow($result)) array_push($usrlist,$fields['id_user']);

        // récupération de ceux qui sont attachés par un groupe

        $select =   "
                    SELECT      distinct id_user
                    FROM        ploopi_group_user
                    INNER JOIN  ploopi_workspace_group
                    ON          ploopi_workspace_group.id_group=ploopi_group_user.id_group
                    AND     ploopi_workspace_group.id_workspace in (".implode(",",$workspaces).")";

        $result = $db->query($select);

        while ($fields = $db->fetchrow($result)) array_push($usrlist,$fields['id_user']);

        return($usrlist);
    }

    /**
     * Affecte un nouveau mot de passe à l'utilisateur
     *
     * @param string $strPassword mot de passe en clair
     */

    public function setpassword($strPassword)
    {
        $this->fields['password'] = self::generate_hash($strPassword, trim($this->fields['login']));
    }

    /**
     * Entrée de bcrypt pour un mot de passe : HMAC-SHA256 de l'identifiant et du mot de
     * passe, avec la clé secrète pour poivre, en base64 (44 caractères, sans octet nul).
     *
     * bcrypt ne lit que les 72 premiers octets de son entrée. L'ancienne entrée,
     * « clé/identifiant/mot de passe », dépassait vite cette limite : avec une clé de
     * 43 caractères, un identifiant de 27 caractères ne laissait plus aucun caractère du
     * mot de passe dans l'empreinte, et tout mot de passe était accepté.
     *
     * @param string $strPassword mot de passe en clair
     * @param string $strLogin identifiant de l'utilisateur
     * @param string $strKey clé secrète (défaut : _PLOOPI_SECRETKEY ; l'assistant d'installation passe la sienne)
     * @return string entrée de password_hash()
     */

    public static function bcrypt_input($strPassword, $strLogin, $strKey = null)
    {
        if (is_null($strKey)) $strKey = _PLOOPI_SECRETKEY;

        // Longueur de l'identifiant en tête : la concaténation reste sans ambiguïté
        return base64_encode(hash_hmac('sha256', strlen($strLogin).':'.$strLogin.'/'.$strPassword, $strKey, true));
    }

    /**
     * Vérifie une empreinte bcrypt de l'ancienne forme (« clé/identifiant/mot de passe »).
     *
     * Reconnue seulement si le mot de passe figure dans les 72 octets lus par bcrypt
     * en entier, ou pour 8 caractères au moins : au-delà, l'empreinte ne prouve rien.
     *
     * @param string $strPassword mot de passe en clair
     * @param string $strLogin identifiant de l'utilisateur
     * @param string $strHash empreinte enregistrée
     * @return boolean true si l'empreinte de l'ancienne forme correspond
     */

    private static function _bcrypt_legacy_verify($strPassword, $strLogin, $strHash)
    {
        $intUtiles = 72 - strlen(_PLOOPI_SECRETKEY."/{$strLogin}/");

        if ($intUtiles < min(8, strlen($strPassword)) || $intUtiles <= 0) return false;

        return password_verify(_PLOOPI_SECRETKEY."/{$strLogin}/{$strPassword}", $strHash);
    }

    /**
     * Indique si une empreinte, déjà vérifiée, doit être recalculée : empreinte bcrypt
     * de l'ancienne forme (voir self::bcrypt_input).
     *
     * @param string $strPassword mot de passe en clair, vérifié
     * @param string $strLogin identifiant de l'utilisateur
     * @param string $strHash empreinte enregistrée
     * @return boolean true si l'empreinte est à recalculer
     */

    public static function password_needs_rehash($strPassword, $strLogin, $strHash)
    {
        if (_PLOOPI_HASH_ALGO != 'bcrypt') return false;

        // Ancienne forme d'entrée, ou coût inférieur au coût courant
        return !password_verify(self::bcrypt_input($strPassword, $strLogin), (string)$strHash)
            || password_needs_rehash((string)$strHash, PASSWORD_BCRYPT, array('cost' => self::BCRYPT_COST));
    }

    /**
     * Génère le hash à partir du mot de passe en clair et du login de l'utilisateur
     *
     * @param string $strPassword mot de passe à "hasher"
     * @param string $strLogin login de l'utilisateur
     */

    public static function generate_hash($strPassword, $strLogin)
    {
        switch(_PLOOPI_HASH_ALGO) {
            case 'bcrypt':
                return password_hash(self::bcrypt_input($strPassword, $strLogin), PASSWORD_BCRYPT, array('cost' => self::BCRYPT_COST));
            break;

            default:
                return hash(_PLOOPI_HASH_ALGO, _PLOOPI_SECRETKEY."/{$strLogin}/".hash(_PLOOPI_HASH_ALGO, $strPassword));
            break;
        }
    }

    /**
     * Indique si une adresse de courriel est bien formée.
     * Même règle que le contrôle de saisie des formulaires (ploopi.validatefield, types
     * « email » et « emptyemail » de js/validation.js) : ce que l'écran accepte, le serveur
     * l'accepte, et inversement. Une chaîne vide n'est pas une adresse : à l'appelant de
     * décider si le champ est obligatoire.
     *
     * @param string $strEmail adresse à vérifier
     * @return boolean true si l'adresse est bien formée
     */
    public static function isvalidemail($strEmail)
    {
        return is_string($strEmail) && preg_match('/^[a-zA-Z0-9]{1}([a-zA-Z0-9._-])+@[a-zA-Z0-9]{1}([a-zA-Z0-9.-])+\.[a-zA-Z]{2,64}$/D', $strEmail) === 1;
    }

    /**
     * Contrôle le mot de passe utilisateur
     *
     * @param string $strPassword mot de passe à vérifier
     * @param string $strLogin login de l'utilisateur
     * @param string $strHash hash du mot de passe
     * @param boolean $booUseOldAlgo utilise l'algo précédent (en cas de migration)
     */
    public static function password_verify($strPassword, $strLogin, $strHash, $booUseOldAlgo = false)
    {
        $booRes = false;

        if ($booUseOldAlgo && !empty(_PLOOPI_HASH_ALGO_PREVIOUS)) {

            switch(_PLOOPI_HASH_ALGO_PREVIOUS) {
                case 'bcrypt':
                    if (strpos(substr($strHash, 7), '$') !== false) return false;
                    $booRes = password_verify(self::bcrypt_input($strPassword, $strLogin), $strHash) || self::_bcrypt_legacy_verify($strPassword, $strLogin, $strHash);
                break;

                default:
                    // hash_equals : la comparaison de deux empreintes ne doit pas dépendre du temps
                    $booRes = hash_equals((string)$strHash, hash(_PLOOPI_HASH_ALGO_PREVIOUS, _PLOOPI_SECRETKEY."/{$strLogin}/".hash(_PLOOPI_HASH_ALGO_PREVIOUS, $strPassword)));
                break;
            }

            return $booRes;
        }

        switch(_PLOOPI_HASH_ALGO) {
            case 'bcrypt':
                if (strpos(substr($strHash, 7), '$') !== false) return false;
                $booRes = password_verify(self::bcrypt_input($strPassword, $strLogin), $strHash) || self::_bcrypt_legacy_verify($strPassword, $strLogin, $strHash);
            break;

            default:
                // hash_equals : la comparaison de deux empreintes ne doit pas dépendre du temps
                $booRes = hash_equals((string)$strHash, hash(_PLOOPI_HASH_ALGO, _PLOOPI_SECRETKEY."/{$strLogin}/".hash(_PLOOPI_HASH_ALGO, $strPassword)));
            break;
        }

        return $booRes;
    }

    /**
     * Retourne le chemin vers la photo de l'utilisateur
     *
     * @return string chemin vers la photo de l'utilisateur
     */

    public function getphotopath()
    {
        return _PLOOPI_PATHDATA._PLOOPI_SEP.'system'._PLOOPI_SEP.$this->fields['id'].'.png';
    }
}
