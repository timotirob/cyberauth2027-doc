<?php

declare(strict_types=1);

namespace App;

/**
 * Habillage commun des pages : en-tête, pied, page d'erreur.
 *
 * Toute donnée affichée passe par htmlspecialchars() : un nom d'utilisateur ou
 * un message d'erreur venu de l'extérieur ne doit jamais être interprété comme
 * du HTML.
 */
final class Page
{
    public static function debut(string $titre): void
    {
        $titre = htmlspecialchars($titre);
        echo <<<HTML
            <!DOCTYPE html>
            <html lang="fr">
            <head>
                <meta charset="utf-8">
                <title>{$titre} — Parc</title>
                <style>
                    body { font-family: system-ui, sans-serif; max-width: 52rem; margin: 2rem auto; padding: 0 1rem; line-height: 1.5; }
                    nav a { margin-right: 1rem; }
                    table { border-collapse: collapse; }
                    td, th { border: 1px solid #999; padding: .3rem .7rem; text-align: left; }
                    textarea { width: 100%; font-family: monospace; }
                    pre { background: #f2f2f2; padding: .7rem; overflow-x: auto; }
                    .erreur { color: #a00; font-weight: bold; }
                    .avertissement { background: #fff3cd; border-left: 4px solid #e0a800; padding: .5rem 1rem; }
                    form { display: inline; }
                </style>
            </head>
            <body>
            <nav>
                <a href="index.php">Accueil</a>
                <a href="serveurs.php">Serveurs</a>
                <a href="jeton.php">Laboratoire</a>
            </nav>
            <h1>{$titre}</h1>

            HTML;
    }

    public static function fin(): void
    {
        echo "</body>\n</html>\n";
    }

    /**
     * Affiche une page d'erreur complète et arrête le script.
     */
    public static function erreur(string $message, int $codeHttp = 400): never
    {
        http_response_code($codeHttp);
        self::debut('Erreur');
        echo '<p class="erreur">' . htmlspecialchars($message) . "</p>\n";
        echo '<p><a href="index.php">Retour à l\'accueil</a></p>' . "\n";
        self::fin();
        exit;
    }

    /**
     * Renvoie l'utilisateur connecté, ou l'envoie se connecter.
     *
     * @return array{identifiant: string, nom: string}
     */
    public static function exigerConnexion(): array
    {
        if (!isset($_SESSION['utilisateur'])) {
            header('Location: connexion.php');
            exit;
        }

        return $_SESSION['utilisateur'];
    }
}
