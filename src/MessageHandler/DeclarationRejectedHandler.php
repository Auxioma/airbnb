<?php

namespace App\MessageHandler;

use App\Entity\Compliance\OwnerDeclaration;
use App\Enum\DeclarationStatus;
use App\Message\DeclarationRejected;
use App\Service\HostBookings;
use App\Service\Notifier;
use App\Service\OwnerDeclarations;
use App\Twig\LocaleExtension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsMessageHandler]
final class DeclarationRejectedHandler
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly HostBookings $hosts,
        private readonly Notifier $notifier,
        private readonly TranslatorInterface $translator,
        private readonly LocaleExtension $format,
    ) {
    }

    public function __invoke(DeclarationRejected $message): void
    {
        $declaration = $this->em->find(OwnerDeclaration::class, $message->declarationId);
        if (DeclarationStatus::Rejected !== $declaration?->status || !$declaration->rejectedAt) {
            return;
        }

        $owner = $declaration->ownerProfile;
        $until = $declaration->rejectedAt->modify(OwnerDeclarations::WAIT_AFTER_REJECTION);
        foreach ($this->hosts->findManagers($owner) as $manager) {
            $this->notifier->send($manager, fn (): array => [
                'title' => $this->translator->trans('Votre déclaration a été rejetée'),
                'text' => $this->translator->trans('Un modérateur a constaté que cet établissement est proposé sur une autre plateforme. Le badge n’est plus affiché, et vos annonces restent en ligne. Vous pourrez déclarer à nouveau à partir du {date}.', ['date' => $this->format->formatDate($until, 'yMMMMd')]),
                'rows' => [$this->translator->trans('Établissement') => $owner->publicName],
                'button' => $this->translator->trans('Voir mon établissement'),
                'route' => 'app_host_establishments',
            ]);
        }
    }
}
