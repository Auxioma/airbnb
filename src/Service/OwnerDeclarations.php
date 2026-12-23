<?php

namespace App\Service;

use App\Entity\Account\OwnerProfile;
use App\Entity\Account\User;
use App\Entity\Audit\AuditLog;
use App\Entity\Compliance\OwnerDeclaration;
use App\Enum\DeclarationStatus;
use App\Enum\DeclarationType;
use App\Message\DeclarationExpiring;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/** Déclaration d'indépendance : section 6 du cahier des charges des établissements indépendants. */
final class OwnerDeclarations
{
    /** Date du texte de la section 6.2. Changer cette valeur quand le texte change. */
    public const TEXT_VERSION = '2026-12-17';

    /** Règle IND-3. */
    private const VALIDITY = '+12 months';

    /** Règle IND-3 : le rappel part 30 jours avant l'échéance, et le propriétaire peut renouveler à partir de là. */
    private const REMINDER = '+30 days';

    /** Décision du 24 décembre 2026 : après un rejet, le propriétaire attend 3 mois avant de déclarer à nouveau. */
    public const WAIT_AFTER_REJECTION = '+3 months';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly DeclarationModeration $moderation,
        private readonly MessageBusInterface $bus,
    ) {
    }

    /**
     * @param list<OwnerProfile> $owners
     *
     * @return array<string, OwnerDeclaration> déclarations qui donnent le badge, indexées par id du propriétaire
     */
    public function findValid(array $owners): array
    {
        if (!$owners) {
            return [];
        }
        $declarations = $this->em->createQuery('SELECT d FROM '.OwnerDeclaration::class.' d WHERE d.ownerProfile IN (:owners) AND d.type = :type AND d.status IN (:statuses) AND d.expiresAt > :now')
            ->setParameter('owners', $owners)
            ->setParameter('type', DeclarationType::NotOnMajorPlatforms)
            ->setParameter('statuses', [DeclarationStatus::Declared, DeclarationStatus::Contested])
            ->setParameter('now', $this->clock->now(), Types::DATETIMETZ_IMMUTABLE)
            ->getResult();
        $valid = [];
        foreach ($declarations as $declaration) {
            $valid[(string) $declaration->ownerProfile->id] = $declaration;
        }

        return $valid;
    }

    /**
     * @param list<OwnerProfile> $owners
     *
     * @return array<string, \DateTimeImmutable> date à partir de laquelle chaque propriétaire peut déclarer à nouveau, s'il doit attendre
     */
    public function findBlockedUntil(array $owners): array
    {
        if (!$owners) {
            return [];
        }
        $rows = $this->em->createQuery('SELECT IDENTITY(d.ownerProfile) AS owner, MAX(d.rejectedAt) AS rejectedAt FROM '.OwnerDeclaration::class.' d WHERE d.ownerProfile IN (:owners) AND d.type = :type AND d.status = :rejected GROUP BY d.ownerProfile')
            ->setParameter('owners', $owners)
            ->setParameter('type', DeclarationType::NotOnMajorPlatforms)
            ->setParameter('rejected', DeclarationStatus::Rejected)
            ->getArrayResult();
        $now = $this->clock->now();
        $blocked = [];
        foreach ($rows as $row) {
            $until = $row['rejectedAt'] ? new \DateTimeImmutable($row['rejectedAt'])->modify(self::WAIT_AFTER_REJECTION) : null;
            if ($until > $now) {
                $blocked[(string) $row['owner']] = $until;
            }
        }

        return $blocked;
    }

    public function isRenewable(OwnerDeclaration $declaration): bool
    {
        $now = $this->clock->now();

        return $declaration->showsBadge($now) && $declaration->expiresAt <= $now->modify(self::REMINDER);
    }

    /** @return bool false si le propriétaire doit encore attendre après un rejet */
    public function declare(OwnerProfile $owner, User $user): bool
    {
        if ($this->findBlockedUntil([$owner])) {
            return false;
        }
        $now = $this->clock->now();
        foreach ($this->findActive($owner) as $declaration) {
            if ($this->isRenewable($declaration)) {
                $this->renew($declaration, $user);

                return true;
            }
            if ($declaration->showsBadge($now)) {
                return true;
            }
            $declaration->status = DeclarationStatus::Expired;
            $this->moderation->closeReports($declaration, $user);
        }
        // Doctrine insère avant de mettre à jour : l'ancienne déclaration doit quitter l'index unique d'abord.
        $this->em->flush();

        $declaration = new OwnerDeclaration();
        $declaration->ownerProfile = $owner;
        $declaration->textVersion = self::TEXT_VERSION;
        $declaration->declaredBy = $user;
        $declaration->declaredAt = $now;
        $declaration->expiresAt = $now->modify(self::VALIDITY);
        $this->em->persist($declaration);
        $this->log($user, 'owner_declaration.declared', $declaration);
        $this->em->flush();

        return true;
    }

    public function withdraw(OwnerProfile $owner, User $user): void
    {
        foreach ($this->findActive($owner) as $declaration) {
            $declaration->status = DeclarationStatus::Withdrawn;
            $declaration->withdrawnAt = $this->clock->now();
            $this->log($user, 'owner_declaration.withdrawn', $declaration);
            $this->moderation->closeReports($declaration, $user);
        }
        $this->em->flush();
    }

    /** @return int nombre de rappels envoyés */
    public function sendReminders(): int
    {
        $now = $this->clock->now();
        $declarations = $this->em->createQuery('SELECT d FROM '.OwnerDeclaration::class.' d WHERE d.type = :type AND d.status IN (:statuses) AND d.expiresAt > :now AND d.expiresAt <= :limit AND d.remindedAt IS NULL ORDER BY d.id')
            ->setParameter('type', DeclarationType::NotOnMajorPlatforms)
            ->setParameter('statuses', [DeclarationStatus::Declared, DeclarationStatus::Contested])
            ->setParameter('now', $now, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('limit', $now->modify(self::REMINDER), Types::DATETIMETZ_IMMUTABLE)
            ->getResult();
        foreach ($declarations as $declaration) {
            $declaration->remindedAt = $now;
            $this->log(null, 'owner_declaration.reminded', $declaration);
        }
        // La date est enregistrée avant l'envoi : une commande relancée n'envoie pas un deuxième rappel.
        $this->em->flush();
        foreach ($declarations as $declaration) {
            $this->bus->dispatch(new DeclarationExpiring((string) $declaration->id));
        }

        return \count($declarations);
    }

    /** Règle IND-5 : passe en `expired` les déclarations échues, qui n'affichent déjà plus le badge. */
    public function expire(): int
    {
        $declarations = $this->em->createQuery('SELECT d FROM '.OwnerDeclaration::class.' d WHERE d.type = :type AND d.status IN (:statuses) AND d.expiresAt <= :now')
            ->setParameter('type', DeclarationType::NotOnMajorPlatforms)
            ->setParameter('statuses', [DeclarationStatus::Declared, DeclarationStatus::Contested])
            ->setParameter('now', $this->clock->now(), Types::DATETIMETZ_IMMUTABLE)
            ->getResult();
        foreach ($declarations as $declaration) {
            $declaration->status = DeclarationStatus::Expired;
            $this->log(null, 'owner_declaration.expired', $declaration);
            $this->moderation->closeReports($declaration, null);
        }
        $this->em->flush();

        return \count($declarations);
    }

    /** La même ligne reste en place : l'index unique n'accepte qu'une déclaration en cours, et les signalements ouverts restent liés. */
    private function renew(OwnerDeclaration $declaration, User $user): void
    {
        $now = $this->clock->now();
        $previous = ['previous_declared_at' => $declaration->declaredAt->format(\DATE_ATOM), 'previous_text_version' => $declaration->textVersion];
        $declaration->textVersion = self::TEXT_VERSION;
        $declaration->declaredBy = $user;
        $declaration->declaredAt = $now;
        $declaration->expiresAt = $now->modify(self::VALIDITY);
        $declaration->remindedAt = null;
        $this->log($user, 'owner_declaration.renewed', $declaration, $previous);
        $this->em->flush();
    }

    /** @return list<OwnerDeclaration> */
    private function findActive(OwnerProfile $owner): array
    {
        return $this->em->getRepository(OwnerDeclaration::class)->findBy([
            'ownerProfile' => $owner,
            'type' => DeclarationType::NotOnMajorPlatforms,
            'status' => [DeclarationStatus::Declared, DeclarationStatus::Contested],
        ]);
    }

    private function log(?User $user, string $action, OwnerDeclaration $declaration, array $metadata = []): void
    {
        $log = new AuditLog();
        $log->actor = $user;
        $log->action = $action;
        $log->entityType = 'owner_declaration';
        $log->entityId = $declaration->id;
        $log->outcome = 'success';
        $log->metadata = ['owner_profile' => (string) $declaration->ownerProfile->id, 'text_version' => $declaration->textVersion] + $metadata;
        $this->em->persist($log);
    }
}
