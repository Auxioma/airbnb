<?php

namespace App\Controller\Admin;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Pages diverses (pages de démonstration du thème Vristo). */
#[Route('/admin', name: 'app_admin_', methods: ['GET'])]
final class PagesController extends AbstractController
{
    #[Route('/pages/knowledge-base', name: 'pages_knowledge_base')]
    public function pagesKnowledgeBase(): Response
    {
        return $this->render('admin/pages/knowledge-base.html.twig');
    }

    #[Route('/pages/contact-us-boxed', name: 'pages_contact_us_boxed')]
    public function pagesContactUsBoxed(): Response
    {
        return $this->render('admin/pages/contact-us-boxed.html.twig');
    }

    #[Route('/pages/contact-us-cover', name: 'pages_contact_us_cover')]
    public function pagesContactUsCover(): Response
    {
        return $this->render('admin/pages/contact-us-cover.html.twig');
    }

    #[Route('/pages/faq', name: 'pages_faq')]
    public function pagesFaq(): Response
    {
        return $this->render('admin/pages/faq.html.twig');
    }

    #[Route('/pages/coming-soon-boxed', name: 'pages_coming_soon_boxed')]
    public function pagesComingSoonBoxed(): Response
    {
        return $this->render('admin/pages/coming-soon-boxed.html.twig');
    }

    #[Route('/pages/coming-soon-cover', name: 'pages_coming_soon_cover')]
    public function pagesComingSoonCover(): Response
    {
        return $this->render('admin/pages/coming-soon-cover.html.twig');
    }

    #[Route('/pages/error404', name: 'pages_error404')]
    public function pagesError404(): Response
    {
        return $this->render('admin/pages/error404.html.twig');
    }

    #[Route('/pages/error500', name: 'pages_error500')]
    public function pagesError500(): Response
    {
        return $this->render('admin/pages/error500.html.twig');
    }

    #[Route('/pages/error503', name: 'pages_error503')]
    public function pagesError503(): Response
    {
        return $this->render('admin/pages/error503.html.twig');
    }

    #[Route('/pages/maintenence', name: 'pages_maintenence')]
    public function pagesMaintenence(): Response
    {
        return $this->render('admin/pages/maintenence.html.twig');
    }
}
