<?php

namespace App\DataFixtures;

use App\Entity\Account\TermsAcceptance;
use App\Entity\Account\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

final class TermsAcceptanceFixtures extends Fixture implements DependentFixtureInterface
{
    private const VERSION = 'demo';

    public function getDependencies(): array
    {
        return [UserFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        foreach (range(1, 4) as $number) {
            $user = $manager->getRepository(User::class)->findOneBy(['emailNormalized' => UserFixtures::email($number)]);
            if (!$user || $manager->getRepository(TermsAcceptance::class)->count(['user' => $user, 'version' => self::VERSION])) {
                continue;
            }
            $acceptance = new TermsAcceptance();
            $acceptance->user = $user;
            $acceptance->version = self::VERSION;
            $acceptance->acceptedAt = new \DateTimeImmutable('-6 months');
            $manager->persist($acceptance);
        }
        $manager->flush();
    }
}
