<?php

namespace App\Service;

use App\Entity\Account\User;
use App\Entity\Account\UserProfile;
use App\Entity\Reference\Locale;
use App\Enum\UserStatus;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Inscriptions en attente du code reçu par e-mail.
 *
 * L'inscription reste dans la session : le compte n'existe pas avant la vérification, donc personne ne peut bloquer l'adresse d'un autre.
 */
final class Registrations
{
    public const CODE_KEY = 'registration';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly EmailCodes $codes,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
        private readonly LegalTerms $terms,
    ) {
    }

    /** @return string|null erreur à afficher */
    public function start(string $email, string $firstName, ?string $lastName, string $passwordHash, bool $acceptsTerms): ?string
    {
        return $this->codes->send(self::CODE_KEY, [
            'email' => $email,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'password_hash' => $passwordHash,
            'terms' => $acceptsTerms,
        ]);
    }

    /** @throws \Doctrine\DBAL\Exception\UniqueConstraintViolationException si un autre compte vient de prendre l'e-mail */
    public function createUser(): User
    {
        $pending = $this->codes->find(self::CODE_KEY);
        $this->codes->remove(self::CODE_KEY);
        $user = new User();
        $user->email = $pending['email'];
        $user->passwordHash = $pending['password_hash'];
        $user->status = UserStatus::Active;
        $user->emailVerifiedAt = $this->clock->now();
        $user->preferredLocale = $this->em->getRepository(Locale::class)->findOneBy(['code' => $this->translator->getLocale()]);
        $user->profile = new UserProfile();
        $user->profile->user = $user;
        $user->profile->firstName = $pending['first_name'];
        $user->profile->lastName = $pending['last_name'];
        $this->em->persist($user);
        if ($pending['terms']) {
            $this->em->persist($this->terms->accept($user));
        }
        $this->em->flush();

        return $user;
    }
}
