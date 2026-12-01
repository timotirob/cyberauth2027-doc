# Séance 2 — Authentification forte

**Contexte.** La séance 1 a concentré tous les mots de passe en un seul endroit,
Keycloak. C'est un progrès — et une cible : qui trouve le mot de passe d'alice
entre désormais dans **toutes** les applications reliées. Un mot de passe seul ne
suffit plus. Aujourd'hui, vous durcissez la connexion par étapes : de meilleurs
mots de passe, un verrouillage après échecs, un second facteur que vous
programmerez vous-même, puis une connexion sans mot de passe du tout.

**Objectif cyber (DICP).** **Confidentialité** des comptes, mais aussi
**Disponibilité** : un compte trop bien protégé peut devenir inaccessible à son
propriétaire. Toute la séance est un arbitrage entre ces deux critères. Référence
OWASP : *A07 – Défaillances d'identification et d'authentification*.

**Objectif épreuve.** Justifier un choix de sécurité chiffres à l'appui, lire et
corriger un code de calcul, comparer des mécanismes d'authentification.

**Livrable de la séance.** Le fichier `compte-rendu.md` complété (questions Q1 à
Q22), votre générateur `totp.py` ou `totp.php`, et la sortie de
`verifier-seance-2.sh`.

**Point de départ.** Votre environnement de la séance 1. S'il n'est pas terminé
ou si votre poste a changé :

```bash
bash outils/charger-depart.sh depart-seance-2
```

> **Deux sessions à ne pas mélanger.** Vous serez tour à tour administrateur
> (console de Keycloak) et utilisateur (alice, bob). Pour fermer la session d'un
> utilisateur, ouvrez
> http://keycloak.localhost:8080/realms/sio2/protocol/openid-connect/logout
> et cliquez sur **Logout**. Une fenêtre de navigation privée (`Ctrl+Maj+N`) pour
> jouer l'utilisateur évite aussi les confusions.

---

## Les trois familles de facteurs

| Facteur | « Ce que… » | Exemples |
|---|---|---|
| **Connaissance** | … je sais | mot de passe, code PIN |
| **Possession** | … j'ai | téléphone, clé de sécurité |
| **Inhérence** | … je suis | empreinte digitale, visage |

Une authentification est **forte** quand elle combine au moins **deux familles
différentes**. Deux mots de passe ne font pas une authentification forte : ce
sont deux fois la même famille.

---

## Partie 1 — Mots de passe : politique et verrouillage (30 min)

### Une politique de mots de passe

Console Keycloak, realm `sio2` : menu **Authentication**, onglet **Policies**,
sous-onglet **Password policy**.

1. **Add policy**, choisissez **Minimum Length** et saisissez `14`.
2. **Add policy**, choisissez **Not Username**.
3. **Save**.

Essayez-la : menu **Users**, fiche de `bob`, onglet **Credentials**, **Reset
password**. Proposez le mot de passe `court`.

**Q1.** Quel message obtenez-vous ? La politique a-t-elle rendu invalide le mot
de passe actuel d'alice (vérifiez en vous connectant) ? Qu'en concluez-vous sur
le moment où une politique s'applique ?

**Q2.** La liste **Add policy** propose aussi *Uppercase Characters*, *Digits*,
*Special Characters*. On a préféré une longueur de 14. Donnez un argument en
faveur de la longueur plutôt que de la complexité.

### Combien d'échecs avant de verrouiller ?

Un attaquant peut essayer des mots de passe en boucle. La parade : verrouiller le
compte après quelques échecs. Mais après combien ? Un seuil est toujours un
compromis entre deux erreurs.

| | Ce qui se passe | Critère touché |
|---|---|---|
| **Risque de première espèce** | on **bloque à tort** un utilisateur légitime qui s'est trompé | Disponibilité |
| **Risque de deuxième espèce** | on **laisse passer** un attaquant qui a deviné avant d'être bloqué | Confidentialité |

Modèle simplifié, pour un seuil de *k* échecs :

- un utilisateur légitime se trompe **1 fois sur 10** à chaque saisie (*p* = 0,1).
  Il est bloqué à tort s'il se trompe *k* fois de suite : probabilité *pᵏ* ;
- un attaquant qui essaie les mots de passe les plus courants tombe juste
  **1 fois sur 200** à chaque essai (*q* = 0,005). Avec *k* essais permis, il a
  environ *k × q* chances de réussir.

**Q3.** Complétez ce tableau.

| Seuil *k* | 1re espèce : 0,1ᵏ | 2e espèce : *k* × 0,005 | Somme |
|---|---|---|---|
| 1 | | | |
| 2 | | | |
| 3 | | | |
| 4 | | | |
| 5 | | | |

**Q4.** Quel seuil minimise la somme ? Existe-t-il un seuil pour lequel les deux
risques sont nuls ? Dans quel sens faudrait-il déplacer le seuil si une erreur de
deuxième espèce coûtait dix fois plus cher qu'une erreur de première espèce ?

### Régler et éprouver le verrouillage

Menu **Realm settings**, onglet **Security defenses**, sous-onglet **Brute force
detection**.

1. **Brute Force Mode** : choisissez **Lockout temporarily**.
2. **Max login failures** : le seuil que vous avez retenu en Q4.
3. Laissez **Wait increment** à 1 minute. **Save**.

Sur la page de connexion de Grafana, cliquez sur **Sign in with Keycloak** et
trompez-vous volontairement de mot de passe pour **bob**, autant de fois que le
seuil. Saisissez ensuite son **bon** mot de passe.

**Q5.** Que répond Keycloak au bon mot de passe ? Le message dit-il que le compte
est verrouillé ? Pourquoi ce choix ?

Dans la console, menu **Users** : regardez la ligne de bob. Attendez une minute,
puis reconnectez-vous avec le bon mot de passe.

**Q6.** Le mode **Lockout permanently** existait aussi. Un attaquant qui ne
cherche pas à entrer, mais à **nuire**, peut-il tirer parti d'un verrouillage ?
Quel critère DICP attaque-t-il alors ?

---

## Partie 2 — Un second facteur : le code à usage unique (30 min)

### Enrôler le téléphone d'alice

Il vous faut une application d'authentification sur votre téléphone : Google
Authenticator, FreeOTP ou Microsoft Authenticator.

1. Fermez toute session utilisateur, puis ouvrez la console de **compte** (celle
   de l'utilisateur, pas de l'administrateur) :
   http://keycloak.localhost:8080/realms/sio2/account — connectez-vous avec alice.
2. Menu **Account security**, **Signing in**. Sous *Two-factor authentication* :
   **Set up Authenticator application**.
3. Scannez le QR code avec votre téléphone.
4. Cliquez sur **Unable to scan?** : la page affiche alors une **clé**, par
   groupes de quatre caractères, et ses paramètres (*Algorithm: SHA1, Digits: 6,
   Interval: 30*). **Notez cette clé dans votre compte rendu** : vous en aurez
   besoin en partie 3.
5. Saisissez le code affiché par le téléphone dans **One-time code**, donnez un
   nom dans **Device Name**, puis **Submit**.

> Pas de téléphone ? Notez la clé et passez à la partie 3 : votre propre
> générateur calculera le code attendu ici. Revenez ensuite terminer cette étape.

**Q7.** La clé affichée et le QR code contiennent la même information. Que peut
faire une personne qui photographie votre écran à ce moment précis ?

### Se connecter avec deux facteurs

Fermez la session d'alice, puis connectez-vous à Grafana avec **Sign in with
Keycloak**.

**Q8.** Qu'est-ce qui a changé dans la connexion ? Saisissez volontairement
`000000` : quel message obtenez-vous ? Quelles familles de facteurs alice
combine-t-elle maintenant ?

**Q9.** bob se connecte-t-il toujours avec son seul mot de passe ? Dans le menu
**Authentication**, onglet **Flows**, ouvrez le flux **browser** et lisez le
sous-flux *Browser - Conditional 2FA* : quelle condition explique cette
différence entre alice et bob ?

### Les codes de secours

Si alice perd son téléphone, elle perd son second facteur. Les codes de secours
sont la roue de secours.

1. Console d'administration : **Authentication**, **Flows**, flux **browser**.
   Sur la ligne **Recovery Authentication Code Form**, passez l'exigence de
   *Disabled* à **Alternative**.
2. Console de compte d'alice, **Signing in** : une nouvelle rubrique est apparue.
   **Set up Recovery authentication codes**.
3. Recopiez deux ou trois codes, cochez *I have saved these codes somewhere
   safe*, puis **Complete setup**.
4. Fermez la session, reconnectez-vous. À la demande du code, cliquez sur **Try
   Another Way**, puis **Recovery Authentication Code**.

**Q10.** Keycloak demande-t-il un code quelconque de la liste ? Que se passe-t-il
si vous présentez deux fois le même ? Où un utilisateur devrait-il ranger ces
codes — et où surtout pas ?

---

## Partie 3 — Écrire son générateur TOTP (50 min)

Votre téléphone n'est pas relié à Keycloak. Pourtant, il affiche le bon code.
C'est qu'ils font, chacun de leur côté, **le même calcul** à partir de deux
ingrédients : le **secret** partagé à l'enrôlement, et l'**heure**. Ce calcul est
public (RFC 6238). Vous allez l'écrire.

### L'algorithme

```
   heure (secondes depuis 1970)
        │   ÷ 30, division entière
        ▼
   compteur ──────────────┐
                          ▼
   secret ──────────►  HMAC-SHA1  ──►  20 octets
                                          │  troncature dynamique
                                          ▼
                                    4 octets ─► entier sur 31 bits
                                                   │  modulo 1 000 000
                                                   ▼
                                               code à 6 chiffres
```

1. **Compteur.** Le numéro de la tranche de 30 secondes en cours, écrit sur
   8 octets.
2. **HMAC-SHA1.** Une empreinte du compteur, calculée avec le secret : 20 octets.
3. **Troncature dynamique.** Les 4 derniers bits du dernier octet donnent une
   position entre 0 et 15 ; on prélève 4 octets à cette position.
4. **Entier.** Ces 4 octets forment un nombre ; on efface son bit de signe.
5. **Code.** On garde les 6 derniers chiffres, complétés par des zéros à gauche.

Les étapes 2 à 5 forment **HOTP** (RFC 4226). **TOTP** est simplement HOTP dont
le compteur est l'heure.

### À vous

Choisissez votre langage. Le squelette est dans
`seance-2-auth-forte/totp/python/totp.py` ou `seance-2-auth-forte/totp/php/totp.php`.
Deux fonctions sont à écrire : `hotp()` et `totp()`. Le décodage du secret et les
tests sont fournis.

Le programme s'exécute dans un conteneur, sans rien installer. Depuis le dossier
`environnement` :

```bash
docker compose run --rm python python totp.py --test
docker compose run --rm php php totp.php --test
```

Le test rejoue les six exemples officiels de la RFC 6238. **Tant qu'il n'affiche
pas six OK, votre calcul est faux.**

### L'épreuve du réel

Lancez votre générateur avec la clé notée en partie 2 (entre guillemets, espaces
compris) :

```bash
docker compose run --rm python python totp.py "ABCD EFGH IJKL MNOP QRST UVWX YZ23 4567"
```

**Q11.** Comparez avec votre téléphone pendant deux minutes. Les codes
coïncident-ils ? Changent-ils au même instant ?

**Q12.** Votre programme n'a jamais contacté Keycloak ni le téléphone. Qu'est-ce
qui suffit pour produire les bons codes ? Qu'en déduisez-vous sur la protection
que mérite la clé ?

**Q13.** Keycloak hache les mots de passe (Argon2id), ce qui les rend
irrécupérables. Peut-il faire de même avec la clé TOTP ? Pourquoi ?

**Q14.** Dans **Authentication**, **Policies**, **OTP Policy**, le réglage *Look
around window* vaut 1. Connectez-vous en donnant le code de la tranche
**précédente** (attendez que le code change, puis saisissez l'ancien). Est-il
accepté ? À quel problème pratique ce réglage répond-il ?

**Q15.** Sur la même page, *Reusable token* est sur *Off*. Contre quelle attaque
cette précaution protège-t-elle ?

> **Pour la suite de l'année.** Ce calcul ne demande qu'une horloge et un
> HMAC-SHA1 : il tient dans un microcontrôleur. C'est le cœur de la clé
> d'authentification que vous programmerez sur Raspberry Pi Pico 2.

---

## Partie 4 — Se passer du mot de passe : les passkeys (30 min)

Une **passkey** est une paire de clés. La clé privée ne quitte jamais
l'authentificateur (téléphone, clé de sécurité, puce de l'ordinateur) ; le
serveur ne connaît que la clé publique. Pour se connecter, l'authentificateur
**signe** un défi envoyé par le serveur. Faute de clé physique, vous utiliserez
l'authentificateur **virtuel** de Chrome.

### Activer les passkeys

Console d'administration : **Authentication**, **Policies**, **WebAuthn
Passwordless Policy**. Activez **Enable Passkeys**, puis **Save**.

### Créer un authentificateur virtuel

1. Ouvrez la console de compte d'alice.
2. Ouvrez les outils de développement (`F12`). Dans leur menu `⋮`, **More tools**,
   **WebAuthn**.
3. Cochez **Enable virtual authenticator environment**.
4. Ajoutez un authentificateur : protocole **ctap2**, transport **internal**,
   **Supports resident keys** et **Supports user verification** cochés. **Add**.

> L'authentificateur virtuel n'existe que **tant que les outils de développement
> restent ouverts** sur cet onglet. Gardez-les ouverts jusqu'à la fin de la
> partie, et travaillez dans ce même onglet.

### Enregistrer puis utiliser une passkey

1. Console de compte, **Signing in**, rubrique *Passwordless* : **Set up Passkey**,
   puis **Register**. Donnez-lui un nom quand Chrome le demande.
2. Regardez le panneau WebAuthn : une ligne est apparue dans l'authentificateur.
3. Fermez la session d'alice, puis allez sur la page de connexion de Grafana et
   cliquez sur **Sign in with Keycloak**. Selon le cas, vous êtes connecté dès
   l'affichage de la page de Keycloak, ou après avoir choisi **Sign in with
   Passkey**.

**Q16.** Avez-vous saisi un mot de passe ? Un code ? Relevez, dans le panneau
WebAuthn, à quel site (*RP ID*) la passkey est rattachée.

### Pourquoi une passkey résiste à l'hameçonnage

Un site d'hameçonnage imite la page de connexion pour vous faire saisir vos
secrets, puis les rejoue aussitôt sur le vrai site.

**Q17.** Un faux site vous demande votre mot de passe **et** votre code TOTP.
Qu'est-ce qui l'empêche de les utiliser dans les trente secondes ? Votre code
TOTP « sait »-il sur quel site vous le tapez ?

Jouez maintenant le rôle du faux site. Grafana (`localhost:3000`) est un **autre
site** que Keycloak (`keycloak.localhost:8080`). Sur la page de connexion de
Grafana, ouvrez l'onglet **Console** des outils de développement et saisissez :

```js
navigator.credentials.get({publicKey: {challenge: new Uint8Array(32), rpId: "keycloak.localhost"}})
```

**Q18.** Que répond le navigateur ? Qui a refusé : l'utilisateur, le site, ou le
navigateur ? Expliquez pourquoi une passkey ne peut pas être donnée par erreur à
un faux site, là où un code TOTP peut l'être.

**Q19.** Complétez ce tableau comparatif.

| | Mot de passe | Code TOTP | Passkey |
|---|---|---|---|
| Famille(s) de facteur | | | |
| Secret connu du serveur ? | | | |
| Rejouable par un faux site ? | | | |
| Que perd-on si le serveur est piraté ? | | | |

Avant de continuer, supprimez la passkey d'alice (**Delete**, console de compte) :
elle est liée à un authentificateur virtuel qui disparaîtra avec la fenêtre.

---

## Partie 5 — Un second facteur selon le rôle (20 min)

Imposer un second facteur à tout le monde gêne les utilisateurs. Ne l'imposer à
personne expose les comptes sensibles. On l'impose donc **selon le rôle**.

### Un rôle pour les administrateurs

1. Menu **Realm roles**, **Create role**, nom `administrateur`, **Save**.
2. Menu **Users**, fiche d'alice, onglet **Role mapping** : **Assign role**,
   **Realm roles**, cochez `administrateur`, **Assign**.

### Un flux de connexion qui regarde le rôle

Un flux fourni par Keycloak ne se modifie pas librement : on travaille sur une
copie.

1. **Authentication**, **Flows**, ouvrez **browser**. Bouton **Action**,
   **Duplicate**, nommez la copie `browser-par-role`.
2. Dans le sous-flux **browser-par-role Browser - Conditional 2FA** :
   - supprimez la ligne **Condition - user configured** *de ce sous-flux*
     (bouton *Delete* de la ligne) ;
   - bouton **Add** du sous-flux, **Add condition**, choisissez **Condition -
     user role**, **Add** ;
   - passez l'exigence de cette nouvelle ligne de *Disabled* à **Required** ;
   - bouton **Settings** de la ligne : **Alias** `role-administrateur`, **Select
     Role**, **Realm roles**, cochez `administrateur`, **Assign**, puis **Save** ;
   - passez **OTP Form** de *Alternative* à **Required**.
3. Bouton **Action**, **Bind flow**, type **Browser flow**, **Save**.

**Q20.** Connectez-vous avec bob, puis avec alice. Lequel doit fournir un code ?

**Q21.** Donnez temporairement le rôle `administrateur` à bob, qui n'a pas de
second facteur, et connectez-le. Que lui impose Keycloak ? Retirez-lui le rôle
ensuite.

**Q22.** Reliez ce réglage au tableau de la partie 1 : en n'imposant le second
facteur qu'aux administrateurs, quel risque accepte-t-on, pour qui, et pourquoi
est-ce défendable ?

### Vérifier

Depuis le dossier du TP :

```bash
bash outils/verifier-seance-2.sh
```

---

## Ce qu'il faut retenir

- Une authentification **forte** combine deux familles de facteurs parmi
  connaissance, possession, inhérence.
- Un seuil de verrouillage arbitre entre **bloquer à tort** (première espèce,
  disponibilité) et **laisser passer** (deuxième espèce, confidentialité). On
  minimise la somme des deux : le risque zéro n'existe pas.
- Un message d'échec ne doit rien révéler : ni l'existence du compte, ni son
  verrouillage.
- **TOTP** : un secret partagé, l'heure, un HMAC. Le code change toutes les
  trente secondes, mais il n'est lié à aucun site : il se **rejoue**.
- Le secret TOTP, contrairement au mot de passe, est conservé **en clair
  récupérable** par le serveur, qui doit refaire le calcul.
- Une **passkey** repose sur une paire de clés et est liée à un site : le
  navigateur refuse de la présenter ailleurs. Elle résiste à l'hameçonnage, et
  un vol de la base du serveur ne livre que des clés publiques.
- Les **codes de secours** évitent qu'un second facteur perdu ne devienne un
  compte perdu.
- On adapte l'exigence au **risque** : le second facteur s'impose d'abord aux
  comptes à privilèges.

## Pour la prochaine séance

L'évaluation de début de séance 3 (30 minutes, sans document ni machine) porte
sur cette séance. Vous devez savoir :

- classer un moyen d'authentification dans sa famille de facteurs ;
- calculer et commenter un tableau de risques de première et de deuxième espèce ;
- dérouler le calcul d'un code TOTP et corriger un code qui le calcule mal ;
- expliquer pourquoi une passkey résiste à l'hameçonnage et pas un code TOTP ;
- lire un flux d'authentification et dire ce qu'il exige d'un utilisateur donné.
