#!/usr/bin/env bash
# =============================================================================
# Vérification de fin de séance 2 — authentification forte
# =============================================================================
# Contrôle en une exécution :
#   - les réglages du realm : verrouillage après échecs, politique de mots de
#     passe, passkeys, rôle « administrateur », flux de connexion personnalisé ;
#   - le comportement : bob (sans rôle) entre avec son seul mot de passe, alice
#     (administrateur) se voit réclamer un second facteur ;
#   - votre générateur TOTP : les six vecteurs de test de la RFC 6238.
#
#   bash outils/verifier-seance-2.sh
#
# Les mots de passe sont lus dans .env (KC_ADMIN_PASSWORD, MDP_ALICE, MDP_BOB).
# =============================================================================
set -uo pipefail

ENV_DIR="$(cd "$(dirname "$0")/../environnement" && pwd)"
KC="http://keycloak.localhost:8080"
REALM="sio2"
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
$K get realms/sio2 --fields bruteForceProtected,failureFactor,passwordPolicy,browserFlow,webAuthnPolicyPasswordlessPasskeysEnabled
echo    # kcadm ne termine pas sa sortie par un saut de ligne
echo "ROLES_REALM=$($K get roles -r sio2 --fields name --format csv --noquotes | tr '\n' ',')"
echo "ROLES_ALICE=$($K get-roles -r sio2 --uusername alice --fields name --format csv --noquotes | tr '\n' ',')"
echo "ROLES_BOB=$($K get-roles -r sio2 --uusername bob --fields name --format csv --noquotes | tr '\n' ',')"
EOF
)
champ() { echo "$ETAT" | grep -oE "\"$1\" *: *(\"[^\"]*\"|[a-z0-9]+)" | sed -E 's/^[^:]+: *//; s/"//g'; }

titre "Réglages du realm $REALM"
if [ -z "$ETAT" ]; then
    ko "lecture des réglages impossible (Keycloak démarré ? KC_ADMIN_PASSWORD correct dans .env ?)"
else
    attendu "[ '$(champ bruteForceProtected)' = true ]" "protection contre la force brute activée (seuil : $(champ failureFactor) échecs)"
    attendu "echo '$(champ passwordPolicy)' | grep -q 'length('" "politique de mots de passe avec longueur minimale ($(champ passwordPolicy))"
    attendu "[ '$(champ webAuthnPolicyPasswordlessPasskeysEnabled)' = true ]" "passkeys activées"
    attendu "echo '$ETAT' | grep '^ROLES_REALM=' | grep -q 'administrateur'" "rôle « administrateur » créé"
    attendu "echo '$ETAT' | grep '^ROLES_ALICE=' | grep -q 'administrateur'" "alice possède le rôle « administrateur »"
    attendu "! echo '$ETAT' | grep '^ROLES_BOB=' | grep -q 'administrateur'" "bob ne possède pas ce rôle"
    attendu "[ -n '$(champ browserFlow)' ] && [ '$(champ browserFlow)' != browser ]" "flux de connexion personnalisé lié ($(champ browserFlow))"
fi

# --- Comportement à la connexion ---------------------------------------------
# Joue le début du parcours avec le client « labo » et renvoie ce que Keycloak
# répond une fois le mot de passe saisi : une redirection (connexion aboutie) ou
# une page (second facteur demandé).
apres_mot_de_passe() {
    local entetes page formulaire cookies
    entetes=$(mktemp); page=$(mktemp)
    curl -s -D "$entetes" -o "$page" "$KC/realms/$REALM/protocol/openid-connect/auth?client_id=labo&response_type=code&scope=openid&redirect_uri=http://localhost:9999/retour&state=verif"
    formulaire=$(grep -oE 'id="kc-form-login"[^>]*' "$page" | grep -oE 'action="[^"]+"' | cut -d'"' -f2 | sed 's/&amp;/\&/g')
    # Keycloak pose ses cookies avec l'attribut Secure, que curl refuse hors HTTPS :
    # on les renvoie à la main.
    cookies=$(grep -i '^set-cookie:' "$entetes" | sed -E 's/^[^:]+: *//; s/;.*//' | paste -sd ';' -)
    curl -s -H "Cookie: $cookies" -o "$page" -w '%{redirect_url}\n' \
        --data-urlencode "username=$1" --data-urlencode "password=$2" "$formulaire"
    cat "$page"; rm -f "$entetes" "$page"
}

titre "Comportement à la connexion"
if [ -z "${MDP_BOB:-}" ] || [ -z "${MDP_ALICE:-}" ]; then
    non_fait "MDP_ALICE ou MDP_BOB absent de .env : connexions non testées"
else
    REPONSE=$(apres_mot_de_passe bob "$MDP_BOB")
    attendu "echo '$REPONSE' | head -1 | grep -q 'localhost:9999/retour?.*code='" "bob (sans rôle) entre avec son seul mot de passe"
    REPONSE=$(apres_mot_de_passe alice "$MDP_ALICE")
    # Deux formes possibles : la page de saisie du code (id="otp"), ou, si alice n'a
    # pas encore de second facteur, une redirection vers son enrôlement imposé.
    if echo "$REPONSE" | grep -qE 'id="otp"|execution=CONFIGURE_TOTP'; then ok "alice (administrateur) se voit réclamer un second facteur"
    else ko "alice (administrateur) se voit réclamer un second facteur"; fi
fi

# --- Générateur TOTP -----------------------------------------------------------
titre "Générateur TOTP (vecteurs de la RFC 6238)"
AU_MOINS_UN=0
for langage in python php; do
    fichier=$([ "$langage" = python ] && echo totp.py || echo totp.php)
    if (cd "$ENV_DIR" && docker compose run --rm "$langage" "$langage" "$fichier" --test) >/dev/null 2>&1; then
        ok "version $langage : les six vecteurs sont justes"; AU_MOINS_UN=1
    else
        non_fait "version $langage : le calcul n'est pas (encore) juste"
    fi
done
[ "$AU_MOINS_UN" -eq 1 ] || ko "aucune des deux versions du générateur ne passe les vecteurs"

printf '\nBilan : %d OK, %d échec(s), %d non fait(s)\n' "$NB_OK" "$NB_KO" "$NB_NF"
[ "$NB_KO" -eq 0 ]
