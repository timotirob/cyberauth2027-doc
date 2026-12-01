<?php

declare(strict_types=1);

namespace App;

/**
 * Réglages de l'application, lus dans les variables d'environnement.
 *
 * Aucune adresse n'est écrite « en dur » dans les pages : le même code tourne
 * sur un poste de TP comme en production, seul l'environnement change
 * (voir environnement/compose.yaml).
 */
final class Configuration
{
    /**
     * Lit une variable d'environnement, avec une valeur de repli.
     */
    public static function lire(string $nom, string $defaut): string
    {
        $valeur = getenv($nom);

        return ($valeur === false || $valeur === '') ? $defaut : $valeur;
    }

    /** L'émetteur des jetons : l'adresse du realm, telle que Keycloak l'annonce. */
    public static function emetteur(): string
    {
        return self::lire('OIDC_EMETTEUR', 'http://keycloak.localhost:8080/realms/sio2');
    }

    /** L'identifiant de cette application dans Keycloak (son « client »). */
    public static function idClient(): string
    {
        return self::lire('OIDC_CLIENT', 'parc');
    }

    /** L'adresse où Keycloak renvoie le navigateur après la connexion. */
    public static function adresseRetour(): string
    {
        return self::lire('OIDC_RETOUR', 'http://localhost:8000/retour.php');
    }

    /** L'adresse où Keycloak renvoie le navigateur après la déconnexion. */
    public static function adresseAccueil(): string
    {
        return self::lire('APPLI_ACCUEIL', 'http://localhost:8000/');
    }

    /** L'adresse de l'API, vue depuis le conteneur de l'application. */
    public static function adresseApi(): string
    {
        return self::lire('API_ADRESSE', 'http://api:8000');
    }
}
