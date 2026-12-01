<?php

declare(strict_types=1);

namespace App;

use LogicException;
use RuntimeException;

/**
 * Le rôle de « client » OpenID Connect, tenu par notre application.
 *
 * En séance 1, Grafana tenait ce rôle et vous jouiez le parcours à la main avec
 * curl. Cette classe fait la même chose en PHP, avec une protection de plus :
 * PKCE (prononcer « pixy »), qui lie le code d'autorisation à celui qui l'a
 * demandé.
 *
 * QUATRE MÉTHODES SONT À ÉCRIRE : defiPkce(), adresseAutorisation(),
 * etatValide() et echangerCode(). Vérifiez-les au fur et à mesure avec :
 *
 *   docker compose run --rm appli php tests/tester.php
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
        // À ÉCRIRE (partie 2, étape 1)
        //   1. calculer l'empreinte SHA-256 du vérificateur, en octets BRUTS ;
        //   2. l'encoder en base64url (classe Base64Url).
        throw new LogicException('À écrire : ClientOidc::defiPkce()');
    }

    /**
     * Construit l'adresse de Keycloak vers laquelle rediriger le navigateur.
     */
    public function adresseAutorisation(string $etat, string $defi): string
    {
        // À ÉCRIRE (partie 2, étape 2)
        //   Adresse : $this->emetteur suivi de /protocol/openid-connect/auth
        //   Sept paramètres : client_id, response_type, scope, redirect_uri, state,
        //   code_challenge, code_challenge_method.
        //   http_build_query() assemble et encode les paramètres.
        throw new LogicException('À écrire : ClientOidc::adresseAutorisation()');
    }

    /**
     * L'état revenu de Keycloak est-il celui que nous avions émis ?
     *
     * Sans ce contrôle, n'importe quel site pourrait envoyer le navigateur de
     * la victime sur notre page de retour avec un code de SON choix.
     */
    public function etatValide(?string $recu, ?string $attendu): bool
    {
        // À ÉCRIRE (partie 2, étape 3)
        //   Refuser si l'une des deux valeurs est absente (null) ; sinon comparer
        //   avec hash_equals(). Un opérateur ternaire suffit.
        throw new LogicException('À écrire : ClientOidc::etatValide()');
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
        // À ÉCRIRE (partie 2, étape 4)
        //   1. envoyer avec $this->poster() les cinq champs de l'échange à
        //      $this->emetteur suivi de /protocol/openid-connect/token :
        //      grant_type, code, redirect_uri, client_id, code_verifier ;
        //   2. si la réponse contient « error », lever une RuntimeException qui
        //      reprend error_description ;
        //   3. si access_token ou id_token manque, lever une RuntimeException ;
        //   4. renvoyer la réponse.
        throw new LogicException('À écrire : ClientOidc::echangerCode()');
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
