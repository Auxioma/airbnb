<?php

namespace App\Controller;

use App\Service\HostSpace;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;

/** Espace professionnel des hôtes (démonstration, voir HostSpace). */
#[Route('/hote', name: 'app_host_')]
#[IsGranted('ROLE_USER')]
final class HostController extends AbstractController
{
    public function __construct(private readonly HostSpace $host)
    {
    }

    #[Route('', name: 'dashboard', methods: ['GET'])]
    public function dashboard(): Response
    {
        return $this->render('host/dashboard.html.twig', [
            'reservations' => $this->host->getReservations(),
            'earnings' => $this->host->getEarnings(),
        ]);
    }

    #[Route('/reservations', name: 'reservations', methods: ['GET'])]
    public function reservations(): Response
    {
        return $this->render('host/reservations.html.twig', ['reservations' => $this->host->getReservations()]);
    }

    #[Route('/reservations/{id<\d+>}/{decision<accepter|refuser>}', name: 'decide', methods: ['POST'])]
    public function decide(int $id, string $decision): Response
    {
        if ($this->host->decide($id, 'accepter' === $decision)) {
            $this->addFlash('success', 'accepter' === $decision ? 'La réservation est acceptée.' : 'La demande est refusée.');
        }

        return $this->redirectToRoute('app_host_reservations');
    }

    #[Route('/calendrier', name: 'calendar', methods: ['GET', 'POST'])]
    public function calendar(Request $request): Response
    {
        $listings = $this->host->getListings();
        $listing = $listings[(int) $request->query->getString('logement')] ?? reset($listings);
        $current = new \DateTimeImmutable('first day of this month midnight');
        $month = self::parse('!Y-m', $request->query->getString('mois')) ?? $current;
        // Du mois en cours à un an plus tard.
        $month = max($current, min($month, $current->modify('+12 months')));

        if ($request->isMethod('POST')) {
            if ($date = self::parse('!Y-m-d', $request->request->getString('date'))) {
                $this->host->toggleNight($listing['id'], $date);
            }

            return $this->redirectToRoute('app_host_calendar', ['logement' => $listing['id'], 'mois' => $month->format('Y-m')]);
        }

        return $this->render('host/calendar.html.twig', [
            'listings' => $listings,
            'listing' => $listing,
            'month' => $month,
            'previous' => $month > $current ? $month->modify('-1 month') : null,
            'next' => $month < $current->modify('+12 months') ? $month->modify('+1 month') : null,
            'days' => $this->host->getCalendar($listing['id'], $month),
        ]);
    }

    #[Route('/annonces', name: 'listings', methods: ['GET'])]
    public function listings(): Response
    {
        return $this->render('host/listings.html.twig', ['listings' => $this->host->getListings()]);
    }

    #[Route('/annonces/nouvelle', name: 'listing_new', methods: ['GET', 'POST'])]
    #[Route('/annonces/{id<\d+>}', name: 'listing_edit', methods: ['GET', 'POST'])]
    public function listingForm(Request $request, ?int $id = null): Response
    {
        $listing = ['title' => '', 'city' => '', 'country' => '', 'price' => '', 'guests' => 2, 'bedrooms' => 1, 'beds' => 1, 'baths' => 1, 'photo' => HostSpace::PHOTOS[0], 'description' => ''];
        if (null !== $id) {
            $listing = $this->host->getListings()[$id] ?? throw $this->createNotFoundException('Annonce introuvable.');
        }

        $errors = [];
        if ($request->isMethod('POST')) {
            [$data, $errors] = self::readListing($request);
            if (!$errors) {
                $this->host->saveListing($id, $data);
                $this->addFlash('success', $id ? 'L’annonce est à jour.' : 'L’annonce est créée.');

                return $this->redirectToRoute('app_host_listings');
            }
            $listing = [...$listing, ...$data];
        }

        return $this->render('host/listing_form.html.twig', [
            'id' => $id,
            'listing' => $listing,
            'errors' => $errors,
            'photos' => HostSpace::PHOTOS,
        ], new Response(status: $errors ? 422 : 200));
    }

    #[Route('/annonces/{id<\d+>}/publication', name: 'listing_toggle', methods: ['POST'])]
    public function toggleListing(int $id): Response
    {
        if (!isset($this->host->getListings()[$id])) {
            throw $this->createNotFoundException('Annonce introuvable.');
        }
        $this->host->togglePublished($id);

        return $this->redirectToRoute('app_host_listings');
    }

    #[Route('/messages', name: 'messages', methods: ['GET'])]
    public function messages(): Response
    {
        return $this->render('host/messages.html.twig', ['reservations' => $this->host->getReservations()]);
    }

    #[Route('/revenus', name: 'earnings', methods: ['GET'])]
    public function earnings(): Response
    {
        return $this->render('host/earnings.html.twig', [
            'earnings' => $this->host->getEarnings(),
            'reservations' => $this->host->getReservations(),
        ]);
    }

    /** @return array{array<string, mixed>, array<string, string|TranslatableMessage>} données et erreurs par champ */
    private static function readListing(Request $request): array
    {
        $data = $errors = [];
        foreach (['title' => 80, 'city' => 60, 'country' => 60, 'description' => 1000] as $field => $max) {
            $data[$field] = mb_substr(trim($request->request->getString($field)), 0, $max);
            if ('' === $data[$field] && 'description' !== $field) {
                $errors[$field] = 'Ce champ est obligatoire.';
            }
        }
        foreach (['price' => [10, 10000], 'guests' => [1, 16], 'bedrooms' => [0, 20], 'beds' => [1, 30], 'baths' => [1, 20]] as $field => [$min, $max]) {
            $value = filter_var($request->request->getString($field), \FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
            $data[$field] = false === $value ? $request->request->getString($field) : $value;
            if (false === $value) {
                $errors[$field] = new TranslatableMessage('Indiquez un nombre entre {min} et {max}.', ['min' => $min, 'max' => $max]);
            }
        }
        $photo = $request->request->getString('photo');
        $data['photo'] = \in_array($photo, HostSpace::PHOTOS, true) ? $photo : HostSpace::PHOTOS[0];

        return [$data, $errors];
    }

    private static function parse(string $format, string $value): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat($format, $value);

        return $date && $date->format(ltrim($format, '!')) === $value ? $date : null;
    }
}