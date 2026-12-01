<?php

declare(strict_types=1);

use App\ClientOidc;
use App\Configuration;

require __DIR__ . '/../src/amorce.php';

/*
 * Deux sessions sont à fermer (séance 3) : la nôtre, puis celle de Keycloak.
 * Fermer seulement la nôtre laisserait un clic suffire pour rentrer.
 */
$jetonIdentite = $_SESSION['jeton_identite'] ?? null;

// 1. Notre session : on vide les données, puis on détruit la session elle-même.
$_SESSION = [];
session_destroy();

// 2. Celle de Keycloak, qui renverra ensuite le navigateur sur notre accueil.
$destination = ($jetonIdentite === null)
    ? Configuration::adresseAccueil()
    : ClientOidc::depuisConfiguration()->adresseDeconnexion($jetonIdentite, Configuration::adresseAccueil());

header('Location: ' . $destination);
