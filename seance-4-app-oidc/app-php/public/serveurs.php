<?php

declare(strict_types=1);

use App\ClientApi;
use App\Configuration;
use App\Page;

require __DIR__ . '/../src/amorce.php';

Page::exigerConnexion();

/*
 * Cette page n'a aucun droit propre : elle transmet à l'API le jeton d'accès de
 * l'utilisateur, et c'est l'API qui décide. Le bouton « Redémarrer » est proposé
 * à tout le monde ; un utilisateur sans le rôle voulu recevra un refus de l'API.
 */
$api = new ClientApi(Configuration::adresseApi(), $_SESSION['jeton_acces']);

$message = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // (int) : l'identifiant vient d'un formulaire ; on n'en garde qu'un nombre.
    $numero = (int) ($_POST['numero'] ?? 0);
    $reponse = $api->appeler('POST', '/serveurs/' . $numero . '/redemarrage');
    $message = ($reponse['code'] === 200)
        ? $reponse['donnees']['message']
        : 'Refus de l\'API (HTTP ' . $reponse['code'] . ') : ' . ($reponse['donnees']['erreur'] ?? 'erreur inconnue');
}

$reponse = $api->appeler('GET', '/serveurs');

Page::debut('Serveurs');

if ($message !== null) {
    echo '<p><strong>' . htmlspecialchars($message) . "</strong></p>\n";
}

if ($reponse['code'] !== 200 || !isset($reponse['donnees']['serveurs'])) {
    echo '<p class="erreur">L\'API a répondu HTTP ' . $reponse['code'] . ' : '
        . htmlspecialchars($reponse['donnees']['erreur'] ?? 'réponse illisible') . "</p>\n";
    if ($reponse['code'] === 401) {
        // Un jeton d'accès ne vit que quelques minutes, et cette application ne
        // le renouvelle pas. La session ouverte chez Keycloak, elle, dure : se
        // reconnecter ne redemande pas de mot de passe.
        echo '<p><a href="connexion.php">Se reconnecter</a> pour obtenir un nouveau jeton.</p>' . "\n";
    }
} else {
    echo "<table>\n<tr><th>N°</th><th>Nom</th><th>Rôle</th><th></th></tr>\n";
    foreach ($reponse['donnees']['serveurs'] as $serveur) {
        echo '<tr><td>' . (int) $serveur['numero'] . '</td>'
            . '<td>' . htmlspecialchars($serveur['nom']) . '</td>'
            . '<td>' . htmlspecialchars($serveur['role']) . '</td>'
            . '<td><form method="post"><input type="hidden" name="numero" value="' . (int) $serveur['numero'] . '">'
            . '<button>Redémarrer</button></form></td></tr>' . "\n";
    }
    echo "</table>\n";
}

Page::fin();
