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
 * Manipulation des jetons JWT (RFC 7519) et des jeux de clés JWKS (RFC 7517).
 *
 * Fournit le décodage, la vérification de signature et la signature de jetons.
 * Seuls les algorithmes asymétriques de la famille RS (RSASSA-PKCS1-v1_5) sont
 * supportés : les algorithmes de type HS sont explicitement interdits par la
 * politique de sécurité du fournisseur d'identité.
 *
 * S'appuie uniquement sur l'extension openssl, déjà requise par Ploopi.
 * Aucune dépendance Composer supplémentaire n'est introduite.
 *
 * Contrôles de verify() : algorithme RS* imposé, clé de signature
 * (use) de type RSA (kty, et type réel de la clé d'un certificat x5c), algorithme de
 * la clé (alg) identique à celui du jeton s'il est déclaré, kid. Volontairement non
 * contrôlés : l'entête « typ », facultatif (RFC 7519 § 5.1) et omis par la plupart
 * des portails pour un jeton d'identité ; « at_hash », facultatif dans le flux
 * Authorization Code (OpenID Connect Core § 3.1.3.6), le jeton d'accès étant reçu
 * directement du point d'accès des jetons, par TLS. Les revendications (iss, aud,
 * exp, nonce…) sont contrôlées par checkclaims() et par ploopi\oidc.
 *
 * @package ploopi
 * @subpackage jwt
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

class jwt
{
    /**
     * Algorithmes de signature supportés.
     * Les algorithmes symétriques (HS*) sont volontairement absents.
     *
     * @var array
     */
    private static $arrAlgos = array(
        'RS256' => OPENSSL_ALGO_SHA256,
        'RS384' => OPENSSL_ALGO_SHA384,
        'RS512' => OPENSSL_ALGO_SHA512
    );

    /**
     * Tolérance en secondes appliquée aux contrôles temporels (exp, iat, nbf).
     *
     * @var int
     */
    private static $intLeeway = 60;

    /**
     * Encode une chaîne en base64url (RFC 7515 annexe C)
     *
     * @param string $strData données à encoder
     * @return string chaîne encodée
     */
    public static function base64url_encode($strData)
    {
        return rtrim(strtr(base64_encode($strData), '+/', '-_'), '=');
    }

    /**
     * Décode une chaîne base64url
     *
     * @param string $strData chaîne encodée
     * @return string|false données décodées, false si la chaîne est invalide
     */
    public static function base64url_decode($strData)
    {
        $strData = strtr($strData, '-_', '+/');
        $intPad = strlen($strData) % 4;
        if ($intPad) $strData .= str_repeat('=', 4 - $intPad);

        return base64_decode($strData, true);
    }

    /**
     * Découpe un jeton en ses trois segments et décode l'entête et la charge utile.
     * Ne réalise aucune vérification de signature.
     *
     * @param string $strToken jeton au format compact (header.payload.signature)
     * @return array|false tableau ['header' => array, 'payload' => array, 'signature' => string, 'signed' => string], false si le format est invalide
     */
    public static function parse($strToken)
    {
        if (!is_string($strToken)) return false;

        $arrSegments = explode('.', $strToken);
        if (sizeof($arrSegments) != 3) return false;

        $strHeader = self::base64url_decode($arrSegments[0]);
        $strPayload = self::base64url_decode($arrSegments[1]);
        $strSignature = self::base64url_decode($arrSegments[2]);

        if ($strHeader === false || $strPayload === false || $strSignature === false) return false;

        $arrHeader = json_decode($strHeader, true);
        $arrPayload = json_decode($strPayload, true);

        if (!is_array($arrHeader) || !is_array($arrPayload)) return false;

        return array(
            'header'    => $arrHeader,
            'payload'   => $arrPayload,
            'signature' => $strSignature,
            'signed'    => "{$arrSegments[0]}.{$arrSegments[1]}"
        );
    }

    /**
     * Vérifie la signature d'un jeton à partir d'un jeu de clés JWKS.
     *
     * La clé est sélectionnée par le 'kid' de l'entête du jeton lorsqu'il est
     * présent ; à défaut toutes les clés de signature du jeu sont essayées.
     *
     * @param string $strToken jeton au format compact
     * @param array $arrJwks jeu de clés décodé (tableau associatif contenant 'keys')
     * @param string $strError message d'erreur en cas d'échec (par référence)
     * @return array|false charge utile du jeton si la signature est valide, false sinon
     */
    public static function verify($strToken, $arrJwks, &$strError = '')
    {
        $arrToken = self::parse($strToken);

        if ($arrToken === false) {
            $strError = 'Format de jeton invalide';
            return false;
        }

        $strAlg = isset($arrToken['header']['alg']) ? $arrToken['header']['alg'] : '';

        if (!isset(self::$arrAlgos[$strAlg])) {
            $strError = "Algorithme de signature non supporté ou interdit ({$strAlg})";
            return false;
        }

        if (empty($arrJwks['keys']) || !is_array($arrJwks['keys'])) {
            $strError = 'Jeu de clés JWKS vide ou invalide';
            return false;
        }

        $strKid = isset($arrToken['header']['kid']) ? $arrToken['header']['kid'] : null;
        $booFound = false;

        foreach($arrJwks['keys'] as $arrKey) {
            if (!is_array($arrKey)) continue;

            // Une clé explicitement destinée au chiffrement ne signe pas
            if (isset($arrKey['use']) && $arrKey['use'] != 'sig') continue;

            // Sélection par identifiant de clé si le jeton en fournit un
            if (!is_null($strKid) && isset($arrKey['kid']) && $arrKey['kid'] != $strKid) continue;

            // Clé d'un autre type, ou déclarée pour un autre algorithme que celui du jeton
            // (RFC 7517 § 4.1 et 4.4) : écartée, y compris sur la voie x5c
            if (isset($arrKey['kty']) && $arrKey['kty'] !== 'RSA') continue;
            if (isset($arrKey['alg']) && $arrKey['alg'] !== $strAlg) continue;

            $strPem = self::jwk2pem($arrKey);
            if ($strPem === false) continue;

            $booFound = true;

            $rscKey = openssl_pkey_get_public($strPem);
            if ($rscKey === false) continue;

            // Le certificat x5c pourrait porter une clé EC : seule une clé RSA vérifie un RS*
            $arrDetails = openssl_pkey_get_details($rscKey);
            if (!is_array($arrDetails) || !isset($arrDetails['type']) || $arrDetails['type'] !== OPENSSL_KEYTYPE_RSA) continue;

            $intResult = openssl_verify($arrToken['signed'], $arrToken['signature'], $rscKey, self::$arrAlgos[$strAlg]);

            // PHP >= 8.0 : les clés sont des objets libérés par le ramasse-miettes
            if (PHP_VERSION_ID < 80000 && is_resource($rscKey)) openssl_free_key($rscKey);

            if ($intResult === 1) return $arrToken['payload'];
        }

        $strError = $booFound ? 'Signature du jeton invalide' : 'Aucune clé de signature exploitable dans le jeu JWKS';

        return false;
    }

    /**
     * Contrôle les revendications standard d'un jeton d'identité OpenID Connect.
     *
     * @param array $arrPayload charge utile du jeton
     * @param string $strIssuer émetteur attendu (revendication iss)
     * @param string $strAudience audience attendue (revendication aud, soit le client_id)
     * @param string $strNonce nonce attendu, chaîne vide pour ne pas le contrôler
     * @param string $strError message d'erreur en cas d'échec (par référence)
     * @return bool true si toutes les revendications sont conformes
     */
    public static function checkclaims($arrPayload, $strIssuer, $strAudience, $strNonce = '', &$strError = '')
    {
        $intNow = time();

        if (empty($arrPayload['iss']) || $arrPayload['iss'] !== $strIssuer) {
            $strError = 'Emetteur du jeton inattendu';
            return false;
        }

        // aud peut être une chaîne ou un tableau de chaînes
        $arrAudience = isset($arrPayload['aud']) ? (array)$arrPayload['aud'] : array();
        if (!in_array($strAudience, $arrAudience, true)) {
            $strError = 'Audience du jeton inattendue';
            return false;
        }

        // azp est obligatoire dès que plusieurs audiences sont présentes
        if (sizeof($arrAudience) > 1 && (empty($arrPayload['azp']) || $arrPayload['azp'] !== $strAudience)) {
            $strError = 'Partie autorisée (azp) du jeton inattendue';
            return false;
        }

        if (empty($arrPayload['exp']) || !is_numeric($arrPayload['exp'])) {
            $strError = 'Date d\'expiration du jeton absente';
            return false;
        }

        if ($intNow >= $arrPayload['exp'] + self::$intLeeway) {
            $strError = 'Jeton expiré';
            return false;
        }

        if (!empty($arrPayload['nbf']) && is_numeric($arrPayload['nbf']) && $intNow < $arrPayload['nbf'] - self::$intLeeway) {
            $strError = 'Jeton pas encore valide';
            return false;
        }

        if (!empty($arrPayload['iat']) && is_numeric($arrPayload['iat']) && $intNow < $arrPayload['iat'] - self::$intLeeway) {
            $strError = 'Jeton émis dans le futur';
            return false;
        }

        if ($strNonce !== '') {
            if (empty($arrPayload['nonce']) || !hash_equals((string)$strNonce, (string)$arrPayload['nonce'])) {
                $strError = 'Nonce du jeton invalide (possible rejeu)';
                return false;
            }
        }

        return true;
    }

    /**
     * Signe une charge utile et renvoie un jeton au format compact.
     * Utilisé pour produire les "Request Objects" signés (RFC 9101) lorsque le
     * fournisseur d'identités l'exige.
     *
     * @param array $arrPayload revendications à signer
     * @param string $strPrivateKey clé privée au format PEM
     * @param string $strAlg algorithme de signature (RS256 par défaut)
     * @param string $strKid identifiant de clé publié dans l'entête, facultatif
     * @return string|false jeton signé, false en cas d'échec
     */
    public static function sign($arrPayload, $strPrivateKey, $strAlg = 'RS256', $strKid = '')
    {
        if (!isset(self::$arrAlgos[$strAlg])) return false;

        $rscKey = openssl_pkey_get_private($strPrivateKey);
        if ($rscKey === false) return false;

        $arrHeader = array('alg' => $strAlg, 'typ' => 'JWT');
        if ($strKid !== '') $arrHeader['kid'] = $strKid;

        $strSigned = self::base64url_encode(json_encode($arrHeader)).'.'.self::base64url_encode(json_encode($arrPayload));

        $strSignature = '';
        $booOk = openssl_sign($strSigned, $strSignature, $rscKey, self::$arrAlgos[$strAlg]);

        if (PHP_VERSION_ID < 80000 && is_resource($rscKey)) openssl_free_key($rscKey);

        if (!$booOk) return false;

        return $strSigned.'.'.self::base64url_encode($strSignature);
    }

    /**
     * Construit la représentation publique PEM d'une clé JWK.
     *
     * Deux formes sont acceptées :
     * - une chaîne de certificats 'x5c', convertie en certificat PEM (voie privilégiée) ;
     * - un couple modulo/exposant 'n'/'e', encodé en SubjectPublicKeyInfo DER puis PEM.
     *
     * @param array $arrKey clé au format JWK
     * @return string|false clé au format PEM, false si la clé n'est pas exploitable
     */
    public static function jwk2pem($arrKey)
    {
        // Voie 1 : certificat fourni dans la chaîne x5c
        if (!empty($arrKey['x5c'][0]) && is_string($arrKey['x5c'][0])) {
            return "-----BEGIN CERTIFICATE-----\n".chunk_split(preg_replace('@\s+@', '', $arrKey['x5c'][0]), 64, "\n")."-----END CERTIFICATE-----\n";
        }

        // Voie 2 : reconstruction depuis le modulo et l'exposant
        if (empty($arrKey['kty']) || $arrKey['kty'] != 'RSA') return false;
        if (empty($arrKey['n']) || empty($arrKey['e'])) return false;

        $strModulus = self::base64url_decode($arrKey['n']);
        $strExponent = self::base64url_decode($arrKey['e']);

        if ($strModulus === false || $strExponent === false) return false;

        // RSAPublicKey ::= SEQUENCE { modulus INTEGER, publicExponent INTEGER }
        $strRsaKey = self::_der_sequence(self::_der_integer($strModulus).self::_der_integer($strExponent));

        // AlgorithmIdentifier ::= SEQUENCE { algorithm OID(rsaEncryption), parameters NULL }
        $strAlgorithm = self::_der_sequence(
            self::_der_tlv(0x06, "\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01").  // 1.2.840.113549.1.1.1
            self::_der_tlv(0x05, '')                                       // NULL
        );

        // SubjectPublicKeyInfo ::= SEQUENCE { algorithm AlgorithmIdentifier, subjectPublicKey BIT STRING }
        $strSpki = self::_der_sequence($strAlgorithm.self::_der_tlv(0x03, "\x00".$strRsaKey));

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($strSpki), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    /**
     * Encode un triplet ASN.1 type/longueur/valeur au format DER
     *
     * @param int $intTag identifiant de type ASN.1
     * @param string $strValue contenu
     * @return string triplet encodé
     */
    private static function _der_tlv($intTag, $strValue)
    {
        $intLength = strlen($strValue);

        if ($intLength < 0x80) {
            $strLength = chr($intLength);
        }
        else {
            // Forme longue : nombre d'octets de longueur, puis la longueur en gros-boutien
            $strLength = '';
            $intRemaining = $intLength;
            while ($intRemaining > 0) {
                $strLength = chr($intRemaining & 0xFF).$strLength;
                $intRemaining >>= 8;
            }
            $strLength = chr(0x80 | strlen($strLength)).$strLength;
        }

        return chr($intTag).$strLength.$strValue;
    }

    /**
     * Encode une séquence ASN.1
     *
     * @param string $strValue contenu de la séquence
     * @return string séquence encodée
     */
    private static function _der_sequence($strValue) { return self::_der_tlv(0x30, $strValue); }

    /**
     * Encode un entier ASN.1 à partir de sa représentation binaire non signée.
     * Un octet nul est ajouté si le bit de poids fort est positionné, afin que
     * l'entier reste positif au sens du DER.
     *
     * @param string $strValue entier en représentation binaire gros-boutien
     * @return string entier encodé
     */
    private static function _der_integer($strValue)
    {
        $strValue = ltrim($strValue, "\x00");
        if ($strValue === '') $strValue = "\x00";
        if (ord($strValue[0]) & 0x80) $strValue = "\x00".$strValue;

        return self::_der_tlv(0x02, $strValue);
    }
}
