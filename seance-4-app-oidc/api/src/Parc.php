<?php

declare(strict_types=1);

namespace App;

/**
 * Le parc de serveurs. Pour ce TP, il tient en mémoire : le sujet est la
 * vérification du jeton, pas l'accès aux données.
 */
final class Parc
{
    private const SERVEURS = [
        ['numero' => 1, 'nom' => 'srv-web-01', 'role' => 'serveur web'],
        ['numero' => 2, 'nom' => 'srv-bdd-01', 'role' => 'base de données'],
        ['numero' => 3, 'nom' => 'srv-sauv-01', 'role' => 'sauvegardes'],
    ];

    /**
     * @return array<int, array{numero: int, nom: string, role: string}>
     */
    public static function lister(): array
    {
        return self::SERVEURS;
    }

    /**
     * @return array{numero: int, nom: string, role: string}|null le serveur, ou
     *                                                            null s'il n'existe pas
     */
    public static function trouver(int $numero): ?array
    {
        foreach (self::SERVEURS as $serveur) {
            if ($serveur['numero'] === $numero) {
                return $serveur;
            }
        }

        return null;
    }
}
