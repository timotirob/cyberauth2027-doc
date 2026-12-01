<?php

declare(strict_types=1);

namespace App;

/**
 * Vérifie un jeton d'accès avant que l'API n'agisse.
 *
 * Un jeton se lit sans aucun secret (séance 1) : n'importe qui peut donc en
 * fabriquer un. Ce qui distingue un vrai jeton d'un faux, c'est la signature de
 * Keycloak — encore faut-il la vérifier, et vérifier tout le reste.
 *
 * Aucun appel à Keycloak ni à une base de données : tout ce qu'il faut est dans
 * le jeton et dans la clé publique. C'est la différence avec la clé d'API des
 * séances 7 et 8, qu'il fallait rechercher en base à chaque requête.
 */
final class VerificateurJeton
{
    /**
     * @param string $clePublique la clé publique de Keycloak, au format PEM
     * @param string $emetteur    l'émetteur attendu (l'adresse du realm)
     * @param string $client      l'application pour laquelle le jeton doit avoir été émis
     */
    public function __construct(
        private string $clePublique,
        private string $emetteur,
        private string $client,
    ) {
    }

    /**
     * Vérifie le jeton et renvoie son contenu.
     *
     * @param int|null $maintenant l'heure à considérer (pour les tests) ;
     *                             par défaut, l'heure du serveur
     *
     * @return array le contenu du jeton, auquel on peut désormais se fier
     *
     * @throws JetonInvalide au premier contrôle qui échoue
     */
    public function verifier(string $jeton, ?int $maintenant = null): array
    {
        $maintenant = ($maintenant === null) ? time() : $maintenant;

        // 1. La forme : trois parties séparées par des points.
        $parties = explode('.', $jeton);
        if (count($parties) !== 3) {
            throw new JetonInvalide('jeton mal formé');
        }
        [$enTete64, $contenu64, $signature64] = $parties;

        // 2. L'algorithme : c'est NOUS qui décidons lequel est accepté, pas le
        //    jeton. Sinon, il suffirait d'annoncer « none » pour se dispenser de
        //    signature.
        $enTete = json_decode(Base64Url::decoder($enTete64), true);
        if (!is_array($enTete) || ($enTete['alg'] ?? '') !== 'RS256') {
            throw new JetonInvalide('algorithme de signature refusé');
        }

        // 3. La signature : elle porte sur le texte « en-tête.contenu », tel qu'il
        //    figure dans le jeton. openssl_verify renvoie 1 (juste), 0 (fausse) ou
        //    -1 (erreur) : seul 1 est acceptable.
        $signature = Base64Url::decoder($signature64);
        $verdict = openssl_verify($enTete64 . '.' . $contenu64, $signature, $this->clePublique, OPENSSL_ALGO_SHA256);
        if ($verdict !== 1) {
            throw new JetonInvalide('signature invalide');
        }

        // À partir d'ici, le contenu vient bien de Keycloak et n'a pas été modifié.
        $contenu = json_decode(Base64Url::decoder($contenu64), true);
        if (!is_array($contenu)) {
            throw new JetonInvalide('contenu illisible');
        }

        // 4. L'expiration : un jeton authentique mais périmé ne vaut plus rien.
        if (($contenu['exp'] ?? 0) <= $maintenant) {
            throw new JetonInvalide('jeton expiré');
        }

        // 5. L'émetteur : notre realm, et pas un autre realm du même serveur.
        if (($contenu['iss'] ?? '') !== $this->emetteur) {
            throw new JetonInvalide('émetteur inattendu');
        }

        // 6. Le destinataire : un jeton émis pour une autre application du realm
        //    est authentique, mais il ne nous était pas destiné.
        if (($contenu['azp'] ?? '') !== $this->client) {
            throw new JetonInvalide('jeton émis pour une autre application');
        }

        return $contenu;
    }

    /**
     * Le contenu (déjà vérifié) porte-t-il ce rôle de realm ?
     */
    public function aLeRole(array $contenu, string $role): bool
    {
        // true : comparaison stricte, pour qu'aucune conversion de type ne fasse
        // passer une valeur pour une autre.
        return in_array($role, $contenu['realm_access']['roles'] ?? [], true);
    }
}
