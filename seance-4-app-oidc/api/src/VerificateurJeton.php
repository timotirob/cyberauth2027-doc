<?php

declare(strict_types=1);

namespace App;

use LogicException;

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
 *
 * DEUX MÉTHODES SONT À ÉCRIRE : verifier() et aLeRole(). Vérifiez-les avec :
 *
 *   docker compose run --rm api php tests/tester.php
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

        // À ÉCRIRE (partie 3) : six contrôles, dans cet ordre. Au premier qui
        // échoue, lever une exception : throw new JetonInvalide('motif');
        //
        // 1. La forme : le jeton compte trois parties séparées par des points.
        //
        // 2. L'algorithme : l'en-tête décodé annonce « RS256 », et rien d'autre.
        //
        // 3. La signature : openssl_verify() sur le texte « en-tête.contenu »,
        //    avec la signature décodée, $this->clePublique et
        //    OPENSSL_ALGO_SHA256. Seule la valeur 1 est acceptable.
        //
        // 4. L'expiration : « exp » est strictement postérieur à $maintenant.
        //
        // 5. L'émetteur : « iss » vaut $this->emetteur.
        //
        // 6. Le destinataire : « azp » vaut $this->client.
        //
        // Puis renvoyer le contenu décodé.
        throw new LogicException('À écrire : VerificateurJeton::verifier()');
    }

    /**
     * Le contenu (déjà vérifié) porte-t-il ce rôle de realm ?
     */
    public function aLeRole(array $contenu, string $role): bool
    {
        // À ÉCRIRE (partie 3) : les rôles sont dans $contenu['realm_access']['roles'],
        // qui peut être absent. in_array(), en comparaison stricte.
        throw new LogicException('À écrire : VerificateurJeton::aLeRole()');
    }
}
