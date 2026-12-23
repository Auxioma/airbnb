<?php

namespace App\Enum;

/** Résultat de la recherche manuelle du nom et de la ville de l'établissement sur Airbnb et Booking.com. */
enum PlatformCheck: string
{
    case NotFound = 'not_found';
    case Found = 'found';
}
