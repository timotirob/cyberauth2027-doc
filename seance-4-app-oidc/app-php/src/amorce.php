<?php

declare(strict_types=1);

/**
 * Amorce commune à toutes les pages : chargement des classes et session.
 */

// Chargement automatique : la classe App\ClientOidc est dans src/ClientOidc.php.
spl_autoload_register(function (string $classe): void {
    $prefixe = 'App\\';
    if (str_starts_with($classe, $prefixe)) {
        require __DIR__ . '/' . substr($classe, strlen($prefixe)) . '.php';
    }
});

// Le cookie de session est le seul lien entre le navigateur et sa session.
//  - httponly : JavaScript ne peut pas le lire (vol par injection de script) ;
//  - samesite Lax : il n'accompagne pas un formulaire envoyé depuis un autre
//    site, mais suit bien le retour de Keycloak, qui est un simple lien.
session_name('PARC_SESSION');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();
