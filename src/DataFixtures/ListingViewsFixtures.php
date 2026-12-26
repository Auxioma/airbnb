<?php

namespace App\DataFixtures;

use App\Entity\Catalog\Listing;
use App\Entity\Catalog\ListingDailyViews;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

/** Vues inventées des quatre-vingt-dix derniers jours, pour les annonces des dix premiers hôtes. */
final class ListingViewsFixtures extends Fixture implements DependentFixtureInterface
{
    private const DAYS = 90;

    public function getDependencies(): array
    {
        return [EstablishmentFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        $today = new \DateTimeImmutable('midnight');
        foreach (range(1, 10) as $host) {
            foreach ([1, 2] as $unit) {
                $listing = $manager->getRepository(Listing::class)->findOneBy(['publicReference' => \sprintf('DEMO-%02d-%d', $host, $unit)]);
                if (!$listing) {
                    continue;
                }
                $known = array_flip(array_map(static fn (ListingDailyViews $v): string => $v->day->format('Y-m-d'), $manager->getRepository(ListingDailyViews::class)->findBy(['listing' => $listing])));
                // Un jour déjà ancien montre que les vues sont chargées : les visites réelles ne remontent pas si loin.
                if (\count($known) > self::DAYS / 2) {
                    continue;
                }
                for ($i = self::DAYS; $i > 0; --$i) {
                    $day = $today->modify("-$i days");
                    if (isset($known[$day->format('Y-m-d')])) {
                        continue;
                    }
                    $views = new ListingDailyViews();
                    $views->listing = $listing;
                    $views->day = $day;
                    $views->views = 2 + ($i * 7 + $host * 5) % 9 + ($day->format('N') > 5 ? 6 : 0) + intdiv(self::DAYS - $i, 15) - ($unit - 1);
                    $manager->persist($views);
                }
            }
        }
        $manager->flush();
    }
}
