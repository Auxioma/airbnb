<?php

namespace App\DataFixtures;

use App\Entity\Account\OrganizationMember;
use App\Entity\Billing\InvoiceLine;
use App\Entity\Billing\Subscription;
use App\Enum\SubscriptionStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

/**
 * Complète les abonnements et les factures de BillingFixtures et de DetailFixtures.
 * Ces classes ne modifient pas une base déjà remplie : les colonnes ajoutées depuis y resteraient vides.
 */
final class SubscriptionFixtures extends Fixture implements DependentFixtureInterface
{
    public function getDependencies(): array
    {
        return [DetailFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        $now = new \DateTimeImmutable();
        // Les vrais abonnements ont le prestataire "stripe".
        foreach ($manager->getRepository(Subscription::class)->findBy(['provider' => [null, BillingFixtures::PROVIDER]]) as $subscription) {
            $subscription->subscribedBy ??= $manager->getRepository(OrganizationMember::class)->findOneBy(['organization' => $subscription->ownerProfile->organization])?->user;
            if (SubscriptionStatus::PastDue === $subscription->status) {
                $subscription->pastDueAt ??= $subscription->currentPeriodEnd;
            }
            if (SubscriptionStatus::Trialing === $subscription->status) {
                $subscription->remindedAt ??= $now->modify('-1 day');
            }
        }
        foreach ($manager->getRepository(InvoiceLine::class)->findBy(['sourceType' => 'subscription']) as $line) {
            $line->invoice->subscription ??= $manager->find(Subscription::class, $line->sourceId);
        }
        $manager->flush();
    }
}
