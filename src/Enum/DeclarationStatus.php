<?php

namespace App\Enum;

/** États de la section 6.3 du cahier des charges des établissements indépendants. */
enum DeclarationStatus: string
{
    case Declared = 'declared';
    case Contested = 'contested';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';
    case Expired = 'expired';

    /** Le badge reste affiché pendant l'examen d'un signalement (décision 4). */
    public function showsBadge(): bool
    {
        return self::Declared === $this || self::Contested === $this;
    }
}
