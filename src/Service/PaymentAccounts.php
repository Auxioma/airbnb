<?php

namespace App\Service;

use App\Entity\Account\OwnerProfile;
use App\Entity\Billing\OwnerPaymentAccount;
use App\Entity\Billing\PaymentProvider;
use App\Entity\Catalog\Listing;
use App\Entity\Catalog\Property;
use App\Enum\BookingMode;
use App\Enum\ListingStatus;
use App\Payment\StripeClient;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/** Comptes Stripe des propriétaires. */
final class PaymentAccounts
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly StripeClient $stripe,
        private readonly ClockInterface $clock,
    ) {
    }

    /** Une annonce est réservable si le voyageur peut payer directement son propriétaire. */
    public function isBookable(Listing $listing): bool
    {
        return $this->stripe->isConfigured()
            && ListingStatus::Published === $listing->status
            && !$listing->deletedAt
            && (!$listing->expiresAt || $listing->expiresAt > $this->clock->now())
            && \in_array($listing->bookingMode, [BookingMode::Instant, BookingMode::Request], true)
            // Stripe compte autrement les centimes de quelques devises sans décimales.
            && 2 === $listing->currency?->minorUnit
            && true === $this->find($listing->ownerProfile)?->canReceivePayments;
    }

    public function find(OwnerProfile $owner): ?OwnerPaymentAccount
    {
        return $this->em->getRepository(OwnerPaymentAccount::class)->findOneBy(['ownerProfile' => $owner, 'provider' => $this->getProvider()]);
    }

    public function getProvider(): PaymentProvider
    {
        $provider = $this->em->getRepository(PaymentProvider::class)->findOneBy(['code' => StripeClient::PROVIDER]);
        if (!$provider) {
            $this->em->getConnection()->executeStatement('INSERT INTO payment_providers (id, code, name) VALUES (gen_random_uuid(), ?, ?) ON CONFLICT (code) DO NOTHING', [StripeClient::PROVIDER, 'Stripe']);
            $provider = $this->em->getRepository(PaymentProvider::class)->findOneBy(['code' => StripeClient::PROVIDER]);
        }

        return $provider;
    }

    /** @return string page de Stripe à ouvrir */
    public function connect(OwnerProfile $owner, string $returnUrl, string $refreshUrl): string
    {
        if (!$account = $this->find($owner)) {
            $account = new OwnerPaymentAccount();
            $account->ownerProfile = $owner;
            $account->provider = $this->getProvider();
            $account->providerAccountId = $this->stripe->createAccount($this->countryOf($owner), 'account-'.$owner->id);
            $this->em->persist($account);
            $this->em->flush();
        }

        return $this->stripe->createOnboardingUrl($account->providerAccountId, $returnUrl, $refreshUrl);
    }

    public function refresh(OwnerPaymentAccount $account): void
    {
        $account->canReceivePayments = $this->stripe->canReceivePayments($account->providerAccountId);
        $this->em->flush();
    }

    private function countryOf(OwnerProfile $owner): string
    {
        $country = $owner->organization?->registrationCountry
            ?? $this->em->getRepository(Property::class)->findOneBy(['ownerProfile' => $owner])?->address->country;

        return $country->iso2 ?? 'FR';
    }
}
