<?php

namespace App\Enum;

/** Le téléchargement immédiat des données (accès et portabilité) ne crée pas de demande. */
enum PrivacyRequestType: string
{
    case Access = 'access';
    case Rectification = 'rectification';
    case Objection = 'objection';
    case Deletion = 'deletion';

    /** Texte à traduire. */
    public function label(): string
    {
        return match ($this) {
            self::Access => 'Obtenir une information sur mes données',
            self::Rectification => 'Corriger mes données',
            self::Objection => 'M’opposer à une utilisation de mes données',
            self::Deletion => 'Supprimer mon compte',
        };
    }
}
