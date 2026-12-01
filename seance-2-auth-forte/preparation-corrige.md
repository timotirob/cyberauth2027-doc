# Séance 2 — Exercice de préparation — Corrigé

Corrigé de l'exercice de préparation distribué en fin de séance 2. Il n'est pas
noté ; les repères de barème donnent l'ordre de grandeur de ce que vaudra chaque
type de question à l'évaluation.

## Question B1 – Facteurs d'authentification

a) **Connaissance** (ce que je sais : mot de passe), **possession** (ce que j'ai :
téléphone, clé de sécurité), **inhérence** (ce que je suis : empreinte digitale).

b) Non. Le mot de passe et la question secrète relèvent tous deux de la
**connaissance** : c'est deux fois la même famille. Une authentification forte
exige deux familles **différentes**. (La question secrète est de surcroît un
mauvais secret : la réponse se trouve souvent sur les réseaux sociaux.)

c) **Connaissance** (mot de passe) et **possession** (téléphone).

## Question B2 – Choisir un seuil de verrouillage

a) Bloquer à tort un utilisateur légitime : risque de **première espèce**, qui
touche la **Disponibilité**. Laisser entrer un attaquant : risque de **deuxième
espèce**, qui touche la **Confidentialité**.

b)

| Seuil *k* | Blocage à tort : 0,2ᵏ | Intrusion : *k* × 0,01 | Somme |
|---|---|---|---|
| 1 | 0,2 | 0,01 | 0,21 |
| 2 | 0,04 | 0,02 | 0,06 |
| **3** | **0,008** | **0,03** | **0,038** |
| 4 | 0,0016 | 0,04 | 0,0416 |

c) ***k* = 3**, qui minimise la somme. On ne peut pas annuler les deux risques :
tout seuil qui réduit l'un augmente l'autre. On choisit le moindre mal.

*Repère de barème : le tableau vaut la moitié des points, la conclusion
argumentée l'autre moitié. Un tableau juste sans phrase de conclusion ne rapporte
que la moitié.*

d) Le message renseigne l'attaquant sur trois points : le compte **existe**, le
**seuil** est de 3, la **durée** de blocage est de 15 minutes. Il peut régler ses
essais en conséquence — ou verrouiller volontairement des comptes pour nuire. Un
message neutre (« identifiant ou mot de passe incorrect ») ne révèle rien.

## Question B3 – Corriger un générateur TOTP

a) C'est la **troncature dynamique** : les 4 bits de poids faible du dernier octet
de l'empreinte donnent une position (0 à 15), et l'on prélève 4 octets à cette
position.

b)

| Ligne | Erreur | Conséquence | Correction |
|---|---|---|---|
| **6** | il manque le quatrième argument `true` de `hash_hmac` | la fonction renvoie 40 caractères hexadécimaux au lieu de 20 octets : la troncature travaille sur du texte, tous les codes sont faux | `hash_hmac('sha1', $message, $cle, true)` |
| **10** | le code n'est pas complété par des zéros à gauche | `081804` est renvoyé sous la forme `81804` : un code sur dix environ est trop court | `str_pad((string) ($nombre % 1000000), 6, '0', STR_PAD_LEFT)` |
| **15** | la tranche est de 60 secondes au lieu de 30 | le compteur n'est pas celui du téléphone : aucun code ne coïncide | `intdiv($instant, PERIODE)` |

*À faire remarquer :* l'erreur de la ligne 15 se double d'une maladresse — la
constante `PERIODE` existe (ligne 1) et n'est pas utilisée. Un nombre écrit « en
dur » à côté d'une constante prévue pour lui est toujours suspect.

*Repère de barème : un point par erreur, attribué si la ligne et la correction
sont justes.*

c) Compteur : 1 803 992 447 ÷ 30 = **60 133 081** (division entière, reste 17).
Le reste indique que 17 secondes de la tranche sont écoulées : le code changera
dans 30 − 17 = **13 secondes**.

*Vérification sans calcul lourd : 47 secondes après le début de la minute, la
tranche en cours a commencé à la seconde 30 ; il reste donc 13 secondes.*

d) Non. Pour vérifier un code, le serveur doit refaire le calcul, donc disposer
de la **clé elle-même**. Une empreinte, par définition irréversible, ne le
permettrait pas. C'est une différence majeure avec le mot de passe.

## Question B4 – TOTP ou passkey face à l'hameçonnage

a) Le faux site récupère le mot de passe et le code TOTP, et les **rejoue
aussitôt** sur le vrai site, avant l'expiration du code (une trentaine de
secondes suffit à un programme). Le code TOTP n'est lié à aucun site : il est
valable où qu'on le présente.

b) Une passkey est **liée au site** qui l'a créée. Le **navigateur** refuse de la
présenter à une page servie par un autre domaine
(`comptaweb-secure.example` n'est pas le domaine de Keycloak). L'utilisateur n'a
rien à décider, donc aucune erreur à commettre.

c) Pour un compte TOTP : la **clé** elle-même, donc de quoi produire tous les
codes futurs. Pour une passkey : seulement la **clé publique**, qui ne permet pas
de se connecter.

## Question B5 – Lire un flux d'authentification

a) Son mot de passe seulement. La condition de la ligne 3 est fausse : le
sous-flux n'est pas exécuté.

b) Son mot de passe, puis un code TOTP (ligne 4).

c) Après le mot de passe, il est **obligé d'enrôler** un second facteur avant
d'entrer : la ligne 4 est *Required*, il ne peut pas la contourner.

d) Les collaborateurs ont des droits étendus : la compromission d'un de leurs
comptes exposerait les dossiers de tous les clients. Un client, lui, n'expose que
son propre dossier. On proportionne la contrainte à l'enjeu : on accepte un
risque plus élevé là où le dommage possible est limité.
