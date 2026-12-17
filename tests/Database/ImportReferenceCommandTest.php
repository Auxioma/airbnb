<?php

namespace App\Tests\Database;

use App\Entity\Reference\Country;
use App\Entity\Reference\CountryTranslation;
use App\Entity\Reference\Currency;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class ImportReferenceCommandTest extends KernelTestCase
{
    public function testImportAddsMissingRowsAndKeepsEditedLabels(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->getConnection()->executeStatement('TRUNCATE users, locales, currencies, countries, listing_purposes, property_types, amenities, fee_types, roles CASCADE');
        $command = new CommandTester((new Application(self::$kernel))->find('app:reference:import'));

        $command->execute([]);
        $command->assertCommandIsSuccessful();
        $em->clear();

        $currencies = $em->getRepository(Currency::class);
        $this->assertSame([2, 0, 3], array_map(static fn (string $c): int => $currencies->findOneBy(['code' => $c])->minorUnit, ['EUR', 'JPY', 'KWD']));
        $this->assertSame(249, $em->getRepository(Country::class)->count(['isSupportedForListings' => true, 'isSupportedForBookings' => true]));
        $spain = $em->getRepository(Country::class)->findOneBy(['iso2' => 'ES']);
        $this->assertSame(['Espagne', 'Spanien'], [$spain->translations['fr']->name, $spain->translations['de']->name]);

        $spain->translations['fr']->name = 'Royaume d’Espagne';
        $em->flush();
        $count = $em->getRepository(CountryTranslation::class)->count();
        $em->clear();
        $command->execute([]);
        $em->clear();

        $this->assertSame($count, $em->getRepository(CountryTranslation::class)->count());
        $this->assertSame('Royaume d’Espagne', $em->getRepository(Country::class)->findOneBy(['iso2' => 'ES'])->translations['fr']->name);
    }
}
