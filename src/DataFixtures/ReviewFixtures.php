<?php

namespace App\DataFixtures;

use App\Entity\Account\User;
use App\Entity\Social\Review;
use App\Entity\Social\ReviewReport;
use App\Enum\ReportStatus;
use App\Enum\ReviewReportReason;
use App\Enum\ReviewStatus;
use App\Service\HostBookings;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

/** Réponses des hôtes et signalements, sur les avis de BookingFixtures. */
final class ReviewFixtures extends Fixture implements DependentFixtureInterface
{
    /** Numéro de l'avis publié (null pour l'avis refusé), motif, texte, état. */
    private const REPORTS = [
        [2, ReviewReportReason::Fake, 'Le texte ressemble à une publicité.', ReportStatus::Open],
        [3, ReviewReportReason::Other, 'Il n’y a pas de petit-déjeuner dans ce logement.', ReportStatus::Dismissed],
        [1, ReviewReportReason::PersonalData, 'L’avis donne le nom du chemin.', ReportStatus::Dismissed],
        [null, ReviewReportReason::Offensive, 'Le texte insulte l’hôte.', ReportStatus::Upheld],
    ];

    public function __construct(private readonly HostBookings $hosts)
    {
    }

    public function getDependencies(): array
    {
        return [BookingFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        if ($manager->getRepository(ReviewReport::class)->count()) {
            return;
        }
        $find = static fn (ReviewStatus $status): array => $manager->createQuery('SELECT r FROM '.Review::class.' r JOIN r.booking b WHERE b.publicReference LIKE :demo AND r.status = :status ORDER BY b.publicReference')
            ->setParameter('demo', 'TM-DE00%')->setParameter('status', $status)->setMaxResults(4)->getResult();
        $reviews = $find(ReviewStatus::Published);
        $rejected = $find(ReviewStatus::Rejected)[0] ?? null;
        foreach ($reviews as $i => $review) {
            if ($i < 2 && !$review->hostResponse) {
                $review->hostResponse = ['Merci pour votre visite. Nous serons heureux de vous accueillir à nouveau.', 'Merci. Nous avons ajouté un plan d’accès dans la description.'][$i];
                $review->hostResponseAuthor = $this->hosts->findManagers($review->listing->ownerProfile)[0] ?? null;
                $review->hostRespondedAt = $review->publishedAt->modify('+1 day');
            }
        }
        $reporter = $manager->getRepository(User::class)->findOneBy(['emailNormalized' => 'visiteur04@visiteur.visiteur']);
        foreach (self::REPORTS as [$i, $reason, $details, $status]) {
            $review = null === $i ? $rejected : $reviews[$i] ?? null;
            if (!$review || !$reporter) {
                continue;
            }
            $report = new ReviewReport();
            $report->review = $review;
            $report->reporter = $reporter;
            $report->reason = $reason;
            $report->details = $details;
            $report->status = $status;
            $report->decidedAt = ReportStatus::Open === $status ? null : new \DateTimeImmutable('-2 days');
            $manager->persist($report);
        }
        $manager->flush();
    }
}
