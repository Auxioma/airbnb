<?php

namespace App\Service;

use App\Entity\Account\OwnerProfile;
use App\Entity\Account\User;
use App\Entity\Account\UserContactMethod;
use App\Entity\Account\UserProfile;
use App\Entity\Audit\AuditLog;
use App\Entity\Catalog\Listing;
use App\Enum\ContactType;
use App\Enum\ListingStatus;
use App\Enum\UserStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/** Actions de l'administrateur sur un compte. {@see \App\Security\UserChecker} refuse la connexion d'un compte suspendu et arrête sa session. */
final class AccountAdministration
{
    /** Annonce mise en pause parce que ses gestionnaires sont suspendus. */
    private const PAUSED = 'listing.paused';

    public function __construct(private readonly EntityManagerInterface $em, private readonly HostBookings $hosts)
    {
    }

    /**
     * Met aussi en pause les annonces qui n'ont plus aucun gestionnaire actif.
     *
     * @return int|null nombre d'annonces mises en pause, null si le compte n'est pas actif
     */
    public function suspend(User $user, string $moderator): ?int
    {
        return $this->change($user, UserStatus::Active, UserStatus::Suspended, 'user.suspended', $moderator);
    }

    /** @return int|null nombre d'annonces remises en ligne, null si le compte n'est pas suspendu */
    public function reactivate(User $user, string $moderator): ?int
    {
        return $this->change($user, UserStatus::Suspended, UserStatus::Active, 'user.reactivated', $moderator);
    }

    public function findPhone(User $user): ?string
    {
        return $this->findContact($user, ContactType::Phone)?->valueNormalized;
    }

    /** @throws \Doctrine\DBAL\Exception\UniqueConstraintViolationException si un autre compte vient de prendre l'e-mail */
    public function update(User $user, string $email, string $firstName, ?string $lastName, ?string $phone, string $moderator): void
    {
        if (!$user->profile) {
            $user->profile = new UserProfile();
            $user->profile->user = $user;
        }
        $changes = array_keys(array_filter([
            'email' => $email !== $user->email,
            'first_name' => $firstName !== $user->profile->firstName,
            'last_name' => $lastName !== $user->profile->lastName,
            'phone' => $phone !== $this->findPhone($user),
        ]));
        if (!$changes) {
            return;
        }

        if (mb_strtolower($email) !== $user->emailNormalized) {
            $user->emailVerifiedAt = null;
            if ($contact = $this->findContact($user, ContactType::Email)) {
                $contact->valueNormalized = mb_strtolower($email);
                $contact->isVerified = false;
                $contact->verifiedAt = null;
            }
        }
        $user->email = $email;
        $user->profile->firstName = $firstName;
        $user->profile->lastName = $lastName;
        if (\in_array('phone', $changes, true)) {
            $this->changePhone($user, $phone);
        }
        // Le journal garde le nom des champs, pas les données personnelles.
        $this->log('user', $user->id, 'user.updated', ['moderator' => $moderator, 'fields' => $changes]);
        $this->em->flush();
    }

    private function changePhone(User $user, ?string $phone): void
    {
        $contact = $this->findContact($user, ContactType::Phone);
        if (null === $phone) {
            $this->em->remove($contact);

            return;
        }
        if (!$contact) {
            $contact = new UserContactMethod();
            $contact->user = $user;
            $contact->type = ContactType::Phone;
            $contact->isPrimary = true;
            $this->em->persist($contact);
        }
        $contact->valueNormalized = $phone;
        $contact->isVerified = false;
        $contact->verifiedAt = null;
    }

    private function findContact(User $user, ContactType $type): ?UserContactMethod
    {
        return $this->em->getRepository(UserContactMethod::class)->findOneBy(['user' => $user, 'type' => $type, 'isPrimary' => true]);
    }

    private function change(User $user, UserStatus $from, UserStatus $to, string $action, string $moderator): ?int
    {
        if ($from !== $user->status || $user->deletedAt) {
            return null;
        }

        return $this->em->wrapInTransaction(function () use ($user, $to, $action, $moderator): int {
            $user->status = $to;
            // findManagers() lit l'état des comptes dans la base.
            $this->em->flush();
            $count = 0;
            foreach ($this->hosts->findOwners($user) as $owner) {
                $count += UserStatus::Active === $to ? $this->resumeListings($owner, $moderator) : $this->pauseListings($owner, $moderator);
            }
            $this->log('user', $user->id, $action, ['moderator' => $moderator, 'listings' => $count]);

            return $count;
        });
    }

    private function pauseListings(OwnerProfile $owner, string $moderator): int
    {
        if ($this->hosts->findManagers($owner)) {
            return 0;
        }
        $listings = $this->em->getRepository(Listing::class)->findBy(['ownerProfile' => $owner, 'status' => ListingStatus::Published, 'deletedAt' => null]);
        foreach ($listings as $listing) {
            $listing->status = ListingStatus::Suspended;
            $this->log('listing', $listing->id, self::PAUSED, ['moderator' => $moderator]);
        }

        return \count($listings);
    }

    /** Une annonce suspendue pour une autre raison reste suspendue. */
    private function resumeListings(OwnerProfile $owner, string $moderator): int
    {
        $count = 0;
        foreach ($this->em->getRepository(Listing::class)->findBy(['ownerProfile' => $owner, 'status' => ListingStatus::Suspended, 'deletedAt' => null]) as $listing) {
            $last = $this->em->getRepository(AuditLog::class)->findOneBy(['entityType' => 'listing', 'entityId' => $listing->id], ['id' => 'DESC']);
            if (self::PAUSED === $last?->action) {
                $listing->status = ListingStatus::Published;
                $this->log('listing', $listing->id, 'listing.resumed', ['moderator' => $moderator]);
                ++$count;
            }
        }

        return $count;
    }

    /** @param array<string, mixed> $metadata */
    private function log(string $entityType, Uuid $entityId, string $action, array $metadata): void
    {
        $log = new AuditLog();
        $log->action = $action;
        $log->entityType = $entityType;
        $log->entityId = $entityId;
        $log->outcome = 'success';
        $log->metadata = $metadata;
        $this->em->persist($log);
    }
}
