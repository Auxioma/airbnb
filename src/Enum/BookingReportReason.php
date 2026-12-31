<?php

namespace App\Enum;

enum BookingReportReason: string
{
    case Access = 'access';
    case Misleading = 'misleading';
    case Safety = 'safety';
    case Payment = 'payment';
    case Other = 'other';

    /** Texte à traduire. */
    public function label(): string
    {
        return match ($this) {
            self::Access => 'Accès impossible au logement',
            self::Misleading => 'Logement différent de l’annonce',
            self::Safety => 'Propreté ou sécurité',
            self::Payment => 'Paiement ou remboursement',
            self::Other => 'Autre problème',
        };
    }
}
