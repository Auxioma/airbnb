<?php

namespace App\Service;

/** L'action demandée sur la réservation n'est pas possible. Le message est traduit et affiché. */
final class BookingException extends \RuntimeException
{
    public const UNAVAILABLE = 'Ces dates ne sont pas disponibles.';
    public const PRICE_CHANGED = 'Le prix a changé. Vérifiez le nouveau total.';
    public const CLOSED = 'La réservation en ligne n’est pas ouverte pour ce logement.';
    public const TOO_LATE = 'Cette action n’est plus possible.';
}
