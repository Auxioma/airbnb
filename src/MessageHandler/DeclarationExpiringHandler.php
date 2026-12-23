<?php

namespace App\MessageHandler;

use App\Entity\Compliance\OwnerDeclaration;
use App\Message\DeclarationExpiring;
use App\Service\HostBookings;
use App\Service\Notifier;
use App\Twig\LocaleExtension;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsMessageHandler]
final class DeclarationExpiringHandler
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly HostBookings $hosts,
        private readonly Notifier $notifier,
        private readonly TranslatorInterface $translator,
        private readonly LocaleExtension $format,
    ) {
    }

    public function __invoke(DeclarationExpiring $message): void
    {
        $declaration = $this->em->find(OwnerDeclaration::class, $message->declarationId);
        // Le propriétaire a pu renouveler ou retirer sa déclaration pendant que le message attendait.
        if (!$declaration?->showsBadge($this->clock->now()) || null === $declaration->remindedAt) {
            return;
        }

        $owner = $declaration->ownerProfile;
        foreach ($this->hosts->findManagers($owner) as $manager) {
            $this->notifier->send($manager, fn (): array => [
                'title' => $this->translator->trans('Votre déclaration arrive à échéance'),
                'text' => $this->translator->trans('La déclaration « Hors grandes plateformes » de cet établissement prend fin le {date}. Renouvelez-la pour garder le badge sur vos annonces.', ['date' => $this->format->formatDate($declaration->expiresAt, 'yMMMMd')]),
                'rows' => [$this->translator->trans('Établissement') => $owner->publicName],
                'button' => $this->translator->trans('Renouveler la déclaration'),
                'route' => 'app_host_establishments',
            ]);
        }
    }
}
