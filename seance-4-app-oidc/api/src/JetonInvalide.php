<?php

declare(strict_types=1);

namespace App;

use Exception;

/**
 * Levée quand un jeton ne passe pas l'un des contrôles de VerificateurJeton.
 *
 * Le message dit lequel. C'est commode en TP ; voir la question du sujet sur ce
 * qu'une API réelle devrait répondre.
 */
final class JetonInvalide extends Exception
{
}
