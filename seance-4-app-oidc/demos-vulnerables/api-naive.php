<?php

declare(strict_types=1);

/*
 * ===========================================================================
 *  ATTENTION — CODE VOLONTAIREMENT VULNÉRABLE
 * ===========================================================================
 *  Cette API « naïve » sert de cible au volet attaque de la séance 4. Sa
 *  vérification des jetons contient plusieurs failles, que vous devez trouver.
 *
 *  NE JAMAIS la recopier, ni s'en inspirer. La version à suivre est
 *  api/src/VerificateurJeton.php.
 * ===========================================================================
 *
 * Mêmes routes que l'API du parc :
 *   GET  /serveurs
 *   POST /serveurs/{numero}/redemarrage     (rôle « administrateur »)
 */

use App\Base64Url;
use App\ClePublique;
use App\Parc;

require '/app/src/chargeur.php';

function repondre(int $codeHttp, array $donnees): never
{
    http_response_code($codeHttp);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
    exit;
}

/**
 * Vérification naïve d'un jeton. Renvoie son contenu, ou null s'il est refusé.
 */
function verifierNaivement(string $jeton, string $clePublique): ?array
{
    $parties = explode('.', $jeton);
    if (count($parties) !== 3) {
        return null;
    }

    $enTete = json_decode(Base64Url::decoder($parties[0]), true);
    $contenu = json_decode(Base64Url::decoder($parties[1]), true);

    if ($enTete['alg'] === 'RS256') {
        $signature = Base64Url::decoder($parties[2]);
        $verdict = openssl_verify($parties[0] . '.' . $parties[1], $signature, $clePublique, OPENSSL_ALGO_SHA256);
        if ($verdict === 0) {
            return null;
        }
    }

    return $contenu;
}

$emetteur = getenv('OIDC_EMETTEUR') ?: 'http://keycloak.localhost:8080/realms/sio2';

$enTete = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
$contenu = str_starts_with($enTete, 'Bearer ')
    ? verifierNaivement(substr($enTete, 7), ClePublique::duRealm($emetteur))
    : null;

if ($contenu === null) {
    repondre(401, ['erreur' => 'jeton refusé']);
}

$demandeur = $contenu['preferred_username'] ?? 'inconnu';
$methode = $_SERVER['REQUEST_METHOD'];
$chemin = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if ($methode === 'GET' && $chemin === '/serveurs') {
    repondre(200, ['demandeur' => $demandeur, 'serveurs' => Parc::lister()]);
}

if ($methode === 'POST' && preg_match('#^/serveurs/(\d+)/redemarrage$#', $chemin, $trouve)) {
    if (!in_array('administrateur', $contenu['realm_access']['roles'] ?? [])) {
        repondre(403, ['erreur' => 'rôle « administrateur » requis']);
    }
    $serveur = Parc::trouver((int) $trouve[1]);
    if ($serveur === null) {
        repondre(404, ['erreur' => 'serveur inconnu']);
    }
    repondre(200, ['message' => "Redémarrage de {$serveur['nom']} demandé par $demandeur."]);
}

repondre(404, ['erreur' => 'route inconnue']);
