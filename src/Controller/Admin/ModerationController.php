<?php

namespace App\Controller\Admin;

use App\Entity\Compliance\BookingReport;
use App\Entity\Compliance\ListingReport;
use App\Entity\Compliance\RegistrationNumber;
use App\Service\BookingReports;
use App\Service\ListingReports;
use App\Service\RegistrationNumbers;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/** Tâches du modérateur : signalements d'annonces et de réservations, et numéros d'enregistrement. */
#[Route('/admin/moderation', name: 'app_admin_moderation')]
final class ModerationController extends AbstractController
{
    public function __construct(private readonly RegistrationNumbers $registrations, private readonly ListingReports $listingReports, private readonly BookingReports $bookingReports)
    {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('admin/moderation.html.twig', [
            'registrations' => $this->registrations->findUnchecked(),
            'booking_reports' => $this->bookingReports->findOpen(),
            'listing_reports' => $this->listingReports->findOpen(),
        ]);
    }

    /** Pour confirmer un signalement, le modérateur suspend ou supprime l'annonce. */
    #[Route('/annonce/{report}/classer', name: '_listing_report', methods: ['POST'])]
    #[IsCsrfTokenValid('moderation', tokenKey: '_csrf_token')]
    public function dismissListingReport(ListingReport $report, Request $request): Response
    {
        $note = mb_substr(trim($request->request->getString('note')), 0, 1000) ?: null;
        if ($this->listingReports->dismiss($report, $note, $this->getUser()->getUserIdentifier())) {
            $this->addFlash('success', 'Le signalement est classé. Le voyageur est prévenu par e-mail.');
        } else {
            $this->addFlash('error', 'Ce signalement est déjà traité.');
        }

        return $this->redirectToRoute('app_admin_moderation', status: 303);
    }

    #[Route('/reservation/{report}/{decision<confirmer|classer>}', name: '_booking_report', methods: ['POST'])]
    #[IsCsrfTokenValid('moderation', tokenKey: '_csrf_token')]
    public function decideBookingReport(BookingReport $report, string $decision, Request $request): Response
    {
        $answer = mb_substr(trim($request->request->getString('answer')), 0, 1000);
        if ('' === $answer) {
            $this->addFlash('error', 'Écrivez une réponse au voyageur.');
        } elseif ($this->bookingReports->decide($report, 'confirmer' === $decision, $answer, $this->getUser()->getUserIdentifier())) {
            $this->addFlash('success', 'Le signalement est traité. Le voyageur reçoit votre réponse par e-mail.');
        } else {
            $this->addFlash('error', 'Ce signalement est déjà traité.');
        }

        return $this->redirectToRoute('app_admin_moderation', status: 303);
    }

    #[Route('/enregistrement/{registration}/{decision<valider|refuser>}', name: '_registration', methods: ['POST'])]
    #[IsCsrfTokenValid('moderation', tokenKey: '_csrf_token')]
    public function decideRegistration(RegistrationNumber $registration, string $decision, Request $request): Response
    {
        $accepted = 'valider' === $decision;
        $reason = mb_substr(trim($request->request->getString('reason')), 0, 255);
        if (!$accepted && '' === $reason) {
            $this->addFlash('error', 'Indiquez le motif du refus.');
        } elseif ($this->registrations->decide($registration, $request->request->getString('number'), $accepted, $reason, $this->getUser()->getUserIdentifier())) {
            $this->addFlash('success', $accepted ? 'Le numéro est vérifié.' : 'Le numéro est refusé. L’hôte est prévenu par e-mail.');
        } else {
            $this->addFlash('error', 'Ce numéro a changé entre-temps. Rien n’a été modifié.');
        }

        return $this->redirectToRoute('app_admin_moderation', status: 303);
    }
}
