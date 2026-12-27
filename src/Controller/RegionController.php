<?php

namespace App\Controller;

use App\Entity\Account\User;
use App\Entity\Reference\Currency;
use App\Service\DisplayCurrency;
use App\Service\Regions;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Exception\ExceptionInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/** Fenêtre « Langue et région ». */
final class RegionController extends AbstractController
{
    /** Reçoit "region" (pays et langue, comme BE-nl) ou "currency". */
    #[Route('/region', name: 'app_region', methods: ['POST'])]
    #[IsCsrfTokenValid('region', tokenKey: '_csrf_token')]
    public function choose(Request $request, DisplayCurrency $display, EntityManagerInterface $em, RouterInterface $router, #[CurrentUser] ?User $user): Response
    {
        $locale = $request->getLocale();
        $currency = $request->request->getString('currency');
        [$country, $language] = explode('-', $request->request->getString('region')) + ['', ''];
        if (Regions::has($country, $language)) {
            $request->getSession()->set(DisplayCurrency::COUNTRY_KEY, $country);
            $locale = $language;
            $currency = DisplayCurrency::findByCountry($country) ?? 'EUR';
            // Sans taux, les prix restent en euros plutôt que dans la devise du pays précédent.
            $currency = $display->isAvailable($currency) ? $currency : 'EUR';
        }
        if ($display->isAvailable($currency)) {
            $request->getSession()->set(DisplayCurrency::CURRENCY_KEY, $currency);
            if ($user) {
                $user->preferredCurrency = $em->getRepository(Currency::class)->findOneBy(['code' => $currency]);
                $em->flush();
            }
        }

        return $this->redirect($this->findPreviousPage($request, $router, $locale), 303);
    }

    /** La page d'où vient le visiteur, dans la langue choisie. */
    private function findPreviousPage(Request $request, RouterInterface $router, string $locale): string
    {
        $previous = Request::create($request->headers->get('referer') ?: '/');
        $context = $router->getContext();
        $method = $context->getMethod();
        try {
            if ($previous->getSchemeAndHttpHost() === $request->getSchemeAndHttpHost()) {
                $context->setMethod('GET');
                $path = substr($previous->getPathInfo(), \strlen($request->getBaseUrl())) ?: '/';
                $parameters = array_filter($router->match($path), static fn (string $key): bool => !str_starts_with($key, '_'), \ARRAY_FILTER_USE_KEY);

                return $this->generateUrl($router->match($path)['_route'], ['_locale' => $locale] + $parameters + $previous->query->all());
            }
        } catch (ExceptionInterface) {
            // Cette page n'existe pas en GET, comme un formulaire refusé.
        } finally {
            $context->setMethod($method);
        }

        return $this->generateUrl('app_home', ['_locale' => $locale]);
    }
}
