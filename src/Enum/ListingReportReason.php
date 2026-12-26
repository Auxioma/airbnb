<?php

namespace App\Enum;

enum ListingReportReason: string
{
    case Misleading = 'misleading';
    case Prohibited = 'prohibited';
    case Scam = 'scam';
    case Other = 'other';

    /** Texte à traduire. */
    public function label(): string
    {
        return match ($this) {
            self::Misleading => 'Annonce trompeuse',
            self::Prohibited => 'Contenu interdit',
            self::Scam => 'Tentative d’arnaque',
            self::Other => 'Autre problème',
        };
    }
}
