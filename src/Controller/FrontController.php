<?php

namespace App\Controller;

use App\Service\DemoAccount;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Pages du front. Les annonces ci-dessous sont des données de démo,
 * à remplacer par un repository Doctrine quand le back-end existera.
 */
final class FrontController extends AbstractController
{
    private const CATEGORIES = [
        'piscine' => ['label' => 'Piscines', 'icon' => 'la-swimming-pool'],
        'plage' => ['label' => 'Bord de mer', 'icon' => 'la-umbrella-beach'],
        'ville' => ['label' => 'En ville', 'icon' => 'la-city'],
        'foret' => ['label' => 'En forêt', 'icon' => 'la-tree'],
        'montagne' => ['label' => 'Montagne', 'icon' => 'la-mountain'],
        'campagne' => ['label' => 'Campagne', 'icon' => 'la-seedling'],
    ];

    private const LISTINGS = [
        ['id' => 1, 'title' => 'Villa contemporaine avec piscine', 'city' => 'Marbella', 'country' => 'Espagne', 'price' => 320, 'rating' => 4.94, 'reviews' => 128, 'guests' => 8, 'bedrooms' => 4, 'beds' => 5, 'baths' => 3, 'categories' => ['piscine'], 'favorite' => true, 'photos' => ['villa-piscine', 'salon', 'lit', 'cuisine', 'bain']],
        ['id' => 2, 'title' => 'Bungalow les pieds dans l’eau', 'city' => 'Malé', 'country' => 'Maldives', 'price' => 410, 'rating' => 4.98, 'reviews' => 86, 'guests' => 4, 'bedrooms' => 2, 'beds' => 2, 'baths' => 2, 'categories' => ['plage'], 'favorite' => true, 'photos' => ['plage', 'ocean', 'lit', 'bain', 'salon']],
        ['id' => 3, 'title' => 'Chalet en rondins au bord du lac', 'city' => 'Field', 'country' => 'Canada', 'price' => 245, 'rating' => 4.91, 'reviews' => 203, 'guests' => 6, 'bedrooms' => 3, 'beds' => 4, 'baths' => 2, 'categories' => ['montagne', 'foret'], 'favorite' => true, 'photos' => ['cabane', 'salon', 'lit', 'cuisine', 'bain']],
        ['id' => 4, 'title' => 'Loft lumineux, parquet ancien', 'city' => 'Vienne', 'country' => 'Autriche', 'price' => 118, 'rating' => 4.82, 'reviews' => 64, 'guests' => 2, 'bedrooms' => 1, 'beds' => 1, 'baths' => 1, 'categories' => ['ville'], 'favorite' => false, 'photos' => ['loft', 'cuisine', 'lit', 'bain', 'studio']],
        ['id' => 5, 'title' => 'Cabane isolée en pleine forêt', 'city' => 'Rovaniemi', 'country' => 'Finlande', 'price' => 89, 'rating' => 4.87, 'reviews' => 151, 'guests' => 3, 'bedrooms' => 1, 'beds' => 2, 'baths' => 1, 'categories' => ['foret'], 'favorite' => false, 'photos' => ['foret', 'lit', 'bain', 'cuisine', 'cabane']],
        ['id' => 6, 'title' => 'Maison familiale et grand bassin', 'city' => 'Brisbane', 'country' => 'Australie', 'price' => 275, 'rating' => 4.89, 'reviews' => 97, 'guests' => 10, 'bedrooms' => 5, 'beds' => 7, 'baths' => 3, 'categories' => ['piscine'], 'favorite' => false, 'photos' => ['maison', 'salon', 'cuisine', 'lit', 'bain']],
        ['id' => 7, 'title' => 'Pavillon tropical face aux montagnes', 'city' => 'Krabi', 'country' => 'Thaïlande', 'price' => 165, 'rating' => 4.96, 'reviews' => 312, 'guests' => 4, 'bedrooms' => 2, 'beds' => 2, 'baths' => 2, 'categories' => ['piscine', 'montagne'], 'favorite' => true, 'photos' => ['resort', 'lit', 'bain', 'ocean', 'salon']],
        ['id' => 8, 'title' => 'Appartement végétal et cosy', 'city' => 'Lyon', 'country' => 'France', 'price' => 95, 'rating' => 4.79, 'reviews' => 45, 'guests' => 3, 'bedrooms' => 1, 'beds' => 2, 'baths' => 1, 'categories' => ['ville'], 'favorite' => false, 'photos' => ['appart', 'bain', 'cuisine', 'lit', 'loft']],
        ['id' => 9, 'title' => 'Petite maison rouge dans la lande', 'city' => 'Vik', 'country' => 'Islande', 'price' => 140, 'rating' => 4.93, 'reviews' => 178, 'guests' => 2, 'bedrooms' => 1, 'beds' => 1, 'baths' => 1, 'categories' => ['campagne'], 'favorite' => true, 'photos' => ['maison-rouge', 'lit', 'bain', 'cuisine', 'salon']],
        ['id' => 10, 'title' => 'Studio de charme au centre', 'city' => 'Rome', 'country' => 'Italie', 'price' => 105, 'rating' => 4.75, 'reviews' => 59, 'guests' => 2, 'bedrooms' => 1, 'beds' => 1, 'baths' => 1, 'categories' => ['ville'], 'favorite' => false, 'photos' => ['studio', 'lit', 'cuisine', 'bain', 'appart']],
        ['id' => 11, 'title' => 'Appartement élégant près du port', 'city' => 'Nice', 'country' => 'France', 'price' => 150, 'rating' => 4.85, 'reviews' => 112, 'guests' => 4, 'bedrooms' => 2, 'beds' => 2, 'baths' => 1, 'categories' => ['ville', 'plage'], 'favorite' => false, 'photos' => ['salon-bleu', 'ocean', 'cuisine', 'lit', 'bain']],
        ['id' => 12, 'title' => 'Grande maison avec cheminée', 'city' => 'Sarlat', 'country' => 'France', 'price' => 190, 'rating' => 4.9, 'reviews' => 73, 'guests' => 7, 'bedrooms' => 4, 'beds' => 5, 'baths' => 2, 'categories' => ['campagne'], 'favorite' => false, 'photos' => ['salon', 'cuisine', 'lit', 'bain', 'salon-bleu']],
    ];

    private const EXPERIENCES = [
        ['title' => 'Cours de cuisine maison', 'city' => 'Rome', 'duration' => '3 h', 'price' => 65, 'unit' => 'personne', 'rating' => 4.95, 'photo' => 'cuisine'],
        ['title' => 'Randonnée guidée en altitude', 'city' => 'Chamonix', 'duration' => '6 h', 'price' => 48, 'unit' => 'personne', 'rating' => 4.91, 'photo' => 'randonnee'],
        ['title' => 'Session de surf', 'city' => 'Biarritz', 'duration' => '2 h', 'price' => 40, 'unit' => 'personne', 'rating' => 4.88, 'photo' => 'surf'],
        ['title' => 'Dégustation de vins', 'city' => 'Bordeaux', 'duration' => '2 h', 'price' => 35, 'unit' => 'personne', 'rating' => 4.93, 'photo' => 'vin'],
        ['title' => 'Plongée sur le récif', 'city' => 'Malé', 'duration' => '4 h', 'price' => 90, 'unit' => 'personne', 'rating' => 4.97, 'photo' => 'plongee'],
        ['title' => 'Atelier poterie', 'city' => 'Lyon', 'duration' => '2 h 30', 'price' => 55, 'unit' => 'personne', 'rating' => 4.84, 'photo' => 'poterie'],
    ];

    private const SERVICES = [
        ['title' => 'Chef à domicile', 'city' => 'Paris', 'duration' => '3 h', 'price' => 75, 'unit' => 'personne', 'rating' => 4.96, 'photo' => 'chef'],
        ['title' => 'Massage', 'city' => 'Nice', 'duration' => '1 h', 'price' => 70, 'unit' => 'séance', 'rating' => 4.92, 'photo' => 'massage'],
        ['title' => 'Séance photo', 'city' => 'Paris', 'duration' => '1 h', 'price' => 110, 'unit' => 'séance', 'rating' => 4.89, 'photo' => 'photo'],
        ['title' => 'Yoga au coucher du soleil', 'city' => 'Marseille', 'duration' => '1 h', 'price' => 25, 'unit' => 'personne', 'rating' => 4.94, 'photo' => 'yoga'],
        ['title' => 'Coiffure', 'city' => 'Lyon', 'duration' => '45 min', 'price' => 45, 'unit' => 'séance', 'rating' => 4.81, 'photo' => 'coiffure'],
        ['title' => 'Traiteur', 'city' => 'Bordeaux', 'duration' => 'Sur mesure', 'price' => 30, 'unit' => 'personne', 'rating' => 4.86, 'photo' => 'traiteur'],
    ];

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function home(): Response
    {
        $countries = array_unique(array_column(self::LISTINGS, 'country'));
        sort($countries);

        return $this->render('home/index.html.twig', [
            'categories' => self::CATEGORIES,
            'countries' => $countries,
            'listings' => self::LISTINGS,
            'sections' => [
                ['title' => 'Coups de cœur des voyageurs', 'listings' => array_filter(self::LISTINGS, static fn (array $l): bool => $l['favorite'])],
                ['title' => 'À 150 € ou moins par nuit', 'listings' => array_filter(self::LISTINGS, static fn (array $l): bool => $l['price'] <= 150)],
                ['title' => 'Au bord de l’eau', 'listings' => self::listingsIn('plage', 'piscine')],
                ['title' => 'Au vert, loin de la ville', 'listings' => self::listingsIn('foret', 'montagne', 'campagne')],
            ],
            'experiences' => self::EXPERIENCES,
            'services' => self::SERVICES,
        ]);
    }

    #[Route('/logement/{id<\d+>}', name: 'app_listing_show', methods: ['GET'])]
    public function show(int $id): Response
    {
        return $this->render('listing/show.html.twig', ['listing' => $this->findListing($id)]);
    }

    #[Route('/reservation/{id<\d+>}', name: 'app_booking', methods: ['GET'])]
    public function booking(int $id, Request $request): Response
    {
        $stay = $this->findStay($id, $request);

        return $stay ? $this->render('booking/checkout.html.twig', $stay) : $this->redirectToListing($id);
    }

    #[Route('/reservation/{id<\d+>}/confirmation', name: 'app_booking_confirmation', methods: ['GET'])]
    public function bookingConfirmation(int $id, Request $request): Response
    {
        $stay = $this->findStay($id, $request);

        return $stay ? $this->render('booking/confirmation.html.twig', $stay) : $this->redirectToListing($id);
    }

    #[Route('/reservation/{id<\d+>}/confirmer', name: 'app_booking_confirm', methods: ['POST'])]
    public function confirmBooking(int $id, Request $request, DemoAccount $account): Response
    {
        if (!$stay = $this->findStay($id, $request)) {
            return $this->redirectToListing($id);
        }

        $account->addTrip([
            'listing_id' => $id,
            'title' => $stay['listing']['title'],
            'city' => $stay['listing']['city'],
            'country' => $stay['listing']['country'],
            'photo' => $stay['listing']['photos'][0],
            'checkin' => $stay['checkin'],
            'checkout' => $stay['checkout'],
            'guests' => $stay['guests'],
            'total' => $stay['total'],
        ]);

        return $this->redirectToRoute('app_booking_confirmation', [
            'id' => $id,
            'arrivee' => $stay['checkin']->format('d/m/Y'),
            'depart' => $stay['checkout']->format('d/m/Y'),
            'voyageurs' => $stay['guests'],
        ]);
    }

    #[Route('/experiences', name: 'app_experiences', methods: ['GET'])]
    public function experiences(): Response
    {
        return $this->render('pages/activities.html.twig', [
            'title' => 'Expériences',
            'intro' => 'Des activités animées par des habitants.',
            'items' => self::EXPERIENCES,
        ]);
    }

    #[Route('/services', name: 'app_services', methods: ['GET'])]
    public function services(): Response
    {
        return $this->render('pages/activities.html.twig', [
            'title' => 'Services',
            'intro' => 'Des professionnels qui se déplacent pendant votre séjour.',
            'items' => self::SERVICES,
        ]);
    }

    #[Route('/favoris', name: 'app_favorites', methods: ['GET'])]
    public function favorites(): Response
    {
        return $this->render('pages/favorites.html.twig', ['listings' => self::LISTINGS]);
    }

    #[Route('/devenir-hote', name: 'app_host', methods: ['GET'])]
    public function host(): Response
    {
        return $this->render('pages/host.html.twig');
    }

    #[Route('/aide', name: 'app_help', methods: ['GET'])]
    public function help(): Response
    {
        return $this->render('pages/help.html.twig');
    }

    /** Logements appartenant à au moins une des catégories. */
    private static function listingsIn(string ...$categories): array
    {
        return array_filter(self::LISTINGS, static fn (array $l): bool => [] !== array_intersect($l['categories'], $categories));
    }

    private function findListing(int $id): array
    {
        return array_column(self::LISTINGS, null, 'id')[$id]
            ?? throw $this->createNotFoundException('Logement introuvable.');
    }

    private function redirectToListing(int $id): Response
    {
        return $this->redirectToRoute('app_listing_show', ['id' => $id, '_fragment' => 'reserver']);
    }

    /** Séjour décrit par l'URL (dates, voyageurs, prix), ou null s'il est invalide. */
    private function findStay(int $id, Request $request): ?array
    {
        $listing = $this->findListing($id);
        $checkin = self::parseDate($request->query->getString('arrivee'));
        $checkout = self::parseDate($request->query->getString('depart'));
        $today = new \DateTimeImmutable('today');

        if (!$checkin || !$checkout || $checkin < $today || $checkout <= $checkin) {
            return null;
        }

        $nights = $checkin->diff($checkout)->days;
        $secondPayment = $checkin->modify('-14 days');

        return [
            'listing' => $listing,
            'checkin' => $checkin,
            'checkout' => $checkout,
            'guests' => max(1, min($listing['guests'], (int) $request->query->getString('voyageurs', '1'))),
            'nights' => $nights,
            'total' => $nights * $listing['price'],
            // Paiement en deux fois : proposé seulement si l'arrivée est assez lointaine.
            'second_payment' => $secondPayment > $today ? $secondPayment : null,
        ];
    }

    private static function parseDate(string $value): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!d/m/Y', $value);

        return $date && $date->format('d/m/Y') === $value ? $date : null;
    }
}
