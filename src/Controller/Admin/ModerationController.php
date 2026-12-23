<?php

namespace App\Controller\Admin;

use App\Entity\Compliance\ModerationReport;
use App\Entity\Compliance\OwnerDeclaration;
use App\Enum\PlatformCheck;
use App\Service\DeclarationModeration;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/** Tâches du modérateur sur les déclarations d'indépendance (section 6.4 du cahier des charges des établissements indépendants). */
#[Route('/admin/moderation', name: 'app_admin_moderation')]
final class ModerationController extends AbstractController
{
    public function __construct(private readonly DeclarationModeration $moderation)
    {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function index(): Response
    {
        $unchecked = $this->moderation->findUnchecked();

        return $this->render('admin/moderation.html.twig', [
            'reports' => $this->moderation->findOpenReports(),
            'unchecked' => $unchecked,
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
