# Séance 2 — Authentification forte — Corrigé

Corrigé du TP de la séance 2. Toutes les manipulations ont été rejouées sur
Keycloak 26.8.2 et Grafana 13.3.2, sous Chrome. Les deux générateurs corrigés
(`totp_corrige.py`, `totp_corrige.php`) passent les six vecteurs de la RFC 6238,
et leurs codes ont été acceptés par Keycloak.

L'état corrigé de la séance se charge d'un coup :

```bash
bash outils/charger-depart.sh depart-seance-3
```

Après ce chargement, alice possède le rôle `administrateur` mais **aucun second
facteur** : Keycloak lui impose l'enrôlement à sa première connexion. C'est
voulu, chaque étudiant enrôle son propre téléphone.

## Déroulé conseillé

| Durée | Partie | Point de vigilance |
|---|---|---|
| 30 min | évaluation | porte sur la séance 1 |
| 30 min | 1 — Mots de passe et verrouillage | faire calculer le tableau **avant** de régler le seuil |
| 30 min | 2 — Code à usage unique | faire noter la clé (« Unable to scan? ») : elle sert en partie 3 |
| 50 min | 3 — Générateur TOTP | les six OK d'abord, le téléphone ensuite |
| 10 min | pause | |
| 30 min | 4 — Passkeys | les outils de développement doivent rester ouverts |
| 20 min | 5 — Second facteur selon le rôle | bien supprimer la condition du **sous-flux 2FA**, pas l'autre |
| 10 min | synthèse | le tableau comparatif de Q19 |
| 30 min | préparation | fiche distribuée, sans machine |

## Partie 1 — Mots de passe : politique et verrouillage

**Q1.** Keycloak refuse : *Invalid password: minimum length 14.* Le mot de passe
actuel d'alice, plus court, **fonctionne toujours**. Une politique s'applique au
moment où l'on **choisit** un mot de passe, pas rétroactivement : Keycloak ne
connaît que des empreintes, il ne peut pas mesurer la longueur des mots de passe
existants.

Conséquence pratique : durcir une politique ne protège les comptes existants que
si l'on impose en même temps un renouvellement.

**Q2.** Chaque caractère ajouté multiplie le nombre de combinaisons à essayer : la
longueur fait croître la résistance bien plus vite qu'une exigence de majuscule
ou de chiffre. Les règles de complexité poussent en outre à des motifs
prévisibles (`Motdepasse1!`) et à noter le mot de passe. Une phrase longue est à
la fois plus solide et plus facile à retenir.

**Q3.**

| Seuil *k* | 1re espèce : 0,1ᵏ | 2e espèce : *k* × 0,005 | Somme |
|---|---|---|---|
| 1 | 0,1 | 0,005 | 0,105 |
| 2 | 0,01 | 0,010 | 0,020 |
| **3** | **0,001** | **0,015** | **0,016** |
| 4 | 0,0001 | 0,020 | 0,0201 |
| 5 | 0,00001 | 0,025 | 0,02501 |

**Q4.** La somme est minimale pour ***k* = 3**. Aucun seuil n'annule les deux
risques : en baissant *k* on fait disparaître l'un et grandir l'autre. Le risque
zéro n'existe pas, on choisit le moins mauvais compromis.

Si l'erreur de deuxième espèce coûte dix fois plus, on minimise
0,1ᵏ + 10 × *k* × 0,005 : 0,15 pour *k* = 1, **0,11 pour *k* = 2**, 0,151 pour
*k* = 3. Le seuil **baisse** : on accepte de bloquer plus souvent à tort pour
laisser moins de chances à l'attaquant.

À faire ressortir : le « bon » seuil n'est pas une constante. Il dépend de ce que
coûte chaque erreur, donc de ce que le compte protège.

**Q5.** Keycloak répond *Invalid username or password.* — le **même** message que
pour un mauvais mot de passe. Il ne dit ni que le compte est verrouillé, ni même
qu'il existe. Un message précis renseignerait l'attaquant : « ce compte existe »,
« j'ai atteint le seuil », « je dois attendre ».

Dans la console, la ligne de bob porte la mention *Temporarily locked*. Après une
minute, le bon mot de passe est de nouveau accepté.

**Q6.** Oui : il suffit de se tromper volontairement, compte après compte, pour
**verrouiller** tous les utilisateurs. L'attaquant ne vise plus la
confidentialité mais la **Disponibilité** : c'est un déni de service. Le
verrouillage définitif est le pire cas, puisqu'il faut une intervention de
l'administrateur pour chaque compte ; le verrouillage temporaire limite les
dégâts.

## Partie 2 — Un second facteur : le code à usage unique

**Q7.** Elle peut enrôler **son propre téléphone** avec la même clé, et produire
désormais les mêmes codes qu'alice, indéfiniment. Le QR code d'enrôlement est un
secret : on ne le photographie pas, on ne l'envoie pas par messagerie.

**Q8.** Après le mot de passe, Keycloak affiche une seconde page, *One-time
code*. Avec `000000` : *Invalid authenticator code.* Alice combine désormais
**connaissance** (mot de passe) et **possession** (téléphone).

**Q9.** bob entre toujours avec son seul mot de passe. Dans le sous-flux *Browser
- Conditional 2FA*, la condition **Condition - user configured** n'exécute le
sous-flux que si l'utilisateur **a configuré** un second facteur. Alice en a un,
bob non. Le second facteur est donc, par défaut, **facultatif** : c'est
l'utilisateur qui décide. On corrigera cela en partie 5.

**Q10.** Keycloak demande un code **précis** : *Recovery code #1*, puis le n°2 à
la fois suivante. Un code déjà utilisé ne sert plus : la console de compte
affiche *1/12 recovery codes used*. Un faux code donne *Invalid recovery
authentication code*.

Où les ranger : dans un gestionnaire de mots de passe, ou imprimés dans un lieu
sûr. Surtout pas sur le téléphone qui porte l'application d'authentification
(les deux seraient perdus ensemble), ni dans un fichier en clair sur le poste.

## Partie 3 — Écrire son générateur TOTP

**Fonctions attendues (Python).**

```python
def hotp(cle: bytes, compteur: int, chiffres: int = CHIFFRES) -> str:
    message = struct.pack(">Q", compteur)
    empreinte = hmac.new(cle, message, hashlib.sha1).digest()
    position = empreinte[-1] & 0x0F
    morceau = empreinte[position:position + 4]
    nombre = struct.unpack(">I", morceau)[0] & 0x7FFFFFFF
    return str(nombre % 10 ** chiffres).zfill(chiffres)


def totp(cle: bytes, instant: float, chiffres: int = CHIFFRES) -> str:
    compteur = int(instant) // PERIODE
    return hotp(cle, compteur, chiffres)
```

**Fonctions attendues (PHP).**

```php
function hotp(string $cle, int $compteur, int $chiffres = CHIFFRES): string
{
    $message = pack('J', $compteur);
    $empreinte = hash_hmac('sha1', $message, $cle, true);
    $position = ord($empreinte[19]) & 0x0F;
    $morceau = substr($empreinte, $position, 4);
    $nombre = unpack('N', $morceau)[1] & 0x7FFFFFFF;
    return str_pad((string) ($nombre % 10 ** $chiffres), $chiffres, '0', STR_PAD_LEFT);
}

function totp(string $cle, int $instant, int $chiffres = CHIFFRES): string
{
    $compteur = intdiv($instant, PERIODE);
    return hotp($cle, $compteur, $chiffres);
}
```

Les versions complètes sont dans `totp/python/totp_corrige.py` et
`totp/php/totp_corrige.php`.

**Les trois erreurs les plus fréquentes**, toutes révélées par les vecteurs :

| Erreur | Symptôme |
|---|---|
| en PHP, oublier le `true` de `hash_hmac` | l'empreinte fait 40 caractères hexadécimaux au lieu de 20 octets : tous les codes sont faux |
| ne pas compléter par des zéros | le vecteur `t = 1111111109` donne `7081804` au lieu de `07081804` |
| ne pas effacer le bit de signe (`& 0x7FFFFFFF`) | certains vecteurs seulement sont faux, selon l'octet prélevé |

**Q11.** Les codes coïncident et changent au même instant, toutes les trente
secondes, aux secondes 0 et 30 de chaque minute.

**Q12.** Deux ingrédients suffisent : la **clé** et l'**heure**. L'heure est
connue de tous ; toute la sécurité repose donc sur la clé. Qui la possède possède
le second facteur, sans le téléphone.

**Q13.** Non. Pour vérifier un code, Keycloak doit **refaire le calcul**, donc
disposer de la clé elle-même : une empreinte ne lui servirait à rien. La clé TOTP
est conservée sous une forme **récupérable**. Conséquence : un vol de la base de
Keycloak livre les clés TOTP, alors qu'il ne livre que des empreintes de mots de
passe.

**Q14.** Oui, le code de la tranche précédente est accepté (celui de la tranche
suivante aussi ; celui d'il y a deux tranches est refusé). Ce réglage absorbe le
**décalage d'horloge** entre le téléphone et le serveur, et le temps que met
l'utilisateur à recopier le code.

*Si aucun code n'est accepté pendant le TP :* comparer l'heure du conteneur
(`docker exec kc_keycloak date`) à celle du poste. Une dérive de plus de trente
secondes suffit à tout faire échouer.

**Q15.** Contre le **rejeu** : un code observé (par-dessus l'épaule, ou saisi sur
un faux site) ne peut pas être réutilisé, même pendant ses trente secondes de
validité. Vérifié : le même code présenté une seconde fois donne *Invalid
authenticator code.*

## Partie 4 — Se passer du mot de passe : les passkeys

**Q16.** Ni mot de passe, ni code : l'authentificateur a signé un défi. Dans le
panneau WebAuthn, la passkey est rattachée au *RP ID* **`keycloak.localhost`**.

**Q17.** Rien ne l'en empêche : le faux site recopie le mot de passe et le code
sur le vrai site dans les secondes qui suivent, et entre. Le code TOTP ne sait
pas où il est tapé : c'est un nombre de six chiffres, valable quel que soit le
site qui le reçoit.

**Q18.** Le navigateur répond par une erreur :

```
SecurityError: The relying party ID is not a registrable domain suffix of,
nor equal to the current domain.
```

C'est le **navigateur** qui refuse, avant même de solliciter l'authentificateur.
Une passkey est liée au site qui l'a créée (`keycloak.localhost`) ; une page
servie par un autre site (`localhost:3000`) ne peut pas la demander.
L'utilisateur n'a aucune décision à prendre, donc aucune erreur à commettre : la
protection ne dépend plus de sa vigilance.

**Q19.**

| | Mot de passe | Code TOTP | Passkey |
|---|---|---|---|
| Famille(s) de facteur | connaissance | possession | possession, plus connaissance ou inhérence (code ou empreinte pour déverrouiller) |
| Secret connu du serveur ? | une empreinte | oui, la clé elle-même | non, seulement la clé publique |
| Rejouable par un faux site ? | oui | oui, pendant sa validité | non |
| Que perd-on si le serveur est piraté ? | des empreintes à casser | les clés : tous les seconds facteurs | rien d'exploitable |

**Un authentificateur virtuel n'est pas une sécurité** : c'est un outil de test.
La passkey créée disparaît avec la fenêtre des outils de développement, d'où la
suppression demandée en fin de partie.

## Partie 5 — Un second facteur selon le rôle

État attendu du sous-flux **browser-par-role Browser - Conditional 2FA** :

| Ligne | Exigence |
|---|---|
| Condition - credential | Required |
| OTP Form | **Required** |
| WebAuthn Authenticator | Disabled |
| Recovery Authentication Code Form | Alternative |
| Condition - user role (`administrateur`) | **Required** |

La nouvelle condition apparaît en bas du sous-flux. Inutile de la déplacer : le
comportement attendu a été vérifié avec la condition à cette place.

**Q20.** bob entre avec son seul mot de passe. alice doit fournir un code.

**Q21.** Keycloak arrête bob sur la page *Mobile Authenticator Setup* : *You need
to set up Mobile Authenticator to activate your account.* Parce que *OTP Form*
est **Required**, un administrateur sans second facteur est **forcé** d'en
enrôler un avant d'entrer. C'est la différence avec la partie 2, où le second
facteur restait au bon vouloir de l'utilisateur.

**Q22.** On accepte, pour les comptes ordinaires, un risque de deuxième espèce
plus élevé (un mot de passe volé suffit) afin de ne pas leur imposer une
contrainte. C'est défendable parce que ces comptes ouvrent peu de droits : le
dommage possible est limité. Pour les administrateurs, le dommage serait majeur,
donc on paie le prix de la contrainte. On proportionne la protection à l'enjeu.

**Limite à connaître.** Dans ce flux, *OTP Form* étant *Required*, les codes de
secours ne sont plus proposés (plus de lien *Try Another Way*) : une ligne
*Alternative* voisine d'une ligne *Required* est ignorée. Les rétablir demande un
sous-flux supplémentaire, hors du périmètre de la séance.

**Vérification.** `bash outils/verifier-seance-2.sh` : tous les contrôles en
*OK*, la version du générateur que l'étudiant n'a pas écrite restant en *NON
FAIT*.

## Pièges rencontrés pendant les tests

| Symptôme | Cause | Remède |
|---|---|---|
| La console affiche « Keycloak » au lieu de `sio2` en haut à gauche | on règle le realm `master` | **Manage realms**, choisir `sio2` |
| Le compte rendu d'alice montre « not set up » alors qu'elle a un second facteur | la session ouverte est celle de bob | fermer la session (adresse `…/logout`), se reconnecter |
| `charger-depart.sh depart-seance-3` échoue | `MDP_ALICE` ou `MDP_BOB` de `.env` fait moins de 14 caractères : la politique du realm importé refuse | corriger `.env`, relancer |
| Aucun code TOTP accepté | horloge du conteneur décalée | `docker exec kc_keycloak date` ; redémarrer Docker Desktop |
| La passkey « ne marche plus » | les outils de développement ont été fermés | la supprimer, recréer l'authentificateur, recommencer |
| Dans le flux, on a supprimé la mauvaise *Condition - user configured* | il y en a deux : l'une dans le sous-flux *Organization*, l'autre dans le sous-flux *2FA* | supprimer la copie du flux et la refaire |
| alice n'a plus de lien *Try Another Way* | *OTP Form* est *Required* (partie 5) | comportement normal, voir la limite ci-dessus |

## Ce qui reste à vérifier sur un poste de la salle

Trois points n'ont pas pu être contrôlés depuis le poste de préparation :

- les libellés exacts du panneau **WebAuthn** des outils de développement de
  Chrome (l'authentificateur virtuel a été testé par le protocole de débogage,
  qui pilote le même mécanisme, mais pas par ses menus) ;
- le scan du QR code par un **téléphone** : le code accepté par Keycloak pendant
  les tests venait du générateur, pas d'une application mobile ;
- le comportement exact de la page de connexion avec passkey dans un Chrome
  ordinaire : en test, la connexion s'est faite dès l'affichage de la page.
