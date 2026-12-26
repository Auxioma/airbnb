<?php

namespace App\Controller\Admin;

use App\Entity\Catalog\Listing;
use App\Enum\ListingStatus;
use App\Service\HostListings;
use App\Service\ListingModeration;
use App\Service\ListingReports;
use App\Service\OwnerDeclarations;
use App\Service\RegistrationNumbers;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/** Contrôle des annonces (section 11.2 du cahier des charges). */
#[Route('/admin/annonces', name: 'app_admin_listing')]
final class ListingsController extends AbstractController
{
    private const MESSAGES = [
        'valider' => 'L’annonce est en ligne.',
        'refuser' => 'L’annonce est refusée.',
        'suspendre' => 'L’annonce est suspendue.',
        'reactiver' => 'L’annonce n’est plus suspendue.',
        'supprimer' => 'L’annonce est supprimée.',
    ];

    public function __construct(private readonly ListingModeration $moderation)
    {
    }

    #[Route('', name: 's', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $search = mb_substr(trim($request->query->getString('q')), 0, 100);
        $status = ListingStatus::tryFrom($request->query->getString('etat'));
        $counts = $this->moderation->countByStatus($search);
        $total = $status ? $counts[$status->value] ?? 0 : array_sum($counts);
        $pages = max(1, (int) ceil($total / ListingModeration::PAGE_SIZE));
        $page = min($pages, max(1, (int) $request->query->getString('page')));

        return $this->render('admin/listings.html.twig', [
            'search' => $search, 'status' => $status?->value, 'counts' => $counts, 'total' => $total, 'page' => $page, 'pages' => $pages,
            'listings' => $this->moderation->search($search, $status, $page),
        ]);
    }

    #[Route('/{reference<[A-Z0-9-]+>}', name: '', methods: ['GET'])]
    public function show(string $reference, HostListings $listings, RegistrationNumbers $registrations, OwnerDeclarations $declarations, ListingReports $reports): Response
    {
        $listing = $this->find($reference);

        return $this->render('admin/listing.html.twig', [
            'listing' => $listing,
            'text' => $listing->translate($listing->publicationLocale),
            'photos' => $listings->getPhotos($listing),
            'registration' => $registrations->find($listing->property),
            'declaration' => $declarations->findValid([$listing->ownerProfile])[(string) $listing->ownerProfile->id] ?? null,
            'reports' => $reports->findOpen($listing),
            'history' => $this->moderation->getHistory($listing),
            'suspended_by_moderator' => $this->moderation->isSuspendedByModerator($listing),
            'current_bookings' => $this->moderation->countCurrentBookings($listing),
        ]);
    }

    #[Route('/{reference<[A-Z0-9-]+>}/texte', name: '_text', methods: ['POST'])]
    #[IsCsrfTokenValid('moderation', tokenKey: '_csrf_token')]
    public function editText(string $reference, Request $request): Response
    {
        $listing = $this->find($reference);
        $title = mb_substr(trim($request->request->getString('title')), 0, 80);
        $description = mb_substr(trim($request->request->getString('description')), 0, 5000);
        $reason = self::readReason($request);
        if ('' === $title || '' === $description || '' === $reason) {
            $this->addFlash('error', 'Indiquez un titre, une description et un motif.');
        } else {
            $this->moderation->editText($listing, $title, $description, $reason, $this->getUser()->getUserIdentifier());
            $this->addFlash('success', 'Le texte est enregistré.');
        }

        return $this->redirectToRoute('app_admin_listing', ['reference' => $reference], 303);
    }

    #[Route('/{reference<[A-Z0-9-]+>}/{action<valider|refuser|suspendre|reactiver|supprimer>}', name: '_decide', methods: ['POST'])]
    #[IsCsrfTokenValid('moderation', tokenKey: '_csrf_token')]
    public function decide(string $reference, string $action, Request $request): Response
    {
        $listing = $this->find($reference);
        $moderator = $this->getUser()->getUserIdentifier();
        $reason = self::readReason($request);
        if ('' === $reason && \in_array($action, ['refuser', 'suspendre', 'supprimer'], true)) {
            $this->addFlash('error', 'Indiquez le motif : l’hôte le recevra par e-mail.');

            return $this->redirectToRoute('app_admin_listing', ['reference' => $reference], 303);
        }
        $isDone = match ($action) {
            'valider' => $this->moderation->approve($listing, $moderator),
            'refuser' => $this->moderation->reject($listing, $reason, $moderator),
            'suspendre' => $this->moderation->suspend($listing, $reason, $moderator),
            'reactiver' => $this->moderation->reactivate($listing, $moderator),
            'supprimer' => $this->moderation->delete($listing, $reason, $moderator),
        };
        if ($isDone) {
            $this->addFlash('success', self::MESSAGES[$action].' L’hôte est prévenu par e-mail.');
        } else {
            $this->addFlash('error', match ($action) {
                'valider' => 'Action impossible. Vérifiez que l’annonce attend une validation, qu’elle a au moins 6 photos, et que l’hôte a un compte actif et une place dans son abonnement.',
                'supprimer' => 'Une annonce avec des réservations en cours ne peut pas être supprimée.',
                default => 'L’état de l’annonce a changé entre-temps. Rien n’a été modifié.',
            });
        }

        return 'supprimer' === $action && $isDone ? $this->redirectToRoute('app_admin_listings', status: 303) : $this->redirectToRoute('app_admin_listing', ['reference' => $reference], 303);
    }

    private function find(string $reference): Listing
    {
        return $this->moderation->find($reference) ?? throw $this->createNotFoundException('Annonce introuvable.');
    }

    private static function readReason(Request $request): string
    {
        return mb_substr(trim($request->request->getString('reason')), 0, 500);
    }
}
