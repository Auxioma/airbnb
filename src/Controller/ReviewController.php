<?php

namespace App\Controller;

use App\Entity\Account\User;
use App\Entity\Social\Review;
use App\Enum\ReviewReportReason;
use App\Enum\ReviewStatus;
use App\Service\HostBookings;
use App\Service\Reviews;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Avis publiés : signalement par une personne connectée, réponse de l'hôte. L'avis s'écrit sur la page du voyage. */
#[IsGranted('ROLE_USER')]
final class ReviewController extends AbstractController
{
    public function __construct(private readonly Reviews $reviews)
    {
    }

    #[Route('/avis/{review}/signaler', name: 'app_review_report', methods: ['POST'])]
    #[IsCsrfTokenValid('report', tokenKey: '_csrf_token')]
    public function report(Review $review, Request $request, #[CurrentUser] User $user, #[Target('report.limiter')] RateLimiterFactoryInterface $limiter): Response
    {
        if (ReviewStatus::Published !== $review->status) {
            throw $this->createNotFoundException('Avis introuvable.');
        }
        $listing = ['id' => $review->listing->publicReference];
        $reason = ReviewReportReason::tryFrom($request->request->getString('reason'));
        $details = trim($request->request->getString('details'));
        if (!$reason || !Reviews::isValidText($details)) {
            $this->addFlash('review_error', 'Choisissez un motif et expliquez le problème en 10 à 2000 caractères.');

            return $this->redirectToRoute('app_listing_show', $listing + ['_fragment' => 'avis'], 303);
        }
        $limit = $limiter->create($user->getUserIdentifier())->consume();
        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException($limit->getRetryAfter()->getTimestamp() - time());
        }
        $this->reviews->report($review, $user, $reason, $details);
        $this->addFlash('report', 'Merci. Un modérateur va examiner votre signalement.');

        return $this->redirectToRoute('app_listing_show', $listing, 303);
    }

    #[Route('/hote/avis', name: 'app_host_reviews', methods: ['GET'])]
    public function index(#[CurrentUser] User $user): Response
    {
        return $this->render('host/reviews.html.twig', ['reviews' => $this->reviews->findForHost($user)]);
    }

    #[Route('/hote/avis/{review}/repondre', name: 'app_host_review_respond', methods: ['POST'])]
    #[IsCsrfTokenValid('host', tokenKey: '_csrf_token')]
    public function respond(Review $review, Request $request, HostBookings $hosts, #[CurrentUser] User $user): Response
    {
        if (!\in_array($review->listing->ownerProfile, $hosts->findOwners($user), true)) {
            throw $this->createNotFoundException('Avis introuvable.');
        }
        $response = trim($request->request->getString('response'));
        if (!Reviews::isValidText($response)) {
            $this->addFlash('error', 'Écrivez entre 10 et 2000 caractères.');
        } elseif ($this->reviews->respond($review, $user, $response)) {
            $this->addFlash('success', 'Votre réponse est publiée.');
        }

        return $this->redirectToRoute('app_host_reviews', status: 303);
    }
}
