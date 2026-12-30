<?php

namespace App\Service;

use Psr\Clock\ClockInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\String\ByteString;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Codes envoyés par e-mail pour vérifier une adresse. La demande attend dans la session, sous une clé propre à chaque usage. */
final class EmailCodes
{
    private const LENGTH = 8;
    /** Sans 0, O, 1, I et L, qui se confondent. */
    private const LETTERS = 'ABCDEFGHJKMNPQRSTUVWXYZ';
    private const DIGITS = '23456789';
    private const LIFETIME = 15 * 60;
    private const MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly RequestStack $requests,
        // Envoi direct, sans la file d'attente : le visiteur attend son code, et le code n'est pas enregistré dans la base.
        private readonly TransportInterface $mailer,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
        #[Target('email_code.limiter')]
        private readonly RateLimiterFactoryInterface $emailLimiter,
        #[Target('email_code_ip.limiter')]
        private readonly RateLimiterFactoryInterface $ipLimiter,
    ) {
    }

    /**
     * Le nouveau code remplace le précédent.
     *
     * @param array{email: string, ...} $data        données à garder jusqu'à la vérification
     * @param bool                      $isDelivered false pour garder un code que personne ne reçoit, avec les mêmes limites
     *
     * @return string|null erreur à afficher
     */
    public function send(string $key, array $data, bool $isDelivered = true): ?string
    {
        if (!$this->ipLimiter->create($this->requests->getCurrentRequest()->getClientIp())->consume()->isAccepted()
            || !$this->emailLimiter->create(mb_strtolower($data['email']))->consume()->isAccepted()) {
            return 'Trop de codes demandés. Réessayez dans une heure.';
        }

        $code = self::generate();
        // Le prénom n'est pas dans l'e-mail : un tiers pourrait y écrire une publicité et l'envoyer à n'importe qui.
        $email = (new TemplatedEmail())
            ->to($data['email'])
            ->subject($this->translator->trans('Votre code de vérification'))
            ->htmlTemplate('email/verification_code.html.twig')
            ->context(['lang' => $this->translator->getLocale(), 'code' => $code]);
        try {
            if ($isDelivered) {
                $this->mailer->send($email);
            }
        } catch (TransportExceptionInterface) {
            return 'L’e-mail n’a pas pu être envoyé. Réessayez plus tard.';
        }

        $this->requests->getSession()->set($key, [
            'code' => $code,
            'expires_at' => $this->clock->now()->getTimestamp() + self::LIFETIME,
            'attempts' => 0,
        ] + $data);

        return null;
    }

    /** @return array{email: string, ...}|null */
    public function find(string $key): ?array
    {
        return $this->requests->getSession()->get($key);
    }

    /** @return string|null erreur à afficher, null si le code est bon */
    public function check(string $key, string $code): ?string
    {
        $pending = $this->find($key);
        if ($pending['attempts'] >= self::MAX_ATTEMPTS) {
            return 'Trop d’essais. Demandez un nouveau code.';
        }
        if ($this->clock->now()->getTimestamp() >= $pending['expires_at']) {
            return 'Ce code a expiré. Demandez un nouveau code.';
        }
        ++$pending['attempts'];
        $this->requests->getSession()->set($key, $pending);

        return hash_equals($pending['code'], strtoupper(preg_replace('/[\s-]+/', '', $code))) ? null : 'Ce code n’est pas valable.';
    }

    public function remove(string $key): void
    {
        $this->requests->getSession()->remove($key);
    }

    /** Toujours au moins une lettre et un chiffre. */
    private static function generate(): string
    {
        do {
            $code = ByteString::fromRandom(self::LENGTH, self::LETTERS.self::DIGITS)->toString();
        } while (!preg_match('/[A-Z]/', $code) || !preg_match('/\d/', $code));

        return $code;
    }
}
