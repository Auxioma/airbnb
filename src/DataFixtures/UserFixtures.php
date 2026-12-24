<?php

namespace App\DataFixtures;

use App\Entity\Account\Role;
use App\Entity\Account\User;
use App\Entity\Account\UserAddress;
use App\Entity\Account\UserContactMethod;
use App\Entity\Account\UserCurrencyPreference;
use App\Entity\Account\UserLocalePreference;
use App\Entity\Account\UserProfile;
use App\Entity\Account\UserRole;
use App\Entity\Catalog\Listing;
use App\Entity\Reference\Address;
use App\Entity\Reference\Country;
use App\Entity\Reference\Currency;
use App\Entity\Reference\Locale;
use App\Entity\Social\UserFavorite;
use App\Enum\AddressType;
use App\Enum\ContactType;
use App\Enum\UserStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Voyageurs fictifs. Le mot de passe est celui d'EstablishmentFixtures. */
final class UserFixtures extends Fixture implements DependentFixtureInterface
{
    public const COUNT = 99;
    /** visiteur07 est le compte fermé de DetailFixtures. */
    public const FIRST_RANDOM = 8;
    private const SEED = 2;

    /** E-mail => prénom, nom, statut, langue, devise, pays, rue, code postal, favoris. */
    public const TRAVELERS = [
        'visiteur01@visiteur.visiteur' => ['Camille', 'Fontarel', UserStatus::Active, 'fr', 'EUR', 'FR', '14 rue des Tilleuls', '69003', ['DEMO-01-1', 'DEMO-04-1', 'DEMO-08-2']],
        'visiteur02@visiteur.visiteur' => ['Lukas', 'Brennwald', UserStatus::Active, 'de', 'EUR', 'DE', 'Ahornweg 7', '80331', ['DEMO-05-1']],
        'visiteur03@visiteur.visiteur' => ['Sofia', 'Marelli', UserStatus::Active, 'it', 'EUR', 'IT', 'Via dei Glicini 21', '20121', ['DEMO-06-1', 'DEMO-09-1']],
        'visiteur04@visiteur.visiteur' => ['Owen', 'Hartwell', UserStatus::Active, 'en', 'GBP', 'IE', '3 Willow Lane', 'D02', ['DEMO-03-1', 'DEMO-07-1']],
        // Ces deux comptes ne peuvent pas se connecter.
        'visiteur05@visiteur.visiteur' => ['Nadia', 'Perrault', UserStatus::Pending, 'fr', 'EUR', 'FR', '8 allée des Merles', '44000', []],
        'visiteur06@visiteur.visiteur' => ['Axel', 'Dormont', UserStatus::Suspended, 'fr', 'EUR', 'FR', '1 place du Lavoir', '35000', []],
    ];


    public function __construct(private readonly UserPasswordHasherInterface $hasher)
    {
    }

    public static function email(int $number): string
    {
        return \sprintf('visiteur%02d@visiteur.visiteur', $number);
    }

    public function getDependencies(): array
    {
        return [EstablishmentFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        $now = new \DateTimeImmutable();
        $hash = $this->hasher->hashPassword(new User(), EstablishmentFixtures::PASSWORD);
        $role = $manager->getRepository(Role::class)->findOneBy(['code' => 'user']);
        $phone = 9;

        $travelers = self::TRAVELERS;
        foreach ((new RandomData(self::SEED))->travelers(self::COUNT - self::FIRST_RANDOM + 1, EstablishmentFixtures::publishedReferences()) as $i => $traveler) {
            $travelers[self::email(self::FIRST_RANDOM + $i)] = $traveler;
        }

        foreach ($travelers as $email => [$firstName, $lastName, $status, $locale, $currency, $country, $street, $postalCode, $favorites]) {
            ++$phone;
            if ($manager->getRepository(User::class)->findOneBy(['emailNormalized' => $email])) {
                continue;
            }
            $user = self::createUser($email, $firstName, $lastName, $status, $hash);
            $user->preferredLocale = $manager->getRepository(Locale::class)->findOneBy(['code' => $locale]);
            $user->preferredCurrency = $manager->getRepository(Currency::class)->findOneBy(['code' => $currency]);
            $user->emailVerifiedAt = UserStatus::Pending === $status ? null : $now->modify('-3 months');
            $manager->persist($user);

            $userRole = new UserRole();
            $userRole->user = $user;
            $userRole->role = $role;
            $manager->persist($userRole);

            $localePreference = new UserLocalePreference();
            $localePreference->user = $user;
            $localePreference->locale = $user->preferredLocale;
            $localePreference->isPrimary = true;
            $manager->persist($localePreference);

            $currencyPreference = new UserCurrencyPreference();
            $currencyPreference->user = $user;
            $currencyPreference->currency = $user->preferredCurrency;
            $manager->persist($currencyPreference);

            $address = new Address();
            $address->country = $manager->getRepository(Country::class)->findOneBy(['iso2' => $country]);
            $address->addressLine1 = $street;
            $address->postalCode = $postalCode;
            $manager->persist($address);
            $userAddress = new UserAddress();
            $userAddress->user = $user;
            $userAddress->address = $address;
            $userAddress->addressType = AddressType::Billing;
            $userAddress->isPrimary = true;
            $manager->persist($userAddress);

            // Les numéros 06 39 98 xx xx sont réservés à la fiction par l'Arcep.
            foreach ([[ContactType::Email, $email], [ContactType::Phone, \sprintf('+33639980%03d', $phone)]] as [$type, $value]) {
                $contact = new UserContactMethod();
                $contact->user = $user;
                $contact->type = $type;
                $contact->valueNormalized = $value;
                $contact->isPrimary = true;
                $contact->verifiedAt = ContactType::Email === $type ? $user->emailVerifiedAt : null;
                $contact->isVerified = null !== $contact->verifiedAt;
                $manager->persist($contact);
            }

            foreach ($favorites as $reference) {
                $favorite = new UserFavorite();
                $favorite->user = $user;
                $favorite->listing = $manager->getRepository(Listing::class)->findOneBy(['publicReference' => $reference]);
                $manager->persist($favorite);
            }
        }

        $manager->flush();
    }

    private static function createUser(string $email, string $firstName, string $lastName, UserStatus $status, string $hash): User
    {
        $user = new User();
        $user->email = $email;
        $user->passwordHash = $hash;
        $user->status = $status;
        $user->profile = new UserProfile();
        $user->profile->user = $user;
        $user->profile->firstName = $firstName;
        $user->profile->lastName = $lastName;

        return $user;
    }
}
