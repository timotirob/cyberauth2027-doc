# Séance 1 — Fondamentaux et connexion unique (SSO) — Corrigé

Corrigé du TP de la séance 1 : la réponse attendue à chaque question et les points
à faire ressortir. Toutes les manipulations ont été rejouées sur Keycloak 26.8.2
et Grafana 13.3.2, sous Chrome.

L'état corrigé de la séance se charge d'un coup :

```bash
bash outils/charger-depart.sh depart-seance-2
```

## Déroulé conseillé

| Durée | Partie | Point de vigilance |
|---|---|---|
| 25 min | 1 — Cadrage | faire dire « client = application », pas « navigateur » |
| 20 min | 2 — Lancement | mots de passe d'administration choisis **avant** le premier démarrage |
| 25 min | 3 — Realm et comptes | tous les champs du profil ; *Temporary* sur *Off* |
| 45 min | 4 — Parcours à la main | la minute de vie du code : préparer la commande d'abord |
| 10 min | pause | |
| 40 min | 5 — Grafana | le secret dans `.env`, puis `docker compose up -d` |
| 25 min | 6 — Observation | la déconnexion de Grafana ne ferme pas la session Keycloak |
| 20 min | synthèse | reprendre le schéma de la partie 1 avec leurs vraies adresses |
| 30 min | préparation | fiche distribuée, sans machine |

## Partie 2 — Lancer l'environnement

**Q1.** Keycloak doit être joint à la **même adresse** par deux programmes placés
à des endroits différents : le navigateur (sur le poste) et Grafana (dans un
conteneur). À l'intérieur du conteneur Grafana, `localhost` désigne **ce
conteneur lui-même**, pas le poste : `http://localhost:8080` n'y mènerait nulle
part. Le nom `keycloak.localhost` règle les deux côtés à la fois : le navigateur
traite tout nom en `.localhost` comme la machine locale, et l'alias réseau
déclaré dans `compose.yaml` fait pointer ce même nom vers le conteneur Keycloak
depuis le réseau Docker.

Pourquoi est-ce indispensable et pas seulement pratique : Keycloak inscrit son
adresse dans les redirections et dans le champ `iss` des jetons. Deux adresses
différentes donneraient deux émetteurs différents.

**Q2.** Avec `latest`, l'image change sans prévenir : le TP pourrait fonctionner
un mardi et casser le suivant, et deux postes pourraient ne pas avoir la même
version. Une version épinglée rend l'environnement **reproductible**. (Argument
de sécurité recevable aussi : on sait exactement quel code on exécute.)

## Partie 3 — Un realm et des comptes

**Q3.** *Show data* affiche `algorithm : argon2`, `hashIterations : 5` et, dans
`additionalParameters`, `type : id`, `memory : 7168`, `parallelism : 1`. C'est
**Argon2id**, l'algorithme utilisé en séance 1 du bloc 3 avec `password_hash()`.
Le mot de passe n'apparaît nulle part parce qu'il n'est **pas stocké** : seule
son empreinte l'est, et une empreinte ne s'inverse pas.

À faire ressortir : déléguer l'authentification ne supprime pas le hachage, cela
le **concentre** en un seul endroit, tenu par un outil dont c'est le métier.

**Q4.** `security-admin-console` est la **console d'administration** elle-même.
Elle n'a aucun privilège particulier : elle se connecte à Keycloak comme
n'importe quel client. On le voit dans la barre d'adresse au moment de la
connexion (`client_id=security-admin-console`, `response_type=code`).

## Partie 4 — Jouer le parcours à la main

**Q5.** Le secret sert à l'**étape 6** : le client le présente à Keycloak, avec
le code, pour obtenir les jetons. Il prouve que la demande vient bien du client
déclaré, et non de quelqu'un qui aurait intercepté le code. Seuls Keycloak et le
client le connaissent. Le **navigateur** et l'**utilisateur** ne doivent jamais
le voir : c'est pour cela qu'il ne figure pas dans l'adresse de l'étape A.

**Q6.** L'adresse obtenue a la forme :

```
http://localhost:9999/retour?state=etat-de-test&session_state=…&iss=http%3A%2F%2Fkeycloak.localhost%3A8080%2Frealms%2Fsio2&code=…
```

- `code` : le code d'autorisation, à échanger contre les jetons ;
- `state` : la valeur envoyée à l'étape A, renvoyée **à l'identique** ;
- `iss` : l'émetteur (*issuer*), c'est-à-dire le realm qui a connecté
  l'utilisateur ;
- `session_state` : un identifiant de la session ouverte chez Keycloak.

**Q7.**

| Paramètre | Rôle |
|---|---|
| `client_id` | dit à Keycloak **quelle application** demande la connexion |
| `response_type=code` | demande un **code**, pas directement des jetons |
| `scope=openid` | demande une connexion OpenID Connect, donc un jeton d'identité |
| `redirect_uri` | où renvoyer le navigateur ; doit figurer dans les *Valid redirect URIs* du client |
| `state` | valeur choisie par le client, que Keycloak renvoie telle quelle : le client vérifie ainsi que la réponse correspond bien à **sa** demande |

Sur `state`, s'en tenir là : son rôle contre la falsification de requête sera
démontré en séance 4.

**Q8.** `jetons.json` contient : `access_token`, `expires_in`,
`refresh_expires_in`, `refresh_token`, `token_type`, `id_token`,
`not-before-policy`, `session_state`, `scope`.

Trois jetons : `access_token` (jeton d'accès), `id_token` (jeton d'identité),
`refresh_token` (jeton de rafraîchissement, qui permet d'obtenir un nouveau jeton
d'accès sans reconnecter l'utilisateur). Le jeton d'accès vaut **300 secondes**
(`expires_in`), le jeton de rafraîchissement 1800.

**Q8 bis — tableau de l'étape C.**

| Situation | `error` | `error_description` |
|---|---|---|
| Code déjà utilisé | `invalid_grant` | `Code not valid` |
| Code de plus d'une minute | `invalid_grant` | `Code not valid` |
| Mauvais `client_secret` | `unauthorized_client` | `Invalid client or Invalid client credentials` |
| Autre `redirect_uri` | `invalid_grant` | `Incorrect redirect_uri` |

Keycloak ne distingue pas « expiré » de « déjà utilisé » : dans les deux cas le
code n'est plus valable, et il n'a pas à en dire plus à qui le présente.

**Q9.** Deux obstacles parmi : le code **expire en une minute** ; il ne sert
**qu'une fois** (si la victime l'a déjà échangé, il est mort) ; il est
**inutilisable sans le secret du client**, que l'attaquant n'a pas.

**Q10.** `alg : RS256` — signature RSA avec SHA-256, donc une paire de clés :
Keycloak signe avec sa clé privée, tout le monde vérifie avec sa clé publique.
`kid` (*key ID*) désigne **laquelle** de ses clés Keycloak a utilisée : celui qui
vérifie sait quelle clé publique aller chercher.

**Q11.**

| | Jeton d'identité | Jeton d'accès |
|---|---|---|
| `aud` | `labo` | `account` |
| `typ` | `ID` | `Bearer` |
| Rôles (`realm_access`) | non | oui |
| Destinataire | le **client** : « voici qui s'est connecté » | une **API** : « voici ce que le porteur peut faire » |

`aud` (*audience*) nomme le destinataire du jeton. Le jeton d'identité est
adressé au client `labo` ; le jeton d'accès à une ressource. Les rôles sont dans
le jeton d'accès parce que c'est lui qui sert à **autoriser**.

**Q12.** `exp − iat = 300` secondes, soit cinq minutes. Un jeton d'accès est un
**titre au porteur** : qui le détient peut s'en servir. S'il fuit, une vie courte
limite le temps pendant lequel il est exploitable.

**Q13.** Non, un jeton n'est **pas chiffré** : il est seulement encodé, et
n'importe qui peut le lire. La signature garantit l'**intégrité** et
l'**origine** : si l'on modifie un seul caractère du contenu, la signature ne
correspond plus. Conséquence pratique : on ne met jamais de secret dans un jeton.

**Q14.** Non, le navigateur n'a jamais vu de jeton. Il n'a transporté que le
**code**, qui ne vaut rien seul. Les jetons s'échangent directement entre le
client et Keycloak, hors du navigateur : ni l'historique, ni une extension, ni un
journal de serveur intermédiaire ne peuvent les capter.

## Partie 5 — Grafana délègue sa connexion

**Q15.**

| Clé | Valeur |
|---|---|
| `authorization_endpoint` | `http://keycloak.localhost:8080/realms/sio2/protocol/openid-connect/auth` |
| `token_endpoint` | `http://keycloak.localhost:8080/realms/sio2/protocol/openid-connect/token` |
| `userinfo_endpoint` | `http://keycloak.localhost:8080/realms/sio2/protocol/openid-connect/userinfo` |

Le premier a servi à l'étape A (demande d'autorisation, dans le navigateur), le
deuxième à l'étape B (échange du code, avec `curl`).

**Section attendue dans `grafana.ini` :**

```ini
[auth.generic_oauth]
enabled = true
name = Keycloak
allow_sign_up = true

client_id = grafana
client_secret = $__env{GRAFANA_CLIENT_SECRET}

scopes = openid profile email

auth_url = http://keycloak.localhost:8080/realms/sio2/protocol/openid-connect/auth
token_url = http://keycloak.localhost:8080/realms/sio2/protocol/openid-connect/token
api_url = http://keycloak.localhost:8080/realms/sio2/protocol/openid-connect/userinfo

login_attribute_path = preferred_username
name_attribute_path = name
email_attribute_path = email
```

**Q16.** Le secret est dans `environnement/.env`. `compose.yaml` le transmet au
conteneur comme variable d'environnement, et `$__env{…}` dit à Grafana d'aller
l'y lire. `grafana.ini` est un fichier **versionné** : y écrire le secret, c'est
le publier dans le dépôt, pour toujours, à tous ceux qui y ont accès. `.env`, lui,
est exclu par `.gitignore`.

**Q17.** Le nom et l'e-mail viennent de **Keycloak** : Grafana les a lus dans les
informations renvoyées après la connexion. Les champs sont d'ailleurs grisés dans
le profil : Grafana n'en est pas le maître. Grafana n'a **jamais** connu le mot
de passe d'alice : elle l'a saisi sur une page de Keycloak.

**Vérification.** `bash outils/verifier-seance-1.sh` doit afficher
`Bilan : 10 OK, 0 échec(s)`.

## Partie 6 — Observer

**Q18.**

| Requête | Code | Redirige vers | Étape du schéma |
|---|---|---|---|
| `GET /login/generic_oauth` | 302 | `http://keycloak.localhost:8080/realms/sio2/protocol/openid-connect/auth?client_id=grafana&…` | 2 |
| `POST …/login-actions/authenticate` | 302 | `http://localhost:3000/login/generic_oauth?state=…&code=…` | 4 |
| `GET /login/generic_oauth?…code=…` | 302 | `http://localhost:3000/` | 5 puis 8 |

Faire remarquer ce qui **n'apparaît pas** dans la liste : l'appel de Grafana à
`…/token` (étapes 6 et 7). Il part du conteneur Grafana, pas du navigateur.

Si l'étudiant est déjà connecté à Keycloak, la deuxième ligne est absente :
Keycloak répond directement par la redirection, sans formulaire.

**Q19.** Non, Keycloak ne redemande pas le mot de passe : alice a déjà une
session ouverte chez lui. Il délivre directement un code au client `labo`.

**Q20.** **Une** session pour ce navigateur, et **deux** clients rattachés
(`grafana` et `labo`). La connexion unique, c'est cela : on s'authentifie une
fois auprès du fournisseur d'identité, et cette session unique sert à entrer dans
toutes les applications qui lui font confiance.

**Q21.** Non, aucun mot de passe n'est redemandé. Le *Sign out* de Grafana n'a
fermé que la **session de Grafana**. La session **Keycloak** est restée ouverte :
au clic suivant, Keycloak reconnaît alice et renvoie aussitôt un nouveau code.

**Q22.** Après *Sign out all active sessions*, le formulaire de Keycloak
réapparaît : la session a disparu chez le fournisseur d'identité. Le risque de
Q21 sur un poste partagé : un utilisateur qui croit s'être déconnecté laisse en
réalité la porte ouverte au suivant, pour **toutes** les applications reliées à
Keycloak. La déconnexion globale sera traitée en séance 3.

**Q23.** *Pour le garder* : c'est une issue de secours si Keycloak est en panne ou
mal configuré — sans lui, plus personne n'administre Grafana. *Pour le
supprimer* : c'est un compte qui échappe à tout ce que Keycloak apporte
(politique de mot de passe, second facteur, journal des connexions), donc un
maillon faible. Toute réponse argumentée est recevable ; la bonne pratique est de
le conserver avec un mot de passe fort et de surveiller son usage.

## Pièges rencontrés pendant les tests

| Symptôme | Cause | Remède |
|---|---|---|
| Page « *Update Account Information* » à la connexion | compte créé sans e-mail, prénom ou nom | compléter la fiche de l'utilisateur |
| Keycloak demande de changer le mot de passe | *Temporary* resté sur *On* | refaire *Set password* avec *Temporary* sur *Off* |
| `invalid_grant` / `Code not valid` dès le premier essai | plus d'une minute entre l'étape A et l'étape B | préparer la commande, puis refaire l'étape A |
| `unauthorized_client` | secret tronqué ou `source .env` oublié après modification | recopier avec *Copy to clipboard*, relancer `source .env` |
| Pas de bouton *Sign in with Keycloak* | section OAuth absente ou `docker compose up -d` non relancé | vérifier `grafana.ini`, relancer, lire `docker logs kc_grafana` |
| `verifier-seance-1.sh` échoue sur la connexion d'alice | `MDP_ALICE` de `.env` différent du mot de passe réel | aligner les deux |
| Le mot de passe d'administration modifié dans `.env` ne marche pas | le compte `admin` n'est créé qu'au premier démarrage | repartir d'un environnement neuf (`charger-depart.sh depart-seance-1`) |

Deux particularités techniques à connaître si un étudiant sort du chemin balisé :

- Keycloak pose ses cookies avec l'attribut `Secure`. Chrome les accepte sur une
  adresse en `.localhost`, mais `curl` les refuse hors HTTPS : un parcours de
  connexion scripté avec `curl -c`/`-b` échoue sur une erreur 400.
- Dans Git Bash, un chemin comme `/dev/null` passé à `docker exec` est réécrit en
  chemin Windows. Les commandes du sujet l'évitent.
