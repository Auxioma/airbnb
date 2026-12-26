<?php

namespace App\Service;

use App\Entity\Audit\AuditLog;
use App\Entity\Billing\Invoice;
use App\Entity\Billing\Subscription;
use App\Entity\Billing\SubscriptionPlan;
use App\Entity\Billing\SubscriptionPlanTranslation;
use App\Entity\Reference\Currency;
use App\Enum\BillingInterval;
use App\Enum\SubscriptionStatus;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;

/** Offres, abonnements et factures dans l'administration (section 11.3 du cahier des charges). */
final class BillingAdministration
{
    public const PAGE_SIZE = 50;

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** @return list<array{plan: SubscriptionPlan, subscriptions: int}> les offres en vente d'abord */
    public function findPlans(): array
    {
        $counts = $this->em->getConnection()->fetchAllKeyValue('SELECT subscription_plan_id, COUNT(*) FROM subscriptions GROUP BY subscription_plan_id');

        return array_map(static fn (SubscriptionPlan $p): array => ['plan' => $p, 'subscriptions' => $counts[(string) $p->id] ?? 0], $this->em->getRepository(SubscriptionPlan::class)->findBy([], ['isActive' => 'DESC', 'priceAmountMinor' => 'ASC']));
    }

    public function isUsed(SubscriptionPlan $plan): bool
    {
        return 0 < $this->em->getRepository(Subscription::class)->count(['subscriptionPlan' => $plan]);
    }

    /** @return array<string, mixed> valeurs du formulaire */
    public function getData(SubscriptionPlan $plan): array
    {
        return [
            'name' => $plan->translations['fr']->name ?? '',
            'description' => $plan->translations['fr']->description ?? '',
            'price' => number_format($plan->priceAmountMinor / 100, 2, '.', ''),
            'interval' => $plan->billingInterval->value,
            'listing_quota' => $plan->listingQuota,
            'photo_quota' => $plan->photoQuota,
            'trial_days' => $plan->trialDays,
            'grace_days' => $plan->graceDays,
            'active' => $plan->isActive,
        ];
    }

    /**
     * Le prix ne change que pour les nouveaux abonnements. La périodicité d'une offre déjà souscrite ne change pas.
     *
     * @param array<string, mixed> $data données validées, avec les clés de getData()
     */
    public function save(?SubscriptionPlan $plan, array $data, string $moderator): SubscriptionPlan
    {
        $previous = $plan ? $this->getData($plan) : [];
        if (!$plan) {
            $plan = new SubscriptionPlan();
            $plan->code = mb_substr((new AsciiSlugger())->slug($data['name'])->lower()->toString(), 0, 50).'-'.bin2hex(random_bytes(3));
            $plan->currency = $this->em->getRepository(Currency::class)->findOneBy(['code' => 'EUR']);
        }
        if (!$previous || !$this->isUsed($plan)) {
            $plan->billingInterval = BillingInterval::from($data['interval']);
        }
        $plan->priceAmountMinor = (int) round($data['price'] * 100);
        $plan->listingQuota = $data['listing_quota'];
        $plan->photoQuota = $data['photo_quota'];
        $plan->trialDays = $data['trial_days'];
        $plan->graceDays = $data['grace_days'];
        $plan->isActive = $data['active'];
        if (!$translation = $plan->translations['fr'] ?? null) {
            $translation = new SubscriptionPlanTranslation();
            $translation->subscriptionPlan = $plan;
            $translation->locale = 'fr';
            $plan->translations['fr'] = $translation;
        }
        $translation->name = $data['name'];
        $translation->description = $data['description'] ?: null;
        $this->em->persist($plan);

        $current = $this->getData($plan);
        $log = new AuditLog();
        $log->action = $previous ? 'subscription_plan.updated' : 'subscription_plan.created';
        $log->entityType = 'subscription_plan';
        $log->entityId = $plan->id;
        $log->outcome = 'success';
        $log->metadata = ['moderator' => $moderator, 'previous' => array_diff_assoc($previous, $current), 'current' => array_diff_assoc($current, $previous)];
        $this->em->persist($log);
        $this->em->flush();

        return $plan;
    }

    /** @return array<string, int> */
    public function countSubscriptions(): array
    {
        return $this->em->getConnection()->fetchAllKeyValue('SELECT status, COUNT(*) FROM subscriptions GROUP BY status');
    }

    /** @return list<array{subscription: Subscription, listings: int}> */
    public function findSubscriptions(?SubscriptionStatus $status, int $page): array
    {
        $subscriptions = $this->em->getRepository(Subscription::class)->findBy($status ? ['status' => $status] : [], ['startedAt' => 'DESC', 'id' => 'DESC'], self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE);
        $counts = $this->em->getConnection()->fetchAllKeyValue('SELECT subscription_id, COUNT(*) FROM subscription_items WHERE ended_at IS NULL GROUP BY subscription_id');

        return array_map(static fn (Subscription $s): array => ['subscription' => $s, 'listings' => $counts[(string) $s->id] ?? 0], $subscriptions);
    }

    /** @return list<Invoice> factures émises pendant un mois */
    public function findInvoices(\DateTimeImmutable $month): array
    {
        return $this->em->createQuery('SELECT i, c, o, u FROM '.Invoice::class.' i JOIN i.currency c LEFT JOIN i.customerOrganization o LEFT JOIN i.customerUser u WHERE i.issuedAt >= :start AND i.issuedAt < :end ORDER BY i.issuedAt, i.publicNumber')
            ->setParameter('start', $month, Types::DATETIMETZ_IMMUTABLE)->setParameter('end', $month->modify('+1 month'), Types::DATETIMETZ_IMMUTABLE)->getResult();
    }
}
