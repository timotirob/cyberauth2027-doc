# Séance 2 — Exercice d'évaluation

À distribuer en début de séance 2 (30 minutes, 20 points). Porte sur la séance 1 :
délégation d'authentification, parcours *authorization code*, jetons.

## EXERCICE A — ÉVALUATION (30 minutes, 20 points)

> **Conditions.** Aucun document, aucune machine. Lorsqu'une question porte sur
> un extrait numéroté, citez les **numéros de lignes**.

**Contexte.** Une médiathèque municipale utilise une application web, *BiblioNet*,
pour gérer les prêts. La mairie ne veut plus que chaque application stocke ses
propres mots de passe : la connexion de *BiblioNet* est déléguée à un serveur
Keycloak, dans un realm nommé `mediatheque`.

### Question A1 – Vocabulaire (4 points)

a) Expliquer la différence entre **authentification** et **autorisation**, en
donnant un exemple de chacune pour *BiblioNet*. **(1,5 pt)**

b) Dans ce contexte, qui est le **client** au sens d'OAuth 2.0 ? Qui est le
**fournisseur d'identité** ? **(1 pt)**

c) À la fin d'une connexion réussie, Keycloak remet un **jeton d'identité** et un
**jeton d'accès**. À qui chacun est-il destiné, et à quoi sert-il ? **(1,5 pt)**

### Question A2 – Le parcours « authorization code » (5 points)

Voici, dans le désordre, les étapes de la connexion d'un bibliothécaire :

```
1.  BiblioNet présente le code et son secret à Keycloak.
2.  Le bibliothécaire saisit son mot de passe sur la page de Keycloak.
3.  Le bibliothécaire demande à entrer dans BiblioNet.
4.  Keycloak remet les jetons à BiblioNet.
5.  Keycloak renvoie le navigateur vers BiblioNet, avec un code.
6.  BiblioNet redirige le navigateur vers Keycloak.
```

a) Remettre ces lignes dans l'ordre. **(1,5 pt)**

b) Pour les lignes 1 et 2, dire **entre qui** se fait l'échange. Laquelle des deux
passe par le navigateur ? **(1 pt)**

c) Pourquoi fait-on transiter par le navigateur un **code**, et non directement
les jetons ? **(1 pt)**

d) À la ligne 1, Keycloak répond :
`{"error":"invalid_grant","error_description":"Code not valid"}`.
Donner **deux** causes possibles. **(1,5 pt)**

### Question A3 – Lire un jeton (4 points)

On a décodé le contenu d'un jeton obtenu par *BiblioNet* :

```
1.   {
2.     "exp": 1799001500,
3.     "iat": 1799001200,
4.     "iss": "http://keycloak.localhost:8080/realms/mediatheque",
5.     "aud": "account",
6.     "sub": "9d2c1e70-5b1f-4a0e-8f3e-2a6b7c4d1e99",
7.     "typ": "Bearer",
8.     "realm_access": { "roles": ["bibliothecaire"] },
9.     "preferred_username": "c.moreau"
10.  }
```

a) S'agit-il d'un jeton d'identité ou d'un jeton d'accès ? Citer **deux** lignes
qui le montrent. **(1,5 pt)**

b) Combien de temps ce jeton est-il valable ? Détailler le calcul. **(1 pt)**

c) Un utilisateur malveillant voudrait remplacer `bibliothecaire` par
`administrateur` à la ligne 8. Peut-il **lire** ce jeton ? Peut-il le
**modifier** avec succès ? Justifier. **(1,5 pt)**

### Question A4 – Critiquer une configuration (5 points)

*BiblioNet* s'appuie sur Grafana pour ses tableaux de bord. Grafana tourne dans
un conteneur Docker ; les utilisateurs y accèdent depuis leur navigateur. Ce
fichier, **versionné dans le dépôt Git** du projet, doit déléguer la connexion
de Grafana au realm `mediatheque`. La connexion échoue.

```
1.   [auth.generic_oauth]
2.   enabled = true
3.   name = Keycloak
4.   client_id = grafana
5.   client_secret = 7Hq2ZxP0mVb4LsT9
6.   scopes = openid profile email
7.   auth_url = http://keycloak:8080/realms/mediatheque/protocol/openid-connect/auth
8.   token_url = http://keycloak.localhost:8080/realms/mediatheque/protocol/openid-connect/auth
9.   api_url = http://keycloak.localhost:8080/realms/mediatheque/protocol/openid-connect/userinfo
```

Dans le réseau Docker, le conteneur Keycloak répond aux noms `keycloak` et
`keycloak.localhost`. Sur le poste de l'utilisateur, seul `keycloak.localhost`
désigne Keycloak.

a) Relever **trois** défauts. Pour chacun : le numéro de ligne, la conséquence, la
correction. **(3 pts)**

b) Le défaut de la ligne 5 est corrigé dans le fichier. Quel **second geste**
reste indispensable, et pourquoi ? **(1 pt)**

c) Que demande le mot `openid` de la ligne 6 ? Que manquerait-il dans la réponse
de Keycloak s'il était absent ? **(1 pt)**

### Question A5 – Connexion unique (2 points)

a) Un bibliothécaire se connecte à *BiblioNet*, puis ouvre Grafana : il y entre
sans ressaisir son mot de passe. Expliquer pourquoi. **(1 pt)**

b) Keycloak conserve les mots de passe sous forme d'empreintes Argon2id. Déléguer
l'authentification dispense-t-il de hacher les mots de passe ? Qu'est-ce qui
change réellement pour *BiblioNet* ? **(1 pt)**
