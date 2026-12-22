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
 * Bascule la configuration de l'instance de test en mode SSO (OpenID Connect),
 * raccordée au Keycloak de développement et au realm de doc/sso/keycloak-realm-ploopi.json.
 *
 *   php tests/sso/configurer.php <config.php> <URL de Keycloak> <URL de retour>
 *
 * Appelé par tests/instance.sh sso, qui garde une copie de la configuration et la
 * remet en place après la recette. Refuse une configuration qui n'est pas celle,
 * en mode 'local', écrite par l'assistant.
 *
 * @package ploopi
 * @subpackage tests
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

if ($argc != 4) { fwrite(STDERR, "Usage : php tests/sso/configurer.php <config.php> <URL de Keycloak> <URL de retour>\n"); exit(2); }
list(, $strConfig, $strKeycloak, $strRetour) = $argv;

$arrRealm = json_decode(file_get_contents(dirname(__DIR__, 2).'/doc/sso/keycloak-realm-ploopi.json'), true);
$strSecret = '';
foreach ($arrRealm['clients'] as $arrClient) if ($arrClient['clientId'] == 'APP-PLOOPI') $strSecret = $arrClient['secret'];

$strProviders = "define ('_PLOOPI_AUTH_PROVIDERS', ".var_export(array(
    'keycloak' => array(
        'label'          => 'Keycloak de développement',
        // Les quatre entrées désignent le même realm : un seul portail pour l'appariement des comptes
        'portail'        => 'keycloak',
        'discovery'      => rtrim($strKeycloak, '/').'/realms/ploopi/.well-known/openid-configuration',
        'client_id'      => 'APP-PLOOPI',
        'client_secret'  => $strSecret,
        'scopes'         => array('openid'),
        'claim_uid'      => 'SSO_UID',
        'claim_provider' => 'SSO_RATTACHEMENT'
    ),
    // Même realm, double authentification exigée : Keycloak ne délivre que acr 0 ou 1
    // (sans palier configuré), d'où un refus attendu (?ploopi_sso_provider=keycloak_mfa ;
    // l'acr est publié par le mappeur « acr » du client, dans le jeton d'identité)
    'keycloak_mfa' => array(
        'label'          => 'Keycloak, double authentification exigée',
        'portail'        => 'keycloak',
        'discovery'      => rtrim($strKeycloak, '/').'/realms/ploopi/.well-known/openid-configuration',
        'client_id'      => 'APP-PLOOPI',
        'client_secret'  => $strSecret,
        'scopes'         => array('openid'),
        'claim_uid'      => 'SSO_UID',
        'claim_provider' => 'SSO_RATTACHEMENT',
        'acr_required'   => array('2')
    ),
    // Niveau 1 exigé : celui d'une authentification fraîche par Keycloak, accepté
    'keycloak_acr' => array(
        'label'          => 'Keycloak, niveau 1 exigé',
        'portail'        => 'keycloak',
        'discovery'      => rtrim($strKeycloak, '/').'/realms/ploopi/.well-known/openid-configuration',
        'client_id'      => 'APP-PLOOPI',
        'client_secret'  => $strSecret,
        'scopes'         => array('openid'),
        'claim_uid'      => 'SSO_UID',
        'claim_provider' => 'SSO_RATTACHEMENT',
        'acr_required'   => array('1')
    ),
    // Comme ProConnect : identifiant dans l'objet custom, rattachement déduit de idp_id
    'keycloak_proconnect' => array(
        'label'            => 'Keycloak, réglages ProConnect',
        'portail'          => 'keycloak',
        'discovery'        => rtrim($strKeycloak, '/').'/realms/ploopi/.well-known/openid-configuration',
        'client_id'        => 'APP-PLOOPI',
        'client_secret'    => $strSecret,
        'scopes'           => array('openid'),
        'claim_uid'        => 'custom.matricule',
        'claim_provider'   => 'idp_id',
        'rattachement_map' => array('fi-passage2' => 'passage2', '*' => 'proconnect')
    )
), true).');';

$arrRemplacements = array(
    "define ('_PLOOPI_AUTH_DEFAULT_PROVIDER', '');" => "define ('_PLOOPI_AUTH_DEFAULT_PROVIDER', 'keycloak');",
    "define ('_PLOOPI_AUTH_MODE', 'local');" => "define ('_PLOOPI_AUTH_MODE', 'oidc');",
    "define ('_PLOOPI_AUTH_PROVIDERS', array());" => $strProviders,
    "define ('_PLOOPI_AUTH_CALLBACK_URL', '');" => "define ('_PLOOPI_AUTH_CALLBACK_URL', ".var_export($strRetour, true).");"
);

$strContenu = file_get_contents($strConfig);
foreach ($arrRemplacements as $strAvant => $strApres)
{
    if (substr_count($strContenu, $strAvant) != 1) { fwrite(STDERR, "Configuration inattendue : « {$strAvant} » absent ou répété.\n"); exit(2); }
    $strContenu = str_replace($strAvant, $strApres, $strContenu);
}
file_put_contents($strConfig, $strContenu);
