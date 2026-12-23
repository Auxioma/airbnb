<?php

namespace App\Enum;

/** États d'un signalement de déclaration (section 6.4 du cahier des charges des établissements indépendants). */
enum ReportStatus: string
{
    /** En attente de la décision du modérateur. */
    case Open = 'open';
    /** Le modérateur juge la déclaration inexacte. */
    case Upheld = 'upheld';
    /** Le modérateur maintient la déclaration. */
    case Dismissed = 'dismissed';
    /** La déclaration a été retirée avant la décision. */
    case Closed = 'closed';
}
