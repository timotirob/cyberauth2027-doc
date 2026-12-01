"""Générateur de codes TOTP (RFC 6238) — corrigé.

Un code TOTP est un code HOTP (RFC 4226) dont le compteur est l'heure, découpée
en tranches de 30 secondes. Le téléphone et le serveur partagent un secret ; ils
calculent chacun de leur côté le même code, sans jamais se l'envoyer à l'avance.

    python totp_corrige.py --test                 vérifie les vecteurs de la RFC
    python totp_corrige.py JBSWY3DPEHPK3PXP       affiche le code courant

Aucune bibliothèque externe : uniquement la bibliothèque standard, pour que le
même calcul puisse être porté sur un microcontrôleur.
"""
import base64
import hashlib
import hmac
import struct
import sys
import time

PERIODE = 30      # durée de vie d'un code, en secondes
CHIFFRES = 6      # longueur du code affiché


def decoder_base32(secret: str) -> bytes:
    """Transforme le secret affiché par Keycloak (base32) en octets.

    Keycloak l'affiche par groupes de quatre lettres séparés par des espaces, et
    sans les « = » de fin : on retire les espaces et on rétablit le remplissage.
    """
    secret = secret.replace(" ", "").upper()
    secret += "=" * (-len(secret) % 8)
    return base64.b32decode(secret)


def hotp(cle: bytes, compteur: int, chiffres: int = CHIFFRES) -> str:
    """Code HOTP (RFC 4226) pour une clé et un compteur donnés."""
    # 1. Le compteur, sur 8 octets, poids fort en premier.
    message = struct.pack(">Q", compteur)

    # 2. HMAC-SHA1 du compteur avec la clé : 20 octets.
    empreinte = hmac.new(cle, message, hashlib.sha1).digest()

    # 3. Troncature dynamique : les 4 bits de poids faible du dernier octet
    #    désignent la position où prélever 4 octets.
    position = empreinte[-1] & 0x0F
    morceau = empreinte[position:position + 4]

    # 4. Ces 4 octets forment un entier ; on efface le bit de signe (31 bits).
    nombre = struct.unpack(">I", morceau)[0] & 0x7FFFFFFF

    # 5. On garde les derniers chiffres, complétés par des zéros à gauche.
    return str(nombre % 10 ** chiffres).zfill(chiffres)


def totp(cle: bytes, instant: float, chiffres: int = CHIFFRES) -> str:
    """Code TOTP (RFC 6238) valable à l'instant donné (secondes depuis 1970)."""
    compteur = int(instant) // PERIODE
    return hotp(cle, compteur, chiffres)


# Vecteurs de test de l'annexe B de la RFC 6238 (SHA-1, codes à 8 chiffres).
# La clé est le texte ASCII « 12345678901234567890 ».
CLE_RFC = b"12345678901234567890"
VECTEURS_RFC = [
    (59, "94287082"),
    (1111111109, "07081804"),
    (1111111111, "14050471"),
    (1234567890, "89005924"),
    (2000000000, "69279037"),
    (20000000000, "65353130"),
]


def tester() -> bool:
    tout_bon = True
    for instant, attendu in VECTEURS_RFC:
        obtenu = totp(CLE_RFC, instant, chiffres=8)
        verdict = "OK   " if obtenu == attendu else "ÉCHEC"
        tout_bon = tout_bon and obtenu == attendu
        print(f"  [{verdict}] t = {instant:<11}  attendu {attendu}  obtenu {obtenu}")
    print("Tous les vecteurs de la RFC sont justes." if tout_bon
          else "Au moins un vecteur est faux : le calcul est à revoir.")
    return tout_bon


if __name__ == "__main__":
    if len(sys.argv) != 2:
        sys.exit(__doc__)
    if sys.argv[1] == "--test":
        sys.exit(0 if tester() else 1)

    maintenant = time.time()
    code = totp(decoder_base32(sys.argv[1]), maintenant)
    reste = PERIODE - int(maintenant) % PERIODE
    print(f"Code : {code}   (valable encore {reste} s)")
