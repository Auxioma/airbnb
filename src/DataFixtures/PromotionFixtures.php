<?php

namespace App\DataFixtures;

use App\Entity\Billing\PromotionCode;
use App\Entity\Billing\Subscription;
use App\Enum\SubscriptionStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

final class PromotionFixtures extends Fixture implements DependentFixtureInterface
{
    /** Code => réduction, sur chaque paiement, utilisations, fin, actif. */
    private const CODES = [
        'DEMO-BIENVENUE' => [20, false, null, null, true],
        'DEMO-PARTENAIRE' => [10, true, 50, '+6 months midnight', true],
        'DEMO-TERMINE' => [50, false, 10, '-1 month midnight', true],
        'DEMO-INACTIF' => [30, false, null, null, false],
    ];

    public function getDependencies(): array
    {
        return [DetailFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        foreach (self::CODES as $code => [$percent, $isRecurring, $max, $end, $isActive]) {
            if ($manager->getRepository(PromotionCode::class)->findOneBy(['code' => $code])) {
                continue;
            }
            $promotion = new PromotionCode();
            $promotion->code = $code;
            $promotion->percentOff = $percent;
            $promotion->isRecurring = $isRecurring;
            $promotion->maxRedemptions = $max;
            $promotion->expiresAt = $end ? new \DateTimeImmutable($end) : null;
            $promotion->isActive = $isActive;
            $manager->persist($promotion);
            if ('DEMO-PARTENAIRE' === $code && $subscription = $manager->getRepository(Subscription::class)->findOneBy(['provider' => BillingFixtures::PROVIDER, 'status' => SubscriptionStatus::Trialing])) {
                $subscription->promotionCode = $promotion;
            }
        }
        $manager->flush();
    }
}
