<?php

namespace App\Enum;

enum PrivacyRequestStatus: string
{
    case Open = 'open';
    case Completed = 'completed';
    case Rejected = 'rejected';
    /** Annulée par l'utilisateur. */
    case Cancelled = 'cancelled';

    /** Texte à traduire. */
    public function label(): string
    {
        return match ($this) {
            self::Open => 'En cours',
            self::Completed => 'Traitée',
            self::Rejected => 'Refusée',
            self::Cancelled => 'Annulée',
        };
    }
}
