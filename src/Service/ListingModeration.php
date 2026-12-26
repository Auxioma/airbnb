<?php

namespace App\Service;

use App\Entity\Audit\AuditLog;
use App\Entity\Booking\Booking;
use App\Entity\Catalog\Listing;
use App\Entity\Catalog\ListingTranslation;
use App\Enum\BookingStatus;
use App\Enum\ListingStatus;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Décisions du modérateur sur les annonces (section 11.2 du cahier des charges). */
final class ListingModeration
{
    public const PAGE_SIZE = 50;

    private const SUSPENDED = 'listing.suspended';
    private const REJECTED = 'listing.rejected';

    private const FROM = <<<'SQL'
        FROM listings l
        JOIN owner_profiles o ON o.id = l.owner_profile_id
        JOIN properties p ON p.id = l.property_id
        JOIN addresses a ON a.id = p.address_id
        JOIN countries country ON country.id = l.country_id
        LEFT JOIN cities c ON c.id = a.city_id
        LEFT JOIN listing_translations t ON t.listing_id = l.id AND t.locale = l.publication_locale
        WHERE l.deleted_at IS NULL AND concat_ws(' ', l.public_reference, t.title, o.public_name, c.canonical_name) ILIKE :search
        SQL;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly HostListings $listings,
        private readonly HostBookings $hosts,
        private readonly Subscriptions $subscriptions,
        private readonly Notifier $notifier,
        private readonly ListingReports $reports,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /** @return array<string, int> nombre d'annonces trouvées par état */
    public function countByStatus(string $search): array
    {
        return $this->em->getConnection()->fetchAllKeyValue('SELECT l.status, COUNT(*) '.self::FROM.' GROUP BY l.status', ['search' => self::pattern($search)]);
    }

    /** @return list<array<string, mixed>> les annonces à valider d'abord, puis les plus récentes */
    public function search(string $search, ?ListingStatus $status, int $page): array
    {
        return $this->em->getConnection()->fetchAllAssociative(
            'SELECT l.public_reference AS reference, l.status, l.updated_at, t.title, o.public_name AS owner, c.canonical_name AS city, country.iso2 AS country '
            .self::FROM.($status ? ' AND l.status = :status' : '')." ORDER BY (l.status = 'pending_review') DESC, l.updated_at DESC, l.id DESC LIMIT ".self::PAGE_SIZE.' OFFSET '.(($page - 1) * self::PAGE_SIZE),
            ['search' => self::pattern($search)] + ($status ? ['status' => $status->value] : []),
        );
    }

    public function find(string $reference): ?Listing
    {
        return $this->em->getRepository(Listing::class)->findOneBy(['publicReference' => $reference, 'deletedAt' => null]);
    }

    /** @return list<AuditLog> les plus récentes d'abord */
    public function getHistory(Listing $listing): array
    {
        $ids = [$listing->id, ...$listing->translations->map(static fn (ListingTranslation $t): Uuid => $t->id)->getValues()];

        return $this->em->getRepository(AuditLog::class)->findBy(['entityType' => ['listing', 'listing_translation'], 'entityId' => $ids], ['id' => 'DESC']);
    }

    /** Suspendue par un modérateur, et pas à cause d'un impayé ou d'un compte suspendu. */
    public function isSuspendedByModerator(Listing $listing): bool
    {
        return ListingStatus::Suspended === $listing->status && self::SUSPENDED === $this->findLastAction($listing);
    }

    public function countCurrentBookings(Listing $listing): int
    {
        return $this->em->createQuery('SELECT COUNT(b.id) FROM '.Booking::class.' b WHERE b.listing = :listing AND b.status IN (:statuses)')
            ->setParameter('listing', $listing)
            ->setParameter('statuses', [BookingStatus::Pending, BookingStatus::AwaitingOwner, BookingStatus::Accepted, BookingStatus::Confirmed, BookingStatus::Disputed])
            ->getSingleScalarResult();
    }

    /**
     * Motifs des refus et des suspensions, montrés à l'hôte.
     *
     * @param list<Listing> $listings
     *
     * @return array<string, string> par référence d'annonce
     */
    public function findReasons(array $listings): array
    {
        $references = [];
        foreach ($listings as $listing) {
            if (\in_array($listing->status, [ListingStatus::Rejected, ListingStatus::Suspended], true)) {
                $references[(string) $listing->id] = $listing->publicReference;
            }
        }
        if (!$references) {
            return [];
        }
        $rows = $this->em->getConnection()->fetchAllAssociative("SELECT DISTINCT ON (entity_id) entity_id, action, metadata->>'reason' AS reason FROM audit_logs WHERE entity_type = 'listing' AND entity_id IN (?) ORDER BY entity_id, id DESC", [array_keys($references)], [ArrayParameterType::STRING]);
        $reasons = [];
        foreach ($rows as $row) {
            if (null !== $row['reason'] && \in_array($row['action'], [self::REJECTED, self::SUSPENDED], true)) {
                $reasons[$references[$row['entity_id']]] = $row['reason'];
            }
        }

        return $reasons;
    }

    /** @return bool faux si l'annonce n'attend plus de décision ou ne peut pas être en ligne */
    public function approve(Listing $listing, string $moderator): bool
    {
        return $this->change($listing, function () use ($listing, $moderator): ?array {
            if (ListingStatus::PendingReview !== $listing->status || !$this->canBeOnline($listing)) {
                return null;
            }
            $this->publish($listing);
            $this->log($listing, 'listing.approved', $moderator);

            return ['Votre annonce est en ligne', ''];
        });
    }

    public function reject(Listing $listing, string $reason, string $moderator): bool
    {
        return $this->change($listing, function () use ($listing, $reason, $moderator): ?array {
            if (ListingStatus::PendingReview !== $listing->status) {
                return null;
            }
            $listing->status = ListingStatus::Rejected;
            $this->subscriptions->release($listing);
            $this->log($listing, self::REJECTED, $moderator, $reason);

            return ['Votre annonce est refusée', 'Corrigez-la, puis publiez-la de nouveau.', $reason];
        });
    }

    /** Les réservations déjà faites ne changent pas. */
    public function suspend(Listing $listing, string $reason, string $moderator): bool
    {
        $upheld = [];
        $isDone = $this->change($listing, function () use ($listing, $reason, $moderator, &$upheld): ?array {
            // Une pause automatique devient une suspension : un paiement ne remet plus l'annonce en ligne.
            if (!\in_array($listing->status, [ListingStatus::Published, ListingStatus::Suspended], true) || $this->isSuspendedByModerator($listing)) {
                return null;
            }
            $listing->status = ListingStatus::Suspended;
            $this->log($listing, self::SUSPENDED, $moderator, $reason);
            $upheld = $this->reports->uphold($listing, $reason, $moderator);

            return ['Votre annonce est suspendue', 'Elle n’est plus visible sur le site. Vos réservations ne changent pas.', $reason];
        });
        $this->reports->notify($upheld);

        return $isDone;
    }

    /** L'annonce est masquée si l'hôte ne peut plus publier : il la remet en ligne lui-même. */
    public function reactivate(Listing $listing, string $moderator): bool
    {
        return $this->change($listing, function () use ($listing, $moderator): ?array {
            if (!$this->isSuspendedByModerator($listing)) {
                return null;
            }
            $this->log($listing, 'listing.reactivated', $moderator);
            if ($this->canBeOnline($listing)) {
                $this->publish($listing);

                return ['Votre annonce est en ligne', ''];
            }
            $listing->status = ListingStatus::Archived;
            $this->subscriptions->release($listing);

            return ['Votre annonce n’est plus suspendue', 'Elle est masquée. Vous pouvez la publier de nouveau.'];
        });
    }

    /** L'annonce reste dans la base, avec ses anciennes réservations. */
    public function delete(Listing $listing, string $reason, string $moderator): bool
    {
        $upheld = [];
        $isDone = $this->change($listing, function () use ($listing, $reason, $moderator, &$upheld): ?array {
            if ($this->countCurrentBookings($listing)) {
                return null;
            }
            $listing->status = ListingStatus::Archived;
            $listing->deletedAt = $this->clock->now();
            $this->subscriptions->release($listing);
            $this->log($listing, 'listing.deleted', $moderator, $reason);
            $upheld = $this->reports->uphold($listing, $reason, $moderator);

            return ['Votre annonce est supprimée', '', $reason];
        });
        $this->reports->notify($upheld);

        return $isDone;
    }

    /** Correction exceptionnelle du texte dans sa langue d'origine. L'ancien texte va dans le journal. */
    public function editText(Listing $listing, string $title, string $description, string $reason, string $moderator): void
    {
        $translation = $listing->translations[$listing->publicationLocale];
        $previous = ['title' => $translation->title, 'description' => $translation->description];
        if (!array_diff_assoc(['title' => $title, 'description' => $description], $previous)) {
            return;
        }
        $this->listings->saveText($listing, $title, $description);

        // Le type n'est pas "listing" : la dernière action de l'annonce doit rester sa suspension.
        $log = new AuditLog();
        $log->action = 'listing.text_edited';
        $log->entityType = 'listing_translation';
        $log->entityId = $translation->id;
        $log->outcome = 'success';
        $log->metadata = ['moderator' => $moderator, 'reason' => $reason, 'previous' => $previous];
        $this->em->persist($log);
        $this->em->flush();
    }

    /** @param callable(): ?array{0: string, 1: string, 2?: string} $action titre, texte et motif de l'e-mail, null si l'action est impossible */
    private function change(Listing $listing, callable $action): bool
    {
        $content = $this->em->wrapInTransaction(function () use ($listing, $action): ?array {
            // Même ordre que Subscriptions : le propriétaire, puis l'annonce. BookingManager verrouille l'annonce.
            $this->em->lock($listing->ownerProfile, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($listing, LockMode::PESSIMISTIC_WRITE);

            return $action();
        });
        if (!$content) {
            return false;
        }

        [$title, $text] = $content;
        foreach ($this->hosts->findManagers($listing->ownerProfile) as $manager) {
            $this->notifier->send($manager, fn (): array => [
                'title' => $this->translator->trans($title),
                'text' => '' === $text ? '' : $this->translator->trans($text),
                'rows' => array_filter([
                    $this->translator->trans('Logement') => $listing->translate($this->translator->getLocale())->title ?? $listing->publicReference,
                    $this->translator->trans('Motif') => $content[2] ?? null,
                ]),
                'button' => $this->translator->trans('Vos annonces'),
                'route' => 'app_host_listings',
            ]);
        }

        return true;
    }

    private function canBeOnline(Listing $listing): bool
    {
        return $this->hosts->findManagers($listing->ownerProfile) && $this->listings->hasEnoughPhotos($listing) && $this->subscriptions->cover($listing);
    }

    private function publish(Listing $listing): void
    {
        $listing->status = ListingStatus::Published;
        $listing->publishedAt ??= $this->clock->now();
    }

    private function findLastAction(Listing $listing): ?string
    {
        return $this->em->getRepository(AuditLog::class)->findOneBy(['entityType' => 'listing', 'entityId' => $listing->id], ['id' => 'DESC'])?->action;
    }

    private function log(Listing $listing, string $action, string $moderator, ?string $reason = null): void
    {
        $log = new AuditLog();
        $log->action = $action;
        $log->entityType = 'listing';
        $log->entityId = $listing->id;
        $log->outcome = 'success';
        $log->metadata = ['moderator' => $moderator] + (null === $reason ? [] : ['reason' => $reason]);
        $this->em->persist($log);
    }

    private static function pattern(string $search): string
    {
        return '%'.addcslashes($search, '\\%_').'%';
    }
}
