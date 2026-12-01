<?php

declare(strict_types=1);

// Chargement automatique : la classe App\VerificateurJeton est dans
// src/VerificateurJeton.php.
spl_autoload_register(function (string $classe): void {
    $prefixe = 'App\\';
    if (str_starts_with($classe, $prefixe)) {
        require __DIR__ . '/' . substr($classe, strlen($prefixe)) . '.php';
    }
});
