<?php

namespace App\Payment;

/** Le prestataire de paiement a refusé la requête ou ne répond pas. */
final class PaymentException extends \RuntimeException
{
    /** @param bool $isRefused vrai si le prestataire a répondu par un refus : la requête n'a eu aucun effet */
    public function __construct(string $message, public readonly bool $isRefused = false, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
