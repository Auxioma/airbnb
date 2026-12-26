<?php

namespace App\Controller\Admin;

use App\Entity\Compliance\ListingReport;
use App\Entity\Compliance\ModerationReport;
use App\Entity\Compliance\OwnerDeclaration;
use App\Entity\Compliance\RegistrationNumber;
use App\Enum\PlatformCheck;
use App\Service\DeclarationModeration;
use App\Service\ListingReports;
use App\Service\RegistrationNumbers;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/** Tâches du modérateur : signalements d'annonces, déclarations d'indépendance (section 6.4 du cahier des charges des établissements indépendants) et numéros d'enregistrement. */
#[Route('/admin/moderation', name: 'app_admin_moderation')]
final class ModerationController extends AbstractController
{
    public function __construct(private readonly DeclarationModeration $moderation, private readonly RegistrationNumbers $registrations, private readonly ListingReports $listingReports)
    {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function index(): Response
    {
        $unchecked = $this->moderation->findUnchecked();

        return $this->render('admin/moderation.html.twig', [
            'reports' => $this->moderation->findOpenReports(),
            'unchecked' => $unchecked,
            'registrations' => $this->registrations->findUnchecked(),
            'listing_reports' => $this->listingReports->findOpen(),
            'cities' => $this->moderation->findCities(array_map(static fn (OwnerDeclaration $d) => $d->ownerProfile, $unchecked)),
        ]);
    }

    #[Route('/signalement/{report}/{decision<maintenir|rejeter>}', name: '_decide', methods: ['POST'])]
    #[IsCsrfTokenValid('moderation', tokenKey: '_csrf_token')]
    public function decide(ModerationReport $report, string $decision, Request $request): Response
    {
        $note = trim($request->request->getString('note')) ?: null;
        $this->moderation->decide($report, 'maintenir' === $decision, $note, $this->getUser()->getUserIdentifier());
        $this->addFlash('success', 'maintenir' === $decision ? 'La déclaration est maintenue.' : 'La déclaration est rejetée. Le badge n’est plus affiché.');

        return $this->redirectToRoute('app_admin_moderation', status: 303);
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

    #[Route('/declaration/{declaration}/verifier', name: '_check', methods: ['POST'])]
    #[IsCsrfTokenValid('moderation', tokenKey: '_csrf_token')]
    public function check(OwnerDeclaration $declaration, Request $request): Response
    {
        if (!$result = PlatformCheck::tryFrom($request->request->getString('result'))) {
            throw $this->createNotFoundException('Résultat inconnu.');
        }
        $this->moderation->check($declaration, $result, $this->getUser()->getUserIdentifier());
        $this->addFlash('success', PlatformCheck::Found === $result ? 'Établissement trouvé : la déclaration est rejetée.' : 'La recherche est enregistrée.');

        return $this->redirectToRoute('app_admin_moderation', status: 303);
    }
}
