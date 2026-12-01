<?php

declare(strict_types=1);

namespace App;

use RuntimeException;

/**
 * Appels à l'API du parc, au nom de l'utilisateur connecté.
 *
 * Chaque requête porte le jeton d'accès dans l'en-tête « Authorization ».
 * En séances 7 et 8 du bloc 3, l'API reconnaissait l'appelant à sa clé
 * (en-tête X-API-KEY) ; ici, elle le reconnaît à son jeton.
 */
final class ClientApi
{
    public function __construct(
        private string $adresse,
        private string $jetonAcces,
    ) {
    }

    /**
     * @return array{code: int, donnees: array} le code HTTP et le JSON renvoyés
     */
    public function appeler(string $methode, string $chemin): array
    {
        try {
            $reponse = Http::envoyer($methode, $this->adresse . $chemin, ['Authorization: Bearer ' . $this->jetonAcces]);
        } catch (RuntimeException) {
            return ['code' => 0, 'donnees' => ['erreur' => "l'API ne répond pas"]];
        }

        $donnees = json_decode($reponse['corps'], true);

        return ['code' => $reponse['code'], 'donnees' => is_array($donnees) ? $donnees : []];
    }
}
