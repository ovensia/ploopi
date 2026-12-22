<?php
/*
    Copyright (c) 2007-2026 Ovensia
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
 * Façade d'authentification.
 *
 * Ploopi sait s'authentifier de trois manières, choisies à l'installation par
 * la constante _PLOOPI_AUTH_MODE :
 *
 * - 'local' : identifiant et mot de passe gérés par Ploopi (comportement
 *   historique, inchangé et mode par défaut) ;
 * - 'oidc'  : fédération d'identités OpenID Connect, l'application joue le rôle
 *   de "Relying Party" auprès d'un ou plusieurs portails SSO ;
 * - 'proxy' : raccordement derrière un Reverse Proxy SSO, qui transmet
 *   l'identité de l'utilisateur dans des entêtes HTTP.
 *
 * Dans les deux modes fédérés, Ploopi ne gère plus l'authentification mais
 * conserve l'intégralité de la gestion des comptes, des espaces, des rôles et
 * des droits. L'appariement entre l'identité portée par le SSO et le compte
 * Ploopi se fait sur le champ ploopi_user.sso_uid (matricule de l'utilisateur chez le fournisseur d'identité).
 *
 * @package ploopi
 * @subpackage auth
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

class auth
{
    /**
     * Renvoie le mode d'authentification du site.
     *
     * L'absence de la constante vaut mode local : une installation antérieure à
     * l'introduction du SSO conserve ainsi exactement son comportement.
     *
     * Une valeur inconnue (faute de frappe dans config.php) ne rouvre pas le mode
     * local, ce qui rendrait silencieusement valides des mots de passe d'un site que
     * l'on croit fédéré : elle vaut 'invalid', mode dans lequel personne ne
     * s'authentifie, et elle est journalisée. Une valeur vide (constante laissée vide à la
     * main) vaut 'local', comme pour l'assistant d'installation et une constante absente.
     *
     * @return string 'local', 'oidc', 'proxy' ou 'invalid'
     */
    public static function mode()
    {
        static $booSignale = false;

        if (!defined('_PLOOPI_AUTH_MODE')) return 'local';

        $strMode = is_string(_PLOOPI_AUTH_MODE) ? strtolower(trim(_PLOOPI_AUTH_MODE)) : '';

        if ($strMode === '') return 'local';

        if (in_array($strMode, array('local', 'oidc', 'proxy'), true)) return $strMode;

        if (!$booSignale) {
            $booSignale = true;
            error::syslog(LOG_ERR, 'SSO : valeur inconnue de _PLOOPI_AUTH_MODE (attendu : local, oidc ou proxy), toute authentification est refusée');
        }

        return 'invalid';
    }

    /**
     * Indique si le site délègue son authentification à un SSO
     *
     * @return bool
     */
    public static function issso() { return self::mode() != 'local'; }

    /**
     * Indique si l'authentification par identifiant et mot de passe est acceptée.
     * Utilisée pour fermer, côté serveur, tous les chemins résiduels de
     * connexion par mot de passe lorsque le site est raccordé à un SSO.
     *
     * @return bool
     */
    public static function ispasswordallowed() { return self::mode() == 'local'; }

    /**
     * Portails SSO auxquels un compte peut être lié (ploopi_user.sso_provider), clé => libellé.
     *
     * Le portail est celui par lequel l'utilisateur s'est authentifié : en mode OIDC, l'option
     * « portail » du fournisseur, à défaut sa clé dans _PLOOPI_AUTH_PROVIDERS
     * (@see auth_provider::getportail) ; en mode Reverse Proxy, il n'y en a qu'un, « proxy ». Le rattachement annoncé par le portail n'en fait pas partie : c'est un
     * attribut de la personne, qui peut changer.
     *
     * @return array
     */
    public static function ssoproviders()
    {
        switch(self::mode()) {
            case 'proxy':
                return array('proxy' => 'Reverse Proxy');

            case 'oidc':
                // Un portail par fournisseur d'identité : les entrées qui partagent un portail sont réunies
                $arrPortails = array();
                foreach(auth_provider::getall() as $objProvider) {
                    if ($objProvider) $arrPortails[$objProvider->getportail()][] = $objProvider->getlabel();
                }
                return array_map(function($arrLabels) { return implode(' / ', array_unique($arrLabels)); }, $arrPortails);
        }

        return array();
    }

    /**
     * Clé d'appariement du portail qui vient d'authentifier l'utilisateur.
     *
     * @param string $strProvider fournisseur OIDC (ignoré en mode Reverse Proxy)
     * @return string
     */
    public static function ssoproviderkey($strProvider)
    {
        if (self::mode() == 'proxy') return 'proxy';

        $objProvider = auth_provider::get((string) $strProvider);

        return $objProvider ? $objProvider->getportail() : mb_substr((string) $strProvider, 0, 64);
    }

    /**
     * Portail auquel lier d'office un compte : le seul déclaré, ou aucun s'il y en a plusieurs.
     *
     * Avec un seul portail, un compte créé ou importé sans portail lui est lié aussitôt : il
     * ne reste pas ouvert au premier portail venu le jour où un second est déclaré.
     *
     * @return string clé du portail, '' si aucun ou plusieurs
     */
    public static function ssodefaultportal()
    {
        $arrPortails = self::ssoproviders();

        return count($arrPortails) == 1 ? (string) key($arrPortails) : '';
    }

    /**
     * Indique si la colonne ploopi_user.sso_provider existe (base migrée en 2.3.1).
     *
     * @return bool
     */
    public static function ssoprovidercolumn()
    {
        static $booColonne = null;

        if (is_null($booColonne)) {
            $db = db::get();
            $rs = $db->query("SHOW COLUMNS FROM ploopi_user LIKE 'sso_provider'");
            $booColonne = $rs && $db->numrows($rs) > 0;
        }

        return $booColonne;
    }

    /**
     * Retient, parmi les comptes candidats, celui qu'une identité SSO désigne.
     *
     * La clé d'appariement est le couple (portail, identifiant) :
     * - l'identifiant est comparé exactement : la collation de ploopi_user (utf8_general_ci,
     *   PAD SPACE) confond casse, accents et espaces finaux, que le portail distingue ; les
     *   espaces qui entourent la valeur enregistrée (saisie, import) ne comptent pas ;
     * - un compte lié à un portail (sso_provider) ne s'ouvre que par lui : un même
     *   identifiant publié par deux portails désigne deux personnes ;
     * - un compte qui n'est lié à aucun portail (sso_provider vide : comptes antérieurs,
     *   import sans portail) est accepté, et sera lié à celui-ci par l'appelant.
     *
     * Un compte lié à ce portail prime sur un compte non lié portant le même identifiant.
     *
     * @param array $arrRows lignes ploopi_user candidates (sso_uid égal selon la collation)
     * @param string $strUid identifiant transmis par le portail
     * @param string $strProviderKey clé du portail (@see ssoproviderkey)
     * @return array ('account' => ligne retenue ou null, 'reason' => motif de refus : 'unknown', 'other_provider', 'ambiguous')
     */
    public static function matchaccounts($arrRows, $strUid, $strProviderKey)
    {
        $arrExacts = array();
        $arrLibres = array();
        $booAutrePortail = false;

        foreach($arrRows as $row) {
            if (trim((string) $row['sso_uid']) !== (string) $strUid || (string) $strUid === '') continue;

            $strLien = isset($row['sso_provider']) ? (string) $row['sso_provider'] : '';

            if ($strLien === '') $arrLibres[] = $row;
            elseif ($strLien === (string) $strProviderKey) $arrExacts[] = $row;
            else $booAutrePortail = true;
        }

        $arrRetenus = $arrExacts ? $arrExacts : $arrLibres;

        if (count($arrRetenus) == 1) return array('account' => $arrRetenus[0], 'reason' => '');
        if (count($arrRetenus) > 1) return array('account' => null, 'reason' => 'ambiguous');

        return array('account' => null, 'reason' => $booAutrePortail ? 'other_provider' : 'unknown');
    }

    /**
     * Indique si un identifiant SSO est déjà attribué à un autre compte (saisie, import).
     *
     * Deux comptes peuvent porter le même identifiant s'ils sont liés à deux portails
     * différents ; un compte non lié entre en conflit avec tous. La comparaison suit la
     * collation de la table (casse et accents ignorés) : deux comptes ne diffèrent pas par
     * la seule casse de leur identifiant, ce qui les rendrait indiscernables à l'écran.
     *
     * @param string $strUid identifiant SSO
     * @param string $strProviderKey portail du compte ('' : aucun)
     * @param int $intExcludeId compte à ne pas compter (celui que l'on modifie)
     * @return bool
     */
    public static function ssouidconflict($strUid, $strProviderKey, $intExcludeId = 0)
    {
        $strUid = trim((string) $strUid);
        if ($strUid === '') return false;

        $db = db::get();
        // Base pas encore migrée : l'unicité vaut tous portails confondus
        $strProviderKey = self::ssoprovidercolumn() ? (string) $strProviderKey : '';

        $db->query("
            SELECT  id
            FROM    ploopi_user
            WHERE   sso_uid = '".$db->addslashes($strUid)."'
            AND     sso_uid <> ''
            AND     id <> ".((int) $intExcludeId)."
            ".($strProviderKey === '' ? '' : "AND (sso_provider = '' OR sso_provider = '".$db->addslashes($strProviderKey)."')")."
        ");

        return $db->numrows() > 0;
    }

    /**
     * Point d'entrée appelé par le chargeur, avant le traitement du couple
     * identifiant / mot de passe.
     *
     * Selon le mode et l'état de la session, la méthode peut :
     * - ne rien faire et rendre la main (session déjà ouverte, contexte non
     *   interactif, accès déjà refusé) ;
     * - rediriger vers le portail SSO et ne jamais rendre la main ;
     * - renvoyer la ligne ploopi_user de l'utilisateur qui vient d'être
     *   authentifié, à charge pour le chargeur d'ouvrir la session.
     *
     * @param string $strScript script courant ('index', 'admin', 'admin-light'...)
     * @return array|false ligne ploopi_user si une authentification vient d'aboutir, false sinon
     */
    public static function authenticate($strScript)
    {
        switch(self::mode())
        {
            case 'proxy': return self::_authenticate_proxy();
            case 'oidc':  return self::_authenticate_oidc($strScript);

            // Configuration erronée (self::mode()) : ni SSO, ni mot de passe
            case 'invalid':
                if (empty($_SESSION['ploopi']['userid'])) $_SESSION['ploopi']['errorcode'] = _PLOOPI_ERROR_SSO_UNAVAILABLE;
            break;
        }

        return false;
    }

    /**
     * Authentification en mode Reverse Proxy.
     *
     * Les entêtes sont relus à chaque requête, conformément à la
     * recommandation du guide de raccordement du fournisseur d'identité : si l'identité
     * transmise ne correspond plus à celle de la session applicative, c'est
     * cette dernière qui est détruite.
     *
     * @return array|false ligne ploopi_user si une authentification vient d'aboutir, false sinon
     */
    private static function _authenticate_proxy()
    {
        $booConnected = !empty($_SESSION['ploopi']['userid']);

        // Contournement du SSO : la requête ne vient pas d'un Reverse Proxy déclaré
        if (!auth_proxy::ischecked()) {
            // Refus déjà signifié à cette session, désormais anonyme : rien à refaire,
            // sans quoi chaque requête redirigerait vers elle-même
            if (!$booConnected && self::isdenied()) return false;

            $strRemote = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '?';
            error::syslog(LOG_ALERT, "SSO (Reverse Proxy) : requête refusée, l'adresse {$strRemote} n'est pas un Reverse Proxy déclaré");
            self::denied(_PLOOPI_ERROR_SSO_FAILED, 'contournement du Reverse Proxy SSO');
        }

        $arrIdentity = auth_proxy::getidentity();

        $strSessionUid = isset($_SESSION['ploopi']['sso']['uid']) ? $_SESSION['ploopi']['sso']['uid'] : '';

        // Aucune identité transmise : l'utilisateur n'est pas authentifié auprès du SSO
        if ($arrIdentity['uid'] === '') {
            if ($booConnected) {
                error::syslog(LOG_INFO, 'SSO (Reverse Proxy) : entêtes d\'identité absents, fermeture de la session applicative');
                self::denied(_PLOOPI_ERROR_SSO_FAILED, 'entêtes d\'identité absents');
            }

            return false;
        }

        // Identité inchangée : rien à faire
        if ($booConnected && $strSessionUid !== '' && hash_equals($strSessionUid, $arrIdentity['uid'])) return false;

        // Accès déjà refusé, ou session fermée par l'utilisateur, pour cette même identité :
        // ne pas relancer l'authentification, qui bouclerait (refus → redirection → refus…)
        // ou reconnecterait aussitôt. Une autre identité transmise par le proxy (second
        // utilisateur sur le poste) est résolue normalement ; ?ploopi_sso_retry=1 relance.
        // Au-delà du seuil d'échecs de l'adresse, la relance d'un refus est ignorée.
        if (!$booConnected && ((self::isdenied() && !self::_retryrequested()) || (self::isloggedout() && empty($_REQUEST['ploopi_sso_retry'])))) {
            $strLastUid = isset($_SESSION['ploopi']['sso']['uid']) ? (string)$_SESSION['ploopi']['sso']['uid'] : '';
            if (hash_equals($strLastUid, $arrIdentity['uid'])) return false;
        }

        // Changement d'utilisateur sur le même poste : la session applicative
        // en cours ne doit surtout pas être réutilisée.
        if ($booConnected) {
            error::syslog(LOG_INFO, 'SSO (Reverse Proxy) : changement d\'utilisateur détecté, la session applicative est réinitialisée');
            session::reset();
        }

        return self::_resolveuser($arrIdentity['uid'], $arrIdentity['provider']);
    }

    /**
     * Authentification en mode fédération OpenID Connect.
     *
     * @param string $strScript script courant
     * @return array|false ligne ploopi_user si une authentification vient d'aboutir, false sinon
     */
    private static function _authenticate_oidc($strScript)
    {
        // Session déjà ouverte : rien à faire
        if (!empty($_SESSION['ploopi']['userid'])) return false;

        // Retour du portail SSO
        if (!empty($_SESSION['ploopi']['oidc']) && (isset($_REQUEST['code']) || isset($_REQUEST['error']))) {
            $arrResult = array();
            $strError = '';

            if (!oidc::callback($arrResult, $strError)) {
                error::syslog(LOG_WARNING, "SSO (OIDC) : authentification en échec ({$strError})");
                self::denied(_PLOOPI_ERROR_SSO_FAILED, $strError);
            }

            $objProvider = auth_provider::get($arrResult['provider']);

            // Double authentification exigée par le fournisseur : niveau vérifié avant tout
            $strAssurance = oidc::checkassurance($arrResult['id_claims'], $objProvider->getconfig('acr_required'), $objProvider->getconfig('amr_required'));
            if ($strAssurance !== '') {
                error::syslog(LOG_WARNING, "SSO (OIDC) : {$strAssurance}");
                self::denied(_PLOOPI_ERROR_SSO_MFA, $strAssurance);
            }

            $strClaimUid = $objProvider->getconfig('claim_uid');
            $strClaimProvider = $objProvider->getconfig('claim_provider');

            $strUid = auth_provider::claim($arrResult['claims'], $strClaimUid);

            if ($strUid === '') {
                error::syslog(LOG_WARNING, "SSO (OIDC) : revendication « {$strClaimUid} » absente de la réponse du fournisseur");
                self::denied(_PLOOPI_ERROR_SSO_NOACCOUNT, "revendication {$strClaimUid} absente");
            }

            // Le rattachement annoncé par le SSO prime, traduit par rattachement_map
            // (idp_id de ProConnect → passage2…) ; à défaut on retient le fournisseur
            // qui a authentifié l'utilisateur.
            $strRattachement = $objProvider->rattachement(auth_provider::claim($arrResult['claims'], $strClaimProvider));
            if ($strRattachement === '') $strRattachement = $arrResult['provider'];

            // Conservé pour permettre une déconnexion RP-initiated ultérieure
            $_SESSION['ploopi']['sso_idtoken'] = $arrResult['id_token'];
            $_SESSION['ploopi']['sso_target'] = $arrResult['target'];

            return self::_resolveuser($strUid, $strRattachement, $arrResult['provider']);
        }

        // Un accès a déjà été refusé : ne pas relancer d'authentification, sous
        // peine de boucler indéfiniment entre l'application et le portail SSO.
        // Au-delà du seuil d'échecs de l'adresse, la relance est ignorée.
        if (!empty($_SESSION['ploopi']['sso']['denied']) && !self::_retryrequested()) return false;

        // L'utilisateur vient de se déconnecter : on lui laisse la main
        if (!empty($_SESSION['ploopi']['sso']['loggedout']) && empty($_REQUEST['ploopi_sso_retry'])) return false;

        // Seuls les scripts produisant une page complète peuvent rediriger vers
        // le portail : une requête AJAX recevrait la page d'authentification du
        // SSO en guise de réponse.
        if (!in_array($strScript, array('index', 'admin'))) return false;

        // Avec un frontoffice, index.php sert aussi le site public : un visiteur anonyme
        // ne doit pas être envoyé au portail. Les espaces de travail n'étant connus
        // qu'après cette phase, le chargeur rappelle redirectbackoffice() quand la
        // page s'avère être le backoffice.
        if ($strScript == 'index' && self::_hasfrontoffice()) return false;

        $objProvider = auth_provider::get(self::_getrequestedprovider());

        if ($objProvider === false) {
            error::syslog(LOG_ERR, 'SSO (OIDC) : aucun fournisseur d\'identités exploitable n\'est déclaré');
            self::denied(_PLOOPI_ERROR_SSO_UNAVAILABLE, 'aucun fournisseur déclaré');
        }

        // Configuration du fournisseur contrôlée avant d'envoyer le visiteur au portail :
        // une erreur se lit dans le journal, et non dans un échec obscur au retour
        $arrControle = $objProvider->validate();
        foreach ($arrControle['avertissements'] as $strMessage) error::syslog(LOG_WARNING, "SSO (OIDC) : fournisseur « {$objProvider->getid()} » : {$strMessage}");
        if (!empty($arrControle['erreurs'])) {
            $strErreurs = implode(' ; ', $arrControle['erreurs']);
            error::syslog(LOG_ERR, "SSO (OIDC) : configuration du fournisseur « {$objProvider->getid()} » invalide : {$strErreurs}");
            self::denied(_PLOOPI_ERROR_SSO_UNAVAILABLE, "configuration du fournisseur {$objProvider->getid()} invalide : {$strErreurs}");
        }

        unset($_SESSION['ploopi']['sso']);

        oidc::authorize($objProvider, self::_getcurrenturi());

        return false;
    }

    /**
     * Lance l'authentification OIDC d'un visiteur anonyme dont la page index.php
     * s'avère être le backoffice (site doté d'un frontoffice, domaine sans site
     * public). Sans effet dans les autres modes ou si une session est ouverte.
     * Redirige vers le portail et ne rend pas la main, sauf accès déjà refusé ou
     * déconnexion en cours.
     *
     * @return void
     */
    public static function redirectbackoffice()
    {
        if (self::mode() == 'oidc' && empty($_SESSION['ploopi']['userid'])) self::_authenticate_oidc('admin');
    }

    /**
     * Indique si le site sert un frontoffice public (même test que le chargeur)
     *
     * @return bool
     */
    private static function _hasfrontoffice()
    {
        return _PLOOPI_FRONTOFFICE && is_dir('./modules/webedit/');
    }

    /**
     * Résout le compte Ploopi correspondant à une identité SSO et contrôle
     * qu'il est utilisable.
     *
     * @param string $strUid identifiant SSO (matricule)
     * @param string $strRattachement rattachement annoncé par le SSO
     * @param string $strProvider fournisseur ayant authentifié l'utilisateur
     * @return array ligne ploopi_user
     */
    private static function _resolveuser($strUid, $strRattachement, $strProvider = '')
    {
        $db = db::get();

        /**
         * Appariement sur le couple (portail, identifiant), identifiant comparé exactement
         * (@see matchaccounts). La requête garde l'index pour trouver les
         * candidats ; la comparaison exacte se fait en PHP, quel que soit le jeu de
         * caractères de la colonne (un COLLATE utf8_bin échouerait sur une colonne utf8mb4).
         */
        $strProviderKey = self::ssoproviderkey($strProvider);

        $rs = $db->query("
            SELECT      *
            FROM        ploopi_user
            WHERE       sso_uid = '".$db->addslashes($strUid)."'
            AND         sso_uid <> ''
        ");

        $arrComptes = array();
        while ($row = $db->fetchrow($rs)) $arrComptes[] = $row;

        $arrMatch = self::matchaccounts($arrComptes, $strUid, $strProviderKey);

        switch($arrMatch['reason']) {
            case 'unknown':
                error::syslog(LOG_INFO, "SSO : aucun compte Ploopi ne porte l'identifiant « {$strUid} »");
                self::denied(_PLOOPI_ERROR_SSO_NOACCOUNT, "identifiant {$strUid} inconnu");
            break;

            case 'other_provider':
                error::syslog(LOG_WARNING, "SSO : l'identifiant « {$strUid} » transmis par le portail « {$strProviderKey} » appartient à un compte lié à un autre portail");
                self::denied(_PLOOPI_ERROR_SSO_NOACCOUNT, "identifiant {$strUid} lié à un autre portail que {$strProviderKey}");
            break;

            case 'ambiguous':
                // Ne peut survenir qu'en cas d'incohérence des données
                error::syslog(LOG_ERR, "SSO : l'identifiant « {$strUid} » est porté par plusieurs comptes Ploopi");
                self::denied(_PLOOPI_ERROR_SSO_NOACCOUNT, "identifiant {$strUid} non unique");
            break;
        }

        $fields = $arrMatch['account'];

        if (!empty($fields['disabled'])) {
            error::syslog(LOG_INFO, "SSO : le compte {$fields['login']} est désactivé");
            self::denied(_PLOOPI_ERROR_ACCOUNTEXPIRE, "compte {$fields['login']} désactivé");
        }

        if (!empty($fields['date_expire']) && $fields['date_expire'] <= date::createtimestamp()) {
            error::syslog(LOG_INFO, "SSO : la validité du compte {$fields['login']} a expiré");
            self::denied(_PLOOPI_ERROR_ACCOUNTEXPIRE, "compte {$fields['login']} expiré");
        }

        // Mémorisation du rattachement pour le retour vers le portail
        $objUser = new user();
        if ($objUser->open($fields['id'])) {
            $objUser->fields['sso_rattachement'] = $strRattachement;

            // Compte non lié à un portail : lié à celui de sa première connexion.
            // Sans la colonne (base pas encore migrée), aucun lien : la connexion aboutit.
            if (array_key_exists('sso_provider', $objUser->fields) && (string) $objUser->fields['sso_provider'] === '' && $strProviderKey !== '') {
                $objUser->fields['sso_provider'] = $strProviderKey;
                $fields['sso_provider'] = $strProviderKey;
                error::syslog(LOG_INFO, "SSO : le compte {$fields['login']} est lié au portail « {$strProviderKey} » à sa première connexion");
            }

            $objUser->save();
            $fields['sso_rattachement'] = $strRattachement;
        }

        $_SESSION['ploopi']['sso'] = array(
            'uid'          => $strUid,
            'rattachement' => $strRattachement,
            'provider'     => $strProvider !== '' ? $strProvider : $strRattachement,
            'denied'       => 0,
            'loggedout'    => 0
        );

        return $fields;
    }

    /**
     * Refuse l'accès : ferme la session applicative, trace l'événement et
     * redirige vers une page propre portant le message d'erreur.
     *
     * Ne rend jamais la main.
     *
     * @param int $intErrorCode code d'erreur Ploopi à afficher
     * @param string $strDetail détail technique journalisé, jamais affiché à l'utilisateur
     * @return void
     */
    public static function denied($intErrorCode, $strDetail = '')
    {
        // Au-delà du seuil d'échecs de l'adresse, le refus n'est plus écrit : une
        // boucle de refus provoquée (sessions sans cookie, relances) ne remplit ni le journal
        // des actions ni le journal système. Les refus en deçà, eux, sont tous tracés.
        list($intNb, $intMaxIp) = self::_ipfailures();
        $booTrace = $intMaxIp <= 0 || $intNb < $intMaxIp;

        if ($booTrace && $strDetail !== '') error::syslog(LOG_INFO, "SSO : accès refusé ({$strDetail})");

        // Dernier refus tracé de la fenêtre : le passage du seuil est signalé une fois,
        // pour que l'interruption de la trace soit elle-même tracée
        if ($intMaxIp > 0 && $intNb == $intMaxIp - 1) {
            $intDuree = defined('_PLOOPI_JAILING_TIME') ? (int) _PLOOPI_JAILING_TIME : 600;
            error::syslog(LOG_WARNING, 'SSO : seuil de refus atteint depuis '.implode(',', ip::get())." ; les refus suivants de cette adresse ne sont plus journalisés pendant {$intDuree} s");
        }

        // Tout refus est tracé, motif compris, avec la date, l'heure et l'adresse IP (ANSSI AUTH.3)
        if ($booTrace) user_action_log::record(_SYSTEM_ACTION_LOGIN_ERR, mb_substr('SSO : '.($strDetail !== '' ? $strDetail : "erreur {$intErrorCode}"), 0, 255), _PLOOPI_MODULE_SYSTEM, _PLOOPI_MODULE_SYSTEM);

        // Suppression de l'information de connexion
        $objConnectedUser = new connecteduser();
        if ($objConnectedUser->open(session_id())) $objConnectedUser->delete();

        session::reset();
        session_write_close();
        session_start();

        $_SESSION['ploopi']['errorcode'] = $intErrorCode;
        $_SESSION['ploopi']['sso'] = self::deniedcontext();

        // Redirection vers le script courant sans sa chaîne de requête : cela
        // évite qu'un rafraîchissement ne rejoue un code d'autorisation déjà
        // consommé.
        output::redirect(self::_getcleanurl(), false, false);
    }

    /**
     * Ferme la session applicative dans un contexte SSO.
     *
     * Deux comportements sont possibles, choisis par le paramètre système
     * system_sso_logout_mode :
     *
     * - 'return' (défaut) : seule la session Ploopi est fermée. La session SSO
     *   reste ouverte, et l'utilisateur se voit proposer un retour explicite
     *   vers son portail. L'application ne relance pas d'authentification, ce
     *   qui le reconnecterait aussitôt et sans effet visible.
     * - 'logout' : la session SSO est fermée elle aussi, via le point d'accès
     *   de déconnexion publié par le fournisseur.
     *
     * Ne rend jamais la main.
     *
     * @return void
     */
    public static function logout()
    {
        $strProvider = isset($_SESSION['ploopi']['sso']['provider']) ? $_SESSION['ploopi']['sso']['provider'] : '';
        $strRattachement = isset($_SESSION['ploopi']['sso']['rattachement']) ? $_SESSION['ploopi']['sso']['rattachement'] : '';
        $strIdToken = isset($_SESSION['ploopi']['sso_idtoken']) ? $_SESSION['ploopi']['sso_idtoken'] : '';
        $strUid = isset($_SESSION['ploopi']['sso']['uid']) ? $_SESSION['ploopi']['sso']['uid'] : '';

        $strMode = self::getlogoutmode();

        $objConnectedUser = new connecteduser();
        if ($objConnectedUser->open(session_id())) $objConnectedUser->delete();

        session::reset();
        session_write_close();
        session_start();

        $_SESSION['ploopi']['sso'] = array(
            'denied'       => 0,
            'loggedout'    => 1,
            'uid'          => $strUid,
            'rattachement' => $strRattachement,
            'provider'     => $strProvider
        );

        // Déconnexion complète : on ferme aussi la session du portail
        if ($strMode == 'logout' && self::mode() == 'oidc') {
            $objProvider = auth_provider::get($strProvider);

            if ($objProvider !== false) {
                $strUrl = oidc::getlogouturl($objProvider, $strIdToken, oidc::getcallbackurl());

                // Point de déconnexion du fournisseur déclaré : URL externe sûre
                if ($strUrl !== false) output::redirect_trusted($strUrl, false, false);
            }
        }

        // Reverse Proxy : la session du portail se ferme par l'URL de déconnexion
        // déclarée par l'administrateur (_PLOOPI_AUTH_PROXY['logout_url'])
        if ($strMode == 'logout' && self::mode() == 'proxy') {
            $strUrl = auth_proxy::getlogouturl();

            if ($strUrl !== '') output::redirect_trusted($strUrl, false, false);
        }

        // Retour explicite au portail demandé par l'utilisateur.
        // L'URL provient des paramètres d'administration et son schéma a été
        // contrôlé à la lecture : elle ne peut pas désigner autre chose qu'une
        // adresse http(s) déclarée par un administrateur système.
        if (!empty($_REQUEST['ploopi_sso_return'])) {
            $strReturnUrl = self::getreturnurl($strRattachement);

            if ($strReturnUrl !== '') output::redirect_trusted($strReturnUrl, false, false);
        }

        output::redirect(self::_getcleanurl(), false, false);
    }

    /**
     * Renvoie le mode de déconnexion configuré
     *
     * @return string 'return' ou 'logout'
     */
    public static function getlogoutmode()
    {
        $strMode = self::getparam('system_sso_logout_mode');

        return ($strMode == 'logout') ? 'logout' : 'return';
    }

    /**
     * Renvoie l'URL de retour vers le portail SSO de l'utilisateur.
     *
     * Les URL sont administrables dans les paramètres du module système, sous
     * la forme d'une liste de lignes « rattachement = URL ». Le rattachement
     * courant est celui porté par la revendication transmise par le SSO.
     *
     * @param string $strRattachement rattachement, chaîne vide pour utiliser celui de la session
     * @return string URL de retour, chaîne vide si aucune n'est configurée
     */
    public static function getreturnurl($strRattachement = '')
    {
        if ($strRattachement === '') {
            $strRattachement = isset($_SESSION['ploopi']['sso']['rattachement']) ? $_SESSION['ploopi']['sso']['rattachement'] : '';
        }

        $arrUrls = self::getreturnurls();

        if ($strRattachement !== '') {
            $strKey = strtolower($strRattachement);
            if (isset($arrUrls[$strKey])) return $arrUrls[$strKey];
        }

        // Valeur de repli commune à tous les rattachements
        return isset($arrUrls['*']) ? $arrUrls['*'] : '';
    }

    /**
     * Analyse le paramètre système décrivant les URL de retour par rattachement
     *
     * @return array tableau associatif rattachement (en minuscules) => URL
     */
    public static function getreturnurls()
    {
        $arrUrls = array();

        foreach(preg_split('@[\r\n]+@', (string)self::getparam('system_sso_return_urls')) as $strLine) {
            $strLine = trim($strLine);

            if ($strLine === '' || strpos($strLine, '=') === false) continue;

            list($strKey, $strUrl) = explode('=', $strLine, 2);

            $strKey = strtolower(trim($strKey));
            $strUrl = trim($strUrl);

            // Seuls les schémas http(s) sont acceptés : ces URL alimentent une
            // redirection sortante.
            if ($strKey === '' || !preg_match('@^https?://@i', $strUrl)) continue;

            $arrUrls[$strKey] = $strUrl;
        }

        return $arrUrls;
    }

    /**
     * Renvoie le message affiché à un utilisateur qui ne peut pas accéder à
     * l'application. Administrable dans les paramètres du module système.
     *
     * @return string message
     */
    public static function getnoaccessmessage()
    {
        $strMessage = trim((string)self::getparam('system_sso_message_noaccess'));

        if ($strMessage !== '') return $strMessage;

        // Repli : le fichier de langue n'est chargé qu'après la phase d'authentification
        return defined('_PLOOPI_SSO_NOACCESS')
            ? _PLOOPI_SSO_NOACCESS
            : "Vous n'êtes pas autorisé à accéder à cette application. Rapprochez-vous de l'administrateur du site pour demander des droits de connexion.";
    }

    /**
     * Indique si l'utilisateur vient de fermer sa session applicative
     *
     * @return bool
     */
    public static function isloggedout() { return !empty($_SESSION['ploopi']['sso']['loggedout']); }

    /**
     * Indique si l'accès de l'utilisateur a été refusé
     *
     * @return bool
     */
    public static function isdenied() { return !empty($_SESSION['ploopi']['sso']['denied']); }

    /**
     * Indique si l'adresse du visiteur a dépassé le nombre d'échecs de connexion admis
     * (_PLOOPI_MAX_CONNECTION_ATTEMPS_IP sur _PLOOPI_JAILING_TIME), tous comptes et toutes
     * méthodes confondus : mot de passe ou refus SSO.
     *
     * @return bool true au-delà du seuil ; false sans seuil (0) ou en deçà
     */
    public static function ipfailuresexceeded()
    {
        list($intNb, $intMaxIp) = self::_ipfailures();

        return $intMaxIp > 0 && $intNb >= $intMaxIp;
    }

    /**
     * Échecs de connexion de l'adresse du visiteur sur _PLOOPI_JAILING_TIME, et seuil.
     *
     * @return array [nombre d'échecs, seuil] ; [0, 0] sans seuil
     */
    private static function _ipfailures()
    {
        $intMaxIp = defined('_PLOOPI_MAX_CONNECTION_ATTEMPS_IP') ? (int) _PLOOPI_MAX_CONNECTION_ATTEMPS_IP : 30;
        if ($intMaxIp <= 0) return array(0, 0);

        $intDuree = defined('_PLOOPI_JAILING_TIME') ? (int) _PLOOPI_JAILING_TIME : 600;

        $db = db::get();
        $rs = $db->query("
            SELECT  COUNT(*) AS nb
            FROM    ploopi_user_action_log
            WHERE   id_action = "._SYSTEM_ACTION_LOGIN_ERR."
            AND     ip = '".$db->addslashes(implode(',', ip::get()))."'
            AND     timestp >= ".(int) date::timestamp_add(date::createtimestamp(), 0, 0, -$intDuree)
        );
        $row = $db->fetchrow($rs);

        return array($row ? (int) $row['nb'] : 0, $intMaxIp);
    }

    /**
     * Indique si une relance de l'authentification (?ploopi_sso_retry=1) est demandée et
     * admise. Au-delà du seuil d'échecs de l'adresse, la relance est ignorée : le
     * refus mémorisé dans la session tient jusqu'à la fin de _PLOOPI_JAILING_TIME, comme
     * une connexion par mot de passe depuis la même adresse.
     *
     * @return bool
     */
    private static function _retryrequested()
    {
        if (empty($_REQUEST['ploopi_sso_retry'])) return false;

        return !self::ipfailuresexceeded();
    }

    /**
     * Contexte SSO d'une session dont l'accès vient d'être refusé.
     *
     * En mode Reverse Proxy, l'identité refusée est mémorisée : le refus ne vaut que
     * pour elle, une autre identité transmise ensuite par le proxy étant résolue.
     *
     * @return array contenu de $_SESSION['ploopi']['sso']
     */
    public static function deniedcontext()
    {
        $arrContext = array('denied' => 1, 'loggedout' => 0);

        if (self::mode() == 'proxy') {
            $arrIdentity = auth_proxy::getidentity();
            $arrContext['uid'] = $arrIdentity['uid'];
        }

        return $arrContext;
    }

    /**
     * Revérifie, en mode Reverse Proxy, l'identité d'une session déjà ouverte.
     *
     * Appelée par le chargeur sur le chemin qui ne passe pas par
     * self::authenticate() (opérations rapides d'index-quick.php) : la session est
     * fermée si la requête ne vient plus d'un proxy déclaré, si l'entête d'identité a
     * disparu (déconnexion du portail) ou s'il désigne un autre utilisateur. Aucune
     * session n'est ouverte ici. Sans effet dans les autres modes ou sans session.
     *
     * @return void
     */
    public static function checkproxysession()
    {
        if (self::mode() != 'proxy' || empty($_SESSION['ploopi']['userid'])) return;

        $strSessionUid = isset($_SESSION['ploopi']['sso']['uid']) ? (string)$_SESSION['ploopi']['sso']['uid'] : '';

        if (!auth_proxy::ischecked()) $strMotif = 'requête hors des Reverse Proxy déclarés';
        else {
            $arrIdentity = auth_proxy::getidentity();

            if ($arrIdentity['uid'] === '') $strMotif = 'entêtes d\'identité absents';
            elseif ($strSessionUid === '' || !hash_equals($strSessionUid, $arrIdentity['uid'])) $strMotif = 'identité différente de celle de la session';
            else return;
        }

        error::syslog(LOG_INFO, "SSO (Reverse Proxy) : session applicative fermée ({$strMotif})");
        self::denied(_PLOOPI_ERROR_SSO_FAILED, $strMotif);
    }

    /**
     * Renvoie l'URL permettant de relancer une authentification auprès du SSO
     *
     * @return string URL absolue
     */
    public static function getretryurl()
    {
        return self::_getcleanurl().'?ploopi_sso_retry=1';
    }

    /**
     * Lit un paramètre du module système directement en base.
     *
     * La lecture ne passe pas par la session : ces paramètres doivent être
     * disponibles alors qu'aucun utilisateur n'est connecté.
     *
     * @param string $strName nom du paramètre
     * @return string valeur du paramètre, chaîne vide s'il n'est pas défini
     */
    public static function getparam($strName)
    {
        static $arrCache = array();

        if (isset($arrCache[$strName])) return $arrCache[$strName];

        $arrCache[$strName] = '';

        $objParam = new param_default();
        if ($objParam->open(_PLOOPI_MODULE_SYSTEM, $strName)) $arrCache[$strName] = (string)$objParam->fields['value'];

        return $arrCache[$strName];
    }

    /**
     * Renvoie l'identifiant du fournisseur demandé pour cette authentification.
     *
     * Permet, dans une configuration à plusieurs raccordements, de viser un
     * portail précis. La valeur est contrôlée contre la liste des fournisseurs
     * déclarés : elle ne peut donc pas désigner une destination arbitraire.
     *
     * @return string identifiant du fournisseur, chaîne vide pour le fournisseur par défaut
     */
    private static function _getrequestedprovider()
    {
        if (empty($_REQUEST['ploopi_sso_provider'])) return '';

        $strProvider = (string)$_REQUEST['ploopi_sso_provider'];

        return (defined('_PLOOPI_AUTH_PROVIDERS') && is_array(_PLOOPI_AUTH_PROVIDERS) && isset(_PLOOPI_AUTH_PROVIDERS[$strProvider])) ? $strProvider : '';
    }

    /**
     * Renvoie l'URL du script courant, débarrassée de sa chaîne de requête.
     *
     * S'appuie sur SCRIPT_NAME, qui désigne toujours le script réellement
     * exécuté, y compris lorsque le rewriting est actif.
     *
     * @return string URL absolue
     */
    private static function _getcleanurl()
    {
        // Script logique (admin, index) et non SCRIPT_NAME : Ploopi 2 sert tout par index.php
        $strScript = in_array(loader::get_script(), array('admin', 'index')) ? loader::get_script() : 'admin';

        return _PLOOPI_BASEPATH.'/'.$strScript.'.php';
    }

    /**
     * Renvoie l'URI demandée par l'utilisateur, afin de l'y ramener après
     * authentification.
     *
     * La valeur renvoyée est relative à la racine du site (sans barre oblique
     * initiale), et non à la racine du domaine : elle est destinée à être
     * concaténée à _PLOOPI_BASEPATH, qui porte déjà le chemin d'installation.
     * Toute forme pouvant désigner un autre site est écartée, cette valeur
     * alimentant une redirection.
     *
     * @return string chemin relatif au site, chaîne vide s'il n'est pas exploitable
     */
    private static function _getcurrenturi()
    {
        if (empty($_SERVER['REQUEST_URI'])) return '';

        $arrParsed = @parse_url($_SERVER['REQUEST_URI']);

        if (empty($arrParsed['path']) || substr($arrParsed['path'], 0, 1) != '/') return '';

        $strPath = $arrParsed['path'];

        // Retrait du chemin d'installation, déjà porté par _PLOOPI_BASEPATH
        if (_PLOOPI_SELFPATH !== '' && strpos($strPath, _PLOOPI_SELFPATH) === 0) $strPath = substr($strPath, strlen(_PLOOPI_SELFPATH));

        $strPath = ltrim($strPath, '/');

        // Écarte les formes susceptibles de sortir du site, brutes ou encodées (%2F%2F,
        // %2e%2e…) : le chemin est contrôlé tel quel et décodé, jusqu'à deux fois
        $strDecode = rawurldecode(rawurldecode($strPath));
        foreach (array($strPath, $strDecode) as $strForme) {
            if ($strForme === '' || strpos($strForme, '//') !== false || strpos($strForme, '\\') !== false || strpos($strForme, ':') !== false || strpos($strForme, '..') !== false || preg_match('@[\x00-\x1f\x7f]@', $strForme)) return '';
        }

        return $strPath.(empty($arrParsed['query']) ? '' : "?{$arrParsed['query']}");
    }
}
