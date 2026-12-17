<?php

namespace App\Enum;

enum TranslationStatus: string
{
    case Untranslated = 'untranslated';
    case MachineTranslated = 'machine_translated';
    case ReviewRequired = 'review_required';
    case Reviewed = 'reviewed';
    case Published = 'published';
}
