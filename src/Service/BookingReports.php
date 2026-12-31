<?php

namespace App\Service;

use App\Entity\Account\User;
use App\Entity\Audit\AuditLog;
use App\Entity\Booking\Booking;
use App\Entity\Compliance\BookingReport;
use App\Enum\BookingReportReason;
use App\Enum\ReportStatus;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Problèmes signalés par les voyageurs sur leurs réservations (sections 10 et 11.4 du cahier des charges). */
final class BookingReports
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly Notifier $notifier,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /** Une réservation annulée après sa confirmation compte aussi : le voyageur peut attendre un remboursement. */
    public function isReportable(Booking $booking): bool
    {
        return null !== $booking->confirmedAt;
    }

    /** Un second signalement ne crée rien tant que le premier est ouvert. */
    public function create(Booking $booking, BookingReportReason $reason, string $details): void
    {
        if ($this->em->getRepository(BookingReport::class)->count(['booking' => $booking, 'status' => ReportStatus::Open])) {
            return;
        }
        $report = new BookingReport();
        $report->booking = $booking;
        $report->reason = $reason;
        $report->details = $details;
        $this->em->persist($report);
        $this->log($report, 'booking_report.created', $booking->guestUser);
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            // Le formulaire est parti deux fois en même temps.
        }
    }

    /** @return list<BookingReport> les plus récents d'abord */
    public function findAll(Booking $booking): array
    {
        return $this->em->getRepository(BookingReport::class)->findBy(['booking' => $booking], ['createdAt' => 'DESC', 'id' => 'DESC']);
    }

    /** @return list<BookingReport> les plus anciens d'abord */
    public function findOpen(): array
    {
        return $this->em->getRepository(BookingReport::class)->findBy(['status' => ReportStatus::Open], ['createdAt' => 'ASC', 'id' => 'ASC']);
    }

    /** @return bool faux si le signalement est déjà décidé */
    public function decide(BookingReport $report, bool $upheld, string $answer, string $moderator): bool
    {
        if (ReportStatus::Open !== $report->status) {
            return false;
        }
        $report->status = $upheld ? ReportStatus::Upheld : ReportStatus::Dismissed;
        $report->decidedAt = $this->clock->now();
        $report->answer = $answer;
        $this->log($report, 'booking_report.'.$report->status->value, null, ['moderator' => $moderator]);
        $this->em->flush();
        $this->notify($report);

        return true;
    }

    private function notify(BookingReport $report): void
    {
        $booking = $report->booking;
        // Un compte effacé n'a plus d'adresse e-mail.
        if ($booking->guestUser->deletedAt) {
            return;
        }
        $this->notifier->send($booking->guestUser, fn (): array => [
            'title' => $this->translator->trans('Votre signalement a été examiné'),
            'text' => $this->translator->trans('Un modérateur a examiné votre signalement.'),
            'rows' => [
                $this->translator->trans('Logement') => $booking->listing->translate($this->translator->getLocale())->title ?? $booking->listing->publicReference,
                $this->translator->trans('Réponse de notre équipe') => $report->answer,
            ],
            'button' => $this->translator->trans('Voir mes voyages'),
            'route' => 'app_trip',
            'parameters' => ['reference' => $booking->publicReference],
        ]);
    }

    /** @param array<string, string> $metadata */
    private function log(BookingReport $report, string $action, ?User $actor, array $metadata = []): void
    {
        $log = new AuditLog();
        $log->actor = $actor;
        $log->action = $action;
        $log->entityType = 'booking_report';
        $log->entityId = $report->id;
        $log->outcome = 'success';
        $log->metadata = ['booking' => $report->booking->publicReference] + $metadata;
        $this->em->persist($log);
    }
}
