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
 * Raccordement en mode "Reverse Proxy".
 *
 * Dans ce mode, l'application n'est jamais jointe directement : toutes les
 * requêtes traversent un Reverse Proxy SSO qui porte un agent (handler)
 * LemonLDAP::NG. Celui-ci authentifie l'utilisateur, calcule les règles d'accès
 * et transmet les données d'identité dans des entêtes HTTP.
 *
 * Deux règles de sécurité structurent cette classe, l'une et l'autre imposées
 * par le guide de raccordement du fournisseur d'identité :
 *
 * 1. Filtrage des adresses IP entrantes. Seuls les Reverse Proxies SSO peuvent
 *    joindre l'application, faute de quoi n'importe qui pourrait forger les
 *    entêtes d'identité et se faire passer pour un utilisateur quelconque
 *    (« attaque par contournement SSO »). Le contrôle porte sur REMOTE_ADDR,
 *    c'est-à-dire sur le pair direct, et jamais sur un entête transmis.
 *
 * 2. Relecture des entêtes à chaque requête. Si l'identité portée par les
 *    entêtes ne correspond plus à celle de la session applicative, c'est le
 *    cookie applicatif qui doit être détruit, jamais le cookie SSO. Sans cela,
 *    sur un poste partagé, un second utilisateur authentifié sur le SSO serait
 *    vu par l'application sous l'identité du premier.
 *
 * @package ploopi
 * @subpackage auth
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

class auth_proxy
{
    /**
     * Renvoie la configuration normalisée du mode Reverse Proxy
     *
     * @return array configuration
     */
    public static function getconfig()
    {
        $arrConfig = (defined('_PLOOPI_AUTH_PROXY') && is_array(_PLOOPI_AUTH_PROXY)) ? _PLOOPI_AUTH_PROXY : array();

        return array_merge(
            array(
                'header_uid'      => 'SSO-UID',
                'header_provider' => 'SSO-RATTACHEMENT',
                'trusted_proxies' => '',
                'logout_url'      => ''
            ),
            $arrConfig
        );
    }

    /**
     * Renvoie l'URL de déconnexion du Reverse Proxy SSO déclarée par l'administrateur.
     *
     * Seuls les schémas http(s) sont acceptés : la valeur alimente une redirection
     * sortante.
     *
     * @return string URL, chaîne vide si aucune URL exploitable n'est déclarée
     */
    public static function getlogouturl()
    {
        $arrConfig = self::getconfig();

        $strUrl = is_string($arrConfig['logout_url']) ? trim($arrConfig['logout_url']) : '';

        return preg_match('@^https?://[^\s]+$@i', $strUrl) ? $strUrl : '';
    }

    /**
     * Lit une valeur d'identité dans les entêtes HTTP de la requête courante.
     *
     * Le nom de l'entête est normalisé selon la convention CGI : les tirets
     * deviennent des soulignés et le tout est préfixé par HTTP_.
     *
     * @param string $strHeader nom de l'entête tel que transmis par le SSO
     * @return string valeur de l'entête, chaîne vide s'il est absent
     */
    public static function getheader($strHeader)
    {
        $strKey = 'HTTP_'.strtoupper(str_replace('-', '_', $strHeader));

        return isset($_SERVER[$strKey]) ? trim($_SERVER[$strKey]) : '';
    }

    /**
     * Renvoie l'identité transmise par le Reverse Proxy pour la requête courante.
     *
     * @return array tableau ['uid' => string, 'provider' => string]
     */
    public static function getidentity()
    {
        $arrConfig = self::getconfig();

        return array(
            'uid'      => self::getheader($arrConfig['header_uid']),
            'provider' => self::getheader($arrConfig['header_provider'])
        );
    }

    /**
     * Vérifie que la requête courante provient bien d'un Reverse Proxy SSO déclaré.
     *
     * Le contrôle porte volontairement sur REMOTE_ADDR : un entête de type
     * X-Forwarded-For est forgeable par le client et ne prouve rien.
     *
     * Une liste vide refuse toute requête : sans filtrage, n'importe quel client
     * joignant directement l'application pourrait forger l'entête d'identité et
     * usurper un compte. Pour ouvrir volontairement (développement), déclarer
     * '0.0.0.0/0' ; le filtrage réseau reste alors à la charge de l'infrastructure.
     *
     * @return bool true si la requête est acceptable
     */
    public static function ischecked()
    {
        $arrConfig = self::getconfig();

        $mixRules = $arrConfig['trusted_proxies'];

        if (empty($mixRules)) {
            error::syslog(LOG_ERR, 'SSO (Reverse Proxy) : aucune adresse de confiance déclarée (trusted_proxies), toutes les requêtes sont refusées');
            return false;
        }

        $strRemote = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';

        if ($strRemote === '') return false;

        foreach((array)$mixRules as $strRule) {
            if (self::ipmatch($strRemote, trim($strRule))) return true;
        }

        return false;
    }

    /**
     * Compare une adresse IP à une règle.
     *
     * Trois formes de règle sont acceptées :
     * - une adresse exacte             : 10.20.129.131
     * - une notation CIDR              : 10.20.129.0/24
     * - un préfixe avec joker          : 10.20.129.* (ou 10.20.*.*)
     *
     * Le joker ne remplace que des octets entiers en fin d'adresse : une règle
     * comme 10.*.0.1 désignerait sinon l'intervalle 10.0.0.1 - 10.255.0.1, bien plus
     * large que ce qu'elle laisse lire. Une règle mal formée est refusée et journalisée.
     *
     * @param string $strIp adresse à tester
     * @param string $strRule règle
     * @return bool true si l'adresse correspond à la règle
     */
    public static function ipmatch($strIp, $strRule)
    {
        if ($strRule === '' || $strIp === '') return false;

        // Comparaison littérale : couvre l'adresse exacte, y compris en IPv6
        if (strcasecmp($strIp, $strRule) === 0) return true;

        $intIp = ip2long($strIp);

        // Au-delà, seul l'IPv4 est traité
        if ($intIp === false) return false;

        // Notation CIDR
        if (strpos($strRule, '/') !== false) {
            list($strSubnet, $strBits) = explode('/', $strRule, 2);

            $intSubnet = ip2long($strSubnet);

            if ($intSubnet === false || !is_numeric($strBits)) return false;

            $intBits = (int)$strBits;

            if ($intBits < 0 || $intBits > 32) return false;
            if ($intBits === 0) return true;

            $intMask = -1 << (32 - $intBits);

            return ($intIp & $intMask) === ($intSubnet & $intMask);
        }

        // Préfixe avec joker : octets entiers, en fin de règle seulement
        if (strpos($strRule, '*') !== false) {
            if (!preg_match('/^(\d{1,3}\.){1,3}\*(\.\*)*$/D', $strRule) || substr_count($strRule, '.') != 3) {
                error::syslog(LOG_ERR, "SSO (Reverse Proxy) : règle d'adresse « {$strRule} » ignorée (joker accepté en fin de règle seulement, par exemple 10.20.129.*)");
                return false;
            }

            $intStart = ip2long(str_replace('*', '0', $strRule));
            $intEnd = ip2long(str_replace('*', '255', $strRule));

            if ($intStart === false || $intEnd === false) return false;

            // Comparaison non signée : les adresses au-delà de 127.255.255.255 sont négatives
            return (sprintf('%u', $intIp) >= sprintf('%u', $intStart) && sprintf('%u', $intIp) <= sprintf('%u', $intEnd));
        }

        return false;
    }
}
