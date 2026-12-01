<?php
/**
 * Générateur de codes TOTP (RFC 6238) — corrigé.
 *
 * Un code TOTP est un code HOTP (RFC 4226) dont le compteur est l'heure, découpée
 * en tranches de 30 secondes. Le téléphone et le serveur partagent un secret ; ils
 * calculent chacun de leur côté le même code, sans jamais se l'envoyer à l'avance.
 *
 *     php totp_corrige.php --test                 vérifie les vecteurs de la RFC
 *     php totp_corrige.php JBSWY3DPEHPK3PXP       affiche le code courant
 *
 * Aucune bibliothèque externe : uniquement les fonctions natives de PHP.
 */

const PERIODE = 30;     // durée de vie d'un code, en secondes
const CHIFFRES = 6;     // longueur du code affiché

/**
 * Transforme le secret affiché par Keycloak (base32) en octets.
 *
 * PHP n'a pas de fonction base32 native. Le principe : chaque lettre vaut 5 bits ;
 * on met tous les bits bout à bout, puis on les regroupe par paquets de 8.
 */
function decoderBase32(string $secret): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    // Keycloak affiche le secret par groupes séparés d'espaces, sans « = » final.
    $secret = strtoupper(str_replace([' ', '='], '', $secret));

    $bits = '';
    foreach (str_split($secret) as $lettre) {
        $valeur = strpos($alphabet, $lettre);
        if ($valeur === false) {
            throw new InvalidArgumentException("Caractère non base32 : $lettre");
        }
        $bits .= str_pad(decbin($valeur), 5, '0', STR_PAD_LEFT);
    }

    $octets = '';
    // Les bits en trop à la fin (moins de 8) sont du remplissage : on les ignore.
    foreach (str_split($bits, 8) as $paquet) {
        $octets .= strlen($paquet) === 8 ? chr(bindec($paquet)) : '';
    }
    return $octets;
}

/** Code HOTP (RFC 4226) pour une clé et un compteur donnés. */
function hotp(string $cle, int $compteur, int $chiffres = CHIFFRES): string
{
    // 1. Le compteur, sur 8 octets, poids fort en premier.
    $message = pack('J', $compteur);

    // 2. HMAC-SHA1 du compteur avec la clé : 20 octets (true = octets bruts).
    $empreinte = hash_hmac('sha1', $message, $cle, true);

    // 3. Troncature dynamique : les 4 bits de poids faible du dernier octet
    //    désignent la position où prélever 4 octets.
    $position = ord($empreinte[19]) & 0x0F;
    $morceau = substr($empreinte, $position, 4);

    // 4. Ces 4 octets forment un entier ; on efface le bit de signe (31 bits).
    $nombre = unpack('N', $morceau)[1] & 0x7FFFFFFF;

    // 5. On garde les derniers chiffres, complétés par des zéros à gauche.
    return str_pad((string) ($nombre % 10 ** $chiffres), $chiffres, '0', STR_PAD_LEFT);
}

/** Code TOTP (RFC 6238) valable à l'instant donné (secondes depuis 1970). */
function totp(string $cle, int $instant, int $chiffres = CHIFFRES): string
{
    $compteur = intdiv($instant, PERIODE);
    return hotp($cle, $compteur, $chiffres);
}

// Vecteurs de test de l'annexe B de la RFC 6238 (SHA-1, codes à 8 chiffres).
// La clé est le texte ASCII « 12345678901234567890 ».
const CLE_RFC = '12345678901234567890';
const VECTEURS_RFC = [
    59          => '94287082',
    1111111109  => '07081804',
    1111111111  => '14050471',
    1234567890  => '89005924',
    2000000000  => '69279037',
    20000000000 => '65353130',
];

function tester(): bool
{
    $toutBon = true;
    foreach (VECTEURS_RFC as $instant => $attendu) {
        $obtenu = totp(CLE_RFC, $instant, 8);
        $verdict = $obtenu === $attendu ? 'OK   ' : 'ÉCHEC';
        $toutBon = $toutBon && $obtenu === $attendu;
        printf("  [%s] t = %-11d  attendu %s  obtenu %s\n", $verdict, $instant, $attendu, $obtenu);
    }
    echo $toutBon
        ? "Tous les vecteurs de la RFC sont justes.\n"
        : "Au moins un vecteur est faux : le calcul est à revoir.\n";
    return $toutBon;
}

if ($argc !== 2) {
    exit("Usage : php totp_corrige.php --test   ou   php totp_corrige.php <secret base32>\n");
}
if ($argv[1] === '--test') {
    exit(tester() ? 0 : 1);
}

$maintenant = time();
$code = totp(decoderBase32($argv[1]), $maintenant);
$reste = PERIODE - $maintenant % PERIODE;
echo "Code : $code   (valable encore $reste s)\n";
