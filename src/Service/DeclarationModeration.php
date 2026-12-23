<?php

namespace App\Service;

use App\Entity\Account\OwnerProfile;
use App\Entity\Account\User;
use App\Entity\Audit\AuditLog;
use App\Entity\Catalog\Listing;
use App\Entity\Compliance\ModerationReport;
use App\Entity\Compliance\OwnerDeclaration;
use App\Enum\DeclarationStatus;
use App\Enum\DeclarationType;
use App\Enum\PlatformCheck;
use App\Enum\ReportStatus;
use App\Message\DeclarationRejected;
use App\Message\DeclarationReported;
use App\Message\ReportDecided;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/** Contrôle des déclarations d'indépendance : section 6.4 du cahier des charges des établissements indépendants. */
final class DeclarationModeration
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly MessageBusInterface $bus,
    ) {
    }

    /** @return bool false si l'annonce n'a pas de badge */
    public function report(Listing $listing, User $reporter, ?string $details): bool
    {
        $declaration = $this->em->getRepository(OwnerDeclaration::class)->findOneBy([
            'ownerProfile' => $listing->ownerProfile,
            'type' => DeclarationType::NotOnMajorPlatforms,
            'status' => [DeclarationStatus::Declared, DeclarationStatus::Contested],
        ]);
        if (!$declaration?->showsBadge($this->clock->now())) {
            return false;
        }
        if ($this->em->getRepository(ModerationReport::class)->count(['declaration' => $declaration, 'reporter' => $reporter, 'status' => ReportStatus::Open])) {
            return true;
        }

        $report = new ModerationReport();
        $report->declaration = $declaration;
        $report->listing = $listing;
        $report->reporter = $reporter;
        $report->details = $details;
        $this->em->persist($report);
        // Décision 4 : l'état change, mais le badge reste affiché pendant l'examen.
        $declaration->status = DeclarationStatus::Contested;
        $this->log($reporter, 'moderation_report.created', $report);
        $this->em->flush();
        $this->bus->dispatch(new DeclarationReported((string) $report->id));

        return true;
    }

    public function respond(ModerationReport $report, User $user, string $response): void
    {
        if (ReportStatus::Open !== $report->status) {
            return;
        }
        $report->ownerResponse = $response;
        $report->ownerRespondedAt = $this->clock->now();
        $this->log($user, 'moderation_report.answered', $report);
        $this->em->flush();
    }

    /** @param bool $accurate true si le modérateur maintient la déclaration */
    public function decide(ModerationReport $report, bool $accurate, ?string $note, string $moderator): void
    {
        if (ReportStatus::Open !== $report->status) {
            return;
        }
        if (!$accurate) {
            $reports = $this->reject($report->declaration, $note, $moderator);
            $this->em->flush();
            $this->notifyRejection($report->declaration, $reports);

            return;
        }

        $this->close($report, ReportStatus::Dismissed, $note, $moderator);
        if (!$this->findOpen($report->declaration) && DeclarationStatus::Contested === $report->declaration->status) {
            $report->declaration->status = DeclarationStatus::Declared;
        }
        $this->em->flush();
        $this->bus->dispatch(new ReportDecided((string) $report->id));
    }

    public function check(OwnerDeclaration $declaration, PlatformCheck $result, string $moderator): void
    {
        $declaration->checkedAt = $this->clock->now();
        $declaration->checkResult = $result;
        $this->log(null, 'owner_declaration.checked', $declaration, ['moderator' => $moderator, 'result' => $result->value]);
        $reports = PlatformCheck::Found === $result && $declaration->status->showsBadge() ? $this->reject($declaration, null, $moderator) : null;
        $this->em->flush();
        if (null !== $reports) {
            $this->notifyRejection($declaration, $reports);
        }
    }

    /** Appelé quand la déclaration est retirée ou échue : il n'y a plus rien à décider. Le flush revient à l'appelant. */
    public function closeReports(OwnerDeclaration $declaration, ?User $user): void
    {
        foreach ($this->findOpen($declaration) as $report) {
            $report->status = ReportStatus::Closed;
            $this->log($user, 'moderation_report.closed', $report);
        }
    }

    /** @return list<ModerationReport> signalements ouverts, les plus anciens en premier */
    public function findOpenReports(?array $owners = null): array
    {
        $query = $this->em->createQueryBuilder()->select('r', 'd', 'l', 'o')
            ->from(ModerationReport::class, 'r')->join('r.declaration', 'd')->join('r.listing', 'l')->join('d.ownerProfile', 'o')
            ->where('r.status = :open')->setParameter('open', ReportStatus::Open)
            ->orderBy('r.id');
        if (null !== $owners) {
            $query->andWhere('d.ownerProfile IN (:owners)')->setParameter('owners', $owners ?: [null]);
        }

        return $query->getQuery()->getResult();
    }

    /** @return list<OwnerDeclaration> déclarations en cours que le modérateur n'a pas encore cherchées */
    public function findUnchecked(): array
    {
        return $this->em->createQuery('SELECT d, o FROM '.OwnerDeclaration::class.' d JOIN d.ownerProfile o WHERE d.type = :type AND d.status IN (:statuses) AND d.checkedAt IS NULL ORDER BY d.id')
            ->setParameter('type', DeclarationType::NotOnMajorPlatforms)
            ->setParameter('statuses', [DeclarationStatus::Declared, DeclarationStatus::Contested])
            ->getResult();
    }

    /**
     * @param list<OwnerProfile> $owners
     *
     * @return array<string, string> villes des annonces, indexées par id du propriétaire, pour la recherche manuelle
     */
    public function findCities(array $owners): array
    {
        if (!$owners) {
            return [];
        }
        $rows = $this->em->createQuery('SELECT DISTINCT IDENTITY(l.ownerProfile) AS owner, c.canonicalName AS city FROM '.Listing::class.' l JOIN l.property p JOIN p.address a JOIN a.city c WHERE l.ownerProfile IN (:owners) ORDER BY city')
            ->setParameter('owners', $owners)->getArrayResult();
        $cities = [];
        foreach ($rows as $row) {
            $cities[(string) $row['owner']][] = $row['city'];
        }

        return array_map(static fn (array $names): string => implode(', ', $names), $cities);
    }

    /** @return list<ModerationReport> signalements confirmés par le rejet */
    private function reject(OwnerDeclaration $declaration, ?string $note, string $moderator): array
    {
        $declaration->status = DeclarationStatus::Rejected;
        $declaration->rejectedAt = $this->clock->now();
        $this->log(null, 'owner_declaration.rejected', $declaration, ['moderator' => $moderator]);
        $reports = $this->findOpen($declaration);
        foreach ($reports as $report) {
            $this->close($report, ReportStatus::Upheld, $note, $moderator);
        }

        return $reports;
    }

    /** @param list<ModerationReport> $reports */
    private function notifyRejection(OwnerDeclaration $declaration, array $reports): void
    {
        $this->bus->dispatch(new DeclarationRejected((string) $declaration->id));
        foreach ($reports as $report) {
            $this->bus->dispatch(new ReportDecided((string) $report->id));
        }
    }

    private function close(ModerationReport $report, ReportStatus $status, ?string $note, string $moderator): void
    {
        $report->status = $status;
        $report->decidedAt = $this->clock->now();
        $report->decisionNote = $note;
        $this->log(null, 'moderation_report.'.$status->value, $report, ['moderator' => $moderator]);
    }

    /** @return list<ModerationReport> signalements ouverts, y compris les changements pas encore enregistrés */
    private function findOpen(OwnerDeclaration $declaration): array
    {
        $reports = $this->em->getRepository(ModerationReport::class)->findBy(['declaration' => $declaration, 'status' => ReportStatus::Open]);

        return array_values(array_filter($reports, static fn (ModerationReport $r): bool => ReportStatus::Open === $r->status));
    }

    /** Le compte du modérateur n'est pas un utilisateur de la base : son identifiant va dans les métadonnées. */
    private function log(?User $actor, string $action, ModerationReport|OwnerDeclaration $entity, array $metadata = []): void
    {
        $log = new AuditLog();
        $log->actor = $actor;
        $log->action = $action;
        $log->entityType = $entity instanceof ModerationReport ? 'moderation_report' : 'owner_declaration';
        $log->entityId = $entity->id;
        $log->outcome = 'success';
        $log->metadata = $metadata + ($entity instanceof ModerationReport ? ['owner_declaration' => (string) $entity->declaration->id] : ['owner_profile' => (string) $entity->ownerProfile->id]);
        $this->em->persist($log);
    }
}
