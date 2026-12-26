<?php

namespace App\Service;

use App\Entity\Account\OwnerProfile;
use App\Entity\Audit\AuditLog;
use App\Entity\Billing\PromotionCode;
use App\Entity\Billing\Subscription;
use App\Enum\SubscriptionStatus;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/** Codes promotionnels des abonnements (section 11.3 du cahier des charges). */
final class Promotions
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly ClockInterface $clock)
    {
    }

    public static function normalize(string $code): string
    {
        return mb_strtoupper(trim($code));
    }

    public function hasActive(): bool
    {
        return 0 < $this->em->getRepository(PromotionCode::class)->count(['isActive' => true]);
    }

    /**
     * À appeler dans une transaction : le code reste verrouillé jusqu'à l'enregistrement de l'abonnement,
     * pour ne pas dépasser le nombre d'utilisations.
     *
     * @throws SubscriptionException si le code n'est pas utilisable par ce propriétaire
     */
    public function redeem(string $code, OwnerProfile $owner): PromotionCode
    {
        $promotion = $this->em->getRepository(PromotionCode::class)->findOneBy(['code' => self::normalize($code)]);
        if ($promotion) {
            $this->em->refresh($promotion, LockMode::PESSIMISTIC_WRITE);
        }
        if (!$promotion?->isActive || ($promotion->expiresAt && $promotion->expiresAt <= $this->clock->now())) {
            throw new SubscriptionException(SubscriptionException::INVALID_CODE);
        }
        // Une page de paiement ouverte réserve une utilisation, sauf celle du même propriétaire, qui va être remplacée.
        $uses = $this->em->createQuery('SELECT COUNT(s.id) AS total, SUM(CASE WHEN s.ownerProfile = :owner THEN 1 ELSE 0 END) AS own FROM '.Subscription::class.' s WHERE s.promotionCode = :promotion AND (s.ownerProfile <> :owner OR s.status <> :pending)')
            ->setParameter('owner', $owner)->setParameter('promotion', $promotion)->setParameter('pending', SubscriptionStatus::Pending)->getSingleResult();
        if ($uses['own'] > 0 || (null !== $promotion->maxRedemptions && $uses['total'] >= $promotion->maxRedemptions)) {
            throw new SubscriptionException(SubscriptionException::INVALID_CODE);
        }

        return $promotion;
    }

    /** @return list<array{promotion: PromotionCode, uses: int}> les plus récents d'abord */
    public function findAll(): array
    {
        $uses = $this->em->getConnection()->fetchAllKeyValue("SELECT promotion_code_id, COUNT(*) FROM subscriptions WHERE promotion_code_id IS NOT NULL AND status <> 'pending' GROUP BY promotion_code_id");

        return array_map(static fn (PromotionCode $p): array => ['promotion' => $p, 'uses' => $uses[(string) $p->id] ?? 0], $this->em->getRepository(PromotionCode::class)->findBy([], ['id' => 'DESC']));
    }

    public function isUsed(PromotionCode $promotion): bool
    {
        return 0 < $this->em->getRepository(Subscription::class)->count(['promotionCode' => $promotion]);
    }

    public function isTaken(string $code, ?PromotionCode $except): bool
    {
        return !\in_array($this->em->getRepository(PromotionCode::class)->findOneBy(['code' => $code]), [null, $except], true);
    }

    /** @return array<string, mixed> valeurs du formulaire */
    public function getData(PromotionCode $promotion): array
    {
        return [
            'code' => $promotion->code,
            'percent' => $promotion->percentOff,
            'recurring' => $promotion->isRecurring,
            'max' => $promotion->maxRedemptions,
            // La date saisie est le dernier jour de validité.
            'last_day' => $promotion->expiresAt?->setTimezone(new \DateTimeZone(date_default_timezone_get()))->modify('-1 day')->format('Y-m-d') ?? '',
            'active' => $promotion->isActive,
        ];
    }

    /** @param array<string, mixed> $data données validées. La réduction d'un code déjà utilisé ne change pas. */
    public function save(?PromotionCode $promotion, array $data, string $moderator): void
    {
        $previous = $promotion ? $this->getData($promotion) : [];
        $isUsed = $promotion && $this->isUsed($promotion);
        $promotion ??= new PromotionCode();
        if (!$isUsed) {
            $promotion->code = $data['code'];
            $promotion->percentOff = $data['percent'];
            $promotion->isRecurring = $data['recurring'];
        }
        $promotion->maxRedemptions = $data['max'];
        $promotion->expiresAt = '' === $data['last_day'] ? null : new \DateTimeImmutable($data['last_day'].' +1 day midnight');
        $promotion->isActive = $data['active'];
        $this->em->persist($promotion);

        $current = $this->getData($promotion);
        $log = new AuditLog();
        $log->action = $previous ? 'promotion_code.updated' : 'promotion_code.created';
        $log->entityType = 'promotion_code';
        $log->entityId = $promotion->id;
        $log->outcome = 'success';
        $log->metadata = ['moderator' => $moderator, 'previous' => array_diff_assoc($previous, $current), 'current' => array_diff_assoc($current, $previous)];
        $this->em->persist($log);
        $this->em->flush();
    }
}
