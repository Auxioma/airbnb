<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Pages légales, en français seulement. Leur contenu dépend de app.publisher et app.legal_approved (config/legal.yaml). */
final class LegalController extends AbstractController
{
    /** @param array<string, ?string> $publisher */
    public function __construct(
        #[Autowire('%app.publisher%')]
        private readonly array $publisher,
        #[Autowire('%app.legal_approved%')]
        private readonly bool $isApproved,
    ) {
    }

    #[Route('/mentions-legales', name: 'app_legal_notice', defaults: ['page' => 'notice'], methods: ['GET'])]
    #[Route('/confidentialite', name: 'app_legal_privacy', defaults: ['page' => 'privacy'], methods: ['GET'])]
    #[Route('/conditions', name: 'app_legal_terms', defaults: ['page' => 'terms'], methods: ['GET'])]
    public function show(string $page): Response
    {
        $response = $this->render('legal/'.$page.'.html.twig', ['publisher' => $this->publisher, 'is_approved' => $this->isApproved]);
        if (!$this->isApproved) {
            // Un projet de texte n'a pas sa place dans un moteur de recherche.
            $response->headers->set('X-Robots-Tag', 'noindex');
        }

        return $response;
    }
}
