<?php

declare(strict_types=1);

use App\Jeton;
use App\Page;

require __DIR__ . '/../src/amorce.php';

Page::exigerConnexion();

/*
 * Page de laboratoire : elle montre le jeton d'accès pour que vous puissiez le
 * copier et l'essayer vous-même contre l'API (volet attaque du TP).
 */
$jeton = $_SESSION['jeton_acces'];
$contenu = Jeton::contenu($jeton);
$restant = ($contenu['exp'] ?? 0) - time();

Page::debut('Laboratoire : le jeton d\'accès');

echo '<p class="avertissement">Page réservée au TP. Une application réelle ne montre jamais '
    . "un jeton : qui le copie peut agir à la place de l'utilisateur jusqu'à son expiration.</p>\n";

echo '<p>Rôles portés par le jeton : <strong>'
    . htmlspecialchars(implode(', ', Jeton::roles($jeton))) . "</strong></p>\n";

echo '<p>' . (($restant > 0) ? "Ce jeton expire dans $restant secondes." : 'Ce jeton a expiré.') . "</p>\n";

echo '<textarea id="jeton" rows="9" readonly>' . htmlspecialchars($jeton) . "</textarea>\n";

echo "<h2>Contenu décodé</h2>\n";
echo '<pre>' . htmlspecialchars(json_encode($contenu, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . "</pre>\n";

Page::fin();
