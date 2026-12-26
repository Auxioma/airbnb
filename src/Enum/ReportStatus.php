<?php

namespace App\Enum;

/** États d'un signalement de déclaration (section 6.4 du cahier des charges des établissements indépendants) ou d'annonce. */
enum ReportStatus: string
{
    /** En attente de la décision du modérateur. */
    case Open = 'open';
    /** Le modérateur juge la déclaration inexacte, ou retire l'annonce. */
    case Upheld = 'upheld';
    /** Le modérateur maintient la déclaration, ou laisse l'annonce en ligne. */
    case Dismissed = 'dismissed';
    /** La déclaration a été retirée avant la décision. */
    case Closed = 'closed';
}
