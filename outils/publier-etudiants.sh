#!/usr/bin/env bash
# =============================================================================
# PROFESSEUR — Publier une séance vers le dépôt des étudiants
# =============================================================================
# Ce dépôt-ci est le dépôt COMPLET : il contient les corrigés et les
# évaluations. Le dépôt des étudiants ne doit recevoir ni les uns ni les autres,
# et rien des séances à venir. Ce script fabrique donc une version FILTRÉE du
# dernier commit et l'envoie, seule, vers le dépôt des étudiants.
#
#   bash outils/publier-etudiants.sh 2              prépare la séance 2, n'envoie RIEN
#   bash outils/publier-etudiants.sh 2 --pousser    prépare, puis envoie
#
# « Publier la séance N », c'est donner aux étudiants de quoi COMMENCER la
# séance N. Ils reçoivent :
#   - l'environnement et les outils ;
#   - les sujets (TP-Seance…) des séances 1 à N, avec leur code à compléter ;
#   - les points de départ depart-seance-1 à depart-seance-N ;
#   - les exercices de préparation des séances DÉJÀ FAITES (1 à N-1).
#
# Ils ne reçoivent JAMAIS :
#   - un corrigé (*-Corrige.adoc, dossier corrige/, fichiers *_corrige.*) ;
#   - une évaluation (Eval-*.adoc) ;
#   - quoi que ce soit d'une séance postérieure à N — en particulier
#     depart-seance-(N+1), qui est l'état corrigé de la séance N ;
#   - les outils du professeur (ce script, nettoyer-export.py).
#
# N va de 1 à 5 ; « 5 » signifie « après la séance 4 » : tout, sauf les corrigés
# et les évaluations.
#
# COMMENT ÇA MARCHE. Rien n'est copié sur le disque. Le script part du dernier
# commit (HEAD), retire les fichiers interdits dans un index Git temporaire, et
# en fait un commit SANS LIEN avec l'historique de ce dépôt. Seul ce commit est
# envoyé ; après l'envoi, il est rangé sur la branche locale « etudiants », dont
# chaque commit est une publication faite. L'historique complet, corrigés
# compris, ne quitte jamais ce dépôt. Ne travaillez pas sur cette branche.
#
# Le dépôt des étudiants n'est volontairement PAS déclaré comme « remote » : un
# « git push » lancé par habitude ne peut pas y envoyer la branche main.
# Son adresse est ci-dessous ; la variable DEPOT_ETUDIANTS permet d'en changer.
# =============================================================================
set -euo pipefail

DEPOT_ETUDIANTS="${DEPOT_ETUDIANTS:-https://github.com/timotirob/cyberauth2027.git}"
BRANCHE_LOCALE="etudiants"
DERNIERE_SEANCE=4

SEANCE="${1:-}"
POUSSER="${2:-}"

if ! [[ "$SEANCE" =~ ^[1-5]$ ]] || { [ -n "$POUSSER" ] && [ "$POUSSER" != "--pousser" ]; }; then
    echo "Usage : bash outils/publier-etudiants.sh <séance de 1 à 5> [--pousser]"
    exit 1
fi

cd "$(dirname "$0")/.."

# Seul ce qui est COMMITÉ est publié : un travail en cours ne part pas par mégarde.
if [ -n "$(git status --porcelain --untracked-files=no)" ]; then
    echo "Attention : des modifications ne sont pas commitées. Elles ne seront PAS publiées."
fi

# --- 1. La liste de ce qui ne doit pas sortir ---------------------------------
# « :(glob) » fait comprendre à Git le motif « ** » (n'importe quel sous-dossier).
INTERDITS=(
    ':(glob)**/*-Corrige.adoc'
    ':(glob)**/corrige/**'
    ':(glob)**/*_corrige.*'
    ':(glob)**/Eval-*.adoc'
    'outils/publier-etudiants.sh'
    'outils/nettoyer-export.py'
)
# Tout ce qui appartient à une séance postérieure à N.
for ((k = SEANCE + 1; k <= DERNIERE_SEANCE + 1; k++)); do
    INTERDITS+=(
        ":(glob)seance-$k-*/**"
        "outils/verifier-seance-$k.sh"
        "environnement/realms/depart-seance-$k.json"
        "environnement/grafana/depart-seance-$k.ini"
    )
done
# L'exercice de préparation se distribue en FIN de séance : celui de la séance N
# (et des suivantes) attend la publication d'après.
for ((k = SEANCE; k <= DERNIERE_SEANCE; k++)); do
    INTERDITS+=(":(glob)seance-$k-*/Prep-Seance$k.adoc")
done

# --- 2. Le contenu filtré, construit dans un index temporaire ------------------
# GIT_INDEX_FILE : Git travaille sur ce fichier au lieu de son index habituel.
# Ni le dossier de travail ni la branche courante ne sont touchés.
INDEX_TEMPORAIRE="$(git rev-parse --git-dir)/index-publication"
trap 'rm -f "$INDEX_TEMPORAIRE"' EXIT
export GIT_INDEX_FILE="$INDEX_TEMPORAIRE"

git read-tree HEAD
git rm --cached -r -q --ignore-unmatch -- "${INTERDITS[@]}"
ARBRE=$(git write-tree)
unset GIT_INDEX_FILE

FICHIERS=$(git ls-tree -r --name-only "$ARBRE")

# --- 3. Le garde-fou ------------------------------------------------------------
# Contrôle indépendant de la liste ci-dessus : si un fichier suspect est encore
# là (nouveau nommage, oubli), on s'arrête AVANT tout envoi.
MOTIF='corrig|(^|/)Eval-|(^|/)\.env$|publier-etudiants'
for ((k = SEANCE + 1; k <= DERNIERE_SEANCE + 1; k++)); do
    # seance-3-federation/…, depart-seance-3.json, verifier-seance-3.sh, TP-Seance3.adoc
    MOTIF+="|seance-$k[-.]|Seance$k[.]"
done
for ((k = SEANCE; k <= DERNIERE_SEANCE; k++)); do
    MOTIF+="|Prep-Seance$k[.]"
done
SUSPECTS=$(echo "$FICHIERS" | grep -iE "$MOTIF" || true)
if [ -n "$SUSPECTS" ]; then
    echo "ARRÊT : ces fichiers ne devraient pas être publiés pour la séance $SEANCE :"
    echo "$SUSPECTS" | sed 's/^/  /'
    echo "Rien n'a été préparé ni envoyé. Corrigez la liste INTERDITS de ce script."
    exit 1
fi

# --- 4. Le commit de publication, sans lien avec l'historique de main ----------
PARENT=""
if git rev-parse -q --verify "refs/heads/$BRANCHE_LOCALE" >/dev/null; then
    PARENT=$(git rev-parse "refs/heads/$BRANCHE_LOCALE")
fi

if [ "$POUSSER" = "--pousser" ]; then
    # Le dépôt distant a-t-il déjà des publications que cette machine ne connaît pas ?
    if git fetch -q "$DEPOT_ETUDIANTS" "main:refs/remotes/etudiants/main" 2>/dev/null; then
        DISTANT=$(git rev-parse refs/remotes/etudiants/main)
        if [ -z "$PARENT" ]; then
            PARENT="$DISTANT"
        elif [ "$PARENT" != "$DISTANT" ] && ! git merge-base --is-ancestor "$DISTANT" "$PARENT"; then
            echo "ARRÊT : le dépôt des étudiants contient des commits absents de la branche locale"
            echo "« $BRANCHE_LOCALE ». Quelqu'un y a publié depuis une autre machine. Rien n'a été envoyé."
            exit 1
        fi
    fi
fi

if [ -n "$PARENT" ] && [ "$(git rev-parse "$PARENT^{tree}")" = "$ARBRE" ]; then
    echo "Le contenu de la séance $SEANCE est identique à la dernière publication : pas de nouveau commit."
    COMMIT="$PARENT"
else
    MESSAGE="Ouvre la séance $SEANCE"
    [ "$SEANCE" -gt "$DERNIERE_SEANCE" ] && MESSAGE="Publie la fin de la progression"
    COMMIT=$(git commit-tree "$ARBRE" ${PARENT:+-p "$PARENT"} -m "$MESSAGE")
fi

# --- 5. Le compte rendu, puis l'envoi --------------------------------------------
echo
echo "Publication de la séance $SEANCE : $(echo "$FICHIERS" | wc -l | tr -d ' ') fichiers, commit ${COMMIT:0:7}."
echo "$FICHIERS" | sed -E 's#^(seance-[0-9]+-[^/]+/[^/]+)/.*#\1/…#' | sort -u | sed 's/^/  /'
echo

if [ "$POUSSER" != "--pousser" ]; then
    echo "Rien n'a été envoyé. Pour vérifier le contenu :   git ls-tree -r --name-only ${COMMIT:0:7}"
    echo "Pour envoyer vers $DEPOT_ETUDIANTS :"
    echo "    bash outils/publier-etudiants.sh $SEANCE --pousser"
    exit 0
fi

# On envoie CE commit, et lui seul, sur la branche main du dépôt des étudiants.
git push "$DEPOT_ETUDIANTS" "$COMMIT:refs/heads/main"

# La branche locale n'avance qu'APRÈS un envoi réussi : elle reflète ainsi
# exactement ce que les étudiants ont reçu. Un essai sans --pousser ne laisse
# aucune trace dans l'historique publié — sinon, préparer « pour voir » la
# séance 4 la glisserait dans l'historique envoyé avec la séance 2.
git update-ref "refs/heads/$BRANCHE_LOCALE" "$COMMIT"
echo "Envoyé vers $DEPOT_ETUDIANTS (branche main)."
