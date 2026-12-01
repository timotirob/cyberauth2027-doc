# Séance 1 — Exercice de préparation — Corrigé

Corrigé de l'exercice de préparation distribué en fin de séance 1. Il n'est pas
noté ; les repères de barème indiqués donnent l'ordre de grandeur de ce que
vaudra chaque type de question à l'évaluation.

## Question B1 – Vocabulaire

a) **Authentifier**, c'est vérifier *qui* est l'utilisateur ; **autoriser**, c'est
décider *ce qu'il a le droit de faire*. Exemple : alice prouve son identité par
son mot de passe (authentification) ; une fois reconnue, elle peut consulter la
liste des adhérents mais pas la modifier (autorisation).

b) Le **client** est l'**application** qui délègue sa connexion au fournisseur
d'identité. Ici, c'est *GestAsso*. Ce n'est ni le navigateur, ni l'utilisateur.

c) Le jeton d'identité est destiné au **client** : il lui dit qui vient de se
connecter. Le jeton d'accès est destiné à une **API** : il dit ce que le porteur
a le droit d'y faire.

*Erreur fréquente :* répondre « le client, c'est le navigateur ». Faire reformuler
avec le TP : le client, c'était Grafana.

## Question B2 – Le parcours « authorization code »

a) Ordre : **6, 2, 4, 1, 5, 3**.

b) Passent par le navigateur : les lignes **6, 2, 4 et 1**. GestAsso et Keycloak
se parlent directement aux lignes **5 et 3**.

c) Le secret sert à la ligne **5**. Il prouve à Keycloak que la demande de jetons
vient bien de GestAsso. Si le navigateur le voyait, l'utilisateur — ou un
programme malveillant sur son poste — pourrait se faire passer pour
l'application. C'est pour cela que cet échange se fait de serveur à serveur.

## Question B3 – Lire un jeton

a) Un **jeton d'identité** : ligne 7, `"typ": "ID"`. (La ligne 5 le confirme :
il est adressé au client `gestasso`.)

b) `exp − iat = 1796134780 − 1796134480 = 300` secondes, soit **5 minutes**.

c) La ligne 4 (`iss`, *issuer*) désigne l'**émetteur** : le realm `asso` de ce
serveur Keycloak. GestAsso ne doit accepter que les jetons émis par le realm
auquel elle fait confiance : un jeton venu d'un autre realm, même correctement
signé, a été émis par quelqu'un d'autre.

d) Elle peut le **lire** : un jeton est encodé, pas chiffré. Elle ne peut pas le
**modifier** sans que cela se remarque : le jeton porte une signature, calculée
avec la clé privée de Keycloak, qui ne correspondrait plus au contenu modifié.

*Erreur fréquente :* « le jeton est chiffré, donc illisible ». Rappeler la
manipulation du TP : on l'a décodé sans aucun secret.

## Question B4 – Critiquer une configuration

| Ligne | Défaut | Conséquence | Correction |
|---|---|---|---|
| **5** | le secret est écrit en clair dans un fichier versionné | quiconque lit le dépôt peut se faire passer pour l'application | `client_secret = $__env{GRAFANA_CLIENT_SECRET}`, le secret étant dans `.env` — et **changer** le secret, déjà compromis |
| **6** | le scope `openid` manque | la demande n'est plus une connexion OpenID Connect : pas de jeton d'identité, et la lecture du profil est refusée | `scopes = openid profile email` |
| **8** | `localhost` au lieu de `keycloak.localhost` | cet appel part du **conteneur** Grafana, où `localhost` désigne le conteneur lui-même : l'échange du code échoue | `http://keycloak.localhost:8080/realms/asso/…/token` |
| **9** | le realm est `master` au lieu de `asso` | Grafana interroge un realm qui n'a pas émis le jeton : le profil n'est pas lu | `…/realms/asso/protocol/openid-connect/userinfo` |

Repère de barème : un point par défaut, attribué seulement si la **ligne** et la
**correction** sont justes. Citer le défaut sans numéro de ligne ne rapporte que
la moitié.

*À faire remarquer :* la ligne 7 est correcte alors qu'elle ressemble à la
ligne 8. `auth_url` est suivie par le **navigateur**, `token_url` par
**Grafana** : c'est toute la différence, et c'est pourquoi on a donné à Keycloak
un nom valable des deux côtés.

Sur la ligne 5, la correction complète comporte deux gestes : sortir le secret du
fichier **et** en générer un nouveau. Un secret qui a figuré dans l'historique
Git doit être considéré comme connu.

## Question B5 – Connexion unique et sécurité

a) La connexion unique permet à un utilisateur de s'authentifier **une seule
fois** auprès du fournisseur d'identité, puis d'entrer dans toutes les
applications qui lui font confiance sans ressaisir son mot de passe.

b) La déconnexion n'a fermé que la session de *GestAsso*. La session ouverte
chez **Keycloak** existe toujours : la personne suivante, en cliquant sur
« Se connecter », entre sans mot de passe — dans GestAsso et dans toute autre
application reliée au même Keycloak.

c) Deux protections parmi : le code **expire en une minute** ; il ne sert
**qu'une seule fois** ; il est **inutilisable sans le secret du client**.

d) Dans un fichier d'environnement (`.env`) exclu du dépôt par `.gitignore`, ou
dans un coffre à secrets. Un fichier versionné est copié chez tous ceux qui
clonent le dépôt et conservé dans tout l'historique : un secret qui y entre ne
peut plus en être retiré.
