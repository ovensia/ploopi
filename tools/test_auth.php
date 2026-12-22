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

/**
 * Tests unitaires des briques cryptographiques et réseau de l'authentification SSO.
 *
 * Ces classes sont les seules du socle à pouvoir être éprouvées sans base de
 * données, sans session et sans portail SSO : elles concentrent aussi
 * l'essentiel du risque (reconstruction de clés publiques, vérification de
 * signature, filtrage des adresses des Reverse Proxies).
 *
 * Utilisation, depuis la racine du site :
 *
 *     php tools/test_auth.php
 *
 * Le script se termine avec un code de retour non nul si un test échoue, ce qui
 * permet de l'enchaîner dans un script de validation.
 *
 * @package ploopi
 * @subpackage tools
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

namespace ploopi;

if (php_sapi_name() != 'cli') die("Ce script ne s'exécute qu'en ligne de commande.\n");

/**
 * Journalisation minimale : les classes testées écrivent dans le journal
 * système, dont l'initialisation complète n'a pas lieu d'être ici.
 */
if (!class_exists('ploopi\error')) {
    class error { public static function syslog($intPriority, $strMessage) { } }
}

$strRoot = dirname(__DIR__);

require_once $strRoot.'/include/classes/jwt.php';
require_once $strRoot.'/include/classes/auth_proxy.php';
require_once $strRoot.'/include/classes/oidc.php';
require_once $strRoot.'/include/classes/auth_provider.php';

$intOk = 0;
$intKo = 0;

/**
 * Enregistre le résultat d'une assertion
 *
 * @param string $strLabel libellé du test
 * @param bool $booResult résultat attendu vrai
 */
function check($strLabel, $booResult)
{
    global $intOk, $intKo;

    if ($booResult) { $intOk++; echo "  [ ok ] {$strLabel}\n"; }
    else { $intKo++; echo "  [FAIL] {$strLabel}\n"; }
}

/**
 * Encode en base64url
 *
 * @param string $strData données
 * @return string chaîne encodée
 */
function b64u($strData) { return rtrim(strtr(base64_encode($strData), '+/', '-_'), '='); }


echo "\nploopi\\jwt\n";

$rscKey = openssl_pkey_new(array('private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA));
openssl_pkey_export($rscKey, $strPrivateKey);
$arrDetails = openssl_pkey_get_details($rscKey);

$arrJwks = array('keys' => array(array(
    'kty' => 'RSA',
    'use' => 'sig',
    'kid' => 'k1',
    'alg' => 'RS256',
    'n'   => b64u($arrDetails['rsa']['n']),
    'e'   => b64u($arrDetails['rsa']['e'])
)));

// La clé publique reconstruite depuis le JWK doit être identique, octet pour
// octet, à celle produite par OpenSSL.
check('reconstruction JWK (n/e) vers PEM', trim(jwt::jwk2pem($arrJwks['keys'][0])) === trim($arrDetails['key']));

$arrPayload = array(
    'iss'   => 'https://auth.sso.example.org',
    'aud'   => 'APP-PLOOPI',
    'sub'   => 'jean.dupont',
    'exp'   => time() + 300,
    'iat'   => time(),
    'nonce' => 'NONCE-1'
);

$strToken = jwt::sign($arrPayload, $strPrivateKey, 'RS256', 'k1');
$strError = '';

check('signature d\'un jeton', $strToken !== false && substr_count($strToken, '.') === 2);
check('vérification de la signature', jwt::verify($strToken, $arrJwks, $strError) !== false);

$arrSegments = explode('.', $strToken);
$strTampered = $arrSegments[0].'.'.b64u(json_encode(array_merge($arrPayload, array('sub' => 'pirate')))).'.'.$arrSegments[2];
check('rejet d\'un jeton altéré', jwt::verify($strTampered, $arrJwks, $strError) === false);

// La politique de sécurité du fournisseur d'identité interdit les algorithmes symétriques
$strHsHeader = b64u(json_encode(array('alg' => 'HS256', 'typ' => 'JWT')));
$strHsBody = b64u(json_encode($arrPayload));
$strHsToken = $strHsHeader.'.'.$strHsBody.'.'.b64u(hash_hmac('sha256', "{$strHsHeader}.{$strHsBody}", 'secret', true));

check('rejet de l\'algorithme HS256', jwt::verify($strHsToken, $arrJwks, $strError) === false);
check('rejet de l\'algorithme "none"', jwt::verify(b64u(json_encode(array('alg' => 'none'))).'.'.$strHsBody.'.', $arrJwks, $strError) === false);

$arrOtherJwks = array('keys' => array(array_merge($arrJwks['keys'][0], array('kid' => 'inconnu'))));
check('rejet si aucune clé ne porte le kid attendu', jwt::verify($strToken, $arrOtherJwks, $strError) === false);

// Clé déclarée pour un autre algorithme, ou d'un autre type
check('rejet si la clé est déclarée pour un autre algorithme (alg)', jwt::verify($strToken, array('keys' => array(array_merge($arrJwks['keys'][0], array('alg' => 'RS512')))), $strError) === false);
check('rejet si la clé n\'est pas de type RSA (kty)', jwt::verify($strToken, array('keys' => array(array_merge($arrJwks['keys'][0], array('kty' => 'EC')))), $strError) === false);
$arrSansAlg = $arrJwks['keys'][0]; unset($arrSansAlg['alg']);
check('clé sans alg déclaré : acceptée', jwt::verify($strToken, array('keys' => array($arrSansAlg)), $strError) !== false);

check('revendications conformes', jwt::checkclaims($arrPayload, 'https://auth.sso.example.org', 'APP-PLOOPI', 'NONCE-1', $strError));
check('rejet d\'un émetteur inattendu', !jwt::checkclaims($arrPayload, 'https://autre.fr', 'APP-PLOOPI', 'NONCE-1', $strError));
check('rejet d\'une audience inattendue', !jwt::checkclaims($arrPayload, 'https://auth.sso.example.org', 'AUTRE', 'NONCE-1', $strError));
check('rejet d\'un nonce invalide (rejeu)', !jwt::checkclaims($arrPayload, 'https://auth.sso.example.org', 'APP-PLOOPI', 'AUTRE', $strError));
check('rejet d\'un jeton expiré', !jwt::checkclaims(array_merge($arrPayload, array('exp' => time() - 3600)), 'https://auth.sso.example.org', 'APP-PLOOPI', 'NONCE-1', $strError));

$arrMulti = array_merge($arrPayload, array('aud' => array('APP-PLOOPI', 'AUTRE'), 'azp' => 'APP-PLOOPI'));
check('audiences multiples avec azp conforme', jwt::checkclaims($arrMulti, 'https://auth.sso.example.org', 'APP-PLOOPI', 'NONCE-1', $strError));
check('rejet d\'audiences multiples sans azp', !jwt::checkclaims(array_merge($arrPayload, array('aud' => array('APP-PLOOPI', 'AUTRE'))), 'https://auth.sso.example.org', 'APP-PLOOPI', 'NONCE-1', $strError));

// Une clé de 4096 bits produit un encodage DER de plus de 127 octets et emprunte
// donc la forme longue de codage des longueurs.
$rscKey4096 = openssl_pkey_new(array('private_key_bits' => 4096, 'private_key_type' => OPENSSL_KEYTYPE_RSA));
openssl_pkey_export($rscKey4096, $strPrivateKey4096);
$arrDetails4096 = openssl_pkey_get_details($rscKey4096);

$arrJwks4096 = array('keys' => array(array(
    'kty' => 'RSA', 'use' => 'sig', 'kid' => 'k4096',
    'n' => b64u($arrDetails4096['rsa']['n']),
    'e' => b64u($arrDetails4096['rsa']['e'])
)));

check('reconstruction d\'une clé de 4096 bits', trim(jwt::jwk2pem($arrJwks4096['keys'][0])) === trim($arrDetails4096['key']));
check('signature et vérification en RS512', jwt::verify(jwt::sign($arrPayload, $strPrivateKey4096, 'RS512', 'k4096'), $arrJwks4096, $strError) !== false);


echo "\nploopi\\auth_proxy\n";

check('adresse exacte acceptée', auth_proxy::ipmatch('10.20.129.131', '10.20.129.131'));
check('adresse différente refusée', !auth_proxy::ipmatch('10.20.129.132', '10.20.129.131'));
check('CIDR /24, adresse interne', auth_proxy::ipmatch('10.20.129.200', '10.20.129.0/24'));
check('CIDR /24, adresse externe', !auth_proxy::ipmatch('10.20.130.1', '10.20.129.0/24'));
check('CIDR /16', auth_proxy::ipmatch('10.20.130.1', '10.20.0.0/16'));
check('CIDR /32', auth_proxy::ipmatch('10.0.0.1', '10.0.0.1/32'));
check('joker de préfixe, adresse interne', auth_proxy::ipmatch('10.20.129.5', '10.20.129.*'));
check('joker de préfixe, adresse externe', !auth_proxy::ipmatch('10.20.130.5', '10.20.129.*'));
check('jokers finaux sur deux octets', auth_proxy::ipmatch('10.20.5.7', '10.20.*.*'));
check('joker au milieu de la règle refusé', !auth_proxy::ipmatch('10.5.9.9', '10.*.0.1'));
check('*.*.*.* refusé', !auth_proxy::ipmatch('1.2.3.4', '*.*.*.*'));
check('joker accolé à des chiffres refusé', !auth_proxy::ipmatch('10.20.129.17', '10.20.129.1*'));
// ip2long renvoie un entier négatif au-delà de 127.255.255.255 : la comparaison
// doit rester non signée.
check('adresse haute avec joker', auth_proxy::ipmatch('192.168.1.5', '192.168.1.*'));
check('adresse haute en CIDR', auth_proxy::ipmatch('192.168.1.5', '192.168.0.0/16'));
check('adresse haute hors CIDR', !auth_proxy::ipmatch('193.168.1.5', '192.168.0.0/16'));
check('IPv6 exacte', auth_proxy::ipmatch('::1', '::1'));
check('IPv6 différente refusée', !auth_proxy::ipmatch('::2', '::1'));
check('règle vide refusée', !auth_proxy::ipmatch('10.0.0.1', ''));
check('règle invalide refusée', !auth_proxy::ipmatch('10.0.0.1', 'pas-une-adresse'));
check('masque CIDR invalide refusé', !auth_proxy::ipmatch('10.0.0.1', '10.0.0.0/99'));

$_SERVER['HTTP_SSO_UID'] = ' 100001 ';
check('lecture d\'un entête d\'identité', auth_proxy::getheader('SSO-UID') === '100001');
check('entête absent renvoie une chaîne vide', auth_proxy::getheader('SSO-ABSENT') === '');

// ischecked() : la constante ne se définit qu'une fois, le cas « non configuré » passe donc avant
$_SERVER['REMOTE_ADDR'] = '10.20.129.7';
check('aucune adresse de confiance déclarée : requête refusée', !auth_proxy::ischecked());

define('_PLOOPI_AUTH_PROXY', array('trusted_proxies' => array('10.20.129.0/24')));
check('adresse d\'un proxy déclaré acceptée', auth_proxy::ischecked());
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
check('adresse hors proxy refusée', !auth_proxy::ischecked());
unset($_SERVER['REMOTE_ADDR']);
check('adresse du pair inconnue refusée', !auth_proxy::ischecked());

echo "\nploopi\\oidc::checkassurance (double authentification)\n";

$arrPc = array('eidas2', 'eidas3', 'https://proconnect.gouv.fr/assurance/consistency-checked-2fa');
check('sans exigence : tout niveau accepté', oidc::checkassurance(array(), array(), array()) === '');
check('acr attendu : accepté', oidc::checkassurance(array('acr' => 'eidas2'), $arrPc, array()) === '');
check('acr ProConnect 2FA : accepté', oidc::checkassurance(array('acr' => 'https://proconnect.gouv.fr/assurance/consistency-checked-2fa'), $arrPc, array()) === '');
check('acr plus faible : refusé', oidc::checkassurance(array('acr' => 'eidas1'), $arrPc, array()) !== '');
check('acr absent : refusé', oidc::checkassurance(array(), $arrPc, array()) !== '');
check('acr non scalaire : refusé', oidc::checkassurance(array('acr' => array('eidas2')), $arrPc, array()) !== '');
check('acr comparé strictement (pas de préfixe)', oidc::checkassurance(array('acr' => 'eidas'), $arrPc, array()) !== '');
check('acr numérique (Keycloak) comparé en chaîne', oidc::checkassurance(array('acr' => 2), array('2'), array()) === '');
check('amr : une méthode attendue suffit', oidc::checkassurance(array('amr' => array('pwd', 'totp')), array(), array('mfa', 'totp')) === '');
check('amr : mot de passe seul refusé', oidc::checkassurance(array('amr' => array('pwd')), array(), array('mfa', 'totp')) !== '');
check('amr absent : refusé', oidc::checkassurance(array(), array(), array('mfa')) !== '');
check('amr en chaîne unique accepté', oidc::checkassurance(array('amr' => 'mfa'), array(), array('mfa')) === '');
check('acr et amr exigés : les deux comptent', oidc::checkassurance(array('acr' => 'eidas2', 'amr' => array('pwd')), array('eidas2'), array('mfa')) !== '');
check('motif de refus explicite', strpos(oidc::checkassurance(array('acr' => 'eidas1'), $arrPc, array()), 'eidas1') !== false);

echo "\nploopi\\auth_provider : revendications et rattachement (ProConnect)\n";

$arrPcClaims = array('sub' => 'abc', 'email' => ' Agent@Exemple.gouv.fr ', 'idp_id' => 'fi-passage2', 'custom' => array('matricule' => '100001', 'liste' => array('x')), 'a.b' => 'littéral');
check('revendication simple, espaces retirés', auth_provider::claim($arrPcClaims, 'email') === 'Agent@Exemple.gouv.fr');
check('chemin pointé dans l\'objet custom', auth_provider::claim($arrPcClaims, 'custom.matricule') === '100001');
check('nom contenant un point lu tel quel en priorité', auth_provider::claim($arrPcClaims, 'a.b') === 'littéral');
check('chemin absent : chaîne vide', auth_provider::claim($arrPcClaims, 'custom.absent') === '');
check('chemin au-delà d\'une valeur scalaire : chaîne vide', auth_provider::claim($arrPcClaims, 'sub.x') === '');
check('valeur non scalaire : chaîne vide', auth_provider::claim($arrPcClaims, 'custom.liste') === '');
check('objet entier : chaîne vide', auth_provider::claim($arrPcClaims, 'custom') === '');

$objPc = new auth_provider('proconnect', array('rattachement_map' => array('fi-passage2' => 'passage2', '*' => 'proconnect')));
check('rattachement traduit depuis idp_id', $objPc->rattachement('fi-passage2') === 'passage2');
check('idp_id inconnu : valeur par défaut « * »', $objPc->rattachement('fi-autre') === 'proconnect');
$objSansTable = new auth_provider('federation', array());
check('sans table : valeur brute conservée', $objSansTable->rattachement('intranet') === 'intranet');
$objSansDefaut = new auth_provider('federation', array('rattachement_map' => array('a' => 'b')));
check('sans correspondance ni défaut : valeur brute', $objSansDefaut->rattachement('intranet') === 'intranet');


echo "\n{$intOk} test(s) réussi(s), {$intKo} échec(s)\n\n";

exit($intKo === 0 ? 0 : 1);
