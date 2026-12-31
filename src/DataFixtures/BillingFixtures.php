<?php

namespace App\DataFixtures;

use App\Entity\Account\OrganizationMember;
use App\Entity\Account\OwnerProfile;
use App\Entity\Billing\Invoice;
use App\Entity\Billing\InvoiceLine;
use App\Entity\Billing\OwnerPaymentAccount;
use App\Entity\Billing\PaymentProvider;
use App\Entity\Billing\PaymentTransaction;
use App\Entity\Billing\Refund;
use App\Entity\Billing\Subscription;
use App\Entity\Billing\SubscriptionPlan;
use App\Entity\Billing\SubscriptionPlanTranslation;
use App\Entity\Catalog\Listing;
use App\Entity\Catalog\ListingMedia;
use App\Entity\Catalog\ListingMediaTranslation;
use App\Entity\Catalog\ListingPriceRule;
use App\Entity\Reference\Address;
use App\Entity\Reference\Currency;
use App\Entity\Reference\TranslationJob;
use App\Enum\BillingInterval;
use App\Enum\InvoiceStatus;
use App\Enum\JobStatus;
use App\Enum\PaymentPurpose;
use App\Enum\PaymentStatus;
use App\Enum\PricePeriod;
use App\Enum\RefundStatus;
use App\Enum\SubscriptionStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

/** Abonnements, factures, comptes de paiement et compléments des annonces. Les prix sont inventés. */
final class BillingFixtures extends Fixture implements DependentFixtureInterface
{
    /**
     * Les paiements et comptes fictifs n'utilisent pas le prestataire "stripe". Sinon le site
     * appellerait Stripe avec des identifiants qui n'existent pas.
     */
    public const PROVIDER = 'demo';

    private const PLAN = 'demo_mensuel';

    public function getDependencies(): array
    {
        return [EstablishmentFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        if ($manager->getRepository(SubscriptionPlan::class)->findOneBy(['code' => self::PLAN])) {
            return;
        }
        $provider = $manager->getRepository(PaymentProvider::class)->findOneBy(['code' => self::PROVIDER]);
        if (!$provider) {
            $provider = new PaymentProvider();
            $provider->code = self::PROVIDER;
            $provider->name = 'Démonstration';
            $provider->isActive = false;
            $manager->persist($provider);
        }
        $currency = $manager->getRepository(Currency::class)->findOneBy(['code' => 'EUR']);
        $plan = $this->createPlan($manager, $currency);

        foreach ($manager->getRepository(Listing::class)->findBy(['publicReference' => self::firstListings()]) as $listing) {
            $owner = $listing->ownerProfile;
            $account = new OwnerPaymentAccount();
            $account->ownerProfile = $owner;
            $account->provider = $provider;
            $account->providerAccountId = 'acct_demo_'.$owner->id->toBase58();
            $account->canReceivePayments = true;
            $manager->persist($account);
        }

        $number = 0;
        foreach (['Maison Corvelune' => InvoiceStatus::Paid, 'Domaine de Vaubrisane' => InvoiceStatus::Issued, 'Casa Morvelhal' => InvoiceStatus::Draft, 'Ferme Haldebrouck' => InvoiceStatus::Void] as $name => $status) {
            $this->createInvoice($manager, $manager->getRepository(OwnerProfile::class)->findOneBy(['publicName' => $name]), $plan, $provider, $status, ++$number);
        }
        $this->completeListings($manager, $currency);
        $manager->flush();
    }

    private function createPlan(ObjectManager $manager, Currency $currency): SubscriptionPlan
    {
        $plan = new SubscriptionPlan();
        $plan->code = self::PLAN;
        $plan->billingInterval = BillingInterval::Month;
        $plan->currency = $currency;
        $plan->priceAmountMinor = 1900;
        $plan->listingQuota = 5;
        $plan->photoQuota = 20;
        $plan->trialDays = 14;
        $plan->isActive = false;
        $manager->persist($plan);
        foreach (['fr' => ['Démonstration mensuelle', 'Cinq annonces et vingt photos par annonce.'], 'en' => ['Monthly demo', 'Five listings and twenty photos per listing.']] as $locale => [$label, $description]) {
            $translation = new SubscriptionPlanTranslation();
            $translation->subscriptionPlan = $plan;
            $translation->locale = $locale;
            $translation->name = $label;
            $translation->description = $description;
            $manager->persist($translation);
        }

        return $plan;
    }

    /** Facture d'un ancien abonnement, terminé avant l'abonnement actif d'EstablishmentFixtures. */
    private function createInvoice(ObjectManager $manager, OwnerProfile $owner, SubscriptionPlan $plan, PaymentProvider $provider, InvoiceStatus $status, int $number): void
    {
        $start = new \DateTimeImmutable('first day of -3 months midnight');
        $subscription = new Subscription();
        $subscription->ownerProfile = $owner;
        $subscription->subscriptionPlan = $plan;
        $subscription->status = SubscriptionStatus::Cancelled;
        $subscription->currency = $plan->currency;
        $subscription->unitPriceAmountMinor = $plan->priceAmountMinor;
        $subscription->startedAt = $subscription->currentPeriodStart = $start;
        $subscription->currentPeriodEnd = $subscription->cancelledAt = $start->modify('+1 month');
        $manager->persist($subscription);

        $address = $manager->getRepository(Listing::class)->findOneBy(['ownerProfile' => $owner])->property->address;
        $invoice = new Invoice();
        $invoice->customerOrganization = $owner->organization;
        $invoice->currency = $plan->currency;
        $invoice->subtotalMinor = $plan->priceAmountMinor;
        $invoice->taxTotalMinor = intdiv($plan->priceAmountMinor * 20, 100);
        $invoice->totalMinor = $invoice->subtotalMinor + $invoice->taxTotalMinor;
        $invoice->status = $status;
        $invoice->billingAddressSnapshot = self::snapshot($owner->publicName, $address);
        if (InvoiceStatus::Draft !== $status) {
            $invoice->publicNumber = \sprintf('DEMO-F-%04d', $number);
            $invoice->issuedAt = $start;
            $invoice->dueAt = $start->modify('+30 days');
        }
        $manager->persist($invoice);

        $line = new InvoiceLine();
        $line->invoice = $invoice;
        $line->description = 'Abonnement Démonstration mensuelle';
        $line->quantity = '1';
        $line->unitAmountMinor = $invoice->subtotalMinor;
        $line->taxRate = '20';
        $line->taxAmountMinor = $invoice->taxTotalMinor;
        $line->lineTotalMinor = $invoice->totalMinor;
        $line->sourceType = 'subscription';
        $line->sourceId = $subscription->id;
        $manager->persist($line);

        if (InvoiceStatus::Paid === $status) {
            $invoice->paidAt = $start->modify('+2 days');
            $payment = new PaymentTransaction();
            $payment->publicReference = 'P-DE'.\sprintf('%04d', 9000 + $number);
            $payment->payerUser = $manager->getRepository(OrganizationMember::class)->findOneBy(['organization' => $owner->organization])->user;
            $payment->purpose = PaymentPurpose::Subscription;
            $payment->subscription = $subscription;
            $payment->invoice = $invoice;
            $payment->currency = $invoice->currency;
            $payment->amountMinor = $invoice->totalMinor;
            $payment->status = PaymentStatus::Succeeded;
            $payment->provider = $provider;
            $payment->providerTransactionId = 'demo_subscription_'.$number;
            $payment->idempotencyKey = 'demo-subscription-'.$number;
            $manager->persist($payment);

            $refund = new Refund();
            $refund->paymentTransaction = $payment;
            $refund->amountMinor = 600;
            $refund->taxAmountMinor = 100;
            $refund->reason = 'Une annonce est restée hors ligne pendant une semaine.';
            $refund->status = RefundStatus::Succeeded;
            $refund->providerRefundId = 'demo_subscription_refund_'.$number;
            $refund->creditNoteNumber = \sprintf('DEMO-A-%04d', $number);
            $refund->idempotencyKey = 'demo-subscription-refund-'.$number;
            $manager->persist($refund);
        }
    }

    private function completeListings(ObjectManager $manager, Currency $currency): void
    {
        $statuses = JobStatus::cases();
        $now = new \DateTimeImmutable();
        foreach ($manager->getRepository(Listing::class)->findBy(['publicReference' => self::firstListings()], ['publicReference' => 'ASC']) as $i => $listing) {
            foreach ($manager->getRepository(ListingMedia::class)->findBy(['listing' => $listing]) as $media) {
                $translation = new ListingMediaTranslation();
                $translation->listingMedia = $media;
                $translation->locale = 'en';
                $translation->altText = \sprintf('%s, picture %d', $listing->ownerProfile->publicName, $media->sortOrder + 1);
                $manager->persist($translation);
            }

            // Tarif à la semaine : six nuits payées pour sept.
            $rule = new ListingPriceRule();
            $rule->listing = $listing;
            $rule->currency = $currency;
            $rule->amountMinor = $listing->priceAmountMinor * 6;
            $rule->priceUnit = PricePeriod::Week;
            $rule->minimumQuantity = 1;
            $rule->maximumQuantity = 4;
            $manager->persist($rule);

            $job = new TranslationJob();
            $job->entityType = 'listing';
            $job->entityId = $listing->id;
            $job->sourceLocale = 'fr';
            $job->targetLocale = 'de';
            $job->status = $statuses[$i % \count($statuses)];
            $job->requestedAt = $now->modify('-1 day');
            $job->completedAt = JobStatus::Completed === $job->status ? $now : null;
            $job->errorMessage = JobStatus::Failed === $job->status ? 'Erreur de démonstration.' : null;
            $manager->persist($job);
        }
    }

    /** @return list<string> une annonce par établissement */
    private static function firstListings(): array
    {
        return array_map(static fn (int $n): string => \sprintf('DEMO-%02d-1', $n), range(1, 12));
    }

    /** @return array<string, ?string> */
    private static function snapshot(string $name, Address $address): array
    {
        return ['name' => $name, 'line1' => $address->addressLine1, 'postalCode' => $address->postalCode, 'city' => $address->city?->canonicalName, 'country' => $address->country->iso2];
    }
}
