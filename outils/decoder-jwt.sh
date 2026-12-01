#!/usr/bin/env bash
# =============================================================================
# Décoder un jeton JWT
# =============================================================================
# Un JWT est fait de trois parties séparées par des points :
#
#     en-tête . contenu . signature
#
# Les deux premières sont du JSON encodé en base64url : n'importe qui peut les
# LIRE. Seule la signature empêche de les MODIFIER. Ce script affiche l'en-tête
# et le contenu ; il ne vérifie pas la signature.
#
#   bash outils/decoder-jwt.sh jetons.json id_token      (jeton pris dans un fichier)
#   bash outils/decoder-jwt.sh eyJhbGciOi...             (jeton donné directement)
# =============================================================================
set -euo pipefail

if [ $# -eq 2 ]; then
    # Le fichier est la réponse JSON de Keycloak : on y prend le champ demandé.
    JETON=$(grep -oE "\"$2\":\"[^\"]+\"" "$1" | cut -d'"' -f4)
    [ -n "$JETON" ] || { echo "Champ « $2 » introuvable dans $1"; exit 1; }
elif [ $# -eq 1 ]; then
    JETON="$1"
else
    echo "Usage : bash outils/decoder-jwt.sh <fichier.json> <champ>   ou   <jeton>"
    exit 1
fi

# base64url -> base64 : « - » devient « + », « _ » devient « / », et on complète
# avec des « = » jusqu'à un multiple de 4 caractères.
decoder_partie() {
    local partie="$1"
    while [ $(( ${#partie} % 4 )) -ne 0 ]; do partie="$partie="; done
    echo "$partie" | tr '_-' '/+' | base64 -d
}

# Un champ par ligne, pour la lisibilité.
presenter() { sed -E 's/^\{/{\n  /; s/\}$/\n}/; s/,"/,\n  "/g'; }

EN_TETE=$(decoder_partie "$(echo "$JETON" | cut -d. -f1)")
CONTENU=$(decoder_partie "$(echo "$JETON" | cut -d. -f2)")

echo "--- En-tête ---"
echo "$EN_TETE" | presenter
echo
echo "--- Contenu ---"
echo "$CONTENU" | presenter
echo

# Les dates d'un JWT sont des nombres de secondes depuis le 1er janvier 1970.
echo "--- Dates ---"
for champ in iat exp; do
    valeur=$(echo "$CONTENU" | grep -oE "\"$champ\":[0-9]+" | cut -d: -f2 || true)
    [ -n "$valeur" ] && echo "$champ = $valeur  ->  $(date -d "@$valeur" '+%d/%m/%Y %H:%M:%S')"
done
EXPIRATION=$(echo "$CONTENU" | grep -oE '"exp":[0-9]+' | cut -d: -f2 || true)
if [ -n "$EXPIRATION" ]; then
    RESTE=$(( EXPIRATION - $(date +%s) ))
    [ "$RESTE" -gt 0 ] && echo "Le jeton expire dans $RESTE secondes." || echo "Le jeton a EXPIRÉ il y a $(( -RESTE )) secondes."
fi
echo "Signature : $(echo "$JETON" | cut -d. -f3 | wc -c) caractères (non vérifiée ici)."
