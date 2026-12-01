# Séance 2 — Exercice de préparation

À distribuer en fin de séance 2 (30 minutes, non noté). Prépare l'évaluation du
début de la séance 3, qui portera sur l'authentification forte : facteurs,
verrouillage, TOTP, passkeys, flux d'authentification.

## EXERCICE B — PRÉPARATION (30 minutes, non noté)

> **Objectif.** Cet exercice a la forme de l'évaluation de la semaine prochaine.
> Travaillez **sans machine et sans document** ; une calculatrice simple est
> autorisée.

**Contexte.** Un cabinet comptable ouvre à ses clients un espace en ligne,
*ComptaWeb*, dont la connexion est déléguée à Keycloak. Les collaborateurs du
cabinet y disposent de droits étendus ; les clients ne consultent que leur
propre dossier.

### Question B1 – Facteurs d'authentification

a) Citer les trois familles de facteurs d'authentification, avec un exemple de
chacune.

b) Un client se connecte avec son mot de passe, puis répond à une question
secrète (« nom de jeune fille de votre mère »). Est-ce une authentification
forte ? Justifier.

c) Un collaborateur se connecte avec son mot de passe puis un code affiché par
son téléphone. Quelles familles combine-t-il ?

### Question B2 – Choisir un seuil de verrouillage

Le cabinet veut verrouiller un compte après *k* échecs de connexion. On estime
que :

- un utilisateur légitime se trompe **1 fois sur 5** à chaque saisie (0,2) ; il
  est bloqué à tort s'il se trompe *k* fois de suite ;
- un attaquant a **1 chance sur 100** de deviner à chaque essai (0,01) ; avec *k*
  essais, sa probabilité de réussir est d'environ *k* × 0,01.

a) Nommer les deux risques en présence, et dire quel critère DICP chacun touche.

b) Compléter le tableau.

| Seuil *k* | Blocage à tort : 0,2ᵏ | Intrusion : *k* × 0,01 | Somme |
|---|---|---|---|
| 1 | | | |
| 2 | | | |
| 3 | | | |
| 4 | | | |

c) Quel seuil retenir ? Peut-on annuler les deux risques à la fois ?

d) Après verrouillage, l'application affiche : « Compte verrouillé pour 15
minutes suite à 3 échecs. » Critiquer ce message.

### Question B3 – Corriger un générateur TOTP

Un collègue a écrit ce générateur. Les codes qu'il produit ne correspondent
jamais à ceux du téléphone.

```php
1.   const PERIODE = 30;
2.
3.   function hotp(string $cle, int $compteur): string
4.   {
5.       $message = pack('J', $compteur);
6.       $empreinte = hash_hmac('sha1', $message, $cle);
7.       $position = ord($empreinte[19]) & 0x0F;
8.       $morceau = substr($empreinte, $position, 4);
9.       $nombre = unpack('N', $morceau)[1] & 0x7FFFFFFF;
10.      return (string) ($nombre % 1000000);
11.  }
12.
13.  function totp(string $cle, int $instant): string
14.  {
15.      return hotp($cle, intdiv($instant, 60));
16.  }
```

a) Expliquer en une phrase le rôle des lignes 7 et 8.

b) Ce code contient **trois** erreurs. Pour chacune : le numéro de ligne, la
conséquence, la correction.

c) Le 2 mars 2027 à 14 h 00 min 47 s, il s'est écoulé 1 803 992 447 secondes
depuis 1970. Quel compteur un générateur **correct** utilise-t-il ? Dans combien
de secondes le code changera-t-il ?

d) Le serveur peut-il conserver la clé TOTP sous forme d'empreinte, comme un mot
de passe ? Pourquoi ?

### Question B4 – TOTP ou passkey face à l'hameçonnage

Un collaborateur reçoit un courriel imitant le cabinet. Le lien mène à une copie
de la page de connexion, hébergée sur `comptaweb-secure.example`. Il y saisit ses
identifiants.

a) Il utilise un mot de passe et un code TOTP. Décrire comment l'attaquant
parvient à entrer dans le vrai *ComptaWeb*.

b) Il utilise une passkey. Pourquoi l'attaque échoue-t-elle ? Qui s'y oppose ?

c) Si la base de données de Keycloak est volée, que récupère l'attaquant pour un
compte protégé par TOTP ? Par une passkey ?

### Question B5 – Lire un flux d'authentification

Voici le flux de connexion du realm.

```
1.   Username Password Form                     Required
2.   Sous-flux « second facteur »               Conditional
3.       Condition - user role (collaborateur)  Required
4.       OTP Form                               Required
```

a) Un **client** (sans le rôle `collaborateur`) se connecte. Que lui demande-t-on ?

b) Un **collaborateur** qui a enrôlé son téléphone se connecte. Que lui
demande-t-on ?

c) Un **collaborateur** qui n'a jamais enrôlé de téléphone se connecte. Que se
passe-t-il ?

d) Justifier ce choix de n'imposer le second facteur qu'aux collaborateurs.
