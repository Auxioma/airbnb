<?php

namespace App\Service;

use App\Entity\Account\User;
use App\Entity\Audit\AuditLog;
use App\Entity\Catalog\Listing;
use App\Entity\Compliance\ListingReport;
use App\Enum\ListingReportReason;
use App\Enum\ReportStatus;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Signalements d'annonces par les voyageurs (section 5.4 du cahier des charges). */
final class ListingReports
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly Notifier $notifier,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /** Un second signalement du même voyageur ne crée rien tant que le premier est ouvert. */
    public function create(Listing $listing, User $reporter, ListingReportReason $reason, string $details): void
    {
        if ($this->em->getRepository(ListingReport::class)->count(['listing' => $listing, 'reporter' => $reporter, 'status' => ReportStatus::Open])) {
            return;
        }
        $report = new ListingReport();
        $report->listing = $listing;
        $report->reporter = $reporter;
        $report->reason = $reason;
        $report->details = $details;
        $this->em->persist($report);
        $this->log($report, 'listing_report.created', $reporter);
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            // Le formulaire est parti deux fois en même temps.
        }
    }

    /** @return list<ListingReport> les plus anciens d'abord */
    public function findOpen(?Listing $listing = null): array
    {
        return $this->em->getRepository(ListingReport::class)->findBy(['status' => ReportStatus::Open] + ($listing ? ['listing' => $listing] : []), ['createdAt' => 'ASC', 'id' => 'ASC']);
    }

    /** @return bool faux si le signalement est déjà décidé */
    public function dismiss(ListingReport $report, ?string $note, string $moderator): bool
    {
        if (ReportStatus::Open !== $report->status) {
            return false;
        }
        $this->close($report, ReportStatus::Dismissed, $note, $moderator);
        $this->em->flush();
        $this->notify([$report]);

        return true;
    }

    /**
     * L'annonce est retirée : tous ses signalements sont confirmés. Le flush et l'appel à notify() reviennent à l'appelant.
     *
     * @return list<ListingReport>
     */
    public function uphold(Listing $listing, string $note, string $moderator): array
    {
        $reports = $this->findOpen($listing);
        foreach ($reports as $report) {
            $this->close($report, ReportStatus::Upheld, $note, $moderator);
        }

        return $reports;
    }

    /** @param list<ListingReport> $reports signalements décidés */
    public function notify(array $reports): void
    {
        foreach ($reports as $report) {
            if (!$report->reporter) {
                continue;
            }
            $listing = $report->listing;
            $text = ReportStatus::Upheld === $report->status ? 'Merci. Un modérateur a confirmé votre signalement et a retiré l’annonce.' : 'Un modérateur a examiné votre signalement. L’annonce reste en ligne.';
            $this->notifier->send($report->reporter, fn (): array => [
                'title' => $this->translator->trans('Votre signalement a été examiné'),
                'text' => $this->translator->trans($text),
                'rows' => [$this->translator->trans('Logement') => $listing->translate($this->translator->getLocale())->title ?? $listing->publicReference],
                'button' => $this->translator->trans('Centre d’aide'),
                'route' => 'app_help',
            ]);
        }
    }

    private function close(ListingReport $report, ReportStatus $status, ?string $note, string $moderator): void
    {
        $report->status = $status;
        $report->decidedAt = $this->clock->now();
        $report->decisionNote = $note;
        $this->log($report, 'listing_report.'.$status->value, null, ['moderator' => $moderator]);
    }

    /** @param array<string, string> $metadata */
    private function log(ListingReport $report, string $action, ?User $actor, array $metadata = []): void
    {
        $log = new AuditLog();
        $log->actor = $actor;
        $log->action = $action;
        $log->entityType = 'listing_report';
        $log->entityId = $report->id;
        $log->outcome = 'success';
        $log->metadata = ['listing' => $report->listing->publicReference] + $metadata;
        $this->em->persist($log);
    }
}
