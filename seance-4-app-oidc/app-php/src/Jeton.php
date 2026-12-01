<?php

declare(strict_types=1);

namespace App;

/**
 * Lecture du contenu d'un jeton JWT, SANS vérification de sa signature.
 *
 * L'application ne s'en sert que pour AFFICHER (nom de l'utilisateur, rôles) des
 * jetons qu'elle vient de recevoir directement de Keycloak. Elle ne décide rien
 * sur cette base : c'est l'API qui vérifie le jeton avant d'agir
 * (voir api/src/VerificateurJeton.php).
 */
final class Jeton
{
    /**
     * @return array le contenu (deuxième partie) du jeton, ou un tableau vide
     *               s'il est illisible
     */
    public static function contenu(string $jeton): array
    {
        $parties = explode('.', $jeton);
        $contenu = (count($parties) === 3) ? json_decode(Base64Url::decoder($parties[1]), true) : null;

        return is_array($contenu) ? $contenu : [];
    }

    /**
     * @return string[] les rôles de realm portés par le jeton d'accès
     */
    public static function roles(string $jetonAcces): array
    {
        return self::contenu($jetonAcces)['realm_access']['roles'] ?? [];
    }
}
