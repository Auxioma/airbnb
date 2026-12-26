<?php

namespace App\Enum;

/** États du signalement d'une annonce. */
enum ReportStatus: string
{
    /** En attente de la décision du modérateur. */
    case Open = 'open';
    /** Le modérateur retire l'annonce. */
    case Upheld = 'upheld';
    /** Le modérateur laisse l'annonce en ligne. */
    case Dismissed = 'dismissed';
}
