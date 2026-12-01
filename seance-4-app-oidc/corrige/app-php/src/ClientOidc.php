<?php

declare(strict_types=1);

namespace App;

use RuntimeException;

/**
 * Le rôle de « client » OpenID Connect, tenu par notre application.
 *
 * En séance 1, Grafana tenait ce rôle et vous jouiez le parcours à la main avec
 * curl. Cette classe fait la même chose en PHP, avec une protection de plus :
 * PKCE (prononcer « pixy »), qui lie le code d'autorisation à celui qui l'a
 * demandé.
 */
final class ClientOidc
{
    public function __construct(
        private string $emetteur,
        private string $idClient,
        private string $adresseRetour,
    ) {
    }

    public static function depuisConfiguration(): self
    {
        return new self(Configuration::emetteur(), Configuration::idClient(), Configuration::adresseRetour());
    }

    /**
     * Produit une valeur imprévisible, utilisable dans une adresse.
     *
     * Sert deux fois par connexion : pour l'état (« state ») et pour le
     * vérificateur PKCE. random_bytes() puise dans le générateur aléatoire du
     * système ; rand() ou uniqid() seraient devinables.
     */
    public function genererAleatoire(int $octets = 32): string
    {
        return Base64Url::encoder(random_bytes($octets));
    }

    /**
     * Calcule le défi PKCE à partir du vérificateur.
     *
     * Le défi part dans le navigateur, à la vue de tous ; le vérificateur reste
     * dans la session, côté serveur. SHA-256 étant à sens unique, connaître le
     * défi ne permet pas de retrouver le vérificateur.
     */
    public function defiPkce(string $verificateur): string
    {
        // true : on veut les 32 octets bruts de l'empreinte, pas leur écriture
        // en 64 caractères hexadécimaux (même piège que pour le HMAC du TOTP).
        return Base64Url::encoder(hash('sha256', $verificateur, true));
    }

    /**
     * Construit l'adresse de Keycloak vers laquelle rediriger le navigateur.
     */
    public function adresseAutorisation(string $etat, string $defi): string
    {
        $parametres = [
            'client_id' => $this->idClient,
            'response_type' => 'code',
            'scope' => 'openid',
            'redirect_uri' => $this->adresseRetour,
            'state' => $etat,
            'code_challenge' => $defi,
            'code_challenge_method' => 'S256',
        ];

        // http_build_query encode chaque valeur : une adresse placée dans une
        // autre adresse ne doit pas en casser la structure.
        return $this->emetteur . '/protocol/openid-connect/auth?' . http_build_query($parametres);
    }

    /**
     * L'état revenu de Keycloak est-il celui que nous avions émis ?
     *
     * Sans ce contrôle, n'importe quel site pourrait envoyer le navigateur de
     * la victime sur notre page de retour avec un code de SON choix.
     */
    public function etatValide(?string $recu, ?string $attendu): bool
    {
        // hash_equals compare en temps constant : la durée de la comparaison ne
        // renseigne pas sur le nombre de caractères justes.
        return ($recu === null || $attendu === null) ? false : hash_equals($attendu, $recu);
    }

    /**
     * Échange le code d'autorisation contre les jetons.
     *
     * C'est l'appel direct, de serveur à serveur, de la séance 1. Notre client
     * est « public » : il n'a pas de secret. C'est le vérificateur PKCE qui
     * prouve que nous sommes bien ceux qui ont demandé ce code.
     *
     * @return array la réponse de Keycloak (access_token, id_token, expires_in…)
     *
     * @throws RuntimeException si Keycloak refuse le code
     */
    public function echangerCode(string $code, string $verificateur): array
    {
        $reponse = $this->poster($this->emetteur . '/protocol/openid-connect/token', [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->adresseRetour,
            'client_id' => $this->idClient,
            'code_verifier' => $verificateur,
        ]);

        if (isset($reponse['error'])) {
            throw new RuntimeException('Keycloak a refusé le code : ' . ($reponse['error_description'] ?? $reponse['error']));
        }
        if (!isset($reponse['access_token'], $reponse['id_token'])) {
            throw new RuntimeException('Réponse de Keycloak incomplète : jetons absents.');
        }

        return $reponse;
    }

    /**
     * Construit l'adresse de déconnexion de Keycloak.
     *
     * Le jeton d'identité sert de preuve : Keycloak sait ainsi quelle session
     * fermer, sans demander de confirmation à l'utilisateur.
     */
    public function adresseDeconnexion(string $jetonIdentite, string $adresseApres): string
    {
        return $this->emetteur . '/protocol/openid-connect/logout?' . http_build_query([
            'id_token_hint' => $jetonIdentite,
            'post_logout_redirect_uri' => $adresseApres,
        ]);
    }

    /**
     * Envoie un formulaire en POST et renvoie la réponse JSON décodée.
     *
     * @throws RuntimeException si le serveur ne répond pas
     */
    private function poster(string $adresse, array $champs): array
    {
        $reponse = Http::envoyer(
            'POST',
            $adresse,
            ['Content-Type: application/x-www-form-urlencoded'],
            http_build_query($champs),
        );

        $donnees = json_decode($reponse['corps'], true);

        return is_array($donnees) ? $donnees : [];
    }
}
