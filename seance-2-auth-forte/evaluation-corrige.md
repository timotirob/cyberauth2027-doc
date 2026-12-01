# Séance 2 — Exercice d'évaluation — Corrigé

Corrigé de l'évaluation de la séance 2 (barème sur 20 points, porte sur la
séance 1).

## Question A1 – Vocabulaire (4 points)

**a) — 1,5 pt.** L'**authentification** vérifie *qui* est l'utilisateur ;
l'**autorisation** décide *ce qu'il a le droit de faire*. Exemple : un
bibliothécaire prouve son identité par son mot de passe (authentification) ; une
fois reconnu, il peut enregistrer un prêt mais pas supprimer un adhérent
(autorisation).

*Barème : 0,5 par définition, 0,5 pour deux exemples pertinents.*

**b) — 1 pt.** Le **client** est *BiblioNet* : l'application qui délègue sa
connexion. Le **fournisseur d'identité** est Keycloak (realm `mediatheque`).

*0,5 chacun. « Le client est le navigateur » ou « l'utilisateur » : 0.*

**c) — 1,5 pt.** Le jeton d'identité est destiné au **client** (*BiblioNet*) : il
lui apprend qui vient de se connecter. Le jeton d'accès est destiné à une
**API** : il dit ce que son porteur a le droit d'y faire.

*0,75 par jeton (destinataire + rôle).*

## Question A2 – Le parcours « authorization code » (5 points)

**a) — 1,5 pt.** Ordre : **3, 6, 2, 5, 1, 4**.

*1,5 si tout est juste ; 0,75 si une seule inversion ; 0 au-delà.*

**b) — 1 pt.** Ligne 1 : entre *BiblioNet* et Keycloak, **directement**, de
serveur à serveur. Ligne 2 : entre le navigateur du bibliothécaire et Keycloak.
Seule la ligne 2 passe par le navigateur.

**c) — 1 pt.** Le navigateur est le maillon le moins sûr : historique, extensions,
journaux de serveurs intermédiaires. Le code qu'il transporte ne vaut rien seul :
il est éphémère, à usage unique, et inutilisable sans le secret du client. Les
jetons, eux, ne quittent jamais le canal direct entre le client et Keycloak.

*Accepté : toute réponse qui oppose « code inexploitable seul » à « jeton
exploitable par qui le détient ».*

**d) — 1,5 pt.** Deux causes parmi :

* le code a **déjà été utilisé** (il ne sert qu'une fois) ;
* le code a **expiré** (il ne vit qu'une minute).

*0,75 par cause. « Mauvais secret » n'est pas accepté : Keycloak répond alors
`unauthorized_client`. « Mauvaise redirect_uri » non plus : le message serait
`Incorrect redirect_uri`.*

## Question A3 – Lire un jeton (4 points)

**a) — 1,5 pt.** Un **jeton d'accès**. Deux lignes parmi : ligne 7
(`"typ": "Bearer"`), ligne 8 (il porte les rôles, qui servent à autoriser),
ligne 5 (`aud` ne désigne pas le client mais une ressource).

*0,5 pour la nature, 0,5 par ligne justifiée.*

**b) — 1 pt.** `exp − iat = 1799001500 − 1799001200 = 300` secondes, soit
**5 minutes**.

*0,5 pour le calcul posé, 0,5 pour le résultat avec son unité.*

**c) — 1,5 pt.** Il peut le **lire** : un jeton est encodé en base64url, pas
chiffré (0,5). Il ne peut pas le **modifier** avec succès : le jeton est signé par
la clé privée de Keycloak ; toute modification du contenu rend la signature
invalide, et le jeton sera rejeté par quiconque la vérifie (1).

## Question A4 – Critiquer une configuration (5 points)

**a) — 3 pts, un point par défaut.**

| Ligne | Défaut | Conséquence | Correction |
|---|---|---|---|
| **5** | secret en clair dans un fichier versionné | quiconque a accès au dépôt peut se faire passer pour l'application | `client_secret = $__env{…}`, le secret étant placé dans `.env` |
| **7** | `auth_url` utilise le nom `keycloak`, inconnu hors du réseau Docker | cette adresse est suivie par le **navigateur** de l'utilisateur, qui ne trouve pas le serveur | `http://keycloak.localhost:8080/…/auth` |
| **8** | `token_url` pointe sur `/auth` au lieu de `/token` | Grafana demande ses jetons à l'adresse de la page de connexion : l'échange du code échoue | `…/protocol/openid-connect/token` |

*Un point par défaut si la ligne **et** la correction sont justes ; 0,5 si le
défaut est décrit sans numéro de ligne ou sans correction.*

*Erreur fréquente : signaler la ligne 8 parce qu'elle contient
`keycloak.localhost`. Ce nom est valable : `token_url` est appelée par Grafana
depuis son conteneur, où ce nom désigne bien Keycloak. Le défaut de la ligne 8 est
ailleurs.*

**b) — 1 pt.** Il faut **régénérer le secret** dans Keycloak. Celui qui a figuré
dans le dépôt reste lisible dans tout l'historique Git et chez tous ceux qui ont
cloné le projet : il doit être considéré comme compromis.

**c) — 1 pt.** `openid` demande une connexion **OpenID Connect**, c'est-à-dire une
authentification et pas seulement une autorisation (0,5). Sans lui, Keycloak ne
délivre **pas de jeton d'identité** — et refuse la lecture du profil (0,5).

## Question A5 – Connexion unique (2 points)

**a) — 1 pt.** En se connectant à *BiblioNet*, le bibliothécaire a ouvert une
**session chez Keycloak**. Quand Grafana le redirige à son tour vers Keycloak,
celui-ci le reconnaît et renvoie aussitôt un code, sans formulaire. C'est la
connexion unique.

**b) — 1 pt.** Non : les mots de passe sont toujours hachés, mais à **un seul
endroit**, par le fournisseur d'identité (0,5). Ce qui change pour *BiblioNet* :
elle ne stocke plus aucun mot de passe et n'en voit même plus passer (0,5).

## Grille des erreurs fréquentes

| Erreur observée | Remédiation |
|---|---|
| « Le client, c'est le navigateur » | Revenir au TP : le client, c'était Grafana. Faire dire « application cliente ». |
| Parcours remis dans l'ordre, mais sans savoir qui parle à qui | Faire redessiner le schéma avec trois colonnes : navigateur, client, Keycloak. |
| « Le jeton est chiffré » | Rappeler qu'on l'a décodé en TP avec `base64 -d`, sans aucun secret. |
| Défaut repéré sans numéro de ligne | Exiger systématiquement « ligne N : … ». C'est le format de l'épreuve. |
| Confusion entre `auth_url` et `token_url` | Faire associer chaque adresse à celui qui la suit : le navigateur, ou l'application. |
| Secret retiré du fichier, mais pas régénéré | Insister : ce qui est entré dans l'historique Git n'en sort plus. |
