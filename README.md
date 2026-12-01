# Authentification moderne avec Keycloak — TP BTS SIO2 (bloc 3)

Quatre séances de 4 heures pour comprendre et pratiquer l'authentification
déléguée : connexion unique (SSO), authentification forte, fédération d'identité,
puis sécurisation de sa propre application.

| Séance | Thème | Dossier |
|---|---|---|
| 1 | Fondamentaux et SSO : Grafana délègue sa connexion à Keycloak | `seance-1-sso/` |
| 2 | Authentification forte : TOTP, passkeys, verrouillage | `seance-2-auth-forte/` |
| 3 | Fédération GitHub, rôles, déconnexion globale | `seance-3-federation/` |
| 4 | Sa propre application : client OIDC, API, attaques | `seance-4-app-oidc/` |

## Démarrage

Le dossier du TP doit être sur le **Bureau local**, pas sur le disque réseau `P:`.

```bash
cp environnement/.env.example environnement/.env   # puis remplissez .env
bash outils/verifier-poste.sh                      # Docker, ports, images
bash outils/charger-depart.sh depart-seance-1      # état de départ + démarrage
```

| Adresse | Service |
|---|---|
| http://keycloak.localhost:8080 | Keycloak (console d'administration) |
| http://localhost:3000 | Grafana |

Keycloak s'appelle `keycloak.localhost` et non `localhost` : c'est ce qui permet au
navigateur **et** au conteneur Grafana de le joindre à la même adresse (voir les
commentaires de `environnement/compose.yaml`).

## Outils

| Script | Rôle |
|---|---|
| `outils/verifier-poste.sh` | Avant de commencer : Docker, emplacement, ports, images |
| `outils/verifier-seance-1.sh` | Fin de séance 1 : la connexion via Keycloak aboutit |
| `outils/verifier-seance-2.sh` | Fin de séance 2 : réglages du realm, second facteur, générateur TOTP |
| `outils/decoder-jwt.sh` | Afficher l'en-tête et le contenu d'un jeton JWT |
| `outils/charger-depart.sh <nom>` | Repartir du point de départ d'une séance (efface l'existant) |
| `outils/nettoyer-export.py` | Professeur : rendre un export de realm versionnable |

## Exécuter du Python ou du PHP sans rien installer

Le générateur TOTP de la séance 2 s'exécute dans un conteneur, depuis le dossier
`environnement` :

```bash
docker compose run --rm python python totp.py --test
docker compose run --rm php php totp.php --test
```

## Points de départ de séance

`depart-seance-N` désigne l'état **corrigé** de la séance N-1 : un realm
(`environnement/realms/`) et une configuration de Grafana (`environnement/grafana/`).
`depart-seance-1` est un Keycloak vide. Un étudiant qui n'a pas terminé, ou dont le poste a changé, le charge avec
`charger-depart.sh` et repart propre. Ces fichiers ne contiennent aucun secret :
mots de passe et secret du client viennent de `.env` au moment de l'import.

## Versions

Keycloak 26.8.2 (`quay.io/keycloak/keycloak`), Grafana 13.3.2, Python 3.15.2 et
PHP 8.5.13 — épinglées dans `environnement/compose.yaml`, vérifiées le
1er décembre 2026.
