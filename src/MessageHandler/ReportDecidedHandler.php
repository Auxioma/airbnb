<?php

namespace App\MessageHandler;

use App\Entity\Compliance\ModerationReport;
use App\Enum\ReportStatus;
use App\Message\ReportDecided;
use App\Service\HostBookings;
use App\Service\Notifier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Informe le voyageur de la décision. Si le signalement est écarté, le propriétaire l'apprend aussi : un rejet a son propre message. */
#[AsMessageHandler]
final class ReportDecidedHandler
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly HostBookings $hosts,
        private readonly Notifier $notifier,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(ReportDecided $message): void
    {
        $report = $this->em->find(ModerationReport::class, $message->reportId);
        if (!\in_array($report?->status, [ReportStatus::Upheld, ReportStatus::Dismissed], true)) {
            return;
        }
        $upheld = ReportStatus::Upheld === $report->status;
        $listing = $report->listing;
        $title = fn (): string => $listing->translate($this->translator->getLocale())->title ?? $listing->publicReference;

        if ($report->reporter) {
            $this->notifier->send($report->reporter, fn (): array => [
                'title' => $this->translator->trans('Votre signalement a été examiné'),
                'text' => $upheld
                    ? $this->translator->trans('Merci. Un modérateur a confirmé votre signalement. Le badge n’est plus affiché sur cette annonce.')
                    : $this->translator->trans('Un modérateur a examiné votre signalement et maintient la déclaration du propriétaire. Le badge reste affiché.'),
                'rows' => [$this->translator->trans('Logement') => $title()],
                'button' => $this->translator->trans('Voir le logement'),
                'route' => 'app_listing_show',
                'parameters' => ['id' => $listing->publicReference],
            ]);
        }
        if ($upheld) {
            return;
        }
        $owner = $report->declaration->ownerProfile;
        foreach ($this->hosts->findManagers($owner) as $manager) {
            $this->notifier->send($manager, fn (): array => [
                'title' => $this->translator->trans('Votre déclaration est maintenue'),
                'text' => $this->translator->trans('Un modérateur a examiné le signalement et l’a écarté. Le badge reste affiché.'),
                'rows' => [
                    $this->translator->trans('Établissement') => $owner->publicName,
                    $this->translator->trans('Logement') => $title(),
                ],
                'button' => $this->translator->trans('Voir mon établissement'),
                'route' => 'app_host_establishments',
            ]);
        }
    }
}
