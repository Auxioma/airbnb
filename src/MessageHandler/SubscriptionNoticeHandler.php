<?php

namespace App\MessageHandler;

use App\Entity\Billing\Subscription;
use App\Enum\OrganizationRole;
use App\Enum\SubscriptionNoticeType as Type;
use App\Message\SubscriptionNotice;
use App\Service\HostBookings;
use App\Service\ListingCatalog;
use App\Service\Notifier;
use App\Service\Subscriptions;
use App\Twig\LocaleExtension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Prévient les administrateurs de l'établissement : eux seuls gèrent l'abonnement. */
#[AsMessageHandler]
final class SubscriptionNoticeHandler
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly HostBookings $hosts,
        private readonly Notifier $notifier,
        private readonly TranslatorInterface $translator,
        private readonly LocaleExtension $format,
        private readonly ListingCatalog $catalog,
        private readonly Subscriptions $subscriptions,
    ) {
    }

    public function __invoke(SubscriptionNotice $message): void
    {
        if (!$subscription = $this->em->find(Subscription::class, $message->subscriptionId)) {
            return;
        }
        [$title, $text] = match ($message->type) {
            Type::Renewal => $subscription->cancelAtPeriodEnd
                ? ['Votre abonnement se termine bientôt', 'Il prend fin le {date}. Vos annonces ne seront plus en ligne après cette date.']
                : ['Votre abonnement va être renouvelé', 'Vous serez débité de {amount} le {date}.'],
            Type::PastDue => ['Le paiement de votre abonnement a échoué', 'Payez la facture avant le {grace} pour garder vos annonces en ligne.'],
            Type::Suspended => ['Vos annonces sont suspendues', 'Votre abonnement est impayé. Vos annonces reviennent en ligne dès que la facture est payée.'],
            Type::Ended => ['Votre abonnement est terminé', 'Choisissez une offre pour remettre vos annonces en ligne.'],
        };

        // Si Stripe ne répond pas, le message est renvoyé plus tard : aucun e-mail n'est encore parti.
        $nextAmount = Type::Renewal === $message->type && !$subscription->cancelAtPeriodEnd ? $this->subscriptions->getNextAmount($subscription) : $subscription->unitPriceAmountMinor;

        foreach ($this->hosts->findManagers($subscription->ownerProfile, [OrganizationRole::Admin]) as $manager) {
            $this->notifier->send($manager, function () use ($subscription, $title, $text, $nextAmount): array {
                $plan = $subscription->subscriptionPlan;
                $amount = $this->format->formatMoney($nextAmount / 10 ** $subscription->currency->minorUnit, $subscription->currency->code);
                $grace = ($subscription->pastDueAt ?? $subscription->currentPeriodEnd)->modify(\sprintf('+%d days', $plan->graceDays));

                return [
                    'title' => $this->translator->trans($title),
                    'text' => $this->translator->trans($text, [
                        'amount' => $amount,
                        'date' => $this->format->formatDate($subscription->currentPeriodEnd, 'yMMMMd'),
                        'grace' => $this->format->formatDate($grace, 'yMMMMd'),
                    ]),
                    'rows' => [
                        $this->translator->trans('Établissement') => $subscription->ownerProfile->publicName,
                        $this->translator->trans('Offre') => $this->catalog->label($plan->translations, $plan->code),
                    ],
                    'button' => $this->translator->trans('Abonnement'),
                    'route' => 'app_host_subscriptions',
                ];
            });
        }
    }
}
