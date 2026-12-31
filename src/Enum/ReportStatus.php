<?php

namespace App\Enum;

/** États du signalement d'une annonce, d'un avis ou d'une réservation. */
enum ReportStatus: string
{
    /** En attente de la décision du modérateur. */
    case Open = 'open';
    /** Le modérateur confirme le problème. Il retire l'annonce ou l'avis. */
    case Upheld = 'upheld';
    /** Le modérateur classe le signalement sans suite. */
    case Dismissed = 'dismissed';
}
