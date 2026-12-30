<?php

namespace App\Controller;

use App\Service\DisplayCurrency;
use App\Service\ListingCatalog;
use App\Service\ListingSearch;
use App\Service\SearchCriteria;
use App\Twig\CurrencyExtension;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class SearchController extends AbstractController
{
    private const PER_PAGE = 24;
    private const MAX_POINTS = 2000;
    /** Logements d'un même repère. */
    private const MAX_CARDS = 20;

    #[Route('/logements', name: 'app_search', methods: ['GET'])]
    public function index(Request $request, ListingSearch $search, ListingCatalog $catalog, DisplayCurrency $currency, ClockInterface $clock): Response
    {
        $criteria = SearchCriteria::fromRequest($request, $clock->now());
        $page = filter_var($request->query->all()['page'] ?? 1, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]);
        if (!$page) {
            throw $this->createNotFoundException('Page inconnue.');
        }
        $result = $search->search($criteria, $currency->getCode(), self::PER_PAGE, ($page - 1) * self::PER_PAGE);
        $pageCount = max(1, (int) ceil($result['total'] / self::PER_PAGE));
        if ($page > $pageCount) {
            throw $this->createNotFoundException('Page inconnue.');
        }
        $choices = $search->findChoices();

        return $this->render('listing/search.html.twig', [
            'criteria' => $criteria,
            'total' => $result['total'],
            'page' => $page,
            'page_count' => $pageCount,
            'listings' => $catalog->findByReferences($result['references']),
            'categories' => $catalog->findTabs($choices),
            'amenities' => $catalog->findAmenities($choices['amenities']),
            'destinations' => $search->findDestinations(),
        ]);
    }

    /** Repères de la carte : tous les résultats, et pas seulement ceux de la page. */
    #[Route('/logements/carte', name: 'app_search_points', methods: ['GET'])]
    public function points(Request $request, ListingSearch $search, DisplayCurrency $currency, CurrencyExtension $money, ClockInterface $clock): JsonResponse
    {
        $points = array_map(
            static fn (array $p): array => [$p['reference'], (float) $p['latitude'], (float) $p['longitude'], $money->formatDisplayMoney((float) $p['price'], $p['currency'])],
            $search->findPoints(SearchCriteria::fromRequest($request, $clock->now()), $currency->getCode(), self::MAX_POINTS),
        );

        return $this->json($points, headers: ['X-Robots-Tag' => 'noindex']);
    }

    /** Fiches des logements d'un repère. */
    #[Route('/logements/carte/fiches', name: 'app_search_cards', methods: ['GET'])]
    public function cards(Request $request, ListingCatalog $catalog): Response
    {
        $references = \array_slice(preg_split('/[^A-Z0-9-]+/', $request->query->getString('annonces'), -1, \PREG_SPLIT_NO_EMPTY), 0, self::MAX_CARDS);
        $response = $this->render('listing/_map_cards.html.twig', ['listings' => $catalog->findByReferences(array_values(array_unique($references)))]);
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
