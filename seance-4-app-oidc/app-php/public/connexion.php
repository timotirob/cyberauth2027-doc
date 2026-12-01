<?php

declare(strict_types=1);

use App\ClientOidc;

require __DIR__ . '/../src/amorce.php';

/*
 * Départ du parcours « authorization code » : on envoie le navigateur chez
 * Keycloak. Deux valeurs aléatoires sont rangées dans la session, côté serveur :
 *  - l'état, que Keycloak nous rendra tel quel ;
 *  - le vérificateur PKCE, dont seul le défi (son empreinte) part dans l'adresse.
 */
$client = ClientOidc::depuisConfiguration();

$_SESSION['oidc_etat'] = $client->genererAleatoire();
$_SESSION['oidc_verificateur'] = $client->genererAleatoire();

$defi = $client->defiPkce($_SESSION['oidc_verificateur']);

header('Location: ' . $client->adresseAutorisation($_SESSION['oidc_etat'], $defi));
