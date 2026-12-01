<?php

declare(strict_types=1);

namespace App;

/**
 * Encodage base64url : le base64 « sûr dans une adresse web ».
 *
 * Le base64 ordinaire emploie « + », « / » et « = », qui ont un sens particulier
 * dans une adresse. Le base64url les remplace par « - » et « _ » et supprime les
 * « = » de fin. C'est l'encodage des jetons JWT et du défi PKCE.
 */
final class Base64Url
{
    public static function encoder(string $octets): string
    {
        return rtrim(strtr(base64_encode($octets), '+/', '-_'), '=');
    }

    /**
     * @return string les octets décodés, ou une chaîne vide si le texte n'est
     *                pas du base64url valide
     */
    public static function decoder(string $texte): string
    {
        $base64 = strtr($texte, '-_', '+/');
        // base64_decode attend une longueur multiple de 4 : on rétablit les « = ».
        $reste = strlen($base64) % 4;
        $base64 .= ($reste === 0) ? '' : str_repeat('=', 4 - $reste);

        $octets = base64_decode($base64, true);

        return ($octets === false) ? '' : $octets;
    }
}
