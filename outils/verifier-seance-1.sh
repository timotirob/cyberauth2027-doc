#!/usr/bin/env bash
# =============================================================================
# Vérification de fin de séance 1 — Grafana délègue sa connexion à Keycloak
# =============================================================================
# Contrôle en une exécution :
#   - les deux conteneurs tournent ;
#   - Keycloak est joignable à la MÊME adresse depuis le poste et depuis Grafana ;
#   - le realm « sio2 » existe et annonce le bon émetteur ;
#   - le parcours complet « authorization code » aboutit : alice se connecte à
#     Grafana en passant par Keycloak.
#
#   bash outils/verifier-seance-1.sh
#
# Le mot de passe d'alice est lu dans .env (variable MDP_ALICE).
# =============================================================================
set -uo pipefail

ENV_DIR="$(cd "$(dirname "$0")/../environnement" && pwd)"
KC="http://keycloak.localhost:8080"
GRAFANA="http://localhost:3000"
REALM="sio2"
NB_OK=0; NB_KO=0

titre() { printf '\n== %s ==\n' "$1"; }
ok()    { printf '  [OK]    %s\n' "$1"; NB_OK=$((NB_OK + 1)); }
ko()    { printf '  [ÉCHEC] %s\n' "$1"; NB_KO=$((NB_KO + 1)); }
# Une commande est-elle vraie ? Compte un OK ou un échec.
attendu() { if eval "$1" >/dev/null 2>&1; then ok "$2"; else ko "$2"; fi; }

[ -f "$ENV_DIR/.env" ] && { set -a; . "$ENV_DIR/.env"; set +a; }

titre "Conteneurs"
for c in kc_keycloak kc_grafana; do
    attendu "[ \"\$(docker inspect -f '{{.State.Running}}' $c)\" = true ]" "$c tourne"
done

titre "Une seule adresse pour Keycloak"
attendu "curl -sf $KC/realms/master" "le poste joint $KC"
# « -O - » et non « -O /dev/null » : Git Bash réécrirait /dev/null en chemin Windows.
attendu "docker exec kc_grafana wget -q -O - $KC/realms/master" "le conteneur Grafana joint $KC"

titre "Realm $REALM"
EMETTEUR=$(curl -s "$KC/realms/$REALM/.well-known/openid-configuration" | grep -oE '"issuer":"[^"]+"' | cut -d'"' -f4)
attendu "[ '$EMETTEUR' = '$KC/realms/$REALM' ]" "émetteur annoncé : $KC/realms/$REALM"

titre "Connexion d'alice à Grafana via Keycloak"
if [ -z "${MDP_ALICE:-}" ]; then
    ko "MDP_ALICE absent de .env : parcours de connexion non testé"
else
    POT=$(mktemp); ENTETES=$(mktemp)
    # 1. Grafana renvoie le navigateur vers Keycloak.
    VERS_KC=$(curl -s -c "$POT" -o /dev/null -w '%{redirect_url}' "$GRAFANA/login/generic_oauth")
    attendu "echo '$VERS_KC' | grep -q '^$KC/realms/$REALM/protocol/openid-connect/auth'" "Grafana redirige vers Keycloak"

    # 2. Keycloak affiche son formulaire. Il pose ses cookies avec l'attribut
    #    Secure ; curl refuse de les garder hors HTTPS (un navigateur, lui, les
    #    accepte sur une adresse en .localhost) : on les renvoie donc à la main.
    FORMULAIRE=$(curl -s -D "$ENTETES" "$VERS_KC" | grep -oE 'id="kc-form-login"[^>]*' | grep -oE 'action="[^"]+"' | cut -d'"' -f2 | sed 's/&amp;/\&/g')
    COOKIES=$(grep -i '^set-cookie:' "$ENTETES" | sed -E 's/^[^:]+: *//; s/;.*//' | paste -sd ';' -)
    attendu "[ -n '$FORMULAIRE' ]" "Keycloak affiche le formulaire de connexion"

    # 3. Identifiants valides : Keycloak renvoie vers Grafana avec un code.
    RETOUR=$(curl -s -H "Cookie: $COOKIES" -o /dev/null -w '%{redirect_url}' \
        --data-urlencode "username=alice" --data-urlencode "password=$MDP_ALICE" "$FORMULAIRE")
    attendu "echo '$RETOUR' | grep -q '^$GRAFANA/login/generic_oauth?.*code='" "Keycloak renvoie vers Grafana avec un code"

    # 4. Grafana échange le code contre des jetons, puis ouvre la session.
    curl -s -b "$POT" -c "$POT" -o /dev/null "$RETOUR"
    QUI=$(curl -s -b "$POT" "$GRAFANA/api/user")
    attendu "echo '$QUI' | grep -q '\"login\":\"alice\"'" "Grafana reconnaît alice"
    attendu "echo '$QUI' | grep -q 'Generic OAuth'" "la session vient bien de Keycloak (Generic OAuth)"
    rm -f "$POT" "$ENTETES"
fi

printf '\nBilan : %d OK, %d échec(s)\n' "$NB_OK" "$NB_KO"
[ "$NB_KO" -eq 0 ]
