<?php

namespace App\DataFixtures;

use App\Entity\Account\User;
use App\Entity\Catalog\Listing;
use App\Entity\Compliance\ModerationReport;
use App\Entity\Compliance\OwnerDeclaration;
use App\Enum\DeclarationStatus;
use App\Enum\PlatformCheck;
use App\Enum\ReportStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

/** Un signalement dans chaque état, et une recherche manuelle déjà faite. Chaque cas est ajouté une seule fois. */
final class ModerationFixtures extends Fixture implements DependentFixtureInterface
{
    /** Annonce, voyageur, état, lien donné par le voyageur, réponse du propriétaire, note du modérateur, date de la décision. */
    private const REPORTS = [
        // En attente de décision : le badge de DEMO-03 reste affiché (décision 4).
        ['DEMO-03-1', 'visiteur04@visiteur.visiteur', ReportStatus::Open, 'https://www.example.com/annonce-similaire', 'Ce lien montre un autre gîte du village. Nos gîtes sont loués seulement en direct et sur TrouveMoi.', null, null],
        ['DEMO-01-2', 'visiteur03@visiteur.visiteur', ReportStatus::Dismissed, null, 'L’hôtel du même nom sur Booking.com est à Saint-Malo, pas à Cancale.', 'Établissement différent, même nom.', '-2 weeks'],
        // Confirmé : la déclaration de DEMO-11 est rejetée (EstablishmentFixtures).
        ['DEMO-11-1', 'visiteur02@visiteur.visiteur', ReportStatus::Upheld, 'https://www.example.com/masia-riudelves', null, 'Annonce identique trouvée sur Booking.com.', '-1 month'],
        // Clos sans décision : le propriétaire de DEMO-04 a retiré sa déclaration.
        ['DEMO-04-1', 'visiteur01@visiteur.visiteur', ReportStatus::Closed, null, null, null, null],
    ];

    public function getDependencies(): array
    {
        return [EstablishmentFixtures::class, UserFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        $now = new \DateTimeImmutable();
        foreach (self::REPORTS as [$reference, $email, $status, $details, $response, $note, $decidedAgo]) {
            $listing = $manager->getRepository(Listing::class)->findOneBy(['publicReference' => $reference]);
            $reporter = $manager->getRepository(User::class)->findOneBy(['emailNormalized' => $email]);
            $declaration = $manager->getRepository(OwnerDeclaration::class)->findOneBy(['ownerProfile' => $listing?->ownerProfile], ['id' => 'DESC']);
            if (!$declaration || $manager->getRepository(ModerationReport::class)->count(['listing' => $listing, 'reporter' => $reporter])) {
                continue;
            }
            // Un signalement ouvert ne vise qu'une déclaration en cours.
            if (ReportStatus::Open === $status && !$declaration->status->showsBadge()) {
                continue;
            }

            $report = new ModerationReport();
            $report->declaration = $declaration;
            $report->listing = $listing;
            $report->reporter = $reporter;
            $report->status = $status;
            $report->details = $details;
            $report->ownerResponse = $response;
            $report->ownerRespondedAt = $response ? $now->modify('-1 day') : null;
            $report->decisionNote = $note;
            $report->decidedAt = $decidedAgo ? $now->modify($decidedAgo) : null;
            $manager->persist($report);
            if (ReportStatus::Open === $status) {
                $declaration->status = DeclarationStatus::Contested;
            }
        }

        // Recherche manuelle faite avant la publication (section 6.4) : rien trouvé.
        $owner = $manager->getRepository(Listing::class)->findOneBy(['publicReference' => 'DEMO-02-1'])?->ownerProfile;
        $declaration = $owner ? $manager->getRepository(OwnerDeclaration::class)->findOneBy(['ownerProfile' => $owner, 'status' => DeclarationStatus::Declared]) : null;
        if ($declaration && !$declaration->checkedAt) {
            $declaration->checkedAt = $now->modify('-7 weeks');
            $declaration->checkResult = PlatformCheck::NotFound;
        }
        $manager->flush();
    }
}
