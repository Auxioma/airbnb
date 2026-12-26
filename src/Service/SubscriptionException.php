<?php

namespace App\Service;

/** L'action demandée sur l'abonnement n'est pas possible. Le message est traduit et affiché. */
final class SubscriptionException extends \RuntimeException
{
    public const ALREADY_SUBSCRIBED = 'Cet établissement a déjà un abonnement en cours.';
    public const INVALID_CODE = 'Ce code promotionnel n’est pas valable.';
    public const PLAN_CLOSED = 'Cette offre n’est plus proposée.';
}
