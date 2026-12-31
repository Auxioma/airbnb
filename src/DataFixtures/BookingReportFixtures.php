<?php

namespace App\DataFixtures;

use App\Entity\Booking\Booking;
use App\Entity\Compliance\BookingReport;
use App\Enum\BookingReportReason;
use App\Enum\BookingStatus;
use App\Enum\ReportStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

final class BookingReportFixtures extends Fixture implements DependentFixtureInterface
{
    /** État de la réservation, motif, texte, état du signalement, réponse du modérateur. */
    private const REPORTS = [
        [BookingStatus::Disputed, BookingReportReason::Misleading, 'Il n’y a pas de cuisine, alors que l’annonce en montre une.', ReportStatus::Open, null],
        [BookingStatus::Confirmed, BookingReportReason::Access, 'L’hôte ne répond pas et je n’ai pas le code de la porte.', ReportStatus::Open, null],
        [BookingStatus::Confirmed, BookingReportReason::Other, 'Je voudrais arriver un jour plus tôt.', ReportStatus::Dismissed, 'Demandez ce changement à l’hôte depuis la messagerie.'],
        [BookingStatus::Completed, BookingReportReason::Safety, 'Le détecteur de fumée ne fonctionnait pas.', ReportStatus::Upheld, 'L’hôte a remplacé le détecteur de fumée.'],
        [BookingStatus::CancelledByOwner, BookingReportReason::Payment, 'Je n’ai pas encore reçu le remboursement.', ReportStatus::Dismissed, 'Le remboursement est parti. Votre banque peut mettre dix jours à l’afficher.'],
    ];

    public function getDependencies(): array
    {
        return [BookingFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        if ($manager->getRepository(BookingReport::class)->count([])) {
            return;
        }
        $now = new \DateTimeImmutable();
        $used = [];
        foreach (self::REPORTS as [$bookingStatus, $reason, $details, $status, $answer]) {
            foreach ($manager->getRepository(Booking::class)->findBy(['status' => $bookingStatus], ['publicReference' => 'ASC']) as $booking) {
                if (!$booking->confirmedAt || isset($used[$booking->publicReference])) {
                    continue;
                }
                $used[$booking->publicReference] = true;
                $report = new BookingReport();
                $report->booking = $booking;
                $report->reason = $reason;
                $report->details = $details;
                $report->status = $status;
                $report->answer = $answer;
                $report->decidedAt = $answer ? $now->modify('-2 days') : null;
                $manager->persist($report);
                break;
            }
        }
        $manager->flush();
    }
}
