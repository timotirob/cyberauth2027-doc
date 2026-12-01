<?php

declare(strict_types=1);

/*
 * Tests de VerificateurJeton.
 *
 *   docker compose run --rm api php tests/tester.php
 *
 * Aucun réseau n'est nécessaire. Le test fabrique sa propre paire de clés et
 * signe ses propres jetons : il joue le rôle de Keycloak. La clé privée n'existe
 * que le temps du test ; elle n'est écrite nulle part.
 */

use App\Base64Url;
use App\JetonInvalide;
use App\VerificateurJeton;

require __DIR__ . '/../src/chargeur.php';

const EMETTEUR = 'http://keycloak.localhost:8080/realms/sio2';
const MAINTENANT = 1_800_000_000;

$echecs = 0;

function controler(string $libelle, bool $juste): void
{
    global $echecs;
    echo ($juste ? '  [OK]    ' : '  [ÉCHEC] ') . $libelle . "\n";
    $echecs += $juste ? 0 : 1;
}

/**
 * Fabrique un jeton signé par la clé privée du test.
 */
function fabriquer(OpenSSLAsymmetricKey $clePrivee, array $contenu, array $enTete = ['alg' => 'RS256', 'typ' => 'JWT']): string
{
    $aSigner = Base64Url::encoder(json_encode($enTete)) . '.' . Base64Url::encoder(json_encode($contenu));
    openssl_sign($aSigner, $signature, $clePrivee, OPENSSL_ALGO_SHA256);

    return $aSigner . '.' . Base64Url::encoder($signature);
}

/**
 * Le jeton est-il accepté ? Renvoie « accepté » ou le motif du refus.
 */
function verdict(VerificateurJeton $verificateur, string $jeton): string
{
    try {
        $verificateur->verifier($jeton, MAINTENANT);

        return 'accepté';
    } catch (JetonInvalide $erreur) {
        return $erreur->getMessage();
    } catch (Throwable $erreur) {
        return 'ERREUR PHP : ' . $erreur->getMessage();
    }
}

$clePrivee = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
$clePublique = openssl_pkey_get_details($clePrivee)['key'];
$autreCle = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);

$verificateur = new VerificateurJeton($clePublique, EMETTEUR, 'parc');

$contenu = [
    'exp' => MAINTENANT + 300,
    'iat' => MAINTENANT,
    'iss' => EMETTEUR,
    'azp' => 'parc',
    'preferred_username' => 'bob',
    'realm_access' => ['roles' => ['editeur']],
];
$bon = fabriquer($clePrivee, $contenu);
[$enTete64, $contenu64, $signature64] = explode('.', $bon);

echo "== Un jeton authentique ==\n";
$v = verdict($verificateur, $bon);
controler("jeton valide : accepté ($v)", $v === 'accepté');
try {
    $lu = $verificateur->verifier($bon, MAINTENANT);
    controler('verifier() renvoie le contenu du jeton', ($lu['preferred_username'] ?? null) === 'bob');
    controler('aLeRole : bob est « editeur »', $verificateur->aLeRole($lu, 'editeur') === true);
    controler('aLeRole : bob n\'est pas « administrateur »', $verificateur->aLeRole($lu, 'administrateur') === false);
} catch (Throwable $erreur) {
    controler('lecture du contenu — ' . $erreur->getMessage(), false);
}

echo "== Des jetons à refuser ==\n";
$cas = [
    'deux parties seulement' => $enTete64 . '.' . $contenu64,
    'contenu modifié (rôle ajouté), signature conservée' => $enTete64 . '.'
        . Base64Url::encoder(json_encode(['realm_access' => ['roles' => ['administrateur']]] + $contenu)) . '.' . $signature64,
    'algorithme « none », sans signature' => Base64Url::encoder(json_encode(['alg' => 'none'])) . '.' . $contenu64 . '.',
    'signé par une autre clé' => fabriquer($autreCle, $contenu),
    'expiré depuis une seconde' => fabriquer($clePrivee, ['exp' => MAINTENANT - 1] + $contenu),
    'expirant à l\'instant même' => fabriquer($clePrivee, ['exp' => MAINTENANT] + $contenu),
    'sans date d\'expiration' => fabriquer($clePrivee, array_diff_key($contenu, ['exp' => 0])),
    'émis par un autre realm' => fabriquer($clePrivee, ['iss' => 'http://keycloak.localhost:8080/realms/autre'] + $contenu),
    'émis pour une autre application' => fabriquer($clePrivee, ['azp' => 'grafana'] + $contenu),
];
foreach ($cas as $libelle => $jeton) {
    $v = verdict($verificateur, $jeton);
    controler("$libelle : refusé ($v)", $v !== 'accepté' && !str_starts_with($v, 'ERREUR PHP'));
}

echo "\n" . ($echecs === 0 ? 'Tout est juste.' : "$echecs contrôle(s) en échec.") . "\n";
exit($echecs === 0 ? 0 : 1);
