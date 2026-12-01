"""Transforme un export brut de Keycloak en « point de départ de séance » versionnable.

Outil du professeur (les étudiants n'en ont pas besoin).

Un export complet contient trois sortes de secrets qu'on ne veut pas dans un dépôt :
  1. le secret des clients confidentiels et des fournisseurs d'identité (en clair) ;
  2. l'empreinte des mots de passe des utilisateurs ;
  3. les clés privées qui signent les jetons.

On remplace les deux premiers par des marqueurs ${VARIABLE}, que Keycloak remplit
à l'import depuis ses variables d'environnement (donc depuis le fichier .env), et
on retire les clés : Keycloak en génère de nouvelles à l'import.

Usage :  python nettoyer-export.py export-brut.json depart-seance-2.json
"""
import json
import sys

# Secret de chaque client confidentiel -> variable d'environnement qui le porte.
SECRETS_CLIENTS = {
    "grafana": "GRAFANA_CLIENT_SECRET",
    "labo": "LABO_CLIENT_SECRET",
    "gitea": "GITEA_CLIENT_SECRET",
}

# Fournisseurs d'identité externes : leur identifiant et leur secret sont propres à
# chaque étudiant (application OAuth créée dans son compte GitHub).
FOURNISSEURS = {"github": ("GITHUB_CLIENT_ID", "GITHUB_CLIENT_SECRET")}


def nettoyer(realm: dict) -> dict:
    for client in realm.get("clients", []):
        variable = SECRETS_CLIENTS.get(client["clientId"])
        if variable:
            client["secret"] = "${" + variable + "}"

    for utilisateur in realm.get("users", []):
        # Les comptes de service n'ont pas de mot de passe : on n'y touche pas.
        if utilisateur.get("credentials"):
            variable = "MDP_" + utilisateur["username"].upper()
            utilisateur["credentials"] = [
                {"type": "password", "value": "${" + variable + "}", "temporary": False}
            ]

    for fournisseur in realm.get("identityProviders", []):
        variables = FOURNISSEURS.get(fournisseur["alias"])
        if variables:
            fournisseur["config"]["clientId"] = "${" + variables[0] + "}"
            fournisseur["config"]["clientSecret"] = "${" + variables[1] + "}"

    realm.get("components", {}).pop("org.keycloak.keys.KeyProvider", None)
    return realm


if __name__ == "__main__":
    if len(sys.argv) != 3:
        sys.exit(__doc__)
    source, destination = sys.argv[1], sys.argv[2]
    with open(source, encoding="utf-8") as f:
        realm = nettoyer(json.load(f))
    with open(destination, "w", encoding="utf-8", newline="\n") as f:
        json.dump(realm, f, ensure_ascii=False, indent=2)
        f.write("\n")
    print(f"{destination} : {len(realm.get('users', []))} utilisateur(s), "
          f"{len(realm.get('clients', []))} client(s), aucun secret en clair.")
