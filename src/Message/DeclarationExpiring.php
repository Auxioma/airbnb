<?php

namespace App\Message;

/** Rappel envoyé 30 jours avant l'échéance d'une déclaration (règle IND-3). */
final readonly class DeclarationExpiring
{
    public function __construct(public string $declarationId)
    {
    }
}
