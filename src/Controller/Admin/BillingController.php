<?php

namespace App\Controller\Admin;

use App\Entity\Billing\Invoice;
use App\Entity\Billing\SubscriptionPlan;
use App\Enum\BillingInterval;
use App\Enum\SubscriptionStatus;
use App\Payment\PaymentException;
use App\Payment\StripeClient;
use App\Service\BillingAdministration;
use App\Service\ListingPhotos;
use App\Service\SubscriptionRefunds;
use App\Service\Subscriptions;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/** Offres, abonnements et factures (section 11.3 du cahier des charges). */
#[Route('/admin', name: 'app_admin_')]
final class BillingController extends AbstractController
{
    private const NEW_PLAN = ['name' => '', 'description' => '', 'price' => '', 'interval' => 'month', 'listing_quota' => 1, 'photo_quota' => null, 'trial_days' => 0, 'grace_days' => 7, 'active' => false];

    private const INVOICE_STATUSES = ['draft' => 'Brouillon', 'issued' => 'À payer', 'paid' => 'Payée', 'void' => 'Annulée'];

    public function __construct(private readonly BillingAdministration $billing, private readonly ClockInterface $clock, private readonly SubscriptionRefunds $refunds)
    {
    }

    #[Route('/offres', name: 'plans', methods: ['GET'])]
    public function plans(StripeClient $stripe): Response
    {
        return $this->render('admin/plans.html.twig', ['plans' => $this->billing->findPlans(), 'stripe_ready' => $stripe->isConfigured()]);
    }

    #[Route('/offres/nouvelle', name: 'plan_new', methods: ['GET', 'POST'])]
    #[Route('/offres/{plan}', name: 'plan_edit', methods: ['GET', 'POST'])]
    #[IsCsrfTokenValid('admin_plan', tokenKey: '_csrf_token', methods: ['POST'])]
    public function planForm(Request $request, ?SubscriptionPlan $plan = null): Response
    {
        $data = $plan ? $this->billing->getData($plan) : self::NEW_PLAN;
        $isUsed = $plan && $this->billing->isUsed($plan);
        $errors = [];
        if ($request->isMethod('POST')) {
            [$data, $errors] = self::readPlan($request, $isUsed ? $plan->billingInterval->value : null);
            if (!$errors) {
                $this->billing->save($plan, $data, $this->getUser()->getUserIdentifier());
                $this->addFlash('success', 'L’offre est enregistrée.');

                return $this->redirectToRoute('app_admin_plans', status: 303);
            }
        }

        return $this->render('admin/plan_form.html.twig', ['plan' => $plan, 'data' => $data, 'errors' => $errors, 'is_used' => $isUsed], new Response(status: $errors ? 422 : 200));
    }

    #[Route('/abonnements', name: 'subscriptions', methods: ['GET'])]
    public function subscriptions(Request $request): Response
    {
        $status = SubscriptionStatus::tryFrom($request->query->getString('etat'));
        $counts = $this->billing->countSubscriptions();
        $total = $status ? $counts[$status->value] ?? 0 : array_sum($counts);
        $pages = max(1, (int) ceil($total / BillingAdministration::PAGE_SIZE));
        $page = min($pages, max(1, (int) $request->query->getString('page')));

        return $this->render('admin/subscriptions.html.twig', [
            'status' => $status?->value, 'counts' => $counts, 'total' => $total, 'page' => $page, 'pages' => $pages,
            'subscriptions' => $this->billing->findSubscriptions($status, $page),
        ]);
    }

    #[Route('/factures', name: 'invoices', methods: ['GET'])]
    public function invoices(Request $request): Response
    {
        $month = $this->readMonth($request);

        $invoices = $this->billing->findInvoices($month);

        return $this->render('admin/invoices.html.twig', ['month' => $month, 'invoices' => $invoices, 'refunds' => $this->refunds->findByInvoice($invoices), 'statuses' => self::INVOICE_STATUSES]);
    }

    #[Route('/factures/{invoice}', name: 'invoice', requirements: ['invoice' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsCsrfTokenValid('admin_invoice', tokenKey: '_csrf_token', methods: ['POST'])]
    public function invoice(Invoice $invoice, Request $request, Subscriptions $subscriptions, LoggerInterface $logger): Response
    {
        if (!$invoice->issuedAt) {
            throw $this->createNotFoundException('Cette facture n’est pas émise.');
        }
        $unit = 10 ** $invoice->currency->minorUnit;
        $remaining = $this->refunds->getRemaining($invoice);
        $isStoppable = $invoice->subscription && $subscriptions->isStoppable($invoice->subscription);
        $data = ['amount' => number_format($remaining / $unit, $invoice->currency->minorUnit, ',', ''), 'reason' => '', 'stop' => false];
        if ($isInvalid = $request->isMethod('POST')) {
            $data = [
                'amount' => mb_substr(trim($request->request->getString('amount')), 0, 20),
                'reason' => mb_substr(trim($request->request->getString('reason')), 0, 255),
                'stop' => $request->request->getBoolean('stop'),
            ];
            $amount = preg_match('/^\d{1,7}([.,]\d{1,2})?$/D', $data['amount']) ? (int) round((float) str_replace(',', '.', $data['amount']) * $unit) : 0;
            if ($amount < 1 || $amount > $remaining || '' === $data['reason']) {
                $this->addFlash('error', 'Indiquez un motif et un montant qui ne dépasse pas la somme encore remboursable.');
            } else {
                $isStopped = false;
                try {
                    // L'arrêt passe en premier : s'il échoue, rien n'est remboursé et tout peut être refait.
                    if ($data['stop'] && $isStoppable) {
                        $subscriptions->stop($invoice->subscription);
                        $isStopped = true;
                    }
                    if ($this->refunds->refund($invoice, $amount, $data['reason'], $this->getUser()->getUserIdentifier())) {
                        $this->addFlash('success', $isStopped ? 'L’abonnement est arrêté et le remboursement est enregistré.' : 'Le remboursement est enregistré.');
                    } else {
                        $this->addFlash('error', 'Le montant dépasse la somme encore remboursable. Rien n’a été remboursé.');
                    }
                } catch (PaymentException $e) {
                    $logger->error($e->getMessage());
                    $this->addFlash('error', $isStopped ? 'L’abonnement est arrêté, mais Stripe n’a pas confirmé le remboursement. Recommencez avec le même montant.' : 'Stripe n’a pas confirmé l’opération. Recommencez avec le même montant.');
                }

                return $this->redirectToRoute('app_admin_invoice', ['invoice' => $invoice->id], 303);
            }
        }

        return $this->render('admin/invoice.html.twig', [
            'invoice' => $invoice, 'statuses' => self::INVOICE_STATUSES, 'data' => $data, 'remaining' => $remaining, 'stoppable' => $isStoppable,
            'refunds' => $this->refunds->findByInvoice([$invoice])[(string) $invoice->id] ?? [],
        ], new Response(status: $isInvalid ? 422 : 200));
    }

    /** Export comptable. */
    #[Route('/factures/export', name: 'invoices_export', methods: ['GET'])]
    public function exportInvoices(Request $request): Response
    {
        $month = $this->readMonth($request);
        $file = fopen('php://temp', 'r+');
        $write = static fn (array $row) => fputcsv($file, $row, ';', escape: '');
        $write(['Numéro', 'Émise le', 'Payée le', 'État', 'Client', 'Adresse', 'Code postal', 'Ville', 'Pays', 'Montant HT', 'Taxe', 'Montant TTC', 'Devise', 'Facture corrigée']);
        $toCells = static function (Invoice $invoice, int $total, int $tax): array {
            $address = $invoice->billingAddressSnapshot;
            $amount = static fn (int $minor): string => number_format($minor / 10 ** $invoice->currency->minorUnit, $invoice->currency->minorUnit, ',', '');

            return [
                ...array_map(self::escapeCell(...), [$address['name'] ?? '', $address['line1'] ?? '', $address['postalCode'] ?? '', $address['city'] ?? '', $address['country'] ?? '']),
                $amount($total - $tax), $amount($tax), $amount($total), $invoice->currency->code,
            ];
        };
        foreach ($this->billing->findInvoices($month) as $invoice) {
            $write([$invoice->publicNumber, $invoice->issuedAt->format('d/m/Y'), $invoice->paidAt?->format('d/m/Y'), self::INVOICE_STATUSES[$invoice->status->value], ...$toCells($invoice, $invoice->totalMinor, $invoice->taxTotalMinor), '']);
        }
        // Un avoir a des montants négatifs, dans le mois de son émission.
        foreach ($this->refunds->findCreditNotes($month) as $refund) {
            $invoice = $refund->paymentTransaction->invoice;
            $write([$refund->creditNoteNumber, $refund->createdAt->format('d/m/Y'), '', 'Avoir', ...$toCells($invoice, -$refund->amountMinor, -($refund->taxAmountMinor ?? 0)), $invoice->publicNumber]);
        }
        rewind($file);

        // Excel lit le fichier en UTF-8 seulement avec cette marque.
        return new Response("\u{FEFF}".stream_get_contents($file), headers: [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', 'factures-'.$month->format('Y-m').'.csv'),
        ]);
    }

    /** Un tableur exécute une cellule qui commence par l'un de ces caractères. */
    private static function escapeCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    private function readMonth(Request $request): \DateTimeImmutable
    {
        $value = $request->query->getString('mois');

        return new \DateTimeImmutable((preg_match('/^20\d\d-(0[1-9]|1[0-2])$/D', $value) ? $value : $this->clock->now()->format('Y-m')).'-01 00:00');
    }

    /**
     * @param string|null $interval périodicité qui ne peut plus changer
     *
     * @return array{array<string, mixed>, array<string, string>} données et erreurs par champ
     */
    private static function readPlan(Request $request, ?string $interval): array
    {
        $post = $request->request;
        $errors = [];
        $data = [
            'name' => mb_substr(trim($post->getString('name')), 0, 120),
            'description' => mb_substr(trim($post->getString('description')), 0, 1000),
            'price' => str_replace(',', '.', trim($post->getString('price'))),
            'interval' => $interval ?? $post->getString('interval'),
            'active' => $post->getBoolean('active'),
        ];
        if ('' === $data['name']) {
            $errors['name'] = 'Indiquez un nom.';
        }
        if (!preg_match('/^\d{1,5}(\.\d{1,2})?$/D', $data['price']) || $data['price'] < 1) {
            $errors['price'] = 'Indiquez un prix d’au moins 1 €, avec deux décimales au maximum.';
        }
        if (!BillingInterval::tryFrom($data['interval'])) {
            $errors['interval'] = 'Choisissez une périodicité.';
        }
        // Une annonce a au moins ListingPhotos::MIN_COUNT photos.
        foreach (['listing_quota' => [1, 10000, true], 'photo_quota' => [ListingPhotos::MIN_COUNT, ListingPhotos::MAX_COUNT, true], 'trial_days' => [0, 365, false], 'grace_days' => [0, 60, false]] as $field => [$min, $max, $optional]) {
            $text = trim($post->getString($field));
            if ('' === $text && $optional) {
                $data[$field] = null;
                continue;
            }
            $value = filter_var($text, \FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
            $data[$field] = false === $value ? $text : $value;
            if (false === $value) {
                $errors[$field] = \sprintf('Indiquez un nombre entre %d et %d.', $min, $max);
            }
        }

        return [$data, $errors];
    }
}
