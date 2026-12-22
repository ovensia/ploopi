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
 * Recette du raccordement OpenID Connect contre un fournisseur d'identites réel.
 *
 * Contrairement à tools/test_auth.php, qui éprouve les briques cryptographiques
 * hors ligne, ce script dialogue avec le portail configuré dans
 * config/config.php et déroule un véritable flux « Authorization Code » :
 *
 *   1. contrôle du document de découverte et des points d'accès publiés ;
 *   2. contrôle du jeu de clés publiques et de sa conversion en PEM ;
 *   3. construction de la requête d'autorisation, à ouvrir dans un navigateur ;
 *   4. échange du code, vérification de la signature du jeton d'identité,
 *      collecte des revendications et contrôle de leur emplacement.
 *
 * Aucun navigateur n'est piloté : l'étape 3 affiche une URL à ouvrir soi-même,
 * et le script attend en retour l'URL sur laquelle le portail a redirigé.
 *
 * Utilisation, depuis la racine du site :
 *
 *     php tools/test_oidc_live.php [identifiant_du_fournisseur]
 *
 * @package ploopi
 * @subpackage tools
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

namespace ploopi;

if (php_sapi_name() != 'cli') die("Ce script ne s'exécute qu'en ligne de commande.\n");

define('_PLOOPI_DIRNAME', dirname(__DIR__));
chdir(_PLOOPI_DIRNAME);

if (!file_exists('./config/config.php')) die("config/config.php introuvable : le site n'est pas installé.\n");

include_once './include/classes/loader.php';
loader::boot_cli();

$intOk = 0;
$intKo = 0;

/**
 * Enregistre le résultat d'un contrôle
 *
 * @param string $strLabel libellé
 * @param bool $booResult résultat attendu vrai
 * @param string $strDetail précision affichée
 */
function check($strLabel, $booResult, $strDetail = '')
{
    global $intOk, $intKo;

    if ($booResult) { $intOk++; printf("  [ ok ] %-46s %s\n", $strLabel, $strDetail); }
    else { $intKo++; printf("  [FAIL] %-46s %s\n", $strLabel, $strDetail); }
}

/**
 * Lit une ligne saisie par l'utilisateur
 *
 * @param string $strPrompt invite
 * @return string saisie
 */
function ask($strPrompt)
{
    echo $strPrompt;
    $strLine = fgets(STDIN);

    return ($strLine === false) ? '' : trim($strLine);
}


echo "\nRecette du raccordement OpenID Connect\n\n";

if (auth::mode() != 'oidc') {
    echo "  Attention : _PLOOPI_AUTH_MODE vaut « ".auth::mode()." ».\n";
    echo "  Le script poursuit, mais le site n'utilisera pas ce raccordement.\n\n";
}

$strProviderId = isset($argv[1]) ? $argv[1] : '';
$objProvider = auth_provider::get($strProviderId);

if ($objProvider === false) {
    echo "Fournisseur introuvable. Déclarés dans _PLOOPI_AUTH_PROVIDERS :\n";
    foreach(auth_provider::getall() as $strId => $obj) echo "  - {$strId}\n";
    exit(1);
}

echo "Fournisseur : {$objProvider->getid()} ({$objProvider->getlabel()})\n\n";


/* 0. Configuration (sans appel réseau, comme à la première connexion) --------- */

echo "0. Configuration\n";

$arrControle = $objProvider->validate();
check('configuration du fournisseur', empty($arrControle['erreurs']), implode(' ; ', $arrControle['erreurs']));
foreach ($arrControle['avertissements'] as $strMessage) echo "  [avertissement] {$strMessage}\n";
echo "  authentification du client : {$objProvider->getclientauthmethod()} ; PKCE : ".($objProvider->usespkce() ? 'oui' : 'non')."\n\n";


/* 1. Découverte ------------------------------------------------------------ */

echo "1. Document de découverte\n";

$strError = '';
$arrDiscovery = $objProvider->getdiscovery($strError);

check('document de découverte accessible', $arrDiscovery !== false, $strError);

if ($arrDiscovery === false) { echo "\nImpossible de poursuivre.\n"; exit(1); }

$strIssuer = $objProvider->getissuer($strError);
check('émetteur publié', $strIssuer !== false, (string)$strIssuer);

foreach(array('authorization_endpoint', 'token_endpoint', 'userinfo_endpoint', 'jwks_uri') as $strEndpoint) {
    $mixUrl = $objProvider->getendpoint($strEndpoint, $strError);
    check("point d'accès « {$strEndpoint} »", $mixUrl !== false, is_string($mixUrl) ? $mixUrl : $strError);
}

$mixLogout = $objProvider->getendpoint('end_session_endpoint', $strError);
check("point d'accès de déconnexion", $mixLogout !== false, $mixLogout === false ? 'absent : le mode logout sera indisponible' : (string)$mixLogout);

$arrPkce = isset($arrDiscovery['code_challenge_methods_supported']) ? $arrDiscovery['code_challenge_methods_supported'] : array();
if ($objProvider->usespkce()) check('PKCE S256 annoncé', in_array('S256', $arrPkce), implode(', ', $arrPkce));
else echo "  PKCE désactivé (use_pkce) : non demandé au portail\n";


/* 2. Jeu de clés ----------------------------------------------------------- */

echo "\n2. Jeu de clés publiques\n";

$arrJwks = $objProvider->getjwks(true, $strError);
check('JWKS accessible', $arrJwks !== false, $strError);

if ($arrJwks === false) { echo "\nImpossible de poursuivre.\n"; exit(1); }

$intSig = 0;
$intPem = 0;

foreach($arrJwks['keys'] as $arrKey) {
    if (isset($arrKey['use']) && $arrKey['use'] != 'sig') continue;
    $intSig++;
    if (jwt::jwk2pem($arrKey) !== false) $intPem++;
}

check('au moins une clé de signature', $intSig > 0, "{$intSig} clé(s) sur ".sizeof($arrJwks['keys']));
check('clés converties en PEM', $intSig > 0 && $intPem == $intSig, "{$intPem}/{$intSig}");


/* 3. Requête d'autorisation ------------------------------------------------ */

echo "\n3. Requête d'autorisation\n";

$strVerifier = jwt::base64url_encode(random_bytes(32));
$strState = jwt::base64url_encode(random_bytes(32));
$strNonce = jwt::base64url_encode(random_bytes(32));

$arrParams = array(
    'response_type'         => 'code',
    'client_id'             => $objProvider->getconfig('client_id'),
    'redirect_uri'          => oidc::getcallbackurl(),
    'scope'                 => implode(' ', $objProvider->getconfig('scopes')),
    'state'                 => $strState,
    'nonce'                 => $strNonce
);

// Comme oidc::authorize() : PKCE sauf use_pkce à false
if ($objProvider->usespkce()) {
    $arrParams['code_challenge'] = jwt::base64url_encode(hash('sha256', $strVerifier, true));
    $arrParams['code_challenge_method'] = 'S256';
}

$strAcr = $objProvider->getconfig('acr_values');
if (!empty($strAcr)) $arrParams['acr_values'] = $strAcr;

$strEndpoint = $objProvider->getendpoint('authorization_endpoint');
$strUrl = $strEndpoint.(strpos($strEndpoint, '?') === false ? '?' : '&').http_build_query($arrParams);

echo "  URL de retour déclarée : ".oidc::getcallbackurl()."\n";
echo "\n  Ouvrez cette adresse dans un navigateur et authentifiez-vous :\n\n";
echo "  {$strUrl}\n\n";
echo "  Le portail vous redirigera vers l'URL de retour, qui peut très bien\n";
echo "  afficher une erreur : seule son adresse complète nous intéresse.\n\n";

$strReturned = ask("  Collez ici l'adresse complète de retour : ");

if ($strReturned === '') { echo "\n  Abandon.\n"; exit(1); }

$arrQuery = array();
parse_str((string)parse_url($strReturned, PHP_URL_QUERY), $arrQuery);

if (!empty($arrQuery['error'])) {
    check('retour du portail', false, "erreur « {$arrQuery['error']} »");
    exit(1);
}

check('paramètre state restitué', !empty($arrQuery['state']) && hash_equals($strState, $arrQuery['state']));
check("code d'autorisation reçu", !empty($arrQuery['code']));

if (empty($arrQuery['code'])) { echo "\nImpossible de poursuivre.\n"; exit(1); }


/* 4. Échange et vérification ----------------------------------------------- */

echo "\n4. Échange du code et vérification des jetons\n";

// oidc::callback() attend son contexte en session et le code en requête :
// on le lui fournit pour emprunter exactement le chemin de production.
$_SESSION['ploopi']['oidc'] = array(
    'provider' => $objProvider->getid(),
    'state'    => $strState,
    'nonce'    => $strNonce,
    'verifier' => $strVerifier,
    'target'   => '',
    'time'     => time()
);

$_REQUEST['code'] = $arrQuery['code'];
$_REQUEST['state'] = $arrQuery['state'];

$arrResult = array();
$strError = '';

$booOk = oidc::callback($arrResult, $strError);

check('échange du code et vérification', $booOk, $strError);

if (!$booOk) { echo "\n{$intOk} contrôle(s) réussi(s), {$intKo} échec(s)\n\n"; exit(1); }

$strClaimUid = $objProvider->getconfig('claim_uid');
$strClaimProvider = $objProvider->getconfig('claim_provider');

$strUid = isset($arrResult['claims'][$strClaimUid]) ? trim((string)$arrResult['claims'][$strClaimUid]) : '';
$strRattachement = isset($arrResult['claims'][$strClaimProvider]) ? trim((string)$arrResult['claims'][$strClaimProvider]) : '';

check("revendication « {$strClaimUid} »", $strUid !== '', $strUid !== '' ? $strUid : 'absente : aucun appariement possible');
check("revendication « {$strClaimProvider} »", $strRattachement !== '', $strRattachement !== '' ? $strRattachement : 'absente : repli sur le fournisseur');

// La politique du fournisseur d'identité veut que les données utilisateur ne transitent que
// par le point d'accès userinfo.
$arrIdToken = jwt::parse($arrResult['id_token']);
$booInIdToken = ($arrIdToken !== false && isset($arrIdToken['payload'][$strClaimUid]));
check("revendications hors du jeton d'identité", !$booInIdToken, $booInIdToken ? 'présentes aussi dans le jeton d\'identité' : 'publiées sur userinfo uniquement');

$mixActive = oidc::introspect($objProvider, $arrResult['access_token'], $strError);
check("introspection du jeton d'accès", $mixActive !== false, $mixActive === null ? "indisponible ({$strError})" : 'jeton actif');

$mixLogoutUrl = oidc::getlogouturl($objProvider, $arrResult['id_token'], oidc::getcallbackurl());
check('URL de déconnexion constructible', $mixLogoutUrl !== false, $mixLogoutUrl === false ? 'le portail ne publie pas end_session_endpoint' : '');

// Appariement au compte Ploopi
if ($strUid !== '') {
    $db = db::get();
    $db->query("SELECT id, login, disabled FROM ploopi_user WHERE sso_uid = '".$db->addslashes($strUid)."' AND sso_uid <> ''");
    $intRows = $db->numrows();

    if ($intRows == 1) {
        $arrUser = $db->fetchrow();
        check('compte Ploopi apparié', empty($arrUser['disabled']), empty($arrUser['disabled']) ? "{$arrUser['login']} (id {$arrUser['id']})" : "{$arrUser['login']} est désactivé");
    }
    else {
        check('compte Ploopi apparié', false, $intRows == 0 ? "aucun compte ne porte sso_uid = {$strUid}" : "{$intRows} comptes portent sso_uid = {$strUid}");
    }
}

echo "\nRevendications collectées :\n";
foreach($arrResult['claims'] as $strKey => $mixValue) {
    if (is_scalar($mixValue)) printf("  %-24s %s\n", $strKey, $mixValue);
}

echo "\n{$intOk} contrôle(s) réussi(s), {$intKo} échec(s)\n\n";

exit($intKo === 0 ? 0 : 1);
