<?php

namespace App\Enum;

enum ReviewReportReason: string
{
    case Offensive = 'offensive';
    case PersonalData = 'personal_data';
    case Fake = 'fake';
    case Other = 'other';

    /** Texte à traduire. */
    public function label(): string
    {
        return match ($this) {
            self::Offensive => 'Propos injurieux',
            self::PersonalData => 'Données personnelles',
            self::Fake => 'Faux avis',
            self::Other => 'Autre problème',
        };
    }
}
