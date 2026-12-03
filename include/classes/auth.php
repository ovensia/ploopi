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
 *   de "Relaying Party" auprès d'un ou plusieurs portails SSO ;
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
     * @return string 'local', 'oidc' ou 'proxy'
     */
    public static function mode()
    {
        if (!defined('_PLOOPI_AUTH_MODE')) return 'local';

        $strMode = strtolower(trim(_PLOOPI_AUTH_MODE));

        return in_array($strMode, array('local', 'oidc', 'proxy')) ? $strMode : 'local';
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
        // Contournement du SSO : la requête ne vient pas d'un Reverse Proxy déclaré
        if (!auth_proxy::ischecked()) {
            $strRemote = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '?';
            error::syslog(LOG_ALERT, "SSO (Reverse Proxy) : requête refusée, l'adresse {$strRemote} n'est pas un Reverse Proxy déclaré");
            self::denied(_PLOOPI_ERROR_SSO_FAILED, 'contournement du Reverse Proxy SSO');
        }

        $arrIdentity = auth_proxy::getidentity();

        $strSessionUid = isset($_SESSION['ploopi']['sso']['uid']) ? $_SESSION['ploopi']['sso']['uid'] : '';
        $booConnected = !empty($_SESSION['ploopi']['userid']);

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
        if (!empty($_SESSION['ploopi']['sso']['denied']) && empty($_REQUEST['ploopi_sso_retry'])) return false;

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

        $db->query("
            SELECT      *
            FROM        ploopi_user
            WHERE       sso_uid = '".$db->addslashes($strUid)."'
            AND         sso_uid <> ''
        ");

        $intRows = $db->numrows();

        if ($intRows == 0) {
            error::syslog(LOG_INFO, "SSO : aucun compte Ploopi ne porte l'identifiant « {$strUid} »");
            self::denied(_PLOOPI_ERROR_SSO_NOACCOUNT, "identifiant {$strUid} inconnu");
        }

        if ($intRows > 1) {
            // Ne peut survenir qu'en cas d'incohérence des données
            error::syslog(LOG_ERR, "SSO : l'identifiant « {$strUid} » est porté par plusieurs comptes Ploopi");
            self::denied(_PLOOPI_ERROR_SSO_NOACCOUNT, "identifiant {$strUid} non unique");
        }

        $fields = $db->fetchrow();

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
        if ($strDetail !== '') error::syslog(LOG_INFO, "SSO : accès refusé ({$strDetail})");

        // Tout refus est tracé, motif compris, avec la date, l'heure et l'adresse IP (ANSSI AUTH.3)
        user_action_log::record(_SYSTEM_ACTION_LOGIN_ERR, mb_substr('SSO : '.($strDetail !== '' ? $strDetail : "erreur {$intErrorCode}"), 0, 255), _PLOOPI_MODULE_SYSTEM, _PLOOPI_MODULE_SYSTEM);

        // Suppression de l'information de connexion
        $objConnectedUser = new connecteduser();
        if ($objConnectedUser->open(session_id())) $objConnectedUser->delete();

        session::reset();
        session_write_close();
        session_start();

        $_SESSION['ploopi']['errorcode'] = $intErrorCode;
        $_SESSION['ploopi']['sso'] = array('denied' => 1, 'loggedout' => 0);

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

        $strMode = self::getlogoutmode();

        $objConnectedUser = new connecteduser();
        if ($objConnectedUser->open(session_id())) $objConnectedUser->delete();

        session::reset();
        session_write_close();
        session_start();

        $_SESSION['ploopi']['sso'] = array(
            'denied'       => 0,
            'loggedout'    => 1,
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

        // Écarte les formes susceptibles de sortir du site
        if ($strPath === '' || strpos($strPath, '//') !== false || strpos($strPath, '\\') !== false || strpos($strPath, ':') !== false || strpos($strPath, '..') !== false) return '';

        return $strPath.(empty($arrParsed['query']) ? '' : "?{$arrParsed['query']}");
    }
}
