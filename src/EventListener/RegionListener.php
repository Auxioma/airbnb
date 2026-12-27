<?php

namespace App\EventListener;

use App\Service\DisplayCurrency;
use App\Service\Regions;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Exception\ExceptionInterface;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\RouterInterface;

/** Région (pays et langue) au début des adresses du site public, comme /be-fr/. */
final class RegionListener
{
    public function __construct(
        private readonly RouterInterface $router,
        private readonly DisplayCurrency $display,
    ) {
    }

    /** Après le routeur (32) et avant le pare-feu (8), qui crée déjà des adresses. */
    #[AsEventListener(priority: 20)]
    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $attributes = $event->getRequest()->attributes;
        $country = $attributes->get('_country');
        if (null !== $country && !Regions::has(strtoupper($country), $attributes->get('_locale'))) {
            throw new NotFoundHttpException('Cette langue n’est pas proposée pour ce pays.');
        }
        // Les adresses créées pendant la requête gardent le pays de la page.
        $this->router->getContext()->setParameter('_country', $country ?? 'fr');
    }

    /** Une adresse sans région ("/", "/logement/1") ou avec la langue seule ("/de/logement/1") mène à la région du visiteur. */
    #[AsEventListener(priority: 10)]
    public function onException(ExceptionEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !$request->isMethodSafe() || !$event->getThrowable()->getPrevious() instanceof ResourceNotFoundException) {
            return;
        }
        $path = $request->getPathInfo();
        $locale = null;
        if (preg_match('#^/([a-z]{2})(/.*)?$#', $path, $match) && \in_array($match[1], Regions::getLocales(), true)) {
            $locale = $match[1];
            $path = $match[2] ?? '/';
        }
        $path = '/'.$this->findRegion($request, $locale).$path;
        try {
            $this->router->match(rawurldecode($path));
        } catch (ExceptionInterface) {
            return;
        }
        $query = $request->getQueryString();
        $event->setResponse(new RedirectResponse($request->getBaseUrl().$path.(null === $query ? '' : '?'.$query)));
    }

    private function findRegion(Request $request, ?string $locale): string
    {
        $chosen = $this->display->getChosenRegion();
        if ($chosen && (null === $locale || str_ends_with($chosen, '-'.$locale))) {
            return $chosen;
        }

        return Regions::find($request->getLanguages(), $locale);
    }
}
