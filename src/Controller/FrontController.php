<?php

namespace App\Controller;

use App\Entity\Account\OwnerProfile;
use App\Entity\Account\User;
use App\Enum\BookingStatus;
use App\Enum\ListingReportReason;
use App\Enum\OrganizationRole;
use App\Service\BookingException;
use App\Service\BookingManager;
use App\Service\HostBookings;
use App\Service\HostEstablishments;
use App\Service\ListingCatalog;
use App\Service\ListingReports;
use App\Service\ListingSearch;
use App\Service\ListingStatistics;
use App\Service\PaymentAccounts;
use App\Service\RegistrationNumbers;
use App\Service\SearchCriteria;
use App\Service\StayQuote;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\Intl\Languages;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Pages du front. Les annonces viennent de la base. Les expériences et les
 * services sont des données de démo.
 */
final class FrontController extends AbstractController
{
    /** Prix en euros de la première rangée de l'accueil. */
    private const LOW_PRICE = 100;
    /** Annonces par rangée de l'accueil. La page de recherche les affiche toutes. */
    private const ROW_LENGTH = 12;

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

    public function __construct(
        private readonly ListingCatalog $catalog,
        private readonly StayQuote $quote,
        private readonly PaymentAccounts $accounts,
        private readonly BookingManager $bookings,
        private readonly HostEstablishments $establishments,
        private readonly HostBookings $hostBookings,
    ) {
    }

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function home(Request $request, ListingSearch $search): Response
    {
        // Anciens liens « destination » de l'accueil.
        if ($request->query->has('destination')) {
            return $this->redirectToRoute('app_search', $request->query->all(), 301);
        }

        $choices = $search->findChoices();
        $sections = [
            ['title' => 'À {price} ou moins par nuit', 'search' => $search->search(new SearchCriteria(maxPrice: self::LOW_PRICE), 'EUR', self::ROW_LENGTH)],
        ];
        $categories = $this->catalog->findTypes($choices['types']) + $this->catalog->findAmenities(array_intersect($choices['amenities'], ['pool']));
        ksort($categories);
        foreach ($categories as $code => $category) {
            $sections[] = ['title' => $category['label'], 'category' => $code, 'search' => $search->search(new SearchCriteria(category: $code), 'EUR', self::ROW_LENGTH)];
        }
        // Une rangée d'une seule annonce répète une autre rangée sans aider à choisir.
        $sections = array_filter($sections, static fn (array $s): bool => $s['search']['total'] > 1);
        // Une annonce peut être dans plusieurs rangées : elle n'est chargée qu'une fois.
        $listings = array_column($this->catalog->findByReferences(array_values(array_unique(array_merge(...array_map(static fn (array $s): array => $s['search']['references'], $sections))))), null, 'id');

        return $this->render('home/index.html.twig', [
            'categories' => $this->catalog->findTabs($choices),
            'destinations' => $search->findDestinations(),
            'sections' => array_map(static fn (array $s): array => $s + ['listings' => array_intersect_key($listings, array_flip($s['search']['references']))], $sections),
            'low_price' => self::LOW_PRICE,
            'experiences' => self::EXPERIENCES,
            'services' => self::SERVICES,
        ]);
    }

    #[Route('/logement/{id<[A-Z0-9-]+>}', name: 'app_listing_show', methods: ['GET'])]
    public function show(string $id, Request $request, RegistrationNumbers $registrations, ListingStatistics $statistics, #[CurrentUser] ?User $user): Response
    {
        $listing = $this->findListing($id);
        $statistics->recordView($listing['entity'], $request, $user);

        return $this->render('listing/show.html.twig', [
            'listing' => $listing,
            'bookable' => $this->accounts->isBookable($listing['entity']),
            'unavailable' => $this->quote->findUnavailable([$listing['entity']])[$id] ?? [],
            'registration' => $registrations->findPublic($listing['entity']->property),
        ]);
    }

    #[Route('/logement/{id<[A-Z0-9-]+>}/signaler', name: 'app_listing_report', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    #[IsCsrfTokenValid('report', tokenKey: '_csrf_token')]
    public function report(string $id, Request $request, #[CurrentUser] User $user, ListingReports $reports, #[Target('report.limiter')] RateLimiterFactoryInterface $limiter): Response
    {
        $listing = $this->findListing($id)['entity'];
        $reason = ListingReportReason::tryFrom($request->request->getString('reason'));
        $details = trim($request->request->getString('details'));
        if (!$reason || mb_strlen($details) < 10 || mb_strlen($details) > 2000) {
            $this->addFlash('listing_report_error', 'Choisissez un motif et expliquez le problème en 10 à 2000 caractères.');

            return $this->redirectToRoute('app_listing_show', ['id' => $id, '_fragment' => 'signaler'], 303);
        }
        $limit = $limiter->create($user->getUserIdentifier())->consume();
        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException($limit->getRetryAfter()->getTimestamp() - time());
        }
        $reports->create($listing, $user, $reason, $details);
        $this->addFlash('report', 'Merci. Un modérateur va examiner votre signalement.');

        return $this->redirectToRoute('app_listing_show', ['id' => $id], 303);
    }

    /** Fragment HTML affiché sous le bouton Réserver. */
    #[Route('/logement/{id<[A-Z0-9-]+>}/devis', name: 'app_listing_quote', methods: ['GET'])]
    public function quote(string $id, Request $request): Response
    {
        $stay = $this->findStay($id, $request) ?? throw $this->createNotFoundException('Dates invalides.');

        return $this->render('listing/_quote.html.twig', ['quote' => $stay['quote'], 'currency' => $stay['listing']['currency']]);
    }

    #[Route('/reservation/{id<[A-Z0-9-]+>}', name: 'app_booking', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function booking(string $id, Request $request): Response
    {
        $stay = $this->findBookableStay($id, $request);

        return $stay ? $this->render('booking/checkout.html.twig', $stay) : $this->redirectToListing($id);
    }

    #[Route('/reservation/{id<[A-Z0-9-]+>}/confirmer', name: 'app_booking_confirm', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    #[IsCsrfTokenValid('booking', tokenKey: '_csrf_token')]
    public function confirmBooking(string $id, Request $request, #[CurrentUser] User $user): Response
    {
        // BookingManager vérifie lui-même la disponibilité et reconnaît un formulaire envoyé deux fois.
        if (!$stay = $this->findStay($id, $request)) {
            return $this->redirectToListing($id);
        }
        try {
            $booking = $this->bookings->create($stay['listing']['entity'], $user, $stay['checkin'], $stay['checkout'], $stay['guests'], $request->request->getInt('total'));
        } catch (BookingException $e) {
            $this->addFlash('error', $e->getMessage());

            return BookingException::PRICE_CHANGED === $e->getMessage()
                ? $this->redirectToRoute('app_booking', ['id' => $id] + $request->query->all())
                : $this->redirectToListing($id);
        }

        // Réservation instantanée : le code 307 garde la méthode POST et le jeton CSRF.
        return BookingStatus::Accepted === $booking->status
            ? $this->redirectToRoute('app_trip_pay', ['reference' => $booking->publicReference], 307)
            : $this->redirectToRoute('app_trip', ['reference' => $booking->publicReference]);
    }

    #[Route('/etablissement/{slug}', name: 'app_establishment_show', methods: ['GET'])]
    public function establishment(Request $request, #[MapEntity(mapping: ['slug' => 'slug'])] OwnerProfile $owner, #[CurrentUser] ?User $user): Response
    {
        $listings = $this->catalog->findByOwner($owner);
        $establishment = $this->establishments->find($owner);
        // Sans logement publié, seul l'administrateur de l'établissement voit la page.
        if (!$listings && !($establishment && $user && \in_array($owner, $this->hostBookings->findOwners($user, [OrganizationRole::Admin]), true))) {
            throw $this->createNotFoundException('Établissement sans logement publié.');
        }

        return $this->render('establishment/show.html.twig', [
            'owner' => $owner,
            'establishment' => $establishment,
            'type' => $establishment ? $this->catalog->label($establishment->propertyType->translations, $establishment->propertyType->code) : null,
            'amenities' => array_map($this->catalog->amenity(...), $establishment?->amenities->getValues() ?? []),
            'languages' => array_map(fn (string $code): string => Languages::getName($code, $request->getLocale()), $establishment->spokenLanguages ?? []),
            'listings' => $listings,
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

    private function findListing(string $id): array
    {
        return $this->catalog->find($id)
            ?? throw $this->createNotFoundException('Logement introuvable.');
    }

    private function redirectToListing(string $id): Response
    {
        return $this->redirectToRoute('app_listing_show', ['id' => $id, '_fragment' => 'reserver']);
    }

    /** Séjour qui peut être réservé, ou null. */
    private function findBookableStay(string $id, Request $request): ?array
    {
        $stay = $this->findStay($id, $request);

        return $stay && null === $stay['quote']['error'] && $this->accounts->isBookable($stay['listing']['entity']) ? $stay : null;
    }

    /** Séjour décrit par l'URL (dates, voyageurs, prix), ou null si les dates sont invalides. */
    private function findStay(string $id, Request $request): ?array
    {
        $listing = $this->findListing($id);
        $checkin = self::parseDate($request->query->getString('arrivee'));
        $checkout = self::parseDate($request->query->getString('depart'));
        $today = new \DateTimeImmutable('today');

        if (!$checkin || !$checkout || $checkin < $today || $checkout <= $checkin) {
            return null;
        }

        $guests = max(1, min($listing['guests'], (int) $request->query->getString('voyageurs', '1')));
        $this->bookings->releaseExpired($listing['entity']);

        return [
            'listing' => $listing,
            'checkin' => $checkin,
            'checkout' => $checkout,
            'guests' => $guests,
            'quote' => $this->quote->quote($listing['entity'], $checkin, $checkout, $guests),
        ];
    }

    private static function parseDate(string $value): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!d/m/Y', $value);

        return $date && $date->format('d/m/Y') === $value ? $date : null;
    }
}
