<?php

namespace App\Service;

use App\Entity\Account\User;
use App\Enum\ListingStatus;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/** Logements favoris d'un compte. Ceux d'un visiteur sans compte restent dans son navigateur (app.js). */
final class Favorites
{
    public function __construct(
        private readonly Connection $db,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return list<string> références des annonces */
    public function findReferences(User $user): array
    {
        return $this->db->fetchFirstColumn('SELECT l.public_reference FROM user_favorites f JOIN listings l ON l.id = f.listing_id WHERE f.user_id = ? ORDER BY f.id', [(string) $user->id]);
    }

    /**
     * Les annonces inconnues ou non publiées sont ignorées : le navigateur peut garder une ancienne référence.
     *
     * @param list<string> $references
     */
    public function add(User $user, array $references): void
    {
        $listings = $this->db->fetchFirstColumn('SELECT id FROM listings WHERE public_reference IN (?) AND status = ?', [$references, ListingStatus::Published->value], [ArrayParameterType::STRING]);
        foreach ($listings as $listing) {
            // Deux onglets peuvent ajouter le même logement en même temps.
            $this->db->executeStatement(
                'INSERT INTO user_favorites (id, user_id, listing_id, created_at) VALUES (?, ?, ?, ?) ON CONFLICT (user_id, listing_id) DO NOTHING',
                [(string) Uuid::v7(), (string) $user->id, $listing, $this->clock->now()->format('Y-m-d H:i:sP')],
            );
        }
    }

    public function remove(User $user, string $reference): void
    {
        $this->db->executeStatement('DELETE FROM user_favorites WHERE user_id = ? AND listing_id = (SELECT id FROM listings WHERE public_reference = ?)', [(string) $user->id, $reference]);
    }
}
