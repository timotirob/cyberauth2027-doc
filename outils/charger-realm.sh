#!/usr/bin/env bash
# =============================================================================
# Repartir d'un « point de départ de séance »
# =============================================================================
# Remet l'environnement à neuf puis charge un realm tout fait. À utiliser si
# vous n'avez pas terminé la séance précédente, ou si votre poste a changé.
#
#   bash outils/charger-realm.sh depart-seance-2
#
# ATTENTION : tout ce que vous avez configuré dans Keycloak et Grafana est effacé.
# Les mots de passe des comptes importés viennent de votre fichier .env.
# =============================================================================
set -euo pipefail

ENV_DIR="$(cd "$(dirname "$0")/../environnement" && pwd)"
NOM="${1:-}"
FICHIER="$ENV_DIR/realms/$NOM.json"

if [ -z "$NOM" ] || [ ! -f "$FICHIER" ]; then
    echo "Usage : bash outils/charger-realm.sh <nom>"
    echo "Points de départ disponibles :"
    ls "$ENV_DIR/realms" | grep '\.json$' | sed 's/\.json$//; s/^/  - /'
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
cp "$FICHIER" realms/import/
docker compose up -d

echo "Démarrage de Keycloak et import du realm..."
for _ in $(seq 1 60); do
    code=$(curl -s -o /dev/null -w "%{http_code}" http://localhost:8080/realms/sio2 || true)
    [ "$code" = "200" ] && { echo "Realm « sio2 » chargé depuis $NOM."; exit 0; }
    sleep 3
done
echo "Le realm ne répond pas après 3 minutes : voir « docker logs kc_keycloak »."
exit 1
