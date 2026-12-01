#!/usr/bin/env bash
# =============================================================================
# Vérification de fin de séance 4 — sa propre application, son API
# =============================================================================
# Contrôle en une exécution :
#   - le client « parc » dans Keycloak : public, PKCE imposé, adresse de retour
#     exacte ;
#   - vos classes : les tests de ClientOidc et de VerificateurJeton ;
#   - le parcours complet : bob se connecte par l'application, l'API lui montre
#     les serveurs mais lui refuse le redémarrage ;
#   - la résistance de VOTRE API à deux jetons falsifiés.
#
#   bash outils/verifier-seance-4.sh
#
# Les mots de passe sont lus dans .env (KC_ADMIN_PASSWORD, MDP_BOB).
# =============================================================================
set -uo pipefail

ENV_DIR="$(cd "$(dirname "$0")/../environnement" && pwd)"
APPLI="http://localhost:8000"
API="http://localhost:8001"
NB_OK=0; NB_KO=0; NB_NF=0

titre()    { printf '\n== %s ==\n' "$1"; }
ok()       { printf '  [OK]       %s\n' "$1"; NB_OK=$((NB_OK + 1)); }
ko()       { printf '  [ÉCHEC]    %s\n' "$1"; NB_KO=$((NB_KO + 1)); }
non_fait() { printf '  [NON FAIT] %s\n' "$1"; NB_NF=$((NB_NF + 1)); }
attendu()  { if eval "$1" >/dev/null 2>&1; then ok "$2"; else ko "$2"; fi; }

[ -f "$ENV_DIR/.env" ] && { set -a; . "$ENV_DIR/.env"; set +a; }
cd "$ENV_DIR"

# --- Le client « parc », lu avec l'outil d'administration de Keycloak ---------
# MSYS_NO_PATHCONV : empêche Git Bash de réécrire les chemins passés au conteneur.
CLIENT=$(MSYS_NO_PATHCONV=1 docker exec -i kc_keycloak bash -s <<'EOF' 2>/dev/null
K=/opt/keycloak/bin/kcadm.sh
$K config credentials --server http://localhost:8080 --realm master \
    --user "$KC_BOOTSTRAP_ADMIN_USERNAME" --password "$KC_BOOTSTRAP_ADMIN_PASSWORD" >/dev/null 2>&1 || exit 1
$K get clients -r sio2 -q clientId=parc | tr -d '\n' | tr -s ' '
EOF
)

titre "Client « parc » dans Keycloak"
if [ -z "$CLIENT" ] || [ "$CLIENT" = "[ ]" ]; then
    ko "client « parc » introuvable (Keycloak démarré ? client créé ?)"
else
    attendu "echo '$CLIENT' | grep -q '\"publicClient\" : true'" "client public (sans secret)"
    attendu "echo '$CLIENT' | grep -q '\"pkce.code.challenge.method\" : \"S256\"'" "PKCE imposé, méthode S256"
    attendu "echo '$CLIENT' | grep -q '\"redirectUris\" : \[ \"$APPLI/retour.php\" \]'" "une seule adresse de retour, exacte : $APPLI/retour.php"
    attendu "! echo '$CLIENT' | grep -oE '\"redirectUris\" : \[[^]]*\]' | grep -q '\*'" "aucun joker (*) dans les adresses de retour"
fi

# --- Les classes écrites pendant la séance -------------------------------------
titre "Vos classes"
if docker compose run --rm -T appli php tests/tester.php >/dev/null 2>&1; then ok "ClientOidc : tous les tests passent"
else ko "ClientOidc : des tests échouent (docker compose run --rm appli php tests/tester.php)"; fi
if docker compose run --rm -T api php tests/tester.php >/dev/null 2>&1; then ok "VerificateurJeton : tous les tests passent"
else ko "VerificateurJeton : des tests échouent (docker compose run --rm api php tests/tester.php)"; fi

# --- Le parcours complet --------------------------------------------------------
# Appelle l'API et renvoie « code HTTP » suivi de la réponse.
appeler() { curl -s -w '\n%{http_code}' "$@" | tr '\n' ' '; }
code_http() { echo "$1" | grep -oE '[0-9]{3} *$' | tr -d ' '; }

titre "Connexion de bob par l'application"
if [ "$(docker inspect -f '{{.State.Running}}' kc_appli 2>/dev/null)" != "true" ] || [ "$(docker inspect -f '{{.State.Running}}' kc_api 2>/dev/null)" != "true" ]; then
    non_fait "application ou API non démarrée (docker compose --profile seance4 up -d)"
elif [ -z "${MDP_BOB:-}" ]; then
    non_fait "MDP_BOB absent de .env : parcours non testé"
else
    POT=$(mktemp); ENTETES=$(mktemp); PAGE=$(mktemp)
    VERS_KC=$(curl -s -c "$POT" -o /dev/null -w '%{redirect_url}' "$APPLI/connexion.php")
    attendu "echo '$VERS_KC' | grep -q 'code_challenge=.*code_challenge_method=S256'" "l'application redirige vers Keycloak avec un défi PKCE"
    attendu "echo '$VERS_KC' | grep -q 'state='" "… et avec un état"

    # Tant que connexion.php ne redirige pas, la suite ne peut pas être jouée.
    JETON=""
    if ! echo "$VERS_KC" | grep -q '^http'; then
        ko "connexion.php ne redirige pas vers Keycloak : parcours interrompu"
    else
    curl -s -D "$ENTETES" -o "$PAGE" "$VERS_KC"
    FORMULAIRE=$(grep -oE 'id="kc-form-login"[^>]*' "$PAGE" | grep -oE 'action="[^"]+"' | cut -d'"' -f2 | sed 's/&amp;/\&/g')
    # Keycloak pose ses cookies avec l'attribut Secure, que curl refuse hors HTTPS :
    # on les renvoie à la main.
    COOKIES=$(grep -i '^set-cookie:' "$ENTETES" | sed -E 's/^[^:]+: *//; s/;.*//' | paste -sd ';' -)
    RETOUR=$(curl -s -H "Cookie: $COOKIES" -o /dev/null -w '%{redirect_url}' \
        --data-urlencode "username=bob" --data-urlencode "password=$MDP_BOB" "$FORMULAIRE")
    curl -s -b "$POT" -c "$POT" -o /dev/null "$RETOUR"
    attendu "curl -s -b '$POT' '$APPLI/' | grep -q 'Bonjour'" "l'application reconnaît bob"

    # Sans le bon état, la page de retour doit refuser.
    attendu "curl -s '$APPLI/retour.php?code=abc&state=faux' | grep -q 'tat invalide'" "une réponse sans état valide est refusée"

    JETON=$(curl -s -b "$POT" "$APPLI/jeton.php" | tr -d '\n' | grep -oE '<textarea[^>]*>[^<]+' | sed 's/<textarea[^>]*>//')
    fi
    rm -f "$POT" "$ENTETES" "$PAGE"

    titre "Votre API face aux jetons"
    if [ -z "$JETON" ]; then
        ko "jeton d'accès introuvable : la connexion n'a pas abouti"
    else
        REPONSE=$(appeler "$API/serveurs" -H "Authorization: Bearer $JETON")
        attendu "[ '$(code_http "$REPONSE")' = 200 ]" "jeton authentique : liste des serveurs (HTTP $(code_http "$REPONSE"))"
        REPONSE=$(appeler -X POST "$API/serveurs/1/redemarrage" -H "Authorization: Bearer $JETON")
        attendu "[ '$(code_http "$REPONSE")' = 403 ]" "bob n'est pas administrateur : redémarrage refusé (HTTP $(code_http "$REPONSE"))"

        FAUX=$(docker compose run --rm -T attaques php forger-jeton.php "$JETON" --role administrateur 2>/dev/null | tail -1)
        REPONSE=$(appeler -X POST "$API/serveurs/1/redemarrage" -H "Authorization: Bearer $FAUX")
        attendu "[ '$(code_http "$REPONSE")' = 401 ]" "rôle ajouté au jeton, signature conservée : refusé (HTTP $(code_http "$REPONSE"))"

        FAUX=$(docker compose run --rm -T attaques php forger-jeton.php "$JETON" --role administrateur --sans-signature 2>/dev/null | tail -1)
        REPONSE=$(appeler -X POST "$API/serveurs/1/redemarrage" -H "Authorization: Bearer $FAUX")
        attendu "[ '$(code_http "$REPONSE")' = 401 ]" "jeton sans signature (« none ») : refusé (HTTP $(code_http "$REPONSE"))"

        REPONSE=$(appeler "$API/serveurs")
        attendu "[ '$(code_http "$REPONSE")' = 401 ]" "aucun jeton : refusé (HTTP $(code_http "$REPONSE"))"
    fi
fi

printf '\nBilan : %d OK, %d échec(s), %d non fait(s)\n' "$NB_OK" "$NB_KO" "$NB_NF"
[ "$NB_KO" -eq 0 ]
