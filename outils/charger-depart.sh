#!/usr/bin/env bash
# =============================================================================
# Repartir d'un « point de départ de séance »
# =============================================================================
# Remet l'environnement à neuf, puis charge l'état de départ d'une séance : le
# realm Keycloak et la configuration de Grafana. À utiliser si vous n'avez pas
# terminé la séance précédente, ou si votre poste a changé.
#
#   bash outils/charger-depart.sh depart-seance-2
#
# ATTENTION : tout ce que vous avez configuré dans Keycloak et Grafana est effacé,
# et environnement/grafana/grafana.ini est remplacé.
# Les mots de passe des comptes importés et les secrets des clients viennent de
# votre fichier .env.
# =============================================================================
set -euo pipefail

ENV_DIR="$(cd "$(dirname "$0")/../environnement" && pwd)"
NOM="${1:-}"
REALM="$ENV_DIR/realms/$NOM.json"
INI="$ENV_DIR/grafana/$NOM.ini"

# Un point de départ, c'est un realm, une configuration Grafana, ou les deux.
# Celui de la séance 1 n'a pas de realm : on y part d'un Keycloak vide.
if [ -z "$NOM" ] || { [ ! -f "$REALM" ] && [ ! -f "$INI" ]; }; then
    echo "Usage : bash outils/charger-depart.sh <nom>"
    echo "Points de départ disponibles :"
    ls "$ENV_DIR/realms" "$ENV_DIR/grafana" | grep -oE '^depart-seance-[0-9]+' | sort -u | sed 's/^/  - /'
    exit 1
fi
[ -f "$ENV_DIR/.env" ] || { echo "Fichier .env absent : copiez .env.example en .env et remplissez-le."; exit 1; }

# « --oui » évite la question (utile dans un script) ; sinon on demande.
if [ "${2:-}" != "--oui" ]; then
    read -r -p "Tout l'environnement actuel sera EFFACÉ. Continuer ? (oui/non) " reponse
    [ "$reponse" = "oui" ] || { echo "Abandon, rien n'a été modifié."; exit 0; }
fi

cd "$ENV_DIR"
docker compose down -v
rm -f realms/import/*.json
if [ -f "$REALM" ]; then cp "$REALM" realms/import/; fi
if [ -f "$INI" ];   then cp "$INI" grafana/grafana.ini; fi
docker compose up -d

# Avec un realm importé on attend « sio2 » ; sinon, le realm d'administration.
A_ATTENDRE=$([ -f "$REALM" ] && echo sio2 || echo master)
echo "Démarrage de Keycloak..."
for _ in $(seq 1 60); do
    code=$(curl -s -o /dev/null -w "%{http_code}" "http://localhost:8080/realms/$A_ATTENDRE" || true)
    [ "$code" = "200" ] && { echo "Environnement prêt : $NOM."; exit 0; }
    sleep 3
done
echo "Keycloak ne répond pas après 3 minutes : voir « docker logs kc_keycloak »."
exit 1
