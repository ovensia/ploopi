#!/bin/sh
#
#   Copyright (c) 2007-2026 Ovensia
#   Contributors hold Copyright (c) to their code submissions.
#
#   This file is part of Ploopi.
#
#   Ploopi is free software; you can redistribute it and/or modify
#   it under the terms of the GNU General Public License as published by
#   the Free Software Foundation; either version 2 of the License, or
#   (at your option) any later version.
#
#   Monte un fournisseur d'identites Keycloak de developpement, pre-configure
#   pour le raccordement SSO de Ploopi. Sans Docker : Keycloak est telecharge
#   sous forme d'archive et execute par le Java du poste.
#
#   Le realm importe (doc/sso/keycloak-realm-ploopi.json) contient deja le client
#   prive avec PKCE impose, les deux mappers publiant les revendications sur le
#   seul point d'acces userinfo (comportement de LemonLDAP::NG), et trois
#   utilisateurs de test.
#
#   Usage, depuis la racine du site :
#
#       ./tools/keycloak_dev.sh            demarre (telecharge au premier appel)
#       ./tools/keycloak_dev.sh --reset    repart d'une base vierge
#
#   Ctrl+C arrete le serveur.
#

set -e

KC_VERSION="${KC_VERSION:-26.0.7}"
KC_PORT="${KC_PORT:-8080}"
KC_HOME="${KC_HOME:-./data/keycloak-${KC_VERSION}}"
KC_ARCHIVE="keycloak-${KC_VERSION}.zip"
KC_URL="https://github.com/keycloak/keycloak/releases/download/${KC_VERSION}/${KC_ARCHIVE}"
REALM_FILE="./doc/sso/keycloak-realm-ploopi.json"

if [ ! -f "$REALM_FILE" ]; then
    echo "Erreur : $REALM_FILE introuvable. Lancez ce script depuis la racine du site." >&2
    exit 1
fi

# Java 17 minimum
if ! command -v java > /dev/null 2>&1; then
    echo "Erreur : Java introuvable. Installez un JRE 17 ou superieur." >&2
    echo "  Debian/Ubuntu : sudo apt install openjdk-17-jre-headless" >&2
    echo "  Red Hat       : sudo dnf install java-17-openjdk-headless" >&2
    exit 1
fi

JAVA_MAJOR=$(java -version 2>&1 | sed -n 's/.*version "\([0-9]*\).*/\1/p' | head -1)
if [ -n "$JAVA_MAJOR" ] && [ "$JAVA_MAJOR" -lt 17 ]; then
    echo "Erreur : Java $JAVA_MAJOR detecte, Keycloak exige Java 17 ou superieur." >&2
    exit 1
fi

if [ "$1" = "--reset" ] && [ -d "$KC_HOME" ]; then
    echo "Suppression de la base existante..."
    rm -rf "$KC_HOME/data/h2"
fi

# Telechargement et decompression au premier appel
if [ ! -x "$KC_HOME/bin/kc.sh" ]; then
    mkdir -p "$(dirname "$KC_HOME")"
    echo "Telechargement de Keycloak ${KC_VERSION} (environ 150 Mo)..."
    curl -L --fail -o "$(dirname "$KC_HOME")/$KC_ARCHIVE" "$KC_URL"
    echo "Decompression..."
    unzip -q -o "$(dirname "$KC_HOME")/$KC_ARCHIVE" -d "$(dirname "$KC_HOME")"
    rm -f "$(dirname "$KC_HOME")/$KC_ARCHIVE"
fi

# Le realm est relu a chaque demarrage : une modification du fichier est prise
# en compte apres un --reset.
mkdir -p "$KC_HOME/data/import"
cp "$REALM_FILE" "$KC_HOME/data/import/ploopi-realm.json"

echo ""
echo "  Console d'administration : http://localhost:${KC_PORT}  (admin / admin)"
echo "  URL de decouverte        : http://localhost:${KC_PORT}/realms/ploopi/.well-known/openid-configuration"
echo "  Utilisateurs de test     : jdupont / pmartin / cdurand   (mot de passe : Ploopi2026!)"
echo ""
echo "  Ctrl+C pour arreter."
echo ""

KC_BOOTSTRAP_ADMIN_USERNAME=admin \
KC_BOOTSTRAP_ADMIN_PASSWORD=admin \
exec "$KC_HOME/bin/kc.sh" start-dev --http-port="$KC_PORT" --import-realm
