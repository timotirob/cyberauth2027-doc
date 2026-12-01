<?php

declare(strict_types=1);

namespace App;

use RuntimeException;

/**
 * Requêtes HTTP faites par l'application elle-même (de serveur à serveur).
 *
 * On emploie les flux HTTP de PHP et non l'extension curl. La raison est propre
 * à ce TP : curl considère d'office que tout nom en « .localhost » désigne la
 * machine locale, sans interroger le DNS. Dans un conteneur, il chercherait donc
 * Keycloak… dans le conteneur de l'application. Les flux de PHP, eux, demandent
 * au DNS de Docker, qui connaît l'alias keycloak.localhost.
 */
final class Http
{
    /**
     * @param string[] $enTetes en-têtes HTTP, sous la forme « Nom: valeur »
     *
     * @return array{code: int, corps: string} le code HTTP et le corps de la réponse
     *
     * @throws RuntimeException si le serveur ne répond pas
     */
    public static function envoyer(string $methode, string $adresse, array $enTetes = [], string $corps = ''): array
    {
        $contexte = stream_context_create(['http' => [
            'method' => $methode,
            'header' => implode("\r\n", $enTetes),
            'content' => $corps,
            'timeout' => 10,
            // Sans cette option, une réponse 400 ou 401 serait traitée comme une
            // panne, et l'on perdrait le message d'erreur du serveur.
            'ignore_errors' => true,
        ]]);

        $reponse = @file_get_contents($adresse, false, $contexte);
        if ($reponse === false) {
            throw new RuntimeException('Pas de réponse de ' . parse_url($adresse, PHP_URL_HOST));
        }

        // La première ligne de la réponse ressemble à « HTTP/1.1 200 OK ».
        $premiereLigne = http_get_last_response_headers()[0] ?? '';
        $code = preg_match('#^HTTP/\S+ (\d{3})#', $premiereLigne, $trouve) ? (int) $trouve[1] : 0;

        return ['code' => $code, 'corps' => $reponse];
    }
}
