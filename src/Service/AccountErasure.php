<?php

namespace App\Service;

use App\Entity\Account\OwnerProfile;
use App\Entity\Account\User;
use App\Entity\Catalog\Establishment;
use App\Entity\Catalog\Listing;
use App\Entity\Catalog\ListingMedia;
use App\Enum\ListingStatus;
use App\Enum\UserStatus;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Efface les données personnelles d'un compte.
 *
 * Le compte reste dans la base sans identité, car les réservations, les paiements et les
 * factures doivent être conservés. Les avis restent aussi, sans nom d'auteur.
 */
final class AccountErasure
{
    private const CURRENT_BOOKINGS = "('pending', 'awaiting_owner', 'accepted', 'confirmed', 'disputed')";

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly HostBookings $hosts,
        private readonly Subscriptions $subscriptions,
        private readonly ListingPhotos $photos,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return list<string> raisons, en français pour l'administration, qui empêchent l'effacement */
    public function findObstacles(User $user): array
    {
        $db = $this->em->getConnection();
        $obstacles = [];
        if ($db->fetchOne('SELECT 1 FROM bookings WHERE guest_user_id = ? AND status IN '.self::CURRENT_BOOKINGS.' LIMIT 1', [(string) $user->id])) {
            $obstacles[] = 'Le voyageur a une réservation en cours.';
        }
        foreach ($this->findOwners($user) as $owner) {
            if ($db->fetchOne('SELECT 1 FROM bookings WHERE owner_profile_id = ? AND status IN '.self::CURRENT_BOOKINGS.' LIMIT 1', [(string) $owner->id])) {
                $obstacles[] = \sprintf('« %s » a une réservation en cours.', $owner->publicName);
            }
            $subscription = $this->subscriptions->findCurrent($owner);
            if ($subscription && $this->subscriptions->isManaged($subscription)) {
                $obstacles[] = \sprintf('« %s » a un abonnement en cours : l’hôte doit le résilier et attendre la fin de la période.', $owner->publicName);
            }
        }

        return $obstacles;
    }

    /**
     * À appeler dans une transaction, après findObstacles().
     *
     * @return callable(): void supprime les fichiers des photos, à appeler après la validation de la transaction
     */
    public function erase(User $user): callable
    {
        $files = [];
        foreach ($this->findOwners($user) as $owner) {
            $files = [...$files, ...$this->eraseOwner($owner)];
        }

        $db = $this->em->getConnection();
        $id = (string) $user->id;
        $addresses = $db->fetchFirstColumn('SELECT address_id FROM user_addresses WHERE user_id = ?', [$id]);
        foreach (['user_contact_methods', 'user_addresses', 'user_favorites', 'user_locale_preferences', 'user_currency_preferences', 'user_roles'] as $table) {
            $db->executeStatement("DELETE FROM $table WHERE user_id = ?", [$id]);
        }
        $db->executeStatement(<<<'SQL'
            DELETE FROM addresses a WHERE a.id IN (?)
            AND NOT EXISTS (SELECT 1 FROM properties WHERE address_id = a.id)
            AND NOT EXISTS (SELECT 1 FROM establishments WHERE address_id = a.id)
            AND NOT EXISTS (SELECT 1 FROM user_addresses WHERE address_id = a.id)
            SQL, [$addresses], [ArrayParameterType::STRING]);
        $now = $this->clock->now()->format(\DATE_ATOM);
        $db->executeStatement('UPDATE organization_members SET revoked_at = GREATEST(joined_at, ?::timestamptz) WHERE user_id = ? AND revoked_at IS NULL', [$now, $id]);
        $db->executeStatement("UPDATE messages SET body = '', deleted_at = COALESCE(deleted_at, GREATEST(sent_at, ?::timestamptz)) WHERE sender_user_id = ?", [$now, $id]);
        $db->executeStatement('UPDATE listing_reports SET reporter_id = NULL WHERE reporter_id = ?', [$id]);
        $db->executeStatement('UPDATE review_reports SET reporter_id = NULL WHERE reporter_id = ?', [$id]);
        $db->executeStatement('UPDATE reviews SET host_response_author_id = NULL WHERE host_response_author_id = ?', [$id]);
        $db->executeStatement('UPDATE privacy_requests SET message = NULL WHERE requester_id = ?', [$id]);

        // ".invalid" est réservé : aucun e-mail ne peut partir à cette adresse.
        $user->email = 'compte-supprime-'.$id.'@invalid.invalid';
        $user->passwordHash = $user->emailVerifiedAt = $user->lastLoginAt = $user->preferredLocale = $user->preferredCurrency = null;
        $user->status = UserStatus::Closed;
        $user->deletedAt = $this->clock->now();
        if ($profile = $user->profile) {
            $profile->firstName = $profile->lastName = $profile->displayName = $profile->birthDate = $profile->profilePhotoMedia = $profile->bio = null;
        }
        $this->em->flush();

        return function () use ($files): void {
            array_map($this->photos->deleteFile(...), $files);
        };
    }

    /** @return list<\App\Entity\Catalog\MediaAsset> photos envoyées par l'hôte */
    private function eraseOwner(OwnerProfile $owner): array
    {
        $assets = [];
        foreach ($this->em->getRepository(Listing::class)->findBy(['ownerProfile' => $owner]) as $listing) {
            $listing->status = ListingStatus::Archived;
            $listing->deletedAt ??= $this->clock->now();
            $this->subscriptions->release($listing);
            foreach ($this->em->getRepository(ListingMedia::class)->findBy(['listing' => $listing]) as $media) {
                if ($this->photos->isUploaded($media->mediaAsset)) {
                    $assets[] = $media->mediaAsset;
                    $this->em->remove($media);
                }
            }
        }
        // La fiche contient l'e-mail et le téléphone de l'hôte.
        if ($establishment = $this->em->getRepository(Establishment::class)->findOneBy(['ownerProfile' => $owner])) {
            foreach ($establishment->photos as $photo) {
                if ($this->photos->isUploaded($photo->mediaAsset)) {
                    $assets[] = $photo->mediaAsset;
                }
                $this->em->remove($photo);
            }
            $this->em->remove($establishment);
        }
        $this->em->flush();
        array_map($this->em->remove(...), $assets);
        $owner->description = $owner->slug = null;
        // Le nom d'une société reste : il est sur ses factures.
        if ($owner->user) {
            $owner->publicName = 'Ancien hôte';
        }
        $this->em->flush();
        $db = $this->em->getConnection();
        $db->executeStatement('DELETE FROM registration_numbers r USING properties p WHERE p.id = r.property_id AND p.owner_profile_id = ?', [(string) $owner->id]);
        $db->executeStatement('DELETE FROM address_translations t USING properties p WHERE p.address_id = t.address_id AND p.owner_profile_id = ?', [(string) $owner->id]);
        $db->executeStatement('UPDATE addresses SET address_line_1 = NULL, address_line_2 = NULL, address_line_3 = NULL, building_name = NULL, building_number = NULL, street_name = NULL, formatted_address = NULL, latitude = NULL, longitude = NULL WHERE id IN (SELECT address_id FROM properties WHERE owner_profile_id = ?) AND NOT EXISTS (SELECT 1 FROM properties p WHERE p.address_id = addresses.id AND p.owner_profile_id <> ?)', [(string) $owner->id, (string) $owner->id]);

        return $assets;
    }

    /** @return list<OwnerProfile> établissements que personne d'autre ne gère */
    private function findOwners(User $user): array
    {
        return array_values(array_filter($this->hosts->findOwners($user), fn (OwnerProfile $owner): bool => !array_filter($this->hosts->findManagers($owner), static fn (User $manager): bool => $manager !== $user)));
    }
}
