<?php
/**
 * Générateur de codes TOTP (RFC 6238) — à compléter.
 *
 * Un code TOTP est un code HOTP (RFC 4226) dont le compteur est l'heure, découpée
 * en tranches de 30 secondes. Le téléphone et le serveur partagent un secret ; ils
 * calculent chacun de leur côté le même code, sans jamais se l'envoyer à l'avance.
 *
 *     php totp.php --test                 vérifie les vecteurs de la RFC
 *     php totp.php JBSWY3DPEHPK3PXP       affiche le code courant
 *
 * Aucune bibliothèque externe : uniquement les fonctions natives de PHP.
 *
 * Vous n'avez que deux fonctions à écrire : hotp() et totp(). Tout le reste est
 * fourni. Tant que « php totp.php --test » n'affiche pas six OK, le calcul est faux.
 */

const PERIODE = 30;     // durée de vie d'un code, en secondes
const CHIFFRES = 6;     // longueur du code affiché

/**
 * Transforme le secret affiché par Keycloak (base32) en octets. Fourni.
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
    // 1. Mettre le compteur sur 8 octets, poids fort en premier.
    //    Indication : pack('J', $compteur)

    // 2. Calculer le HMAC-SHA1 de ces 8 octets avec la clé : on obtient 20 octets.
    //    Indication : hash_hmac('sha1', $message, $cle, true)   (true = octets bruts)

    // 3. Troncature dynamique : les 4 bits de poids faible du DERNIER octet
    //    donnent une position (de 0 à 15). Prélever 4 octets à cette position.
    //    Indication : ord($empreinte[19]) & 0x0F, puis substr()

    // 4. Lire ces 4 octets comme un entier (poids fort en premier), puis effacer
    //    son bit de signe pour ne garder que 31 bits.
    //    Indication : unpack('N', $morceau)[1] & 0x7FFFFFFF

    // 5. Garder les $chiffres derniers chiffres (modulo), et compléter par des
    //    zéros à gauche : le code « 042917 » fait bien six caractères.
    //    Indication : str_pad(..., $chiffres, '0', STR_PAD_LEFT)

    throw new LogicException('hotp() reste à écrire');
}

/** Code TOTP (RFC 6238) valable à l'instant donné (secondes depuis 1970). */
function totp(string $cle, int $instant, int $chiffres = CHIFFRES): string
{
    // Le compteur est le numéro de la tranche de PERIODE secondes en cours :
    // division entière de l'instant par PERIODE (intdiv). Puis on appelle hotp().

    throw new LogicException('totp() reste à écrire');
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
    exit("Usage : php totp.php --test   ou   php totp.php <secret base32>\n");
}
if ($argv[1] === '--test') {
    exit(tester() ? 0 : 1);
}

$maintenant = time();
$code = totp(decoderBase32($argv[1]), $maintenant);
$reste = PERIODE - $maintenant % PERIODE;
echo "Code : $code   (valable encore $reste s)\n";
