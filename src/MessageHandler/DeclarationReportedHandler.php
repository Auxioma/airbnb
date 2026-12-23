<?php

namespace App\MessageHandler;

use App\Entity\Compliance\ModerationReport;
use App\Enum\ReportStatus;
use App\Message\DeclarationReported;
use App\Service\HostBookings;
use App\Service\Notifier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Prévient le propriétaire qu'il peut répondre avant la décision (section 6.4). Le nom du voyageur n'est pas transmis. */
#[AsMessageHandler]
final class DeclarationReportedHandler
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly HostBookings $hosts,
        private readonly Notifier $notifier,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(DeclarationReported $message): void
    {
        $report = $this->em->find(ModerationReport::class, $message->reportId);
        if (ReportStatus::Open !== $report?->status) {
            return;
        }

        $owner = $report->declaration->ownerProfile;
        foreach ($this->hosts->findManagers($owner) as $manager) {
            $this->notifier->send($manager, fn (): array => [
                'title' => $this->translator->trans('Signalement de votre déclaration'),
                'text' => $this->translator->trans('Un voyageur indique que cet établissement est proposé sur une autre plateforme. Répondez avant la décision du modérateur. Le badge reste affiché pendant l’examen.'),
                'rows' => [
                    $this->translator->trans('Établissement') => $owner->publicName,
                    $this->translator->trans('Logement') => $report->listing->translate($this->translator->getLocale())->title ?? $report->listing->publicReference,
                ],
                'button' => $this->translator->trans('Répondre'),
                'route' => 'app_host_establishments',
            ]);
        }
    }
}
