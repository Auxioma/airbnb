<?php

namespace App\Controller\Seo;

use App\Service\ListingSearch;
use App\Service\Regions;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Fichiers lus par les moteurs de recherche, sans région dans l'adresse. */
final class CrawlerController extends AbstractController
{
    /** Pages qui existent dans toutes les langues. */
    private const PAGES = ['app_home', 'app_search', 'app_experiences', 'app_services', 'app_host', 'app_help'];

    #[Route('/robots.txt', name: 'app_robots', methods: ['GET'], stateless: true)]
    public function robots(): Response
    {
        // Une page "noindex" n'est pas ici : un moteur qui ne peut pas la lire ne voit pas cette consigne.
        $lines = ['User-agent: *', 'Disallow: /admin', 'Disallow: /*/hote/', 'Disallow: /*/reservation/', 'Disallow: /*/logement/*/devis', '', 'Sitemap: '.$this->generateUrl('app_sitemap', referenceType: UrlGeneratorInterface::ABSOLUTE_URL), ''];

        return new Response(implode("\n", $lines), headers: ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /** Une région par langue : les balises hreflang de chaque page donnent les autres. */
    #[Route('/sitemap.xml', name: 'app_sitemap', methods: ['GET'], stateless: true)]
    public function sitemap(ListingSearch $search): Response
    {
        $urls = [];
        foreach (Regions::getLocales() as $locale) {
            foreach (self::PAGES as $route) {
                $urls[] = ['loc' => $this->url($route, $locale)];
            }
        }
        // Une annonce sans traduction garde sa langue de publication : la même page dans 25 langues serait un doublon.
        $listings = $search->findPages();
        foreach ($listings as $listing) {
            $urls[] = ['loc' => $this->url('app_listing_show', $listing['locale'], ['id' => $listing['reference']]), 'lastmod' => new \DateTimeImmutable($listing['updated_at'])];
        }
        foreach (array_unique(array_column($listings, 'locale')) as $locale) {
            $inLocale = array_filter($listings, static fn (array $l): bool => $l['locale'] === $locale);
            foreach (array_unique(array_filter(array_column($inLocale, 'owner'))) as $slug) {
                $urls[] = ['loc' => $this->url('app_establishment_show', $locale, ['slug' => $slug])];
            }
            foreach (array_unique(array_column($inLocale, 'city')) as $city) {
                $urls[] = ['loc' => $this->url('app_search', $locale, ['destination' => $city])];
            }
        }

        $response = $this->render('seo/sitemap.xml.twig', ['urls' => $urls]);
        $response->headers->set('Content-Type', 'application/xml; charset=UTF-8');

        return $response->setPublic()->setMaxAge(3600);
    }

    private function url(string $route, string $locale, array $parameters = []): string
    {
        return $this->generateUrl($route, ['_country' => strtolower(Regions::getHomeCountry($locale)), '_locale' => $locale] + $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
