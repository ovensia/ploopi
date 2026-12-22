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
 * Description d'un fournisseur d'identités OpenID Connect.
 *
 * Normalise la configuration déclarée dans _PLOOPI_AUTH_PROVIDERS, résout le
 * document de découverte (/.well-known/openid-configuration) et le jeu de clés
 * publiques (JWKS), en mettant l'un et l'autre en cache sur disque.
 *
 * Écrire le client sur la découverte plutôt que sur des URL codées en dur est
 * ce qui permet au même code de fonctionner sur Keycloak (développement) et sur
 * LemonLDAP::NG (plateformes SSO visées).
 *
 * @package ploopi
 * @subpackage auth
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

class auth_provider
{
    /**
     * Durée de validité du cache de découverte et du cache JWKS, en secondes.
     */
    const CACHE_LIFETIME = 3600;

    /**
     * Identifiant interne du fournisseur (clé de _PLOOPI_AUTH_PROVIDERS)
     * @var string
     */
    private $strId;

    /**
     * Configuration normalisée
     * @var array
     */
    private $arrConfig;

    /**
     * Document de découverte, chargé à la demande
     * @var array|null
     */
    private $arrDiscovery = null;

    /**
     * Portées déclarées autrement qu'en tableau (remplacées par openid)
     * @var bool
     */
    private $booScopesInvalides = false;

    /**
     * Instances déjà construites, indexées par identifiant
     * @var array
     */
    private static $arrInstances = array();

    /**
     * Constructeur
     *
     * @param string $strId identifiant du fournisseur
     * @param array $arrConfig configuration brute
     */
    public function __construct($strId, $arrConfig)
    {
        $this->strId = $strId;

        $this->arrConfig = array_merge(
            array(
                'label'          => $strId,
                // Portail d'appariement des comptes (ploopi_user.sso_provider) ; à défaut, l'identifiant
                'portail'        => '',
                'discovery'      => '',
                'issuer'         => '',
                'client_id'      => '',
                'client_secret'  => '',
                // Authentification du client au point d'accès des jetons
                'token_endpoint_auth_method' => 'client_secret_basic',
                // PKCE dans la demande d'autorisation
                'use_pkce'       => true,
                // confirm=1 à la déconnexion (LemonLDAP::NG) ; false pour un autre portail
                'logout_confirm' => true,
                'scopes'         => array('openid'),
                'claim_uid'      => 'SSO_UID',
                'claim_provider' => 'SSO_RATTACHEMENT',
                'return_url'     => '',
                'acr_values'     => '',
                'acr_required'   => array(),
                'rattachement_map' => array(),
                'amr_required'   => array(),
                'request_object' => array()
            ),
            $arrConfig
        );

        $this->arrConfig['request_object'] = array_merge(
            array(
                'enabled'     => false,
                'private_key' => '',
                'alg'         => 'RS256',
                'kid'         => ''
            ),
            is_array($this->arrConfig['request_object']) ? $this->arrConfig['request_object'] : array()
        );

        // Portées mal déclarées : signalées par validate(), seule openid est demandée
        $this->booScopesInvalides = !is_array($this->arrConfig['scopes']);
        if ($this->booScopesInvalides) $this->arrConfig['scopes'] = array('openid');

        // Le scope openid est obligatoire en OpenID Connect
        if (!in_array('openid', $this->arrConfig['scopes'])) array_unshift($this->arrConfig['scopes'], 'openid');
    }

    /**
     * Renvoie la liste des fournisseurs déclarés dans la configuration
     *
     * @return array tableau d'objets auth_provider indexés par identifiant
     */
    public static function getall()
    {
        if (!defined('_PLOOPI_AUTH_PROVIDERS') || !is_array(_PLOOPI_AUTH_PROVIDERS)) return array();

        $arrProviders = array();

        foreach(_PLOOPI_AUTH_PROVIDERS as $strId => $arrConfig) {
            if (!is_array($arrConfig)) continue;
            $arrProviders[$strId] = self::get($strId);
        }

        return $arrProviders;
    }

    /**
     * Renvoie un fournisseur par son identifiant
     *
     * @param string $strId identifiant du fournisseur, chaîne vide pour le fournisseur par défaut
     * @return auth_provider|false le fournisseur, false s'il n'est pas déclaré
     */
    public static function get($strId = '')
    {
        if (!defined('_PLOOPI_AUTH_PROVIDERS') || !is_array(_PLOOPI_AUTH_PROVIDERS)) return false;

        if ($strId === '') $strId = self::getdefaultid();

        if (!isset(_PLOOPI_AUTH_PROVIDERS[$strId])) return false;

        if (!isset(self::$arrInstances[$strId])) {
            self::$arrInstances[$strId] = new self($strId, _PLOOPI_AUTH_PROVIDERS[$strId]);
        }

        return self::$arrInstances[$strId];
    }

    /**
     * Renvoie l'identifiant du fournisseur par défaut.
     * Il s'agit de _PLOOPI_AUTH_DEFAULT_PROVIDER s'il est défini et déclaré,
     * du premier fournisseur déclaré sinon.
     *
     * @return string identifiant, chaîne vide si aucun fournisseur n'est déclaré
     */
    public static function getdefaultid()
    {
        if (!defined('_PLOOPI_AUTH_PROVIDERS') || !is_array(_PLOOPI_AUTH_PROVIDERS) || empty(_PLOOPI_AUTH_PROVIDERS)) return '';

        if (defined('_PLOOPI_AUTH_DEFAULT_PROVIDER') && isset(_PLOOPI_AUTH_PROVIDERS[_PLOOPI_AUTH_DEFAULT_PROVIDER])) {
            return _PLOOPI_AUTH_DEFAULT_PROVIDER;
        }

        $arrKeys = array_keys(_PLOOPI_AUTH_PROVIDERS);

        return reset($arrKeys);
    }

    /**
     * Identifiant interne du fournisseur
     * @return string
     */
    public function getid() { return $this->strId; }

    /**
     * Méthodes d'authentification du client acceptées pour token_endpoint_auth_method
     * (RFC 7591 § 2) : secret en HTTP Basic, secret dans le corps, aucune (client public).
     */
    const CLIENT_AUTH_METHODS = array('client_secret_basic', 'client_secret_post', 'none');

    /**
     * Méthode d'authentification du client au point d'accès des jetons.
     *
     * ProConnect attend le secret dans le corps (client_secret_post) ; Keycloak et
     * LemonLDAP::NG acceptent les deux. Une valeur inconnue est journalisée et ramenée
     * au défaut, client_secret_basic.
     *
     * @return string une valeur de self::CLIENT_AUTH_METHODS
     */
    public function getclientauthmethod()
    {
        $mixMethod = $this->arrConfig['token_endpoint_auth_method'];

        if (is_string($mixMethod) && in_array($mixMethod, self::CLIENT_AUTH_METHODS, true)) return $mixMethod;

        if ($mixMethod !== '' && $mixMethod !== null) {
            error::syslog(LOG_WARNING, "SSO (OIDC) : token_endpoint_auth_method inconnue pour le fournisseur « {$this->strId} », client_secret_basic retenue");
        }

        return 'client_secret_basic';
    }

    /**
     * Contrôle la configuration du fournisseur, sans appel réseau.
     *
     * Les erreurs empêchent toute authentification par ce fournisseur : elles sont
     * journalisées à la première utilisation, et le visiteur reçoit « service
     * indisponible ». Les avertissements sont journalisés sans bloquer. La découverte
     * et les clés du portail se vérifient avec tools/test_oidc_live.php.
     *
     * @return array array('erreurs' => string[], 'avertissements' => string[])
     */
    public function validate()
    {
        $arrErreurs = array();
        $arrAvertissements = array();

        $strDiscovery = is_string($this->arrConfig['discovery']) ? trim($this->arrConfig['discovery']) : '';
        $arrUrl = $strDiscovery === '' ? false : @parse_url($strDiscovery);

        if ($strDiscovery === '') $arrErreurs[] = 'discovery absente';
        elseif (!is_array($arrUrl) || empty($arrUrl['host']) || !in_array(strtolower(isset($arrUrl['scheme']) ? $arrUrl['scheme'] : ''), array('http', 'https'), true)) $arrErreurs[] = 'discovery n\'est pas une URL http(s)';
        elseif (strtolower($arrUrl['scheme']) !== 'https' && !in_array(strtolower($arrUrl['host']), array('localhost', '127.0.0.1', '[::1]'), true)) $arrAvertissements[] = 'discovery en http hors poste local : le portail n\'est pas authentifié par TLS';

        if (!is_string($this->arrConfig['client_id']) || trim($this->arrConfig['client_id']) === '') $arrErreurs[] = 'client_id absent';

        $mixMethod = $this->arrConfig['token_endpoint_auth_method'];
        if (!is_string($mixMethod) || !in_array($mixMethod, self::CLIENT_AUTH_METHODS, true)) {
            $arrErreurs[] = 'token_endpoint_auth_method inconnue (attendu : '.implode(', ', self::CLIENT_AUTH_METHODS).')';
        }
        elseif ($mixMethod === 'none') {
            if (!$this->usespkce()) $arrErreurs[] = 'client public (token_endpoint_auth_method none) sans PKCE : le code d\'autorisation suffirait à obtenir les jetons';
        }
        else {
            $strSecret = is_string($this->arrConfig['client_secret']) ? $this->arrConfig['client_secret'] : '';
            if ($strSecret === '') $arrErreurs[] = 'client_secret absent';
            elseif (strlen($strSecret) < 32) $arrAvertissements[] = 'client_secret de moins de 32 caractères';
        }

        if ($this->booScopesInvalides) $arrAvertissements[] = 'scopes n\'est pas un tableau : seule la portée openid est demandée';

        if (!empty($this->arrConfig['request_object']['enabled'])) {
            $strCle = (string) $this->arrConfig['request_object']['private_key'];
            if ($strCle === '' || !is_readable($strCle)) $arrErreurs[] = 'request_object activé sans clé privée lisible';
            if (!in_array($this->arrConfig['request_object']['alg'], array('RS256', 'RS384', 'RS512'), true)) $arrErreurs[] = 'request_object : algorithme non pris en charge (RS256, RS384 ou RS512)';
        }

        return array('erreurs' => $arrErreurs, 'avertissements' => $arrAvertissements);
    }

    /**
     * Indique si la demande d'autorisation porte un défi PKCE.
     *
     * PKCE reste actif sauf désactivation explicite (use_pkce à false), à réserver à un
     * portail qui refuse les paramètres code_challenge.
     *
     * @return bool
     */
    public function usespkce()
    {
        return $this->arrConfig['use_pkce'] !== false;
    }

    /**
     * Portail d'appariement des comptes (ploopi_user.sso_provider).
     *
     * Un compte n'est ouvert que par le portail auquel il est lié. Plusieurs entrées de
     * _PLOOPI_AUTH_PROVIDERS qui désignent le même fournisseur d'identité (même realm, avec
     * des exigences d'authentification différentes) déclarent la même valeur « portail » :
     * elles publient les mêmes identifiants pour les mêmes personnes. À défaut, chaque entrée
     * est son propre portail.
     *
     * @return string
     */
    public function getportail()
    {
        $strPortail = is_string($this->arrConfig['portail']) ? trim($this->arrConfig['portail']) : '';

        // Borné à la colonne ploopi_user.sso_provider (64 caractères)
        return mb_substr($strPortail !== '' ? $strPortail : (string) $this->strId, 0, 64);
    }

    /**
     * Lit une revendication, par son nom ou par un chemin pointé dans un objet
     * (« custom.matricule » : propriété matricule de l'objet custom que publie ProConnect avec la
     * portée custom). Un nom qui contient lui-même un point est lu tel quel en priorité.
     *
     * @param array $arrClaims revendications
     * @param string $strPath nom ou chemin
     * @return string valeur, sans espaces autour ; chaîne vide si absente ou non scalaire
     */
    public static function claim($arrClaims, $strPath)
    {
        $mixValue = null;

        if (array_key_exists($strPath, $arrClaims)) $mixValue = $arrClaims[$strPath];
        else
        {
            $mixValue = $arrClaims;
            foreach (explode('.', $strPath) as $strKey)
            {
                if (!is_array($mixValue) || !array_key_exists($strKey, $mixValue)) return '';
                $mixValue = $mixValue[$strKey];
            }
        }

        return is_scalar($mixValue) ? trim((string) $mixValue) : '';
    }

    /**
     * Traduit la valeur brute du rattachement (revendication claim_provider, par
     * exemple idp_id chez ProConnect) par la table rattachement_map. La clé « * »
     * sert à défaut ; sans table, ou sans correspondance ni défaut, la valeur brute
     * est conservée.
     *
     * @param string $strRaw valeur brute
     * @return string rattachement
     */
    public function rattachement($strRaw)
    {
        $arrMap = (array) $this->arrConfig['rattachement_map'];

        if (isset($arrMap[$strRaw])) return (string) $arrMap[$strRaw];
        if (isset($arrMap['*'])) return (string) $arrMap['*'];

        return $strRaw;
    }

    /**
     * Libellé affichable du fournisseur
     * @return string
     */
    public function getlabel() { return $this->arrConfig['label']; }

    /**
     * Renvoie une entrée de configuration
     *
     * @param string $strName nom de l'entrée
     * @param mixed $mixDefault valeur renvoyée si l'entrée n'existe pas
     * @return mixed valeur de l'entrée
     */
    public function getconfig($strName, $mixDefault = null)
    {
        return isset($this->arrConfig[$strName]) ? $this->arrConfig[$strName] : $mixDefault;
    }

    /**
     * Indique si le fournisseur exige un "Request Object" signé (RFC 9101)
     * @return bool
     */
    public function usesrequestobject()
    {
        return !empty($this->arrConfig['request_object']['enabled']) && !empty($this->arrConfig['request_object']['private_key']);
    }

    /**
     * Renvoie le document de découverte OpenID Connect du fournisseur.
     *
     * @param string $strError message d'erreur en cas d'échec (par référence)
     * @return array|false document décodé, false en cas d'échec
     */
    public function getdiscovery(&$strError = '')
    {
        if (!is_null($this->arrDiscovery)) return $this->arrDiscovery;

        if (empty($this->arrConfig['discovery'])) {
            $strError = "URL de découverte absente pour le fournisseur « {$this->strId} »";
            return false;
        }

        $arrDocument = $this->_getcached('discovery', $this->arrConfig['discovery'], $strError);

        if ($arrDocument === false) return false;

        // L'émetteur annoncé fait foi ; il est comparé à la valeur attendue si elle est configurée
        if (!empty($this->arrConfig['issuer']) && (empty($arrDocument['issuer']) || $arrDocument['issuer'] !== $this->arrConfig['issuer'])) {
            $strError = "L'émetteur annoncé par le fournisseur « {$this->strId} » ne correspond pas à la configuration";
            return false;
        }

        $this->arrDiscovery = $arrDocument;

        return $this->arrDiscovery;
    }

    /**
     * Renvoie une URL de point d'accès publiée par le document de découverte
     *
     * @param string $strName nom du point d'accès (ex: authorization_endpoint)
     * @param string $strError message d'erreur en cas d'échec (par référence)
     * @return string|false URL, false si le point d'accès n'est pas publié
     */
    public function getendpoint($strName, &$strError = '')
    {
        $arrDiscovery = $this->getdiscovery($strError);

        if ($arrDiscovery === false) return false;

        if (empty($arrDiscovery[$strName])) {
            $strError = "Le fournisseur « {$this->strId} » ne publie pas de point d'accès « {$strName} »";
            return false;
        }

        return $arrDiscovery[$strName];
    }

    /**
     * Renvoie l'émetteur (issuer) du fournisseur
     *
     * @param string $strError message d'erreur en cas d'échec (par référence)
     * @return string|false émetteur, false en cas d'échec
     */
    public function getissuer(&$strError = '')
    {
        $arrDiscovery = $this->getdiscovery($strError);

        if ($arrDiscovery === false) return false;

        if (empty($arrDiscovery['issuer'])) {
            $strError = "Le fournisseur « {$this->strId} » ne publie pas d'émetteur";
            return false;
        }

        return $arrDiscovery['issuer'];
    }

    /**
     * Renvoie le jeu de clés publiques du fournisseur
     *
     * @param bool $booForceRefresh true pour ignorer le cache (rotation de clés)
     * @param string $strError message d'erreur en cas d'échec (par référence)
     * @return array|false jeu de clés décodé, false en cas d'échec
     */
    public function getjwks($booForceRefresh = false, &$strError = '')
    {
        $strUrl = $this->getendpoint('jwks_uri', $strError);

        if ($strUrl === false) return false;

        return $this->_getcached('jwks', $strUrl, $strError, $booForceRefresh);
    }

    /**
     * Récupère un document JSON distant avec mise en cache sur disque.
     *
     * @param string $strKind nature du document (utilisée dans le nom du fichier de cache)
     * @param string $strUrl URL du document
     * @param string $strError message d'erreur en cas d'échec (par référence)
     * @param bool $booForceRefresh true pour ignorer le cache existant
     * @return array|false document décodé, false en cas d'échec
     */
    private function _getcached($strKind, $strUrl, &$strError, $booForceRefresh = false)
    {
        $strFile = $this->_getcachefile($strKind);

        if (!$booForceRefresh && !empty($strFile) && file_exists($strFile) && (time() - filemtime($strFile)) < self::CACHE_LIFETIME) {
            $arrDocument = json_decode((string)@file_get_contents($strFile), true);
            if (is_array($arrDocument)) return $arrDocument;
        }

        $strBody = oidc::http('GET', $strUrl, null, array(), null, $strError);

        if ($strBody === false) {
            // En cas d'indisponibilité du fournisseur, un cache périmé vaut mieux qu'une panne
            if (!empty($strFile) && file_exists($strFile)) {
                $arrDocument = json_decode((string)@file_get_contents($strFile), true);
                if (is_array($arrDocument)) {
                    error::syslog(LOG_WARNING, "SSO : document « {$strKind} » du fournisseur « {$this->strId} » servi depuis un cache périmé ({$strError})");
                    return $arrDocument;
                }
            }

            return false;
        }

        $arrDocument = json_decode($strBody, true);

        if (!is_array($arrDocument)) {
            $strError = "Réponse illisible pour le document « {$strKind} » du fournisseur « {$this->strId} »";
            return false;
        }

        if (!empty($strFile)) @file_put_contents($strFile, json_encode($arrDocument), LOCK_EX);

        return $arrDocument;
    }

    /**
     * Construit le chemin du fichier de cache d'un document
     *
     * @param string $strKind nature du document
     * @return string chemin absolu, chaîne vide si le cache n'est pas utilisable
     */
    private function _getcachefile($strKind)
    {
        if (!defined('_PLOOPI_PATHCACHE') || !is_dir(_PLOOPI_PATHCACHE) || !is_writable(_PLOOPI_PATHCACHE)) return '';

        return _PLOOPI_PATHCACHE._PLOOPI_SEP.'oidc_'.$strKind.'_'.hash('sha256', $this->strId.'/'.$this->arrConfig['discovery']).'.json';
    }
}
