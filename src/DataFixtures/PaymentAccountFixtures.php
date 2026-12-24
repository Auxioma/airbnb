<?php

namespace App\DataFixtures;

use App\Entity\Billing\OwnerPaymentAccount;
use App\Entity\Billing\PaymentProvider;
use App\Entity\Catalog\Listing;
use App\Payment\LocalStripe;
use App\Payment\StripeClient;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Comptes "stripe" des propriétaires, pour réserver et payer en dev avec {@see LocalStripe}.
 * Ces comptes n'existent pas chez Stripe : avec une vraie clé, la classe ne crée rien, et ceux déjà créés sont à supprimer
 * (identifiant commençant par acct_local_).
 */
final class PaymentAccountFixtures extends Fixture implements DependentFixtureInterface
{
    /** DEMO-08 n'a pas de compte : son propriétaire teste l'activation. DEMO-09 n'a pas fini son dossier. */
    private const WITHOUT_ACCOUNT = 'DEMO-08-1';
    private const INCOMPLETE = 'DEMO-09-1';

    public function __construct(#[Autowire(env: 'STRIPE_SECRET_KEY')] #[\SensitiveParameter] private readonly string $stripeKey)
    {
    }

    public function getDependencies(): array
    {
        return [EstablishmentFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        if ('' !== $this->stripeKey) {
            return;
        }
        $provider = $manager->getRepository(PaymentProvider::class)->findOneBy(['code' => StripeClient::PROVIDER]);
        if (!$provider) {
            $provider = new PaymentProvider();
            $provider->code = StripeClient::PROVIDER;
            $provider->name = 'Stripe';
            $manager->persist($provider);
        }

        $references = array_map(static fn (int $n): string => \sprintf('DEMO-%02d-1', $n), range(1, EstablishmentFixtures::COUNT));
        foreach ($manager->getRepository(Listing::class)->findBy(['publicReference' => $references]) as $listing) {
            $owner = $listing->ownerProfile;
            if (self::WITHOUT_ACCOUNT === $listing->publicReference || $manager->getRepository(OwnerPaymentAccount::class)->count(['ownerProfile' => $owner, 'provider' => $provider])) {
                continue;
            }
            $account = new OwnerPaymentAccount();
            $account->ownerProfile = $owner;
            $account->provider = $provider;
            $account->providerAccountId = 'acct_local_'.$owner->id->toBase58();
            $account->canReceivePayments = self::INCOMPLETE !== $listing->publicReference;
            $manager->persist($account);
        }
        $manager->flush();
    }
}
