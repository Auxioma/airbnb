<?php

namespace App\Controller\Admin;

use App\Entity\Social\Review;
use App\Service\Reviews;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/** Modération des avis des voyageurs et des réponses des hôtes. */
#[Route('/admin/avis', name: 'app_admin_reviews')]
final class ReviewsController extends AbstractController
{
    public function __construct(private readonly Reviews $reviews)
    {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('admin/reviews.html.twig', $this->reviews->findForModeration());
    }

    #[Route('/{review}/{action<publier|refuser|classer|retirer-reponse>}', name: '_decide', methods: ['POST'])]
    #[IsCsrfTokenValid('moderation', tokenKey: '_csrf_token')]
    public function decide(Review $review, string $action, Request $request): Response
    {
        $moderator = $this->getUser()->getUserIdentifier();
        $reason = mb_substr(trim($request->request->getString('reason')), 0, 1000);
        if ('refuser' === $action && '' === $reason) {
            $this->addFlash('error', 'Indiquez le motif : il est envoyé au voyageur.');

            return $this->redirectToRoute('app_admin_reviews', status: 303);
        }
        [$done, $message] = match ($action) {
            'publier' => [$this->reviews->publish($review, $moderator), 'L’avis est publié. Le voyageur et l’hôte sont prévenus par e-mail.'],
            'refuser' => [$this->reviews->reject($review, $reason, $moderator), 'L’avis n’est pas en ligne. Le voyageur est prévenu par e-mail.'],
            'classer' => [$this->reviews->dismissReports($review, $moderator), 'Les signalements sont classés. L’avis reste en ligne.'],
            'retirer-reponse' => [$this->reviews->removeResponse($review, $moderator), 'La réponse de l’hôte est retirée.'],
        };
        $this->addFlash($done ? 'success' : 'error', $done ? $message : 'Cet avis est déjà traité. Rien n’a été modifié.');

        return $this->redirectToRoute('app_admin_reviews', status: 303);
    }
}
