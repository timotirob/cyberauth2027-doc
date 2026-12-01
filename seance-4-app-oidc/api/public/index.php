<?php

declare(strict_types=1);

use App\ClePublique;
use App\JetonInvalide;
use App\Parc;
use App\VerificateurJeton;

require __DIR__ . '/../src/chargeur.php';

/*
 * API du parc de serveurs.
 *
 *   GET  /serveurs                     liste : tout utilisateur connecté
 *   POST /serveurs/{numero}/redemarrage  réservé au rôle « administrateur »
 *
 * L'API ne connaît aucun mot de passe et n'a aucune session : chaque requête
 * doit apporter un jeton d'accès, vérifié avant toute chose.
 */

/**
 * Envoie une réponse JSON et arrête le script.
 */
function repondre(int $codeHttp, array $donnees): never
{
    http_response_code($codeHttp);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
    exit;
}

/**
 * Lit une variable d'environnement, avec une valeur de repli.
 */
function reglage(string $nom, string $defaut): string
{
    $valeur = getenv($nom);

    return ($valeur === false || $valeur === '') ? $defaut : $valeur;
}

// Une erreur imprévue ne doit pas s'afficher telle quelle : son détail renseigne
// un attaquant (chemins, noms de classes). Il va dans le journal du serveur
// (docker logs kc_api) ; l'appelant ne reçoit qu'un message neutre.
// Seule exception, le temps du TP : une méthode « À écrire » s'annonce clairement.
set_exception_handler(function (Throwable $erreur): never {
    if ($erreur instanceof LogicException) {
        repondre(501, ['erreur' => $erreur->getMessage()]);
    }
    error_log('ERREUR ' . get_class($erreur) . ' : ' . $erreur->getMessage());
    repondre(500, ['erreur' => 'erreur interne']);
});

$emetteur = reglage('OIDC_EMETTEUR', 'http://keycloak.localhost:8080/realms/sio2');
$client = reglage('OIDC_CLIENT', 'parc');

// --- 1. Authentification : qui appelle ? -------------------------------------
$enTete = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if (!str_starts_with($enTete, 'Bearer ')) {
    repondre(401, ['erreur' => 'jeton absent']);
}

try {
    $verificateur = new VerificateurJeton(ClePublique::duRealm($emetteur), $emetteur, $client);
    $contenu = $verificateur->verifier(substr($enTete, strlen('Bearer ')));
} catch (JetonInvalide $erreur) {
    repondre(401, ['erreur' => $erreur->getMessage()]);
} catch (RuntimeException $erreur) {
    repondre(503, ['erreur' => $erreur->getMessage()]);
}

$demandeur = $contenu['preferred_username'] ?? 'inconnu';

// --- 2. Routage et autorisation : a-t-il le droit ? --------------------------
$methode = $_SERVER['REQUEST_METHOD'];
$chemin = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if ($methode === 'GET' && $chemin === '/serveurs') {
    repondre(200, ['demandeur' => $demandeur, 'serveurs' => Parc::lister()]);
}

if ($methode === 'POST' && preg_match('#^/serveurs/(\d+)/redemarrage$#', $chemin, $trouve)) {
    if (!$verificateur->aLeRole($contenu, 'administrateur')) {
        // Évènement sensible : on le consigne (docker logs kc_api). On note QUI
        // et QUOI — jamais le jeton, qui est un secret tant qu'il n'a pas expiré.
        error_log("REFUS redemarrage serveur {$trouve[1]} demande par $demandeur");
        repondre(403, ['erreur' => 'rôle « administrateur » requis']);
    }

    $serveur = Parc::trouver((int) $trouve[1]);
    if ($serveur === null) {
        repondre(404, ['erreur' => 'serveur inconnu']);
    }

    error_log("redemarrage serveur {$serveur['nom']} demande par $demandeur");
    repondre(200, ['message' => "Redémarrage de {$serveur['nom']} demandé par $demandeur."]);
}

repondre(404, ['erreur' => 'route inconnue']);
