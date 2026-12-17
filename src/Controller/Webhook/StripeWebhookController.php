<?php

namespace App\Controller\Webhook;

use App\Payment\StripeClient;
use App\Service\StripeEvents;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class StripeWebhookController
{
    /** Une erreur 500 demande à Stripe de renvoyer l'événement plus tard. */
    #[Route('/webhook/stripe', name: 'app_webhook_stripe', methods: ['POST'])]
    public function __invoke(Request $request, StripeClient $stripe, StripeEvents $events): Response
    {
        $event = $stripe->readEvent($request->getContent(), $request->headers->get('Stripe-Signature', ''));
        if (!$event) {
            return new Response('Signature invalide.', 400);
        }
        $events->handle($event);

        return new Response(status: 204);
    }
}
