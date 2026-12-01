#!/usr/bin/env bash
# =============================================================================
# Vérification du poste AVANT de commencer le TP
# =============================================================================
# À lancer une fois, depuis le dossier du TP :
#
#   bash outils/verifier-poste.sh
#
# Contrôle que Docker tourne, que le dossier n'est pas sur le disque réseau,
# que les ports du TP sont libres et que les images se téléchargent (celle de
# Keycloak vient de quay.io, pas de Docker Hub : un filtrage réseau peut la bloquer).
# =============================================================================
set -uo pipefail

ENV_DIR="$(cd "$(dirname "$0")/../environnement" && pwd)"
NB_OK=0; NB_KO=0
ok() { printf '  [OK]    %s\n' "$1"; NB_OK=$((NB_OK + 1)); }
ko() { printf '  [ÉCHEC] %s\n         -> %s\n' "$1" "$2"; NB_KO=$((NB_KO + 1)); }

echo "== Docker =="
if docker info >/dev/null 2>&1; then ok "Docker répond"
else ko "Docker ne répond pas" "lancez Docker Desktop et attendez qu'il soit prêt"; fi
if docker compose version >/dev/null 2>&1; then ok "docker compose disponible"
else ko "docker compose indisponible" "mettez Docker Desktop à jour"; fi

echo "== Emplacement du dossier =="
# pwd -W donne le chemin Windows (C:/Users/...). Le dossier personnel est sur le
# disque réseau P: : Docker y monte mal les fichiers. Travaillez sur le Bureau local.
CHEMIN="$(cd "$ENV_DIR" && pwd -W 2>/dev/null || pwd)"
case "$CHEMIN" in
    [Pp]:*|//*) ko "dossier sur un disque réseau ($CHEMIN)" "déplacez le dossier du TP sur le Bureau local (C:)";;
    *)          ok "dossier local ($CHEMIN)";;
esac

echo "== Fichier .env =="
if [ -f "$ENV_DIR/.env" ]; then ok ".env présent"
else ko ".env absent" "copiez environnement/.env.example en environnement/.env puis remplissez-le"; fi

echo "== Ports du TP =="
for port in 8080 3000 3001 8000 8001 8002; do
    # Un port occupé par NOTRE pile déjà lancée n'est pas un problème.
    if docker ps --format '{{.Names}} {{.Ports}}' 2>/dev/null | grep -E '^kc_' | grep -q ":$port->"; then
        ok "port $port utilisé par la pile du TP (déjà lancée)"
    elif netstat -ano 2>/dev/null | grep LISTENING | grep -qE "[:.]$port "; then
        ko "port $port déjà occupé" "arrêtez le programme qui l'utilise (netstat -ano | grep :$port)"
    else
        ok "port $port libre"
    fi
done

echo "== Images (téléchargement si nécessaire) =="
for image in $(cd "$ENV_DIR" && docker compose --profile '*' config --images 2>/dev/null); do
    if docker image inspect "$image" >/dev/null 2>&1 || docker pull -q "$image" >/dev/null 2>&1; then
        ok "$image"
    else
        ko "$image introuvable" "vérifiez l'accès réseau à ${image%%/*} et prévenez le professeur"
    fi
done

printf '\nBilan : %d OK, %d échec(s)\n' "$NB_OK" "$NB_KO"
[ "$NB_KO" -eq 0 ]
