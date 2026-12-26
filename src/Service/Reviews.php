<?php

namespace App\Service;

use App\Entity\Account\User;
use App\Entity\Audit\AuditLog;
use App\Entity\Booking\Booking;
use App\Entity\Social\Review;
use App\Entity\Social\ReviewReport;
use App\Enum\BookingStatus;
use App\Enum\ReportStatus;
use App\Enum\ReviewReportReason;
use App\Enum\ReviewStatus;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Avis des voyageurs, réponses des hôtes et modération (section 12 du cahier des charges). */
final class Reviews
{
    public const MIN_LENGTH = 10;
    public const MAX_LENGTH = 2000;

    private const DAYS_TO_WRITE = 60;
    private const RECENT = 20;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly HostBookings $hosts,
        private readonly Notifier $notifier,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public static function isValidText(string $text): bool
    {
        return mb_strlen($text) >= self::MIN_LENGTH && mb_strlen($text) <= self::MAX_LENGTH;
    }

    public function find(Booking $booking): ?Review
    {
        return $this->em->getRepository(Review::class)->findOneBy(['booking' => $booking, 'authorUser' => $booking->guestUser]);
    }

    /** @return \DateTimeImmutable|null dernier jour pour écrire un avis, null si ce n'est pas ou plus possible */
    public function getDeadline(Booking $booking): ?\DateTimeImmutable
    {
        if (BookingStatus::Completed !== $booking->status || $this->find($booking)) {
            return null;
        }
        $deadline = new \DateTimeImmutable($booking->checkoutDate->format('Y-m-d').' 23:59:59 +'.self::DAYS_TO_WRITE.' days', new \DateTimeZone($booking->listingTimezone));

        return $deadline >= $this->clock->now() ? $deadline : null;
    }

    /** @return bool faux si le voyageur ne peut pas ou plus écrire un avis sur ce séjour */
    public function submit(Booking $booking, int $rating, string $body, string $locale): bool
    {
        if (!$this->getDeadline($booking)) {
            return false;
        }
        $review = new Review();
        $review->booking = $booking;
        $review->listing = $booking->listing;
        $review->authorUser = $booking->guestUser;
        $review->rating = $rating;
        $review->body = $body;
        $review->sourceLocale = $locale;
        $this->em->persist($review);
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            // Le formulaire est parti deux fois en même temps.
        }

        return true;
    }

    /** @return list<Review> avis publiés sur les annonces d'un hôte, les plus récents d'abord */
    public function findForHost(User $user): array
    {
        return $this->em->createQuery('SELECT r, l, u, p, b FROM '.Review::class.' r JOIN r.listing l JOIN r.authorUser u LEFT JOIN u.profile p JOIN r.booking b WHERE l.ownerProfile IN (:owners) AND r.status = :status ORDER BY r.publishedAt DESC, r.id DESC')
            ->setParameter('owners', $this->hosts->findOwners($user))->setParameter('status', ReviewStatus::Published)->getResult();
    }

    /** @return bool faux si l'avis a déjà une réponse ou n'est plus publié */
    public function respond(Review $review, User $host, string $response): bool
    {
        if ($review->hostResponse || ReviewStatus::Published !== $review->status) {
            return false;
        }
        $review->hostResponse = $response;
        $review->hostResponseAuthor = $host;
        $review->hostRespondedAt = $this->clock->now();
        $this->em->flush();

        return true;
    }

    /** Un second signalement de la même personne ne crée rien tant que le premier est ouvert. */
    public function report(Review $review, User $reporter, ReviewReportReason $reason, string $details): void
    {
        if ($this->em->getRepository(ReviewReport::class)->count(['review' => $review, 'reporter' => $reporter, 'status' => ReportStatus::Open])) {
            return;
        }
        $report = new ReviewReport();
        $report->review = $review;
        $report->reporter = $reporter;
        $report->reason = $reason;
        $report->details = $details;
        $this->em->persist($report);
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            // Le formulaire est parti deux fois en même temps.
        }
    }

    /** @return array{pending: list<Review>, reported: list<Review>, recent: list<Review>, reports: array<string, list<ReviewReport>>} avis à traiter, puis derniers avis publiés. reports est indexé par avis */
    public function findForModeration(): array
    {
        $repository = $this->em->getRepository(Review::class);
        $reported = $reports = [];
        foreach ($this->em->getRepository(ReviewReport::class)->findBy(['status' => ReportStatus::Open], ['createdAt' => 'ASC', 'id' => 'ASC']) as $report) {
            $id = (string) $report->review->id;
            $reported[$id] = $report->review;
            $reports[$id][] = $report;
        }

        return [
            'pending' => $repository->findBy(['status' => ReviewStatus::Pending], ['createdAt' => 'ASC', 'id' => 'ASC']),
            'reported' => array_values($reported),
            'recent' => array_values(array_filter($repository->findBy(['status' => ReviewStatus::Published], ['publishedAt' => 'DESC', 'id' => 'DESC'], self::RECENT), static fn (Review $r): bool => !isset($reported[(string) $r->id]))),
            'reports' => $reports,
        ];
    }

    /** @return bool faux si l'avis est déjà traité */
    public function publish(Review $review, string $moderator): bool
    {
        if (ReviewStatus::Pending !== $review->status) {
            return false;
        }
        $review->status = ReviewStatus::Published;
        $review->publishedAt = $this->clock->now();
        $this->log($review, 'review.published', $moderator);
        $this->em->flush();

        $this->notify($review, $review->authorUser, 'Votre avis est publié', 'app_trip', ['reference' => $review->booking->publicReference], 'Voir mes voyages');
        foreach ($this->hosts->findManagers($review->listing->ownerProfile) as $manager) {
            $this->notify($review, $manager, 'Vous avez reçu un avis', 'app_host_reviews', [], 'Avis');
        }

        return true;
    }

    /**
     * Refuse un avis en attente ou retire un avis publié. L'auteur reçoit le motif.
     *
     * @return bool faux si l'avis est déjà refusé
     */
    public function reject(Review $review, string $reason, string $moderator): bool
    {
        if (ReviewStatus::Rejected === $review->status) {
            return false;
        }
        $review->status = ReviewStatus::Rejected;
        $review->publishedAt = null;
        $review->rejectionReason = $reason;
        $this->log($review, 'review.rejected', $moderator, ['reason' => $reason]);
        $reports = $this->closeReports($review, ReportStatus::Upheld);
        $this->em->flush();

        $this->notify($review, $review->authorUser, 'Votre avis n’est pas publié', 'app_trip', ['reference' => $review->booking->publicReference], 'Voir mes voyages', $reason);
        $this->notifyReporters($reports, 'Merci. Un modérateur a confirmé votre signalement et a retiré le texte.');

        return true;
    }

    /** L'avis reste publié et l'hôte peut écrire une autre réponse. Le texte retiré reste dans le journal. */
    public function removeResponse(Review $review, string $moderator): bool
    {
        if (!$review->hostResponse) {
            return false;
        }
        $this->log($review, 'review.response_removed', $moderator, ['response' => $review->hostResponse]);
        $review->hostResponse = $review->hostResponseAuthor = $review->hostRespondedAt = null;
        $reports = $this->closeReports($review, ReportStatus::Upheld);
        $this->em->flush();
        $this->notifyReporters($reports, 'Merci. Un modérateur a confirmé votre signalement et a retiré le texte.');

        return true;
    }

    /** @return bool faux si aucun signalement n'est ouvert */
    public function dismissReports(Review $review, string $moderator): bool
    {
        if (!$reports = $this->closeReports($review, ReportStatus::Dismissed)) {
            return false;
        }
        $this->log($review, 'review.reports_dismissed', $moderator);
        $this->em->flush();
        $this->notifyReporters($reports, 'Un modérateur a examiné votre signalement. L’avis reste en ligne.');

        return true;
    }

    /** @return list<ReviewReport> */
    private function closeReports(Review $review, ReportStatus $status): array
    {
        $reports = $this->em->getRepository(ReviewReport::class)->findBy(['review' => $review, 'status' => ReportStatus::Open]);
        foreach ($reports as $report) {
            $report->status = $status;
            $report->decidedAt = $this->clock->now();
        }

        return $reports;
    }

    /** @param list<ReviewReport> $reports */
    private function notifyReporters(array $reports, string $text): void
    {
        foreach ($reports as $report) {
            if ($report->reporter) {
                $this->notifier->send($report->reporter, fn (): array => [
                    'title' => $this->translator->trans('Votre signalement a été examiné'),
                    'text' => $this->translator->trans($text),
                    'rows' => [$this->translator->trans('Logement') => $this->titleOf($report->review)],
                    'button' => $this->translator->trans('Centre d’aide'),
                    'route' => 'app_help',
                ]);
            }
        }
    }

    /** @param array<string, string> $parameters */
    private function notify(Review $review, User $to, string $title, string $route, array $parameters, string $button, ?string $reason = null): void
    {
        // L'adresse d'un compte effacé n'existe pas.
        if ($to->deletedAt) {
            return;
        }
        $this->notifier->send($to, fn (): array => [
            'title' => $this->translator->trans($title),
            'rows' => [$this->translator->trans('Logement') => $this->titleOf($review), $this->translator->trans('Note') => $review->rating.' / 5'] + ($reason ? [$this->translator->trans('Motif') => $reason] : []),
            'button' => $this->translator->trans($button),
            'route' => $route,
            'parameters' => $parameters,
        ]);
    }

    private function titleOf(Review $review): string
    {
        return $review->listing->translate($this->translator->getLocale())->title ?? $review->listing->publicReference;
    }

    /** @param array<string, string> $metadata */
    private function log(Review $review, string $action, string $moderator, array $metadata = []): void
    {
        $log = new AuditLog();
        $log->action = $action;
        $log->entityType = 'review';
        $log->entityId = $review->id;
        $log->outcome = 'success';
        $log->metadata = ['listing' => $review->listing->publicReference, 'moderator' => $moderator] + $metadata;
        $this->em->persist($log);
    }
}
