#!/usr/bin/env bash
# =============================================================================
# Vérification de fin de séance 3 — fédération, rôles, déconnexion, journal
# =============================================================================
# Contrôle en une exécution :
#   - les réglages du realm : fournisseur d'identité GitHub, rôle « editeur »,
#     journal des évènements, client « gitea », adresse de retour après
#     déconnexion du client « grafana » ;
#   - la configuration de Grafana : correspondance des rôles, renouvellement du
#     jeton, déconnexion qui passe par Keycloak ;
#   - le comportement : bob, qui porte le rôle « editeur », devient Editor dans
#     Grafana ; Gitea propose la connexion par Keycloak.
#
#   bash outils/verifier-seance-3.sh
#
# Les mots de passe sont lus dans .env (KC_ADMIN_PASSWORD, MDP_BOB).
# Ce script ne joue PAS la connexion par GitHub : elle demande votre compte.
# =============================================================================
set -uo pipefail

ENV_DIR="$(cd "$(dirname "$0")/../environnement" && pwd)"
KC="http://keycloak.localhost:8080"
GRAFANA="http://localhost:3000"
GITEA="http://localhost:3001"
REALM="sio2"
INI="$ENV_DIR/grafana/grafana.ini"
NB_OK=0; NB_KO=0; NB_NF=0

titre()    { printf '\n== %s ==\n' "$1"; }
ok()       { printf '  [OK]       %s\n' "$1"; NB_OK=$((NB_OK + 1)); }
ko()       { printf '  [ÉCHEC]    %s\n' "$1"; NB_KO=$((NB_KO + 1)); }
non_fait() { printf '  [NON FAIT] %s\n' "$1"; NB_NF=$((NB_NF + 1)); }
attendu()  { if eval "$1" >/dev/null 2>&1; then ok "$2"; else ko "$2"; fi; }

[ -f "$ENV_DIR/.env" ] && { set -a; . "$ENV_DIR/.env"; set +a; }

# --- Réglages du realm, lus avec l'outil d'administration de Keycloak ---------
# MSYS_NO_PATHCONV : empêche Git Bash de réécrire les chemins passés au conteneur.
ETAT=$(MSYS_NO_PATHCONV=1 docker exec -i kc_keycloak bash -s <<'EOF' 2>/dev/null
K=/opt/keycloak/bin/kcadm.sh
$K config credentials --server http://localhost:8080 --realm master \
    --user "$KC_BOOTSTRAP_ADMIN_USERNAME" --password "$KC_BOOTSTRAP_ADMIN_PASSWORD" >/dev/null 2>&1 || exit 1
$K get realms/sio2 --fields eventsEnabled,adminEventsEnabled
echo    # kcadm ne termine pas sa sortie par un saut de ligne
echo "FOURNISSEURS=$($K get identity-provider/instances -r sio2 --fields alias,enabled --format csv --noquotes | tr '\n' ' ')"
echo "ROLES_REALM=$($K get roles -r sio2 --fields name --format csv --noquotes | tr '\n' ',')"
echo "ROLES_BOB=$($K get-roles -r sio2 --uusername bob --fields name --format csv --noquotes | tr '\n' ',')"
echo "RETOURS_GITEA=$($K get clients -r sio2 -q clientId=gitea --fields redirectUris --format csv --noquotes | tr '\n' ' ')"
echo "DECONNEXION_GRAFANA=$($K get clients -r sio2 -q clientId=grafana | grep 'post.logout.redirect.uris' | tr -d ' ')"
EOF
)
champ() { echo "$ETAT" | grep -oE "\"$1\" *: *(\"[^\"]*\"|[a-z0-9]+)" | sed -E 's/^[^:]+: *//; s/"//g'; }
ligne() { echo "$ETAT" | grep "^$1=" | cut -d= -f2-; }

titre "Réglages du realm $REALM"
if [ -z "$ETAT" ]; then
    ko "lecture des réglages impossible (Keycloak démarré ? KC_ADMIN_PASSWORD correct dans .env ?)"
else
    attendu "echo '$(ligne FOURNISSEURS)' | grep -q 'github,true'" "fournisseur d'identité « github » déclaré et actif"
    attendu "echo '$(ligne ROLES_REALM)' | grep -q 'editeur'" "rôle « editeur » créé"
    attendu "echo '$(ligne ROLES_BOB)' | grep -q 'editeur'" "bob possède le rôle « editeur »"
    attendu "echo '$(ligne RETOURS_GITEA)' | grep -q 'localhost:3001/user/oauth2/'" "client « gitea » déclaré, avec son adresse de retour"
    attendu "echo '$(ligne DECONNEXION_GRAFANA)' | grep -q 'localhost:3000'" "client « grafana » : adresse de retour après déconnexion"
    attendu "[ '$(champ eventsEnabled)' = true ]" "journal des évènements utilisateur activé"
    attendu "[ '$(champ adminEventsEnabled)' = true ]" "journal des évènements d'administration activé"
fi

# --- Configuration de Grafana --------------------------------------------------
# On ne regarde que les lignes actives : une ligne commentée (# ou ;) ne compte pas.
actif() { grep -E "^[[:space:]]*$1[[:space:]]*=" "$INI" 2>/dev/null; }

titre "Configuration de Grafana (grafana.ini)"
attendu "actif role_attribute_path | grep -q 'realm_access'" "role_attribute_path lit les rôles du jeton"
attendu "actif role_attribute_path | grep -q 'editeur'" "role_attribute_path traite le rôle « editeur »"
attendu "actif use_refresh_token | grep -q 'true'" "use_refresh_token activé"
attendu "actif signout_redirect_url | grep -q '$KC/realms/$REALM/protocol/openid-connect/logout'" "signout_redirect_url passe par Keycloak"

# --- Comportement ---------------------------------------------------------------
titre "Connexion de bob à Grafana"
if [ -z "${MDP_BOB:-}" ]; then
    non_fait "MDP_BOB absent de .env : connexion non testée"
else
    POT=$(mktemp); ENTETES=$(mktemp); PAGE=$(mktemp)
    VERS_KC=$(curl -s -c "$POT" -o /dev/null -w '%{redirect_url}' "$GRAFANA/login/generic_oauth")
    curl -s -D "$ENTETES" -o "$PAGE" "$VERS_KC"
    attendu "grep -q 'broker/github/login' '$PAGE'" "la page de connexion propose GitHub"
    FORMULAIRE=$(grep -oE 'id="kc-form-login"[^>]*' "$PAGE" | grep -oE 'action="[^"]+"' | cut -d'"' -f2 | sed 's/&amp;/\&/g')
    # Keycloak pose ses cookies avec l'attribut Secure, que curl refuse hors HTTPS :
    # on les renvoie à la main.
    COOKIES=$(grep -i '^set-cookie:' "$ENTETES" | sed -E 's/^[^:]+: *//; s/;.*//' | paste -sd ';' -)
    RETOUR=$(curl -s -H "Cookie: $COOKIES" -o /dev/null -w '%{redirect_url}' \
        --data-urlencode "username=bob" --data-urlencode "password=$MDP_BOB" "$FORMULAIRE")
    curl -s -b "$POT" -c "$POT" -o /dev/null "$RETOUR"
    ROLE=$(curl -s -b "$POT" "$GRAFANA/api/user/orgs" | grep -oE '"role":"[A-Za-z]+"' | cut -d'"' -f4)
    attendu "[ '$ROLE' = Editor ]" "bob (rôle « editeur ») est Editor dans Grafana (constaté : ${ROLE:-connexion non aboutie})"
    rm -f "$POT" "$ENTETES" "$PAGE"
fi

titre "Deuxième application : Gitea"
if [ "$(docker inspect -f '{{.State.Running}}' kc_gitea 2>/dev/null)" != "true" ]; then
    non_fait "Gitea n'est pas démarré (docker compose --profile gitea up -d)"
else
    attendu "curl -s $GITEA/user/login | grep -q '/user/oauth2/keycloak'" "la page de connexion de Gitea propose « keycloak »"
    VERS_KC=$(curl -s -o /dev/null -w '%{redirect_url}' "$GITEA/user/oauth2/keycloak")
    attendu "echo '$VERS_KC' | grep -q '^$KC/realms/$REALM/protocol/openid-connect/auth.*client_id=gitea'" "Gitea redirige vers Keycloak en tant que client « gitea »"
fi

printf '\nBilan : %d OK, %d échec(s), %d non fait(s)\n' "$NB_OK" "$NB_KO" "$NB_NF"
[ "$NB_KO" -eq 0 ]
