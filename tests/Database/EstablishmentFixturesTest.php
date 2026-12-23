<?php

namespace App\Tests\Database;

use App\DataFixtures\EstablishmentFixtures;
use App\Entity\Account\User;
use App\Enum\BookingStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class EstablishmentFixturesTest extends KernelTestCase
{
    /** Colonnes et états laissés sans données, avec la raison. */
    private const WITHOUT_DATA = [
        // Une réservation ne quitte pas un état final, et BookingFixtures confirme une réservation instantanée sans état « pending ».
        'booking_status_history.from_status=cancelled_by_guest',
        'booking_status_history.from_status=cancelled_by_owner',
        'booking_status_history.from_status=completed',
        'booking_status_history.from_status=disputed',
        'booking_status_history.from_status=expired',
        'booking_status_history.from_status=pending',
        'booking_status_history.from_status=rejected',
        // Une annonce en mode « contact » ne se réserve pas en ligne.
        'bookings.booking_mode=contact',
        // Identifiant officiel de GeoNames : il ne s'invente pas.
        'cities.external_geoname_id',
        // Les 24 langues du site n'ont ni région, ni écriture particulière, ni sens de droite à gauche.
        'locales.region_code',
        'locales.script_code',
        'locales.text_direction=rtl',
        // Le cahier des charges (10.1) laisse le numéro d'immatriculation vide.
        'organizations.registration_number',
        // L'application n'a pas encore de service de chiffrement.
        'organizations.tax_identifier_encrypted',
        // Unités de terrain.
        'properties.living_area_unit=acre',
        'properties.living_area_unit=hectare',
        'user_contact_methods.value_encrypted',
        // Aucun compte de démonstration n'est administrateur : son mot de passe serait public.
        'user_roles.granted_by_id',
    ];

    public function testEstablishmentsAreCompleteAndLoadedOnce(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $db = $em->getConnection();
        $db->executeStatement('TRUNCATE users, organizations, locales, currencies, countries, listing_purposes, property_types, amenities, fee_types, roles, media_assets CASCADE');

        $command = new CommandTester((new Application(self::$kernel))->find('doctrine:fixtures:load'));
        // Le second chargement ne doit rien ajouter.
        for ($i = 0; $i < 2; ++$i) {
            $command->execute(['--append' => true], ['interactive' => false]);
            $command->assertCommandIsSuccessful();
            $this->assertEquals(
                ['archived' => 2, 'draft' => 1, 'expired' => 1, 'pending_payment' => 1, 'pending_review' => 1, 'published' => 17, 'rejected' => 1, 'suspended' => 1],
                $db->fetchAllKeyValue('SELECT status, COUNT(*) FROM listings GROUP BY status ORDER BY status'),
            );
            $this->assertEquals(12, $db->fetchOne('SELECT COUNT(*) FROM owner_profiles WHERE organization_id IS NOT NULL AND slug IS NOT NULL'));
            $em->clear();
        }
        $this->assertEquals(12, $db->fetchOne('SELECT COUNT(*) FROM establishments e WHERE neighborhood IS NOT NULL AND directions IS NOT NULL AND house_rules IS NOT NULL AND opening_year IS NOT NULL AND EXISTS (SELECT 1 FROM establishment_media m WHERE m.establishment_id = e.id) AND EXISTS (SELECT 1 FROM establishment_amenities a WHERE a.establishment_id = e.id)'));

        $incomplete = $db->fetchFirstColumn(<<<'SQL'
            SELECT l.public_reference FROM listings l
            WHERE l.status = 'published' AND NOT (
                EXISTS (SELECT 1 FROM listing_media m WHERE m.listing_id = l.id AND m.is_cover)
                AND EXISTS (SELECT 1 FROM availability_calendars c WHERE c.listing_id = l.id)
                AND EXISTS (
                    SELECT 1 FROM subscription_items i JOIN subscriptions s ON s.id = i.subscription_id
                    WHERE i.listing_id = l.id AND i.status = 'active' AND s.status = 'active'
                )
                AND (SELECT COUNT(*) FROM listing_translations t WHERE t.listing_id = l.id AND t.locale IN ('fr', 'en')) = 2
            )
            SQL);
        $this->assertSame([], $incomplete);

        $empty = [];
        foreach ($em->getMetadataFactory()->getAllMetadata() as $metadata) {
            if (!$metadata->isMappedSuperclass && !$em->getRepository($metadata->name)->count([])) {
                $empty[] = $metadata->name;
            }
        }
        $this->assertSame([], $empty, 'Chaque entité a des fixtures.');
        $this->assertSame(self::WITHOUT_DATA, $this->findMissingData($em));
        $this->assertEquals(21, $db->fetchOne('SELECT COUNT(*) FROM bookings'));
        $this->assertCount(\count(BookingStatus::cases()), $db->fetchFirstColumn('SELECT DISTINCT status FROM bookings'));

        $user = $em->getRepository(User::class)->findOneBy(['email' => 'maison-corvelune@example.com']);
        $this->assertTrue(password_verify(EstablishmentFixtures::PASSWORD, $user->passwordHash));
    }

    /** @return list<string> colonnes toujours vides et états absents, sous la forme table.colonne ou table.colonne=état */
    private function findMissingData(EntityManagerInterface $em): array
    {
        $db = $em->getConnection();
        $missing = [];
        foreach ($em->getMetadataFactory()->getAllMetadata() as $metadata) {
            if ($metadata->isMappedSuperclass) {
                continue;
            }
            $table = $metadata->getTableName();
            $columns = array_map($metadata->getColumnName(...), $metadata->getFieldNames());
            foreach ($metadata->associationMappings as $association) {
                if ($association->isToOneOwningSide()) {
                    $columns[] = $association->joinColumns[0]->name;
                }
            }
            foreach ($columns as $column) {
                if (!$db->fetchOne("SELECT COUNT($column) FROM $table")) {
                    $missing[] = "$table.$column";
                }
            }
            foreach ($metadata->fieldMappings as $field) {
                if ($field->enumType) {
                    $states = $db->fetchFirstColumn("SELECT DISTINCT {$field->columnName} FROM $table");
                    foreach (array_diff(array_column($field->enumType::cases(), 'value'), $states) as $state) {
                        $missing[] = "$table.{$field->columnName}=$state";
                    }
                }
            }
        }
        sort($missing);

        return $missing;
    }
}
