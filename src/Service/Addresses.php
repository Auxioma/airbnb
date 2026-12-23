<?php

namespace App\Service;

use App\Entity\Reference\Address;
use App\Entity\Reference\City;
use App\Entity\Reference\Country;
use Doctrine\ORM\EntityManagerInterface;

/** Adresses saisies dans les formulaires des hôtes, avec les clés street, postal, city et country. */
final class Addresses
{
    /** Pays de l'Union européenne à plusieurs fuseaux : celui de la plus grande partie du pays. */
    private const TIMEZONES = ['CY' => 'Asia/Nicosia', 'DE' => 'Europe/Berlin', 'ES' => 'Europe/Madrid', 'PT' => 'Europe/Lisbon'];

    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    /** @param array<string, mixed> $data */
    public function matches(Address $address, array $data): bool
    {
        return [$address->country->iso2, $address->addressLine1 ?? '', $address->postalCode ?? '', $address->city->canonicalName ?? ''] === [$data['country'], $data['street'], $data['postal'], $data['city']];
    }

    /** @param array<string, mixed> $data */
    public function fill(Address $address, array $data): void
    {
        $country = $this->em->getRepository(Country::class)->findOneBy(['iso2' => $data['country']]);
        $address->country = $country;
        $address->city = $this->em->createQuery('SELECT c FROM '.City::class.' c WHERE c.country = :country AND LOWER(c.canonicalName) = LOWER(:name)')
            ->setParameter('country', $country)->setParameter('name', $data['city'])->setMaxResults(1)->getOneOrNullResult();
        if (!$address->city) {
            $address->city = new City();
            $address->city->country = $country;
            $address->city->canonicalName = $data['city'];
            $address->city->slug = HostListings::slug($data['city']);
            $this->em->persist($address->city);
        }
        $address->addressLine1 = $data['street'];
        $address->postalCode = $data['postal'] ?: null;
        $address->timezoneName = $country->defaultTimezone ?? self::TIMEZONES[$country->iso2] ?? null;
        // Ces valeurs décrivaient l'ancienne adresse.
        $address->subdivision = $address->district = $address->latitude = $address->longitude = $address->formattedAddress = null;
        $this->em->persist($address);
    }
}
