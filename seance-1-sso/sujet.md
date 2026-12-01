# Séance 1 — Fondamentaux et connexion unique (SSO)

**Contexte.** Jusqu'ici, chacune de vos applications gérait elle-même ses comptes :
une table d'utilisateurs, des mots de passe hachés en Argon2id, un formulaire de
connexion. C'est correct pour une application. Mais une entreprise en a des
dizaines : autant de bases de mots de passe à protéger, autant de formulaires à
sécuriser, autant de mots de passe que l'utilisateur finit par réutiliser.

La réponse moderne est la **délégation** : les applications ne gèrent plus les
mots de passe. Elles envoient l'utilisateur se connecter auprès d'un service
spécialisé, le **fournisseur d'identité**, et lui font confiance. Aujourd'hui,
vous montez ce service (Keycloak), puis vous y branchez une application réelle
(Grafana).

**Objectif cyber (DICP).** Renforcer la **Confidentialité** : le mot de passe
n'est saisi qu'à un seul endroit, et l'application ne le voit jamais. Cette
progression prolonge la faille *A07 – Défaillances d'identification et
d'authentification* de l'OWASP, déjà travaillée avec le hachage des mots de passe.

**Objectif épreuve.** Savoir lire et critiquer une configuration d'authentification
déléguée et un échange de jetons : repérer qui parle à qui, ce qui transite, ce
qui doit rester secret.

**Livrable de la séance.** Un fichier `compte-rendu.md`, dans le dossier du TP,
contenant vos réponses aux questions numérotées (Q1, Q2…) et, en dernière ligne,
la sortie du script `verifier-seance-1.sh`.

> La console de Keycloak est en anglais. Les libellés sont cités tels qu'ils
> apparaissent à l'écran.

---

## Partie 1 — Authentifier, autoriser, déléguer (25 min)

### Deux mots à ne plus confondre

| | Question posée | Exemple |
|---|---|---|
| **Authentification** | *Qui es-tu ?* | alice prouve qu'elle est alice (mot de passe) |
| **Autorisation** | *Qu'as-tu le droit de faire ?* | alice peut lire les tableaux de bord, pas les supprimer |

### Les acteurs

| Terme | Rôle | Dans ce TP |
|---|---|---|
| **Fournisseur d'identité** | connaît les comptes et connecte les utilisateurs | Keycloak |
| **Client** | application qui délègue sa connexion au fournisseur d'identité | Grafana |
| **Realm** | un espace isolé dans Keycloak : ses comptes, ses clients, ses règles | `sio2` |
| **Jeton** | document signé par le fournisseur d'identité, remis au client | JWT |

Attention au faux ami : dans ce vocabulaire, le **client** n'est pas le
navigateur ni l'utilisateur. C'est l'**application** qui demande une connexion.

### Deux protocoles, deux jetons

- **OAuth 2.0** traite l'**autorisation** : permettre à une application d'agir au
  nom d'un utilisateur, sans connaître son mot de passe. Il produit un **jeton
  d'accès** (*access token*), destiné à être présenté à une API.
- **OpenID Connect** (OIDC) ajoute l'**authentification** par-dessus OAuth 2.0. Il
  produit en plus un **jeton d'identité** (*ID token*), destiné au client, qui
  dit *qui* vient de se connecter.

### Le parcours « authorization code »

C'est le parcours que vous allez jouer à la main, puis observer.

```
 Navigateur                 Client (Grafana)              Keycloak
     |  1. je veux entrer        |                            |
     |-------------------------->|                            |
     |  2. va te connecter là-bas (redirection)               |
     |<--------------------------|                            |
     |  3. formulaire de connexion, mot de passe              |
     |------------------------------------------------------->|
     |  4. retourne chez le client, avec ce CODE              |
     |<-------------------------------------------------------|
     |  5. voici le code         |                            |
     |-------------------------->|                            |
     |                           |  6. code + mon SECRET      |
     |                           |--------------------------->|
     |                           |  7. voici les JETONS       |
     |                           |<---------------------------|
     |  8. bienvenue alice       |                            |
     |<--------------------------|                            |
```

Retenez deux choses avant de pratiquer :

- le **mot de passe** ne voyage qu'entre le navigateur et Keycloak (étape 3) ;
- les **jetons** ne voyagent qu'entre le client et Keycloak (étapes 6 et 7).

---

## Partie 2 — Lancer l'environnement (20 min)

1. Récupérez le dossier du TP **sur le Bureau local**. Votre dossier personnel est
   sur le disque réseau `P:` : Docker y fonctionne mal, n'y travaillez pas.

2. Ouvrez **Git Bash** dans le dossier du TP, puis préparez votre fichier de
   secrets :

   ```bash
   cp environnement/.env.example environnement/.env
   ```

   Ouvrez `environnement/.env` et choisissez **maintenant** `KC_ADMIN_PASSWORD` et
   `GRAFANA_ADMIN_PASSWORD`. Laissez les autres lignes telles quelles pour
   l'instant.

   > Le compte administrateur de Keycloak est créé au tout premier démarrage.
   > Fixez son mot de passe avant de lancer la pile.

3. Vérifiez votre poste, puis mettez l'environnement en place :

   ```bash
   bash outils/verifier-poste.sh
   bash outils/charger-depart.sh depart-seance-1
   ```

   La seconde commande demande confirmation (répondez `oui`), prépare la
   configuration de départ et démarre la pile. Le premier lancement télécharge
   les images et prend une à deux minutes.

4. Ouvrez dans Chrome :

   | Adresse | Service |
   |---|---|
   | http://keycloak.localhost:8080 | Keycloak |
   | http://localhost:3000 | Grafana |

   Connectez-vous à Keycloak avec le compte `admin` et le mot de passe choisi.
   Le bandeau jaune « *You are logged in as a temporary admin user* » est normal
   en TP.

**Q1.** Ouvrez `environnement/compose.yaml` et lisez les commentaires du service
`keycloak`. Pourquoi Keycloak s'appelle-t-il `keycloak.localhost` et non
simplement `localhost` ? Que désigne `localhost` *à l'intérieur* du conteneur
Grafana ?

**Q2.** Dans `compose.yaml`, les images portent un numéro de version précis au
lieu de `latest`. Donnez une raison.

---

## Partie 3 — Un realm et des comptes (25 min)

### Créer le realm

1. Dans le menu de gauche : **Manage realms**, puis **Create realm**.
2. **Realm name** : `sio2`. Laissez **Enabled** activé. **Create**.

En haut à gauche, `sio2` porte maintenant la mention *Current realm* : tout ce
que vous ferez concerne ce realm, plus `master`.

### Créer deux utilisateurs

1. Menu **Users**, puis **Create new user**.
2. Activez **Email verified**, puis remplissez :

   | Champ | Valeur |
   |---|---|
   | Username | `alice` |
   | Email | `alice@sio2.example` |
   | First name | `Alice` |
   | Last name | `Martin` |

3. **Create**. Vous arrivez sur la fiche d'alice.
4. Onglet **Credentials**, bouton **Set password**. Saisissez un mot de passe,
   passez **Temporary** sur *Off*, puis **Save** et **Save password**.
5. Recommencez pour `bob` (`bob@sio2.example`, Bob Durand). La liste n'étant plus
   vide, le bouton s'appelle maintenant **Add user**.
6. Reportez ces deux mots de passe dans `environnement/.env`, lignes `MDP_ALICE`
   et `MDP_BOB` : le script de vérification s'en servira.

> **Remplissez tous les champs.** Un compte sans e-mail, prénom ou nom n'est pas
> connecté directement : à sa première connexion, Keycloak l'arrête sur une page
> « *Update Account Information* » pour compléter son profil.

**Q3.** Sur la fiche d'alice, onglet **Credentials**, cliquez sur **Show data**.
Quel algorithme protège son mot de passe ? Où avez-vous déjà rencontré cet
algorithme, et pourquoi le mot de passe lui-même n'apparaît-il nulle part ?

**Q4.** Le menu **Clients** liste déjà six clients que vous n'avez pas créés,
dont `security-admin-console`. À quelle application, que vous utilisez en ce
moment même, correspond ce client ?

---

## Partie 4 — Jouer le parcours à la main (45 min)

Avant de laisser Grafana faire, vous allez tenir **vous-même** le rôle du client,
avec un client de laboratoire.

### Créer le client `labo`

Menu **Clients**, **Create client**. L'assistant comporte trois écrans.

| Écran | Réglage |
|---|---|
| General settings | **Client ID** : `labo` — puis **Next** |
| Capability config | **Client authentication** : *On* ; laissez **Standard flow** coché — puis **Next** |
| Login settings | **Valid redirect URIs** : `http://localhost:9999/retour` — puis **Save** |

Onglet **Credentials** du client : copiez le **Client Secret** avec le bouton
*Copy to clipboard* (il fait 86 caractères, ne le recopiez pas à la main) et
collez-le dans `environnement/.env`, ligne `LABO_CLIENT_SECRET`.

**Q5.** *Client authentication* sur *On* fait de `labo` un client
**confidentiel** : il possède un secret. À quelle étape du parcours (schéma de la
partie 1) ce secret sert-il ? Qui le connaît, qui ne doit jamais le voir ?

### Étape A — la demande d'autorisation (étapes 2 à 4 du schéma)

Collez cette adresse dans Chrome, en une seule ligne :

```
http://keycloak.localhost:8080/realms/sio2/protocol/openid-connect/auth?client_id=labo&response_type=code&scope=openid&redirect_uri=http://localhost:9999/retour&state=etat-de-test
```

Connectez-vous avec **alice**. Chrome affiche alors une page d'erreur
(`ERR_CONNECTION_REFUSED`) : c'est voulu. Rien n'écoute sur le port 9999, donc la
redirection échoue, mais **l'adresse reste affichée** — et c'est elle qui nous
intéresse.

**Q6.** Recopiez l'adresse obtenue et identifiez ses paramètres. Lequel est le
code ? Retrouvez-vous la valeur de `state` que vous aviez envoyée ? Que désigne
`iss` ?

**Q7.** Dans l'adresse que vous avez collée, à quoi servent `client_id`,
`response_type=code`, `scope=openid`, `redirect_uri` et `state` ?

### Étape B — échanger le code contre des jetons (étapes 6 et 7)

Le code ne vit qu'**une minute** et ne sert qu'**une fois**. Préparez donc la
commande avant de refaire l'étape A.

Dans Git Bash, depuis le dossier `environnement` :

```bash
source .env
CODE="collez-ici-le-code"

curl -s -X POST http://keycloak.localhost:8080/realms/sio2/protocol/openid-connect/token \
  -d grant_type=authorization_code \
  -d code="$CODE" \
  -d redirect_uri=http://localhost:9999/retour \
  -d client_id=labo \
  -d client_secret="$LABO_CLIENT_SECRET" > jetons.json

cat jetons.json
```

Refaites l'étape A, copiez la valeur du paramètre `code`, collez-la dans la ligne
`CODE=`, et lancez la commande dans la minute.

**Q8.** Quels champs contient `jetons.json` ? Lesquels sont des jetons ? Combien
de secondes le jeton d'accès est-il valable ?

### Étape C — provoquer les erreurs

Remplissez ce tableau en provoquant chaque situation (refaites l'étape A quand il
vous faut un code neuf).

| Situation | `error` | `error_description` |
|---|---|---|
| Relancer la commande avec un code déjà utilisé | | |
| Attendre plus d'une minute avant d'échanger le code | | |
| Donner un mauvais `client_secret` | | |
| Donner une autre `redirect_uri` que celle de l'étape A | | |

**Q9.** Un attaquant qui lit par-dessus votre épaule recopie l'adresse de
l'étape A, code compris. D'après votre tableau, citez **deux** obstacles qui
l'empêchent d'en tirer des jetons.

### Étape D — lire les jetons

Un JWT est fait de trois parties séparées par des points :
`en-tête.contenu.signature`. Les deux premières sont du JSON encodé en
**base64url**. Décodez l'en-tête à la main :

```bash
grep -oE '"id_token":"[^"]+"' jetons.json | cut -d'"' -f4 | cut -d. -f1 | base64 -d
```

Le JSON s'affiche, suivi de « *base64: invalid input* » : base64url omet les
caractères `=` de fin que `base64` attend. Le script fourni les rétablit et
présente le résultat :

```bash
bash ../outils/decoder-jwt.sh jetons.json id_token
bash ../outils/decoder-jwt.sh jetons.json access_token
```

**Q10.** Dans l'en-tête : quel algorithme signe le jeton ? À quoi peut servir
`kid` ?

**Q11.** Comparez les deux jetons. Que vaut `aud` dans chacun ? Lequel contient
les rôles (`realm_access`) ? Reliez vos réponses à la définition des deux jetons
(partie 1).

**Q12.** Calculez `exp − iat`. Pourquoi un jeton d'accès a-t-il une vie si
courte ?

**Q13.** Vous venez de lire le contenu d'un jeton sans connaître aucun secret.
Un jeton est-il **chiffré** ? Que garantit alors la troisième partie, la
signature ?

**Q14.** Pendant tout ce parcours, le navigateur a-t-il vu passer un jeton ?
Pourquoi le code transite-t-il par le navigateur, et pas les jetons ?

---

## Partie 5 — Grafana délègue sa connexion (40 min)

Ce que vous venez de faire à la main, Grafana sait le faire seul. Il faut lui
donner un client, un secret et les adresses de Keycloak.

### Créer le client `grafana`

Même assistant que pour `labo` :

| Écran | Réglage |
|---|---|
| General settings | **Client ID** : `grafana` |
| Capability config | **Client authentication** : *On* ; **Standard flow** coché |
| Login settings | **Root URL** : `http://localhost:3000` |
| | **Valid redirect URIs** : `http://localhost:3000/login/generic_oauth` |
| | **Web origins** : `http://localhost:3000` |

Copiez son **Client Secret** dans `environnement/.env`, ligne
`GRAFANA_CLIENT_SECRET`.

### Trouver les adresses de Keycloak

Keycloak publie lui-même la liste de ses adresses, dans un **document de
découverte** :

http://keycloak.localhost:8080/realms/sio2/.well-known/openid-configuration

**Q15.** Relevez dans ce document les valeurs de `authorization_endpoint`,
`token_endpoint` et `userinfo_endpoint`. Vous avez déjà utilisé deux de ces
adresses : à quelles étapes de la partie 4 ?

### Configurer Grafana

Ouvrez `environnement/grafana/grafana.ini`. À l'endroit indiqué, écrivez la
section suivante en complétant les trois adresses :

```ini
[auth.generic_oauth]
enabled = true
name = Keycloak
allow_sign_up = true

client_id = grafana
client_secret = $__env{GRAFANA_CLIENT_SECRET}

scopes = openid profile email

auth_url = ...
token_url = ...
api_url = ...

login_attribute_path = preferred_username
name_attribute_path = name
email_attribute_path = email
```

`auth_url` reçoit l'`authorization_endpoint`, `token_url` le `token_endpoint`,
`api_url` le `userinfo_endpoint`.

Appliquez, depuis le dossier `environnement` :

```bash
docker compose up -d
```

Les deux conteneurs sont recréés (vos données Keycloak sont conservées).
Patientez une vingtaine de secondes, puis ouvrez http://localhost:3000 : un
bouton **Sign in with Keycloak** est apparu. Connectez-vous avec alice.

En cas d'échec, lisez le journal de Grafana : `docker logs kc_grafana`.

**Q16.** `client_secret = $__env{GRAFANA_CLIENT_SECRET}` : où se trouve
réellement le secret ? Pourquoi ne pas l'écrire directement dans `grafana.ini` ?

**Q17.** Dans Grafana, ouvrez votre profil (icône en haut à droite). D'où
viennent le nom et l'e-mail affichés ? Grafana a-t-il, à un moment quelconque,
connu le mot de passe d'alice ?

### Vérifier

Depuis le dossier du TP :

```bash
bash outils/verifier-seance-1.sh
```

Le bilan attendu est **10 OK, 0 échec**.

---

## Partie 6 — Observer : redirections et connexion unique (25 min)

### Les redirections

1. Dans Grafana, déconnectez-vous (*Sign out*).
2. Ouvrez les outils de développement de Chrome (`F12`), onglet **Network**
   (*Réseau*), et cochez **Preserve log** (*Conserver le journal*).
3. Cliquez sur **Sign in with Keycloak**.

**Q18.** Retrouvez dans la liste les requêtes `generic_oauth` et relevez, pour
chacune, son code HTTP et l'adresse vers laquelle elle redirige. Replacez-les
sur le schéma de la partie 1.

### La connexion unique

**Q19.** Vous êtes connecté à Grafana. Dans un nouvel onglet, recollez l'adresse
de l'étape A (client `labo`). Keycloak vous redemande-t-il votre mot de passe ?
Expliquez.

Dans la console Keycloak, menu **Sessions** : repérez la ligne d'alice et lisez
sa colonne **Clients**.

**Q20.** Combien de sessions pour ce navigateur, et combien de clients
rattachés ? C'est la définition même de la connexion unique (*Single Sign-On*) :
reformulez-la avec vos mots.

### La déconnexion

1. Déconnectez-vous de Grafana, puis cliquez de nouveau sur **Sign in with
   Keycloak**.

**Q21.** Avez-vous ressaisi votre mot de passe ? Qu'a réellement fermé le
*Sign out* de Grafana, et qu'a-t-il laissé ouvert ?

2. Dans Keycloak, menu **Sessions**, bouton **Action**, **Sign out all active
   sessions**, puis **Confirm**. Déconnectez-vous de Grafana et reconnectez-vous.

**Q22.** Que constatez-vous cette fois ? Quel risque concret la situation de Q21
représente-t-elle sur un poste partagé ?

### Le compte de secours

**Q23.** Sur la page de connexion de Grafana, le formulaire classique existe
toujours : le compte `admin` et le mot de passe `GRAFANA_ADMIN_PASSWORD` de votre
`.env` fonctionnent. Donnez un argument pour garder ce compte local, et un
argument pour le supprimer.

---

## Ce qu'il faut retenir

- **Authentifier** répond à *qui es-tu ?*, **autoriser** à *qu'as-tu le droit de
  faire ?*
- Déléguer la connexion, c'est confier les mots de passe à un seul service, le
  **fournisseur d'identité**. L'application (le **client**) ne les voit jamais.
- **OAuth 2.0** produit un **jeton d'accès** (pour une API) ; **OpenID Connect**
  y ajoute un **jeton d'identité** (pour le client).
- Dans le parcours *authorization code*, le navigateur ne transporte qu'un
  **code** : éphémère (une minute), à usage unique, inutilisable sans le
  **secret** du client. Les jetons s'échangent de serveur à serveur.
- Un JWT est **signé, pas chiffré** : tout le monde peut le lire, personne ne
  peut le modifier sans que cela se voie.
- La **connexion unique** tient à une session ouverte chez le fournisseur
  d'identité. Se déconnecter d'une application ne ferme pas cette session.
- Un secret ne s'écrit jamais dans un fichier versionné : il vit dans `.env`.

## Pour la prochaine séance

L'évaluation de début de séance 2 (30 minutes, sans document ni machine) porte
sur cette séance. Vous devez savoir :

- distinguer authentification et autorisation, jeton d'identité et jeton d'accès ;
- remettre dans l'ordre les étapes du parcours *authorization code* et dire, pour
  chacune, qui parle à qui et ce qui transite ;
- lire le contenu d'un JWT décodé (`iss`, `aud`, `sub`, `exp`, `iat`) ;
- critiquer une configuration, numéros de lignes à l'appui ;
- expliquer ce que la connexion unique apporte, et le risque qu'elle crée.

La fiche de préparation distribuée en fin de séance vous y entraîne.
