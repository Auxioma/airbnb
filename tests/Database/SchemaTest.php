<?php

namespace App\Tests\Database;

use App\Entity\Account\OwnerProfile;
use App\Entity\Account\User;
use App\Entity\Booking\AvailabilityBlock;
use App\Entity\Booking\AvailabilityCalendar;
use App\Entity\Booking\Booking;
use App\Entity\Catalog\Listing;
use App\Entity\Catalog\ListingPurpose;
use App\Entity\Catalog\ListingTranslation;
use App\Entity\Catalog\Property;
use App\Entity\Catalog\PropertyType;
use App\Entity\Reference\Address;
use App\Entity\Reference\Country;
use App\Entity\Reference\Currency;
use App\Enum\BlockType;
use App\Enum\BookingMode;
use App\Enum\BookingStatus;
use App\Enum\PricePeriod;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class SchemaTest extends KernelTestCase
{
    private const EXCLUSION_VIOLATION = '23P01';
    private const CHECK_VIOLATION = '23514';
    private const LOCK_TIMEOUT = '55P03';

    private EntityManagerInterface $em;
    private Listing $listing;

    protected function setUp(): void
    {
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->executeStatement('TRUNCATE users, currencies, countries, listing_purposes, property_types CASCADE');
        $this->listing = $this->createListing();
    }

    public function testOverlappingStaysAreRejected(): void
    {
        $this->em->persist($this->createBooking('2027-06-10', '2027-06-15'));
        $this->em->flush();
        $this->em->persist($this->createBooking('2027-06-14', '2027-06-18'));

        $this->assertSqlState(self::EXCLUSION_VIOLATION, $this->em->flush(...));
    }

    public function testDepartureAndArrivalOnTheSameDayAreAllowed(): void
    {
        $this->em->persist($this->createBooking('2027-06-10', '2027-06-15'));
        $this->em->persist($this->createBooking('2027-06-15', '2027-06-18'));
        $this->em->flush();

        $this->assertSame(2, $this->em->getRepository(Booking::class)->count());
    }

    #[DataProvider('provideNonBlockingStatuses')]
    public function testOtherStatusesDoNotBlockTheCalendar(BookingStatus $status): void
    {
        $this->em->persist($this->createBooking('2027-06-10', '2027-06-15', $status));
        $this->em->persist($this->createBooking('2027-06-10', '2027-06-15'));
        $this->em->flush();

        $this->assertSame(2, $this->em->getRepository(Booking::class)->count());
    }

    public static function provideNonBlockingStatuses(): iterable
    {
        yield [BookingStatus::AwaitingOwner];
        yield [BookingStatus::Rejected];
        yield [BookingStatus::CancelledByGuest];
    }

    public function testConcurrentBookingsCannotBothBeConfirmed(): void
    {
        $this->em->persist($this->createBooking('2027-06-10', '2027-06-15', BookingStatus::AwaitingOwner));
        $this->em->persist($this->createBooking('2027-06-12', '2027-06-16', BookingStatus::AwaitingOwner));
        $this->em->flush();
        $first = $this->em->getConnection();
        $second = DriverManager::getConnection($first->getParams());
        $second->executeStatement("SET lock_timeout = '200ms'");
        $confirm = static fn (Connection $c, string $date) => $c->executeStatement("UPDATE bookings SET status = 'confirmed', confirmed_at = now() WHERE checkin_date = ?", [$date]);

        $first->beginTransaction();
        $confirm($first, '2027-06-10');
        // La seconde transaction attend la fin de la première, puis échoue.
        $this->assertSqlState(self::LOCK_TIMEOUT, static fn () => $confirm($second, '2027-06-12'));
        $first->commit();
        $this->assertSqlState(self::EXCLUSION_VIOLATION, static fn () => $confirm($second, '2027-06-12'));
        $second->close();
    }

    public function testBookingBlockCannotOverlapAnOwnerBlock(): void
    {
        $calendar = new AvailabilityCalendar();
        $calendar->listing = $this->listing;
        $calendar->timezoneName = 'Asia/Tokyo';
        $booking = $this->createBooking('2027-06-10', '2027-06-15');
        $owner = $this->createBlock($calendar, '2027-06-14', '2027-06-20', BlockType::OwnerBlock);
        $stay = $this->createBlock($calendar, '2027-06-10', '2027-06-15', BlockType::Booking);
        $stay->booking = $booking;
        array_map($this->em->persist(...), [$calendar, $booking, $owner, $stay]);

        $this->assertSqlState(self::EXCLUSION_VIOLATION, $this->em->flush(...));
    }

    public function testTotalMustMatchItsParts(): void
    {
        $booking = $this->createBooking('2027-06-10', '2027-06-15');
        ++$booking->totalMinor;
        $this->em->persist($booking);

        $this->assertSqlState(self::CHECK_VIOLATION, $this->em->flush(...));
    }

    public function testEmailIsUniqueWhateverItsCase(): void
    {
        $this->em->persist($this->createUser('Ana@Example.com'));
        $this->em->flush();
        $this->em->persist($this->createUser(' ana@example.com'));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->em->flush();
    }

    public function testListingHasSeveralTranslationsAndKeepsItsCurrency(): void
    {
        foreach (['ja' => '京都の町家', 'fr' => 'Maison de ville à Kyoto'] as $locale => $title) {
            $translation = new ListingTranslation();
            $translation->listing = $this->listing;
            $translation->locale = $locale;
            $translation->title = $title;
            $translation->slug = 'kyoto-'.$locale;
            $translation->description = $title;
            $this->em->persist($translation);
        }
        $this->em->flush();
        $this->em->clear();

        $listing = $this->em->find(Listing::class, $this->listing->id);
        $this->assertSame('京都の町家', $listing->translations['ja']->title);
        $this->assertSame('Maison de ville à Kyoto', $listing->translations['fr']->title);
        $this->assertSame([12500, 'JPY', 0], [$listing->priceAmountMinor, $listing->currency->code, $listing->currency->minorUnit]);
        $this->assertNull($listing->property->address->postalCode);
    }

    private function assertSqlState(string $expected, callable $action): void
    {
        try {
            $action();
        } catch (DriverException $e) {
            $this->assertSame($expected, $e->getSQLState(), $e->getMessage());

            return;
        }
        $this->fail('La base a accepté une donnée invalide.');
    }

    private function createListing(): Listing
    {
        $currency = new Currency();
        $currency->code = 'JPY';
        $currency->name = 'Japanese Yen';
        $currency->minorUnit = 0;

        $country = new Country();
        $country->iso2 = 'JP';

        $address = new Address();
        $address->country = $country;

        $owner = new OwnerProfile();
        $owner->user = $this->createUser('owner@example.com');
        $owner->publicName = 'Léa';

        $type = new PropertyType();
        $type->code = 'house';

        $property = new Property();
        $property->ownerProfile = $owner;
        $property->address = $address;
        $property->propertyType = $type;

        $purpose = new ListingPurpose();
        $purpose->code = 'short_term_rent';

        $listing = new Listing();
        $listing->publicReference = 'TM-1';
        $listing->property = $property;
        $listing->ownerProfile = $owner;
        $listing->listingPurpose = $purpose;
        $listing->publicationLocale = 'ja';
        $listing->country = $country;
        $listing->currency = $currency;
        $listing->priceAmountMinor = 12500;
        $listing->pricePeriod = PricePeriod::Night;

        array_map($this->em->persist(...), [$currency, $country, $address, $owner->user, $owner, $type, $property, $purpose, $listing]);
        $this->em->flush();

        return $listing;
    }

    private function createUser(string $email): User
    {
        $user = new User();
        $user->email = $email;

        return $user;
    }

    private function createBooking(string $checkin, string $checkout, BookingStatus $status = BookingStatus::Confirmed): Booking
    {
        $booking = new Booking();
        $booking->publicReference = bin2hex(random_bytes(8));
        $booking->listing = $this->listing;
        $booking->ownerProfile = $this->listing->ownerProfile;
        $booking->guestUser = $this->listing->ownerProfile->user;
        $booking->status = $status;
        $booking->bookingMode = BookingMode::Request;
        $booking->checkinDate = new \DateTimeImmutable($checkin);
        $booking->checkoutDate = new \DateTimeImmutable($checkout);
        $booking->guestCount = 2;
        $booking->listingTimezone = 'Asia/Tokyo';
        $booking->currency = $this->listing->currency;
        $booking->subtotalMinor = $booking->totalMinor = 62500;
        $booking->requestedAt = new \DateTimeImmutable();
        $booking->confirmedAt = BookingStatus::Confirmed === $status ? new \DateTimeImmutable() : null;

        return $booking;
    }

    private function createBlock(AvailabilityCalendar $calendar, string $start, string $end, BlockType $type): AvailabilityBlock
    {
        $block = new AvailabilityBlock();
        $block->calendar = $calendar;
        $block->startDate = new \DateTimeImmutable($start);
        $block->endDate = new \DateTimeImmutable($end);
        $block->blockType = $type;

        return $block;
    }
}
