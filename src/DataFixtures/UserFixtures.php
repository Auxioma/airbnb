<?php

namespace App\DataFixtures;

use App\Entity\Account\OrganizationMember;
use App\Entity\Account\OwnerProfile;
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
use App\Enum\OrganizationRole;
use App\Enum\UserStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Voyageurs et employés fictifs. Le mot de passe est celui d'EstablishmentFixtures. */
final class UserFixtures extends Fixture implements DependentFixtureInterface
{
    /** E-mail => prénom, nom, statut, langue, devise, pays, rue, code postal, favoris. */
    public const TRAVELERS = [
        'camille.fontarel@example.com' => ['Camille', 'Fontarel', UserStatus::Active, 'fr', 'EUR', 'FR', '14 rue des Tilleuls', '69003', ['DEMO-01-1', 'DEMO-04-1', 'DEMO-08-2']],
        'lukas.brennwald@example.com' => ['Lukas', 'Brennwald', UserStatus::Active, 'de', 'EUR', 'DE', 'Ahornweg 7', '80331', ['DEMO-05-1']],
        'sofia.marelli@example.com' => ['Sofia', 'Marelli', UserStatus::Active, 'it', 'EUR', 'IT', 'Via dei Glicini 21', '20121', ['DEMO-06-1', 'DEMO-09-1']],
        'owen.hartwell@example.com' => ['Owen', 'Hartwell', UserStatus::Active, 'en', 'GBP', 'IE', '3 Willow Lane', 'D02', ['DEMO-03-1', 'DEMO-07-1']],
        // Ces deux comptes ne peuvent pas se connecter.
        'nadia.perrault@example.com' => ['Nadia', 'Perrault', UserStatus::Pending, 'fr', 'EUR', 'FR', '8 allée des Merles', '44000', []],
        'compte.suspendu@example.com' => ['Axel', 'Dormont', UserStatus::Suspended, 'fr', 'EUR', 'FR', '1 place du Lavoir', '35000', []],
    ];

    /** E-mail => prénom, nom, établissement, rôle, départ. */
    private const STAFF = [
        'gestion.lanternes@example.com' => ['Yann', 'Le Goarnic', 'Hôtel des Trois Lanternes Bleues', OrganizationRole::Manager, false],
        'compta.vaubrisane@example.com' => ['Élise', 'Roumanille', 'Domaine de Vaubrisane', OrganizationRole::Accountant, false],
        'ancien.azelin@example.com' => ['Marius', 'Castelnau', 'Résidence Port Azelin', OrganizationRole::Agent, true],
    ];

    public function __construct(private readonly UserPasswordHasherInterface $hasher)
    {
    }

    public function getDependencies(): array
    {
        return [EstablishmentFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        if ($manager->getRepository(User::class)->findOneBy(['emailNormalized' => array_key_first(self::TRAVELERS)])) {
            return;
        }
        $now = new \DateTimeImmutable();
        $hash = $this->hasher->hashPassword(new User(), EstablishmentFixtures::PASSWORD);
        $role = $manager->getRepository(Role::class)->findOneBy(['code' => 'user']);
        $phone = 10;

        foreach (self::TRAVELERS as $email => [$firstName, $lastName, $status, $locale, $currency, $country, $street, $postalCode, $favorites]) {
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
            foreach ([[ContactType::Email, $email], [ContactType::Phone, '+336399800'.$phone++]] as [$type, $value]) {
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

        foreach (self::STAFF as $email => [$firstName, $lastName, $establishment, $organizationRole, $hasLeft]) {
            $user = self::createUser($email, $firstName, $lastName, UserStatus::Active, $hash);
            $manager->persist($user);
            $member = new OrganizationMember();
            $member->organization = $manager->getRepository(OwnerProfile::class)->findOneBy(['publicName' => $establishment])->organization;
            $member->user = $user;
            $member->role = $organizationRole;
            $member->joinedAt = $now->modify('-1 year');
            $member->revokedAt = $hasLeft ? $now->modify('-2 months') : null;
            $manager->persist($member);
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
