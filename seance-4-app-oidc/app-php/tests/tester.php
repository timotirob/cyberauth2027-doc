<?php

declare(strict_types=1);

/*
 * Tests des méthodes de ClientOidc que vous écrivez.
 *
 *   docker compose run --rm appli php tests/tester.php
 *
 * Aucun réseau n'est nécessaire : ces tests ne contactent pas Keycloak.
 */

use App\ClientOidc;

spl_autoload_register(function (string $classe): void {
    require __DIR__ . '/../src/' . substr($classe, strlen('App\\')) . '.php';
});

$echecs = 0;

function controler(string $libelle, bool $juste): void
{
    global $echecs;
    echo ($juste ? '  [OK]    ' : '  [ÉCHEC] ') . $libelle . "\n";
    $echecs += $juste ? 0 : 1;
}

/**
 * Exécute un contrôle sans s'arrêter si la méthode n'est pas encore écrite.
 */
function essayer(string $libelle, callable $controle): void
{
    try {
        controler($libelle, $controle() === true);
    } catch (Throwable $erreur) {
        controler($libelle . ' — ' . $erreur->getMessage(), false);
    }
}

$client = new ClientOidc('http://keycloak.localhost:8080/realms/sio2', 'parc', 'http://localhost:8000/retour.php');

echo "== Défi PKCE ==\n";
// Exemple officiel de la RFC 7636 (annexe B).
essayer('defiPkce : exemple de la RFC 7636', fn () => $client->defiPkce('dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk')
    === 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM');
essayer('defiPkce : 43 caractères, sans « = », « + » ni « / »', fn () => preg_match('/^[A-Za-z0-9_-]{43}$/', $client->defiPkce('un-verificateur-quelconque')) === 1);

echo "== Adresse d'autorisation ==\n";
essayer('elle mène au point d\'autorisation de Keycloak', fn () => str_starts_with(
    $client->adresseAutorisation('etat-de-test', 'defi-de-test'),
    'http://keycloak.localhost:8080/realms/sio2/protocol/openid-connect/auth?'
));
essayer('elle porte les sept paramètres attendus', function () use ($client) {
    parse_str((string) parse_url($client->adresseAutorisation('etat-de-test', 'defi-de-test'), PHP_URL_QUERY), $parametres);
    ksort($parametres);

    return $parametres === [
        'client_id' => 'parc',
        'code_challenge' => 'defi-de-test',
        'code_challenge_method' => 'S256',
        'redirect_uri' => 'http://localhost:8000/retour.php',
        'response_type' => 'code',
        'scope' => 'openid',
        'state' => 'etat-de-test',
    ];
});
essayer('l\'adresse de retour y est encodée', fn () => str_contains(
    $client->adresseAutorisation('e', 'd'),
    'redirect_uri=http%3A%2F%2Flocalhost%3A8000%2Fretour.php'
));

echo "== Contrôle de l'état ==\n";
essayer('état identique : accepté', fn () => $client->etatValide('abc123', 'abc123') === true);
essayer('état différent : refusé', fn () => $client->etatValide('abc124', 'abc123') === false);
essayer('état absent de la réponse : refusé', fn () => $client->etatValide(null, 'abc123') === false);
essayer('aucun état en session : refusé', fn () => $client->etatValide('abc123', null) === false);
essayer('rien des deux côtés : refusé', fn () => $client->etatValide(null, null) === false);

echo "\n" . ($echecs === 0 ? 'Tout est juste.' : "$echecs contrôle(s) en échec.") . "\n";
exit($echecs === 0 ? 0 : 1);
