<?php

declare(strict_types=1);

use App\Page;

require __DIR__ . '/../src/amorce.php';

$utilisateur = $_SESSION['utilisateur'] ?? null;

Page::debut('Parc de serveurs');

if ($utilisateur === null) {
    echo "<p>Vous n'êtes pas connecté.</p>\n";
    echo '<p><a href="connexion.php">Se connecter</a></p>' . "\n";
} else {
    echo '<p>Bonjour <strong>' . htmlspecialchars($utilisateur['nom']) . '</strong>'
        . ' (' . htmlspecialchars($utilisateur['identifiant']) . ").</p>\n";
    echo '<p><a href="deconnexion.php">Se déconnecter</a></p>' . "\n";
}

Page::fin();
