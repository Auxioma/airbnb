<?php

namespace App\Service;

use App\Entity\Account\User;
use App\Enum\UserStatus;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Changement du mot de passe. Les sessions ouvertes sur d'autres appareils s'arrêtent : {@see User::__serialize()}. */
final class Passwords
{
    public const CODE_KEY = 'password_reset';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $users,
        private readonly EmailCodes $codes,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly ClockInterface $clock,
    ) {
    }

    public static function isLengthValid(string $password): bool
    {
        $length = mb_strlen($password);

        return $length >= 8 && $length <= 1000;
    }

    /**
     * Sans compte actif, aucun e-mail ne part, mais la réponse reste la même : la page ne dit pas si un compte existe.
     *
     * @return string|null erreur à afficher
     */
    public function requestReset(string $email): ?string
    {
        return $this->codes->send(self::CODE_KEY, ['email' => $email], null !== $this->findActiveUser($email));
    }

    /** À appeler après la vérification du code. */
    public function reset(string $password): ?User
    {
        $user = $this->findActiveUser($this->codes->find(self::CODE_KEY)['email']);
        $this->codes->remove(self::CODE_KEY);
        if ($user) {
            // Le code reçu prouve que l'adresse appartient à l'utilisateur.
            $user->emailVerifiedAt ??= $this->clock->now();
            $this->change($user, $password);
        }

        return $user;
    }

    public function change(User $user, string $password): void
    {
        $user->passwordHash = $this->hasher->hashPassword($user, $password);
        $this->em->flush();
    }

    private function findActiveUser(string $email): ?User
    {
        $user = $this->users->findOneByEmail($email);

        return UserStatus::Active === $user?->status && !$user->deletedAt ? $user : null;
    }
}
