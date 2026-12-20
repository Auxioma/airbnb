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
                ['draft' => 1, 'pending_payment' => 1, 'pending_review' => 1, 'published' => 17],
                $db->fetchAllKeyValue('SELECT status, COUNT(*) FROM listings GROUP BY status'),
            );
            $this->assertEquals(12, $db->fetchOne('SELECT COUNT(*) FROM owner_profiles WHERE organization_id IS NOT NULL AND slug IS NOT NULL'));
            $em->clear();
        }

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
        $this->assertEquals(21, $db->fetchOne('SELECT COUNT(*) FROM bookings'));
        $this->assertCount(\count(BookingStatus::cases()), $db->fetchFirstColumn('SELECT DISTINCT status FROM bookings'));

        $user = $em->getRepository(User::class)->findOneBy(['email' => 'maison-corvelune@example.com']);
        $this->assertTrue(password_verify(EstablishmentFixtures::PASSWORD, $user->passwordHash));
    }
}
