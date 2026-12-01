<?php

declare(strict_types=1);

namespace App;

use RuntimeException;

/**
 * La clé publique avec laquelle Keycloak signe ses jetons.
 *
 * Keycloak signe avec sa clé PRIVÉE, qu'il ne communique à personne. La clé
 * PUBLIQUE correspondante est, comme son nom l'indique, publiée : n'importe qui
 * peut vérifier une signature, personne d'autre ne peut en produire.
 */
final class ClePublique
{
    /**
     * Lit la clé publique du realm et la met au format PEM attendu par OpenSSL.
     *
     * Une API réelle la garderait en mémoire quelques minutes au lieu de la
     * redemander à chaque requête.
     *
     * @param string $emetteur l'adresse du realm, par exemple
     *                         http://keycloak.localhost:8080/realms/sio2
     *
     * @throws RuntimeException si Keycloak ne répond pas
     */
    public static function duRealm(string $emetteur): string
    {
        $reponse = @file_get_contents($emetteur);
        $realm = ($reponse === false) ? null : json_decode($reponse, true);

        if (!isset($realm['public_key'])) {
            throw new RuntimeException('Clé publique de Keycloak introuvable à l\'adresse ' . $emetteur);
        }

        return self::enPem($realm['public_key']);
    }

    /**
     * Habille une clé en base64 de l'en-tête et du pied PEM, par lignes de 64.
     */
    public static function enPem(string $cleBase64): string
    {
        return "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split($cleBase64, 64, "\n")
            . "-----END PUBLIC KEY-----\n";
    }
}
