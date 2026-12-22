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
 * Client OpenID Connect (flux "Authorization Code" avec PKCE).
 *
 * Implémente le raccordement d'une application Ploopi à un fournisseur
 * d'identités (OpenID Provider) conformément à la politique de sécurité des
 * plateformes WebSSO visées :
 *
 * - seul le flux "Authorization Code" est utilisé ;
 * - PKCE (RFC 7636) est systématiquement activé, méthode S256 ;
 * - un "state" et un "nonce" sont produits et contrôlés à chaque authentification ;
 * - les jetons sont signés en RS* et vérifiés contre le jeu de clés publiques du
 *   fournisseur, les algorithmes symétriques étant refusés ;
 * - les revendications sont collectées au point d'accès "userinfo", que sa
 *   réponse soit au format JSON ou au format JWT signé ;
 * - la requête d'autorisation peut être transportée dans un "Request Object"
 *   signé (RFC 9101) lorsque le fournisseur l'exige.
 *
 * @package ploopi
 * @subpackage auth
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

class oidc
{
    /**
     * Délai maximum, en secondes, accordé à un appel au fournisseur d'identités.
     * Le code d'autorisation n'étant valable qu'une minute, il ne sert à rien
     * d'attendre davantage.
     */
    const HTTP_TIMEOUT = 15;

    /**
     * Durée de validité d'une demande d'authentification en cours, en secondes.
     */
    const REQUEST_LIFETIME = 600;

    /**
     * Construit l'URL de retour (redirect_uri) déclarée auprès du fournisseur.
     *
     * Cette URL doit être strictement identique à celle enregistrée par les
     * administrateurs SSO. Elle est donc configurable, avec pour valeur par
     * défaut le script d'administration du site courant.
     *
     * @return string URL absolue de retour
     */
    public static function getcallbackurl()
    {
        if (defined('_PLOOPI_AUTH_CALLBACK_URL') && _PLOOPI_AUTH_CALLBACK_URL != '') return _PLOOPI_AUTH_CALLBACK_URL;

        return _PLOOPI_BASEPATH.'/admin.php';
    }

    /**
     * Démarre une authentification : prépare le contexte (state, nonce, PKCE),
     * puis redirige le navigateur vers le point d'autorisation du fournisseur.
     *
     * Ne rend pas la main : la méthode se termine par une redirection.
     *
     * @param auth_provider $objProvider fournisseur d'identités
     * @param string $strTarget URL interne à atteindre après authentification
     * @return void
     */
    public static function authorize($objProvider, $strTarget = '')
    {
        $strError = '';

        $strEndpoint = $objProvider->getendpoint('authorization_endpoint', $strError);

        if ($strEndpoint === false) {
            error::syslog(LOG_ERR, "SSO : impossible de démarrer l'authentification ({$strError})");
            auth::denied(_PLOOPI_ERROR_SSO_UNAVAILABLE);
        }

        // Secrets à usage unique de la transaction
        $strState = self::_randomstring();
        $strNonce = self::_randomstring();
        $strVerifier = self::_randomstring(64);

        $_SESSION['ploopi']['oidc'] = array(
            'provider' => $objProvider->getid(),
            'state'    => $strState,
            'nonce'    => $strNonce,
            'verifier' => $strVerifier,
            'target'   => $strTarget,
            'time'     => time()
        );

        // La session doit être écrite avant la redirection, sinon le contexte
        // serait perdu au retour du fournisseur.
        session_write_close();

        $arrParams = array(
            'response_type'         => 'code',
            'client_id'             => $objProvider->getconfig('client_id'),
            'redirect_uri'          => self::getcallbackurl(),
            'scope'                 => implode(' ', $objProvider->getconfig('scopes')),
            'state'                 => $strState,
            'nonce'                 => $strNonce
        );

        // PKCE, sauf pour un portail qui refuse ces paramètres (use_pkce)
        if ($objProvider->usespkce()) {
            $arrParams['code_challenge'] = jwt::base64url_encode(hash('sha256', $strVerifier, true));
            $arrParams['code_challenge_method'] = 'S256';
        }

        $strAcr = $objProvider->getconfig('acr_values');
        if (!empty($strAcr)) $arrParams['acr_values'] = $strAcr;

        // Niveau d'authentification exigé (double authentification) : demandé comme
        // revendication essentielle du jeton d'identité, ce qu'attend ProConnect ;
        // il est de toute façon vérifié au retour (self::checkassurance())
        $arrClaims = array();
        $arrAcrRequired = (array) $objProvider->getconfig('acr_required');
        if (!empty($arrAcrRequired)) $arrClaims['acr'] = array('essential' => true, 'values' => array_values($arrAcrRequired));
        if (!empty($arrAcrRequired) || !empty($objProvider->getconfig('amr_required'))) $arrClaims['amr'] = array('essential' => true);
        if (!empty($arrClaims)) $arrParams['claims'] = json_encode(array('id_token' => $arrClaims), JSON_UNESCAPED_SLASHES);

        // Requête d'autorisation signée (RFC 9101), si le fournisseur l'exige
        if ($objProvider->usesrequestobject()) {
            $strRequestObject = self::_buildrequestobject($objProvider, $arrParams, $strError);

            if ($strRequestObject === false) {
                error::syslog(LOG_ERR, "SSO : impossible de signer la requête d'autorisation ({$strError})");
                auth::denied(_PLOOPI_ERROR_SSO_UNAVAILABLE);
            }

            // Les paramètres sont alors portés par le jeton signé : seuls restent
            // en clair ceux qu'exige OAuth 2.0 (response_type, client_id, scope),
            // dont la valeur doit être identique à celle du jeton (RFC 9101 § 5).
            $arrParams = array(
                'response_type' => 'code',
                'client_id'     => $objProvider->getconfig('client_id'),
                'scope'         => implode(' ', $objProvider->getconfig('scopes')),
                'request'       => $strRequestObject
            );
        }

        $strUrl = $strEndpoint.(strpos($strEndpoint, '?') === false ? '?' : '&').http_build_query($arrParams);

        // Portail sur un autre hôte : destination tirée de la découverte du fournisseur
        // déclaré par l'administrateur, donc sûre (redirect() refuserait l'URL externe)
        output::redirect_trusted($strUrl, false, false);
    }

    /**
     * Traite le retour du fournisseur d'identités.
     *
     * Contrôle le "state", échange le code d'autorisation contre des jetons,
     * vérifie la signature et les revendications du jeton d'identité, puis
     * collecte les données utilisateur au point d'accès "userinfo".
     *
     * @param array $arrResult contexte renseigné en cas de succès (par référence) :
     *                         'claims', 'id_claims', 'provider', 'target', 'id_token', 'access_token'
     * @param string $strError message d'erreur en cas d'échec (par référence)
     * @return bool true si l'authentification a abouti
     */
    public static function callback(&$arrResult, &$strError = '')
    {
        $arrResult = array();

        $arrContext = isset($_SESSION['ploopi']['oidc']) ? $_SESSION['ploopi']['oidc'] : array();

        // Le contexte est à usage unique, quel que soit le résultat
        unset($_SESSION['ploopi']['oidc']);

        if (empty($arrContext['state']) || empty($arrContext['verifier'])) {
            $strError = 'Aucune demande d\'authentification en cours';
            return false;
        }

        if (time() - $arrContext['time'] > self::REQUEST_LIFETIME) {
            $strError = 'Demande d\'authentification expirée';
            return false;
        }

        // Le « state » d'abord : rien de ce que porte la requête n'est lu, ni journalisé,
        // tant que sa provenance n'est pas établie (une réponse d'erreur le porte aussi,
        // RFC 6749 § 4.1.2.1). Un tableau n'est pas une valeur acceptable.
        $strState = (isset($_REQUEST['state']) && is_string($_REQUEST['state'])) ? $_REQUEST['state'] : '';

        if ($strState === '' || !hash_equals($arrContext['state'], $strState)) {
            $strError = 'Paramètre « state » invalide (possible tentative de falsification de requête)';
            return false;
        }

        // Erreur renvoyée par le fournisseur (accès refusé, consentement rejeté...).
        // Le code d'erreur est journalisé : réduit à son alphabet (RFC 6749) et borné.
        if (!empty($_REQUEST['error'])) {
            $strCode = is_string($_REQUEST['error']) ? substr(preg_replace('/[^A-Za-z0-9_.-]/', '', $_REQUEST['error']), 0, 64) : '';
            $strError = 'Le fournisseur d\'identités a refusé l\'authentification ('.($strCode !== '' ? $strCode : 'erreur non précisée').')';
            return false;
        }

        $strCode = (isset($_REQUEST['code']) && is_string($_REQUEST['code'])) ? $_REQUEST['code'] : '';

        if ($strCode === '') {
            $strError = 'Code d\'autorisation absent';
            return false;
        }

        $objProvider = auth_provider::get($arrContext['provider']);

        if ($objProvider === false) {
            $strError = "Fournisseur d'identités « {$arrContext['provider']} » inconnu";
            return false;
        }

        // 1. Échange du code contre les jetons
        $arrTokens = self::_requesttokens($objProvider, $strCode, $arrContext['verifier'], $strError);

        if ($arrTokens === false) return false;

        // 2. Vérification du jeton d'identité
        $arrIdClaims = self::_verifyidtoken($objProvider, $arrTokens['id_token'], $arrContext['nonce'], $strError);

        if ($arrIdClaims === false) return false;

        // 3. Collecte des revendications au point d'accès userinfo
        $arrUserClaims = self::_requestuserinfo($objProvider, $arrTokens['access_token'], $strError);

        if ($arrUserClaims === false) return false;

        // Le sujet renvoyé par userinfo doit correspondre à celui du jeton d'identité
        if (!empty($arrUserClaims['sub']) && !empty($arrIdClaims['sub']) && !hash_equals((string)$arrIdClaims['sub'], (string)$arrUserClaims['sub'])) {
            $strError = 'Le sujet renvoyé par userinfo diffère de celui du jeton d\'identité';
            return false;
        }

        // Les revendications de userinfo priment sur celles du jeton d'identité.
        // Cette fusion rend le client indifférent à l'emplacement des données :
        // LemonLDAP::NG ne les publie que sur userinfo, Keycloak les place par
        // défaut dans le jeton d'identité.
        $arrResult = array(
            'claims'       => array_merge($arrIdClaims, $arrUserClaims),
            // Revendications du seul jeton d'identité : niveau d'authentification (acr, amr)
            'id_claims'    => $arrIdClaims,
            'provider'     => $objProvider->getid(),
            'target'       => isset($arrContext['target']) ? $arrContext['target'] : '',
            'id_token'     => $arrTokens['id_token'],
            'access_token' => $arrTokens['access_token']
        );

        return true;
    }

    /**
     * Contrôle le niveau d'authentification porté par le jeton d'identité.
     *
     * Le niveau est lu dans le jeton d'identité signé, et non dans userinfo : c'est
     * là que ProConnect le publie (revendications acr et amr).
     *
     * @param array $arrIdClaims revendications du jeton d'identité
     * @param array $arrAcrRequired valeurs de acr acceptées ; vide : pas d'exigence
     * @param array $arrAmrRequired méthodes (amr) dont l'une au moins doit figurer ; vide : pas d'exigence
     * @return string motif du refus, chaîne vide si le niveau est suffisant
     */
    public static function checkassurance($arrIdClaims, $arrAcrRequired, $arrAmrRequired)
    {
        $arrAcrRequired = array_map('strval', (array) $arrAcrRequired);
        $arrAmrRequired = array_map('strval', (array) $arrAmrRequired);

        if (!empty($arrAcrRequired))
        {
            $strAcr = isset($arrIdClaims['acr']) && is_scalar($arrIdClaims['acr']) ? (string) $arrIdClaims['acr'] : '';
            if (!in_array($strAcr, $arrAcrRequired, true)) return "niveau d'authentification insuffisant (acr « {$strAcr} », attendu : ".implode(', ', $arrAcrRequired).')';
        }

        if (!empty($arrAmrRequired))
        {
            $arrAmr = isset($arrIdClaims['amr']) ? array_map('strval', array_filter((array) $arrIdClaims['amr'], 'is_scalar')) : array();
            if (!array_intersect($arrAmr, $arrAmrRequired)) return "méthode d'authentification insuffisante (amr « ".implode(', ', $arrAmr).' », attendu : '.implode(', ', $arrAmrRequired).')';
        }

        return '';
    }

    /**
     * Construit l'URL de déconnexion auprès du fournisseur (RP-initiated logout).
     *
     * @param auth_provider $objProvider fournisseur d'identités
     * @param string $strIdToken jeton d'identité de la session à fermer, facultatif
     * @param string $strRedirect URL de retour après déconnexion, facultative
     * @return string|false URL de déconnexion, false si le fournisseur n'en publie pas
     */
    public static function getlogouturl($objProvider, $strIdToken = '', $strRedirect = '')
    {
        $strError = '';
        $strEndpoint = $objProvider->getendpoint('end_session_endpoint', $strError);

        if ($strEndpoint === false) return false;

        $arrParams = array();

        if ($strIdToken !== '') $arrParams['id_token_hint'] = $strIdToken;
        if ($strRedirect !== '') $arrParams['post_logout_redirect_uri'] = $strRedirect;

        // « state » (OpenID Connect RP-Initiated Logout 1.0 § 2) : obligatoire chez ProConnect,
        // ignoré sans dommage ailleurs ; le retour n'est pas contrôlé, la session étant déjà close
        $arrParams['state'] = self::_randomstring();

        // LemonLDAP::NG demande une confirmation de déconnexion que ce paramètre contourne ;
        // inconnu des autres portails, il se retire par l'option logout_confirm
        if ($objProvider->getconfig('logout_confirm') !== false) $arrParams['confirm'] = 1;

        return $strEndpoint.(strpos($strEndpoint, '?') === false ? '?' : '&').http_build_query($arrParams);
    }

    /**
     * Interroge le point d'accès "introspect" pour vérifier qu'un jeton d'accès
     * est toujours actif. Permet d'aligner la durée de vie de la session
     * applicative sur celle de la session SSO.
     *
     * @param auth_provider $objProvider fournisseur d'identités
     * @param string $strAccessToken jeton d'accès à contrôler
     * @param string $strError message d'erreur en cas d'échec (par référence)
     * @return bool|null true si le jeton est actif, false s'il ne l'est pas,
     *                   null si le contrôle n'a pas pu être réalisé
     */
    public static function introspect($objProvider, $strAccessToken, &$strError = '')
    {
        $strEndpoint = $objProvider->getendpoint('introspection_endpoint', $strError);

        if ($strEndpoint === false) return null;

        $arrData = array('token' => $strAccessToken);
        $arrHeaders = self::clientauth($objProvider, $arrData);

        $strBody = self::http('POST', $strEndpoint, $arrData, $arrHeaders, null, $strError);

        if ($strBody === false) return null;

        $arrResponse = json_decode($strBody, true);

        if (!is_array($arrResponse) || !isset($arrResponse['active'])) {
            $strError = 'Réponse d\'introspection illisible';
            return null;
        }

        return (bool)$arrResponse['active'];
    }

    /**
     * Authentifie le client auprès du fournisseur (point d'accès des jetons, introspection),
     * selon token_endpoint_auth_method.
     *
     * - client_secret_basic : entête Authorization, identifiant et secret encodés en
     *   application/x-www-form-urlencoded avant le base64 (RFC 6749 § 2.3.1) ; le corps
     *   n'est pas modifié (l'échange de code y place client_id lui-même, comme jusqu'ici) ;
     * - client_secret_post : client_id et client_secret dans le corps, sans entête ;
     * - none : client_id seul dans le corps (client public, PKCE indispensable).
     *
     * @param auth_provider $objProvider fournisseur d'identités
     * @param array $arrData corps de la requête, complété (par référence)
     * @return array entêtes HTTP à ajouter à la requête
     */
    public static function clientauth($objProvider, &$arrData)
    {
        $strClientId = (string) $objProvider->getconfig('client_id');
        $strSecret = (string) $objProvider->getconfig('client_secret');

        switch ($objProvider->getclientauthmethod()) {
            case 'client_secret_post':
                $arrData['client_id'] = $strClientId;
                $arrData['client_secret'] = $strSecret;
                return array();

            case 'none':
                $arrData['client_id'] = $strClientId;
                return array();

            default:
                return array('Authorization: Basic '.base64_encode(urlencode($strClientId).':'.urlencode($strSecret)));
        }
    }

    /**
     * Échange le code d'autorisation contre un jeu de jetons.
     *
     * @param auth_provider $objProvider fournisseur d'identités
     * @param string $strCode code d'autorisation
     * @param string $strVerifier vérificateur PKCE
     * @param string $strError message d'erreur en cas d'échec (par référence)
     * @return array|false tableau contenant 'id_token' et 'access_token', false en cas d'échec
     */
    private static function _requesttokens($objProvider, $strCode, $strVerifier, &$strError)
    {
        $strEndpoint = $objProvider->getendpoint('token_endpoint', $strError);

        if ($strEndpoint === false) return false;

        $arrData = array(
            'grant_type'    => 'authorization_code',
            'code'          => $strCode,
            'redirect_uri'  => self::getcallbackurl(),
            'client_id'     => $objProvider->getconfig('client_id')
        );

        // Vérificateur PKCE, si le défi a été envoyé
        if ($objProvider->usespkce()) $arrData['code_verifier'] = $strVerifier;

        // Authentification du client selon la méthode déclarée
        $arrHeaders = self::clientauth($objProvider, $arrData);

        $strBody = self::http('POST', $strEndpoint, $arrData, $arrHeaders, null, $strError);

        if ($strBody === false) {
            $strError = "Échec de l'échange du code d'autorisation ({$strError})";
            return false;
        }

        $arrTokens = json_decode($strBody, true);

        if (!is_array($arrTokens)) {
            $strError = 'Réponse illisible au point d\'accès des jetons';
            return false;
        }

        if (!empty($arrTokens['error'])) {
            $strError = "Le fournisseur a refusé l'échange du code ({$arrTokens['error']})";
            return false;
        }

        if (empty($arrTokens['id_token']) || empty($arrTokens['access_token'])) {
            $strError = 'Jeton d\'identité ou jeton d\'accès absent de la réponse';
            return false;
        }

        return $arrTokens;
    }

    /**
     * Vérifie la signature et les revendications d'un jeton d'identité.
     *
     * En cas d'échec de la vérification de signature, le jeu de clés est
     * rechargé une fois puis la vérification est retentée : c'est le
     * comportement attendu lors d'une rotation de clés côté fournisseur.
     *
     * @param auth_provider $objProvider fournisseur d'identités
     * @param string $strIdToken jeton d'identité
     * @param string $strNonce nonce attendu
     * @param string $strError message d'erreur en cas d'échec (par référence)
     * @return array|false revendications du jeton, false en cas d'échec
     */
    private static function _verifyidtoken($objProvider, $strIdToken, $strNonce, &$strError)
    {
        $arrClaims = false;

        foreach(array(false, true) as $booForceRefresh) {
            $arrJwks = $objProvider->getjwks($booForceRefresh, $strError);

            if ($arrJwks === false) return false;

            $arrClaims = jwt::verify($strIdToken, $arrJwks, $strError);

            if ($arrClaims !== false) break;
        }

        if ($arrClaims === false) {
            $strError = "Jeton d'identité rejeté ({$strError})";
            return false;
        }

        $strIssuer = $objProvider->getissuer($strError);

        if ($strIssuer === false) return false;

        if (!jwt::checkclaims($arrClaims, $strIssuer, $objProvider->getconfig('client_id'), $strNonce, $strError)) {
            $strError = "Jeton d'identité rejeté ({$strError})";
            return false;
        }

        return $arrClaims;
    }

    /**
     * Collecte les revendications au point d'accès "userinfo".
     *
     * La réponse peut être au format JSON ou, comme l'annonce le guide de
     * raccordement du fournisseur d'identité, sous la forme d'un JWT signé. Les deux formes
     * sont traitées.
     *
     * @param auth_provider $objProvider fournisseur d'identités
     * @param string $strAccessToken jeton d'accès
     * @param string $strError message d'erreur en cas d'échec (par référence)
     * @return array|false revendications, false en cas d'échec
     */
    private static function _requestuserinfo($objProvider, $strAccessToken, &$strError)
    {
        $strEndpoint = $objProvider->getendpoint('userinfo_endpoint', $strError);

        if ($strEndpoint === false) return false;

        $strContentType = '';

        $strBody = self::http(
            'GET',
            $strEndpoint,
            null,
            array("Authorization: Bearer {$strAccessToken}", 'Accept: application/json, application/jwt'),
            null,
            $strError,
            $strContentType
        );

        if ($strBody === false) {
            $strError = "Échec de la collecte des données utilisateur ({$strError})";
            return false;
        }

        $strBody = trim($strBody);

        // Réponse signée : le corps est un jeton compact, pas du JSON
        if (stripos($strContentType, 'application/jwt') !== false || preg_match('@^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]*$@', $strBody)) {
            $arrClaims = false;

            foreach(array(false, true) as $booForceRefresh) {
                $arrJwks = $objProvider->getjwks($booForceRefresh, $strError);

                if ($arrJwks === false) return false;

                $arrClaims = jwt::verify($strBody, $arrJwks, $strError);

                if ($arrClaims !== false) break;
            }

            if ($arrClaims === false) {
                $strError = "Réponse userinfo signée rejetée ({$strError})";
                return false;
            }

            return $arrClaims;
        }

        $arrClaims = json_decode($strBody, true);

        if (!is_array($arrClaims)) {
            $strError = 'Réponse illisible au point d\'accès userinfo';
            return false;
        }

        return $arrClaims;
    }

    /**
     * Construit un "Request Object" signé (RFC 9101) portant les paramètres
     * de la requête d'autorisation.
     *
     * @param auth_provider $objProvider fournisseur d'identités
     * @param array $arrParams paramètres de la requête d'autorisation
     * @param string $strError message d'erreur en cas d'échec (par référence)
     * @return string|false jeton signé, false en cas d'échec
     */
    private static function _buildrequestobject($objProvider, $arrParams, &$strError)
    {
        $arrConfig = $objProvider->getconfig('request_object');

        if (!is_readable($arrConfig['private_key'])) {
            $strError = "Clé privée de signature illisible ({$arrConfig['private_key']})";
            return false;
        }

        $strKey = file_get_contents($arrConfig['private_key']);

        if ($strKey === false) {
            $strError = 'Lecture de la clé privée de signature impossible';
            return false;
        }

        $strIssuer = $objProvider->getissuer($strError);

        if ($strIssuer === false) return false;

        $intNow = time();

        // iss/aud sont inversés par rapport au jeton d'identité : c'est ici le
        // client qui s'adresse au fournisseur.
        $arrPayload = array_merge(
            $arrParams,
            array(
                'iss' => $objProvider->getconfig('client_id'),
                'aud' => $strIssuer,
                'iat' => $intNow,
                'exp' => $intNow + 300,
                'jti' => self::_randomstring(16)
            )
        );

        $strToken = jwt::sign($arrPayload, $strKey, $arrConfig['alg'], $arrConfig['kid']);

        if ($strToken === false) {
            $strError = 'Signature de la requête d\'autorisation impossible';
            return false;
        }

        return $strToken;
    }

    /**
     * Exécute un appel HTTP vers le fournisseur d'identités.
     *
     * La vérification du certificat du pair est systématiquement active : elle
     * ne doit jamais être désactivée, y compris en développement.
     *
     * @param string $strMethod méthode HTTP (GET ou POST)
     * @param string $strUrl URL appelée
     * @param array|null $arrData données transmises en corps de requête (POST)
     * @param array $arrHeaders entêtes HTTP supplémentaires
     * @param string|null $strBasicAuth couple "identifiant:secret" pour l'authentification HTTP Basic
     * @param string $strError message d'erreur en cas d'échec (par référence)
     * @param string $strContentType type de contenu de la réponse (par référence)
     * @return string|false corps de la réponse, false en cas d'échec
     */
    public static function http($strMethod, $strUrl, $arrData = null, $arrHeaders = array(), $strBasicAuth = null, &$strError = '', &$strContentType = '')
    {
        $rscCurl = curl_init();

        if ($rscCurl === false) {
            $strError = 'Initialisation cURL impossible';
            return false;
        }

        curl_setopt($rscCurl, CURLOPT_URL, $strUrl);
        curl_setopt($rscCurl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($rscCurl, CURLOPT_TIMEOUT, self::HTTP_TIMEOUT);
        curl_setopt($rscCurl, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($rscCurl, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($rscCurl, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($rscCurl, CURLOPT_FOLLOWLOCATION, false);

        if (defined('_PLOOPI_AUTH_CA_BUNDLE') && _PLOOPI_AUTH_CA_BUNDLE != '') curl_setopt($rscCurl, CURLOPT_CAINFO, _PLOOPI_AUTH_CA_BUNDLE);

        if ($strMethod == 'POST') {
            curl_setopt($rscCurl, CURLOPT_POST, true);
            curl_setopt($rscCurl, CURLOPT_POSTFIELDS, http_build_query((array)$arrData));
        }

        if (!is_null($strBasicAuth)) {
            curl_setopt($rscCurl, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
            curl_setopt($rscCurl, CURLOPT_USERPWD, $strBasicAuth);
        }

        if (!empty($arrHeaders)) curl_setopt($rscCurl, CURLOPT_HTTPHEADER, $arrHeaders);

        $strBody = curl_exec($rscCurl);
        $intStatus = curl_getinfo($rscCurl, CURLINFO_HTTP_CODE);
        $strContentType = (string)curl_getinfo($rscCurl, CURLINFO_CONTENT_TYPE);
        $strCurlError = curl_error($rscCurl);

        // Pas de curl_close() : sans effet depuis PHP 8.0, obsolète en 8.5 ; la poignée
        // est libérée en sortie de méthode.

        if ($strBody === false) {
            $strError = "Appel HTTP en échec ({$strCurlError})";
            return false;
        }

        if ($intStatus < 200 || $intStatus >= 300) {
            $strError = "Réponse HTTP {$intStatus} sur {$strUrl}";
            return false;
        }

        return $strBody;
    }

    /**
     * Produit une chaîne aléatoire cryptographiquement sûre, encodée en base64url.
     *
     * @param int $intBytes nombre d'octets d'entropie
     * @return string chaîne aléatoire
     */
    private static function _randomstring($intBytes = 32)
    {
        return jwt::base64url_encode(random_bytes($intBytes));
    }
}
