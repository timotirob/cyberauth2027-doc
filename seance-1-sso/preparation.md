# Séance 1 — Exercice de préparation

À distribuer en fin de séance 1 (30 minutes, non noté). Prépare l'évaluation du
début de la séance 2, qui portera sur la délégation d'authentification, le
parcours *authorization code* et les jetons.

## EXERCICE B — PRÉPARATION (30 minutes, non noté)

> **Objectif.** Cet exercice a la forme de l'évaluation de la semaine prochaine.
> Travaillez **sans machine et sans document**.

**Contexte.** Une association gère ses adhérents avec une application web,
*GestAsso*. Elle décide de ne plus stocker elle-même les mots de passe : la
connexion est déléguée à un serveur Keycloak, dans un realm nommé `asso`.

### Question B1 – Vocabulaire

a) Quelle différence y a-t-il entre **authentifier** et **autoriser** un
utilisateur ? Donner un exemple de chacun pour *GestAsso*.

b) Dans le vocabulaire d'OAuth 2.0, que désigne le mot « client » ? Qui est le
client dans ce contexte ?

c) À qui est destiné le **jeton d'identité** ? Et le **jeton d'accès** ?

### Question B2 – Le parcours « authorization code »

Voici, dans le désordre, les étapes d'une connexion :

```
1.  Keycloak renvoie le navigateur vers GestAsso, avec un code.
2.  GestAsso redirige le navigateur vers Keycloak.
3.  Keycloak remet les jetons à GestAsso.
4.  L'utilisateur saisit son mot de passe sur la page de Keycloak.
5.  GestAsso présente le code et son secret à Keycloak.
6.  L'utilisateur demande à entrer dans GestAsso.
```

a) Remettre ces six lignes dans l'ordre.

b) Indiquer les lignes dont l'échange **passe par le navigateur**, et celles où
GestAsso et Keycloak se parlent **directement**.

c) À quelle ligne le secret de GestAsso est-il utilisé ? Pourquoi le navigateur
ne doit-il jamais le voir ?

### Question B3 – Lire un jeton

On a décodé le contenu d'un jeton obtenu par GestAsso :

```
1.   {
2.     "exp": 1796134780,
3.     "iat": 1796134480,
4.     "iss": "http://keycloak.localhost:8080/realms/asso",
5.     "aud": "gestasso",
6.     "sub": "5cb4532d-2546-4bd4-93fb-f2f8dcd102b5",
7.     "typ": "ID",
8.     "preferred_username": "alice",
9.     "email": "alice@asso.example"
10.  }
```

a) S'agit-il d'un jeton d'identité ou d'un jeton d'accès ? Quelle ligne le dit ?

b) Pendant combien de temps ce jeton est-il valable ? Détailler le calcul.

c) Que désigne la ligne 4 ? GestAsso doit-elle accepter un jeton dont cette ligne
nommerait un autre realm ?

d) Une personne qui intercepte ce jeton peut-elle le **lire** ? Peut-elle le
**modifier** sans que cela se remarque ? Justifier.

### Question B4 – Critiquer une configuration

Un collègue a configuré une application Grafana, lancée dans un conteneur Docker,
pour qu'elle délègue sa connexion au realm `asso`. Ce fichier est versionné dans
le dépôt Git du projet. La connexion ne fonctionne pas.

```
1.   [auth.generic_oauth]
2.   enabled = true
3.   name = Keycloak
4.   client_id = grafana
5.   client_secret = Qz8fT2vLm0aXw7
6.   scopes = profile email
7.   auth_url = http://keycloak.localhost:8080/realms/asso/protocol/openid-connect/auth
8.   token_url = http://localhost:8080/realms/asso/protocol/openid-connect/token
9.   api_url = http://keycloak.localhost:8080/realms/master/protocol/openid-connect/userinfo
```

Relever **quatre** défauts. Pour chacun : le numéro de ligne, la conséquence, la
correction.

### Question B5 – Connexion unique et sécurité

a) Définir en une phrase la **connexion unique** (*Single Sign-On*).

b) Sur un poste partagé, un adhérent clique sur « Se déconnecter » dans
*GestAsso*, puis s'en va. Quel risque subsiste ? Pourquoi ?

c) Le code d'autorisation apparaît dans la barre d'adresse du navigateur. Citer
**deux** protections qui le rendent peu exploitable par quelqu'un qui le
recopierait.

d) Où doit-on placer le secret d'un client, et pourquoi jamais dans un fichier
versionné ?
