<?php

namespace App\Controller\Dev;

use App\Payment\LocalStripe;
use App\Payment\StripeClient;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Page de paiement du faux Stripe. config/routes.yaml ne charge ce contrôleur qu'en dev. */
final class LocalPaymentController extends AbstractController
{
    #[Route('/dev/paiement/{id<cs_local_[0-9a-f]+>}', name: 'app_dev_payment', methods: ['GET', 'POST'])]
    public function __invoke(string $id, Request $request, LocalStripe $stripe): Response
    {
        $session = $stripe->findSession($id) ?? throw $this->createNotFoundException('Paiement introuvable.');
        if ($request->isMethod('POST')) {
            if ('payer' === $request->request->getString('action')) {
                $stripe->pay($id);
            }

            return $this->redirect('payer' === $request->request->getString('action') ? $session['success_url'] : $session['cancel_url'], 303);
        }

        return $this->render('dev/payment.html.twig', ['session' => $session, 'amount' => $session['amount'] / StripeClient::toAmount(1, 0, strtoupper($session['currency']))]);
    }
}
