<?php

namespace App\DataFixtures;

use App\Entity\Account\OrganizationMember;
use App\Entity\Catalog\Listing;
use App\Entity\Compliance\RegistrationNumber;
use App\Enum\RegistrationStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

/** Numéros d'enregistrement inventés : aucun pays n'utilise ce format. Le numéro est facultatif, donc les autres annonces n'en ont pas. */
final class RegistrationNumberFixtures extends Fixture implements DependentFixtureInterface
{
    /** Annonce => état, motif du refus. */
    private const NUMBERS = [
        'DEMO-01-1' => [RegistrationStatus::Verified, null],
        'DEMO-01-2' => [RegistrationStatus::Verified, null],
        'DEMO-02-1' => [RegistrationStatus::Declared, null],
        'DEMO-03-1' => [RegistrationStatus::Declared, null],
        'DEMO-04-1' => [RegistrationStatus::Rejected, 'Numéro inconnu de la mairie.'],
        'DEMO-05-1' => [RegistrationStatus::Verified, null],
        'DEMO-06-1' => [RegistrationStatus::Declared, null],
        'DEMO-07-1' => [RegistrationStatus::Rejected, 'Ce numéro est celui d’un autre logement.'],
        'DEMO-08-1' => [RegistrationStatus::Verified, null],
        'DEMO-09-1' => [RegistrationStatus::Declared, null],
    ];

    public function getDependencies(): array
    {
        return [EstablishmentFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        $now = new \DateTimeImmutable();
        foreach (self::NUMBERS as $reference => [$status, $reason]) {
            $listing = $manager->getRepository(Listing::class)->findOneBy(['publicReference' => $reference]);
            if (!$listing || $manager->getRepository(RegistrationNumber::class)->count(['property' => $listing->property])) {
                continue;
            }
            $registration = new RegistrationNumber();
            $registration->property = $listing->property;
            $registration->number = $reference.'-ENR';
            $registration->status = $status;
            $registration->declaredBy = $manager->getRepository(OrganizationMember::class)->findOneBy(['organization' => $listing->ownerProfile->organization])?->user;
            $registration->declaredAt = $now->modify('-5 days');
            $registration->checkedAt = RegistrationStatus::Declared === $status ? null : $now->modify('-2 days');
            $registration->rejectionReason = $reason;
            $manager->persist($registration);
        }
        $manager->flush();
    }
}
