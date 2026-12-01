<?php

declare(strict_types=1);

use App\ClientOidc;
use App\Jeton;
use App\Page;

require __DIR__ . '/../src/amorce.php';

/*
 * Retour de Keycloak : le navigateur revient avec un code et l'état.
 */
$client = ClientOidc::depuisConfiguration();

// L'état et le vérificateur ne servent qu'une fois : on les retire de la session
// avant tout contrôle, pour qu'une seconde tentative échoue forcément.
$etatAttendu = $_SESSION['oidc_etat'] ?? null;
$verificateur = $_SESSION['oidc_verificateur'] ?? null;
unset($_SESSION['oidc_etat'], $_SESSION['oidc_verificateur']);

if (isset($_GET['error'])) {
    Page::erreur('Keycloak a refusé la connexion : ' . $_GET['error']);
}

if (!$client->etatValide($_GET['state'] ?? null, $etatAttendu)) {
    Page::erreur("État invalide : cette réponse ne correspond à aucune demande de connexion faite depuis ce navigateur.");
}

if (!isset($_GET['code']) || $verificateur === null) {
    Page::erreur('Réponse incomplète : code absent.');
}

try {
    $jetons = $client->echangerCode($_GET['code'], $verificateur);
} catch (RuntimeException $erreur) {
    Page::erreur($erreur->getMessage());
}

// Nouvel identifiant de session au moment où l'on passe d'anonyme à connecté :
// un identifiant connu d'un attaquant avant la connexion devient inutilisable.
session_regenerate_id(true);

// Le jeton d'identité dit QUI vient de se connecter. Il nous arrive directement
// de Keycloak (pas par le navigateur) : on peut le lire sans autre contrôle.
$identite = Jeton::contenu($jetons['id_token']);

$_SESSION['utilisateur'] = [
    'identifiant' => $identite['preferred_username'] ?? 'inconnu',
    'nom' => $identite['name'] ?? ($identite['preferred_username'] ?? 'inconnu'),
];
$_SESSION['jeton_acces'] = $jetons['access_token'];
$_SESSION['jeton_identite'] = $jetons['id_token'];

header('Location: index.php');
