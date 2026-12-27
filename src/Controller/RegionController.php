<?php

namespace App\Controller;

use App\Service\DisplayCurrency;
use App\Service\Regions;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Exception\ExceptionInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/** Fenêtre « Langue et région ». */
final class RegionController extends AbstractController
{
    /** Reçoit "region" (pays et langue, comme BE-nl) ou "currency". */
    #[Route('/region', name: 'app_region', methods: ['POST'])]
    #[IsCsrfTokenValid('region', tokenKey: '_csrf_token')]
    public function choose(Request $request, DisplayCurrency $display, RouterInterface $router): Response
    {
        [$country, $locale] = explode('-', $request->request->getString('region')) + ['', ''];
        if (Regions::has($country, $locale)) {
            $display->chooseRegion($country, $locale);
        } else {
            $display->chooseCurrency($request->request->getString('currency'));
            [$country, $locale] = [$request->attributes->getString('_country'), $request->getLocale()];
        }

        return $this->redirect($this->findPreviousPage($request, $router, ['_country' => strtolower($country), '_locale' => $locale]), 303);
    }

    /**
     * La page d'où vient le visiteur, dans la région choisie.
     *
     * @param array{_country: string, _locale: string} $region
     */
    private function findPreviousPage(Request $request, RouterInterface $router, array $region): string
    {
        $previous = Request::create($request->headers->get('referer') ?: '/');
        $context = $router->getContext();
        $method = $context->getMethod();
        try {
            if ($previous->getSchemeAndHttpHost() === $request->getSchemeAndHttpHost()) {
                $context->setMethod('GET');
                $path = substr($previous->getPathInfo(), \strlen($request->getBaseUrl())) ?: '/';
                $parameters = array_filter($router->match($path), static fn (string $key): bool => !str_starts_with($key, '_'), \ARRAY_FILTER_USE_KEY);

                return $this->generateUrl($router->match($path)['_route'], $region + $parameters + $previous->query->all());
            }
        } catch (ExceptionInterface) {
            // Cette page n'existe pas en GET, comme un formulaire refusé.
        } finally {
            $context->setMethod($method);
        }

        return $this->generateUrl('app_home', $region);
    }
}
