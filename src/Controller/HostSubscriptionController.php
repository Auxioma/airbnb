<?php

namespace App\Controller;

use App\Entity\Account\OwnerProfile;
use App\Entity\Account\User;
use App\Entity\Billing\Invoice;
use App\Entity\Billing\Refund;
use App\Entity\Billing\SubscriptionPlan;
use App\Enum\OrganizationRole;
use App\Payment\PaymentException;
use App\Service\HostBookings;
use App\Service\ListingCatalog;
use App\Service\Promotions;
use App\Service\SubscriptionException;
use App\Service\SubscriptionRefunds;
use App\Service\Subscriptions;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Abonnement de publication et factures. Réservé à l'administrateur de l'établissement, qui paie. */
#[Route('/hote/abonnement', name: 'app_host_subscription')]
#[IsGranted('ROLE_USER')]
final class HostSubscriptionController extends AbstractController
{
    private const PAYMENT_ERROR = 'Le service de paiement ne répond pas. Réessayez dans quelques minutes.';

    public function __construct(
        private readonly Subscriptions $subscriptions,
        private readonly HostBookings $hosts,
        private readonly ListingCatalog $catalog,
        private readonly Promotions $promotions,
        private readonly SubscriptionRefunds $refunds,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** Stripe renvoie le propriétaire sur cette page après le paiement. */
    #[Route('', name: 's', methods: ['GET'])]
    public function index(Request $request, #[CurrentUser] User $user): Response
    {
        $owners = [];
        foreach ($this->hosts->findOwners($user, [OrganizationRole::Admin]) as $owner) {
            try {
                $this->subscriptions->synchronisePending($owner);
            } catch (PaymentException $e) {
                $this->logger->error($e->getMessage());
            }
            $subscription = $this->subscriptions->findCurrent($owner);
            $invoices = $this->subscriptions->findInvoices($owner);
            $owners[] = [
                'profile' => $owner,
                'subscription' => $subscription,
                'plan' => $subscription ? $this->toView($subscription->subscriptionPlan, $request->getLocale()) : null,
                'managed' => $subscription && $this->subscriptions->isManaged($subscription),
                'used' => $subscription ? $this->subscriptions->countListings($subscription) : 0,
                'can_try' => $this->subscriptions->canTry($owner),
                'invoices' => $invoices,
                'refunds' => $this->refunds->findByInvoice($invoices),
            ];
        }

        return $this->render('host/subscriptions.html.twig', [
            'owners' => $owners,
            'has_promotions' => $this->promotions->hasActive(),
            'plans' => array_map(fn (SubscriptionPlan $plan): array => $this->toView($plan, $request->getLocale()), $this->subscriptions->findPlans()),
        ]);
    }

    #[Route('/{owner}/souscrire/{plan}', name: '_subscribe', methods: ['POST'])]
    #[IsCsrfTokenValid('host', tokenKey: '_csrf_token')]
    public function subscribe(OwnerProfile $owner, SubscriptionPlan $plan, Request $request, #[CurrentUser] User $user): Response
    {
        $this->checkOwner($owner, $user);
        try {
            $url = $this->generateUrl('app_host_subscriptions', referenceType: UrlGeneratorInterface::ABSOLUTE_URL);

            return $this->redirect($this->subscriptions->subscribe($owner, $plan, $user, $url, $this->catalog->label($plan->translations, $plan->code), $request->request->getString('code')), 303);
        } catch (SubscriptionException $e) {
            $this->addFlash('error', $e->getMessage());
        } catch (PaymentException $e) {
            $this->logger->error($e->getMessage());
            $this->addFlash('error', self::PAYMENT_ERROR);
        }

        return $this->redirectToRoute('app_host_subscriptions', status: 303);
    }

    #[Route('/{owner}/{action<resilier|reprendre>}', name: '_cancel', methods: ['POST'])]
    #[IsCsrfTokenValid('host', tokenKey: '_csrf_token')]
    public function cancel(OwnerProfile $owner, string $action, #[CurrentUser] User $user): Response
    {
        $this->checkOwner($owner, $user);
        $subscription = $this->subscriptions->findCurrent($owner) ?? throw $this->createNotFoundException('Abonnement introuvable.');
        try {
            $this->subscriptions->setCancelled($subscription, 'resilier' === $action);
        } catch (PaymentException $e) {
            $this->logger->error($e->getMessage());
            $this->addFlash('error', self::PAYMENT_ERROR);
        }

        return $this->redirectToRoute('app_host_subscriptions', status: 303);
    }

    /** L'adresse donnée par Stripe expire : elle est demandée à chaque fois. */
    #[Route('/facture/{invoice}', name: '_invoice', methods: ['GET'])]
    public function invoice(Invoice $invoice, #[CurrentUser] User $user): Response
    {
        $owner = $invoice->subscription?->ownerProfile;
        if (!$owner || !$invoice->providerInvoiceId) {
            throw $this->createNotFoundException('Facture introuvable.');
        }
        $this->checkOwner($owner, $user);
        try {
            if ($url = $this->subscriptions->getInvoiceUrl($invoice)) {
                return $this->redirect($url);
            }
        } catch (PaymentException $e) {
            $this->logger->error($e->getMessage());
        }
        $this->addFlash('error', self::PAYMENT_ERROR);

        return $this->redirectToRoute('app_host_subscriptions');
    }

    #[Route('/avoir/{refund}', name: '_credit_note', methods: ['GET'])]
    public function creditNote(Refund $refund, #[CurrentUser] User $user): Response
    {
        $owner = $refund->paymentTransaction->subscription?->ownerProfile;
        if (!$owner || !$refund->providerCreditNoteId) {
            throw $this->createNotFoundException('Avoir introuvable.');
        }
        $this->checkOwner($owner, $user);
        try {
            if ($url = $this->refunds->getCreditNoteUrl($refund)) {
                return $this->redirect($url);
            }
        } catch (PaymentException $e) {
            $this->logger->error($e->getMessage());
        }
        $this->addFlash('error', self::PAYMENT_ERROR);

        return $this->redirectToRoute('app_host_subscriptions');
    }

    private function checkOwner(OwnerProfile $owner, User $user): void
    {
        if (!\in_array($owner, $this->hosts->findOwners($user, [OrganizationRole::Admin]), true)) {
            throw $this->createNotFoundException('Propriétaire introuvable.');
        }
    }

    /** @return array<string, mixed> */
    private function toView(SubscriptionPlan $plan, string $locale): array
    {
        return [
            'id' => $plan->id,
            'name' => $this->catalog->label($plan->translations, $plan->code),
            'description' => ($plan->translations[$locale] ?? $plan->translations['fr'] ?? null)?->description,
            'price' => $plan->priceAmountMinor / 10 ** $plan->currency->minorUnit,
            'currency' => $plan->currency->code,
            'interval' => $plan->billingInterval->value,
            'quota' => $plan->listingQuota,
            'photos' => $plan->photoQuota,
            'trial_days' => $plan->trialDays,
        ];
    }
}
