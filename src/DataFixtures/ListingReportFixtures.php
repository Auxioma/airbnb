<?php

namespace App\DataFixtures;

use App\Entity\Account\User;
use App\Entity\Catalog\Listing;
use App\Entity\Compliance\ListingReport;
use App\Enum\ListingReportReason;
use App\Enum\ReportStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

final class ListingReportFixtures extends Fixture implements DependentFixtureInterface
{
    /** Annonce, voyageur, motif, texte, état, note du modérateur. */
    private const REPORTS = [
        ['DEMO-01-1', 'visiteur02@visiteur.visiteur', ListingReportReason::Misleading, 'La chambre est plus petite que sur les photos.', ReportStatus::Open, null],
        ['DEMO-01-1', 'visiteur03@visiteur.visiteur', ListingReportReason::Other, 'Le numéro de rue indiqué par l’hôte n’existe pas.', ReportStatus::Open, null],
        ['DEMO-05-1', 'visiteur04@visiteur.visiteur', ListingReportReason::Scam, 'L’hôte me demande de payer par virement avant la réservation.', ReportStatus::Open, null],
        ['DEMO-03-1', 'visiteur01@visiteur.visiteur', ListingReportReason::Prohibited, 'La description contient un numéro de téléphone.', ReportStatus::Dismissed, 'Aucun numéro dans la description.'],
        // Le modérateur a suspendu cette annonce, puis l'hôte l'a corrigée.
        ['DEMO-06-1', 'visiteur01@visiteur.visiteur', ListingReportReason::Misleading, 'Il n’y a pas de vue sur la mer.', ReportStatus::Upheld, 'La description parlait d’une vue sur la mer.'],
    ];

    public function getDependencies(): array
    {
        return [EstablishmentFixtures::class, UserFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        $now = new \DateTimeImmutable();
        foreach (self::REPORTS as [$reference, $email, $reason, $details, $status, $note]) {
            $listing = $manager->getRepository(Listing::class)->findOneBy(['publicReference' => $reference]);
            $reporter = $manager->getRepository(User::class)->findOneBy(['emailNormalized' => $email]);
            if (!$listing || !$reporter || $manager->getRepository(ListingReport::class)->count(['listing' => $listing, 'reporter' => $reporter])) {
                continue;
            }
            $report = new ListingReport();
            $report->listing = $listing;
            $report->reporter = $reporter;
            $report->reason = $reason;
            $report->details = $details;
            $report->status = $status;
            $report->decisionNote = $note;
            $report->decidedAt = $note ? $now->modify('-3 days') : null;
            $manager->persist($report);
        }
        $manager->flush();
    }
}
