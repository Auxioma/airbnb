<?php

namespace App\Service;

use App\Entity\Account\User;
use App\Entity\Account\UserProfile;
use App\Entity\Reference\Locale;
use App\Enum\UserStatus;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\String\ByteString;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Inscriptions en attente du code reçu par e-mail.
 *
 * L'inscription reste dans la session : le compte n'existe pas avant la vérification, donc personne ne peut bloquer l'adresse d'un autre.
 */
final class Registrations
{
    private const SESSION_KEY = 'registration';
    private const CODE_LENGTH = 8;
    /** Sans 0, O, 1, I et L, qui se confondent. */
    private const LETTERS = 'ABCDEFGHJKMNPQRSTUVWXYZ';
    private const DIGITS = '23456789';
    private const LIFETIME = 15 * 60;
    private const MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RequestStack $requests,
        // Envoi direct, sans la file d'attente : le visiteur attend son code, et le code n'est pas enregistré dans la base.
        private readonly TransportInterface $mailer,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
        private readonly LegalTerms $terms,
        #[Target('registration_email.limiter')]
        private readonly RateLimiterFactoryInterface $emailLimiter,
        #[Target('registration_ip.limiter')]
        private readonly RateLimiterFactoryInterface $ipLimiter,
    ) {
    }

    /** @return string|null erreur à afficher */
    public function start(string $email, string $firstName, ?string $lastName, string $passwordHash, bool $acceptsTerms): ?string
    {
        return $this->send([
            'email' => $email,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'password_hash' => $passwordHash,
            'terms' => $acceptsTerms,
        ]);
    }

    /** Le nouveau code remplace le précédent. */
    public function resend(): ?string
    {
        return $this->send($this->requests->getSession()->get(self::SESSION_KEY));
    }

    public function findEmail(): ?string
    {
        return $this->requests->getSession()->get(self::SESSION_KEY)['email'] ?? null;
    }

    public function cancel(): void
    {
        $this->requests->getSession()->remove(self::SESSION_KEY);
    }

    /** @return string|null erreur à afficher, null si le code est bon */
    public function check(string $code): ?string
    {
        $pending = $this->requests->getSession()->get(self::SESSION_KEY);
        if ($pending['attempts'] >= self::MAX_ATTEMPTS) {
            return 'Trop d’essais. Demandez un nouveau code.';
        }
        if ($this->clock->now()->getTimestamp() >= $pending['expires_at']) {
            return 'Ce code a expiré. Demandez un nouveau code.';
        }
        ++$pending['attempts'];
        $this->requests->getSession()->set(self::SESSION_KEY, $pending);

        return hash_equals($pending['code'], strtoupper(preg_replace('/[\s-]+/', '', $code))) ? null : 'Ce code n’est pas valable.';
    }

    /** @throws \Doctrine\DBAL\Exception\UniqueConstraintViolationException si un autre compte vient de prendre l'e-mail */
    public function createUser(): User
    {
        $pending = $this->requests->getSession()->get(self::SESSION_KEY);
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
        $this->cancel();

        return $user;
    }

    /** @param array<string, mixed> $pending */
    private function send(array $pending): ?string
    {
        if (!$this->ipLimiter->create($this->requests->getCurrentRequest()->getClientIp())->consume()->isAccepted()
            || !$this->emailLimiter->create(mb_strtolower($pending['email']))->consume()->isAccepted()) {
            return 'Trop de codes demandés. Réessayez dans une heure.';
        }

        $code = self::generateCode();
        // Le prénom n'est pas dans l'e-mail : un tiers pourrait y écrire une publicité et l'envoyer à n'importe qui.
        $email = (new TemplatedEmail())
            ->to($pending['email'])
            ->subject($this->translator->trans('Votre code de vérification'))
            ->htmlTemplate('email/verification_code.html.twig')
            ->context(['lang' => $this->translator->getLocale(), 'code' => $code]);
        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface) {
            return 'L’e-mail n’a pas pu être envoyé. Réessayez plus tard.';
        }

        $this->requests->getSession()->set(self::SESSION_KEY, [
            'code' => $code,
            'expires_at' => $this->clock->now()->getTimestamp() + self::LIFETIME,
            'attempts' => 0,
        ] + $pending);

        return null;
    }

    /** Toujours au moins une lettre et un chiffre. */
    private static function generateCode(): string
    {
        do {
            $code = ByteString::fromRandom(self::CODE_LENGTH, self::LETTERS.self::DIGITS)->toString();
        } while (!preg_match('/[A-Z]/', $code) || !preg_match('/\d/', $code));

        return $code;
    }
}
