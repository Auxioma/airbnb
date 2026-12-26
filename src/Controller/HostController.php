<?php

namespace App\Controller;

use App\Entity\Account\OwnerProfile;
use App\Entity\Account\User;
use App\Entity\Catalog\Listing;
use App\Entity\Catalog\ListingMedia;
use App\Entity\Compliance\ModerationReport;
use App\Enum\BookingMode;
use App\Enum\ListingStatus;
use App\Enum\OrganizationRole;
use App\Payment\PaymentException;
use App\Service\BookingException;
use App\Service\BookingManager;
use App\Service\DeclarationModeration;
use App\Service\HostBookings;
use App\Service\HostEstablishments;
use App\Service\HostListings;
use App\Service\ListingModeration;
use App\Service\ListingPhotos;
use App\Service\OwnerDeclarations;
use App\Service\PaymentAccounts;
use App\Service\RegistrationNumbers;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;

/** Espace professionnel des hôtes. */
#[Route('/hote', name: 'app_host_')]
#[IsGranted('ROLE_USER')]
final class HostController extends AbstractController
{
    private const PAYMENT_ERROR = 'Le service de paiement ne répond pas. Réessayez dans quelques minutes.';

    private const REVIEW = 'Votre annonce est envoyée. Un modérateur va la vérifier.';
    private const IMPOSSIBLE = 'Cette action n’est plus possible.';

    private const NEW_LISTING = ['title' => '', 'description' => '', 'type' => '', 'street' => '', 'postal' => '', 'city' => '', 'country' => 'FR', 'guests' => 2, 'bedrooms' => 1, 'beds' => 1, 'baths' => 1, 'amenities' => [], 'price' => '', 'week_price' => null, 'cleaning' => null, 'mode' => 'request', 'minimum' => 1, 'maximum' => 30, 'checkin_time' => '16:00', 'checkout_time' => '10:00', 'registration' => ''];

    public function __construct(
        private readonly HostListings $listings,
        private readonly HostEstablishments $establishments,
        private readonly HostBookings $bookings,
        private readonly BookingManager $manager,
        private readonly PaymentAccounts $accounts,
        private readonly OwnerDeclarations $declarations,
        private readonly RegistrationNumbers $registrations,
        private readonly DeclarationModeration $moderation,
        private readonly LoggerInterface $logger,
        private readonly Security $security,
        #[Target('listing.limiter')]
        private readonly RateLimiterFactoryInterface $limiter,
    ) {
    }

    #[Route('', name: 'dashboard', methods: ['GET'])]
    public function dashboard(#[CurrentUser] User $user): Response
    {
        $reservations = $this->bookings->getReservations($user);

        return $this->render('host/dashboard.html.twig', [
            'reservations' => $reservations,
            'earnings' => $this->bookings->getEarnings($reservations),
            'missing_account' => array_any($this->bookings->findOwners($user, [OrganizationRole::Admin]), fn (OwnerProfile $o): bool => !$this->accounts->find($o)?->canReceivePayments),
        ]);
    }

    #[Route('/reservations', name: 'reservations', methods: ['GET'])]
    public function reservations(#[CurrentUser] User $user): Response
    {
        return $this->render('host/reservations.html.twig', ['reservations' => $this->bookings->getReservations($user)]);
    }

    #[Route('/reservations/{id<TM-[0-9A-F]+>}/{decision<accepter|refuser|annuler>}', name: 'decide', methods: ['POST'])]
    #[IsCsrfTokenValid('host', tokenKey: '_csrf_token')]
    public function decide(string $id, string $decision, #[CurrentUser] User $user): Response
    {
        $booking = $this->bookings->findBooking($user, $id) ?? throw $this->createNotFoundException('Réservation introuvable.');
        try {
            match ($decision) {
                'accepter' => $this->manager->accept($booking, $user),
                'refuser' => $this->manager->reject($booking, $user),
                'annuler' => $this->manager->cancelByOwner($booking, $user),
            };
            $this->addFlash('success', match ($decision) {
                'accepter' => 'La réservation est acceptée.',
                'refuser' => 'La demande est refusée.',
                'annuler' => 'Réservation annulée',
            });
        } catch (BookingException $e) {
            $this->addFlash('error', $e->getMessage());
        } catch (PaymentException $e) {
            $this->logger->error($e->getMessage());
            $this->addFlash('error', self::PAYMENT_ERROR);
        }

        return $this->redirectToRoute('app_host_reservations');
    }

    #[Route('/calendrier', name: 'calendar', methods: ['GET', 'POST'])]
    #[IsCsrfTokenValid('host', tokenKey: '_csrf_token', methods: ['POST'])]
    public function calendar(Request $request, #[CurrentUser] User $user): Response
    {
        $listings = $this->bookings->getListings($user);
        if (!$listing = $listings[$request->query->getString('logement')] ?? (reset($listings) ?: null)) {
            return $this->render('host/calendar.html.twig', ['listings' => []]);
        }
        $current = new \DateTimeImmutable('first day of this month midnight');
        $month = self::parse('!Y-m', $request->query->getString('mois')) ?? $current;
        // Du mois en cours à un an plus tard.
        $month = max($current, min($month, $current->modify('+12 months')));

        if ($request->isMethod('POST')) {
            if ($date = self::parse('!Y-m-d', $request->request->getString('date'))) {
                $this->bookings->toggleNight($user, $listing['entity'], $date);
            }

            return $this->redirectToRoute('app_host_calendar', ['logement' => $listing['id'], 'mois' => $month->format('Y-m')]);
        }

        return $this->render('host/calendar.html.twig', [
            'listings' => $listings,
            'listing' => $listing,
            'month' => $month,
            'previous' => $month > $current ? $month->modify('-1 month') : null,
            'next' => $month < $current->modify('+12 months') ? $month->modify('+1 month') : null,
            'days' => $this->bookings->getCalendar($user, $listing['entity'], $month),
        ]);
    }

    #[Route('/annonces', name: 'listings', methods: ['GET'])]
    public function listings(#[CurrentUser] User $user, ListingModeration $listingModeration): Response
    {
        return $this->render('host/listings.html.twig', ['listings' => $listings = $this->bookings->getListings($user), 'reasons' => $listingModeration->findReasons(array_column($listings, 'entity'))]);
    }

    #[Route('/annonces/nouvelle', name: 'listing_new', methods: ['GET', 'POST'])]
    #[Route('/annonces/{id<[A-Z0-9-]+>}', name: 'listing_edit', methods: ['GET', 'POST'])]
    #[IsCsrfTokenValid('host', tokenKey: '_csrf_token', methods: ['POST'])]
    public function listingForm(Request $request, #[CurrentUser] User $user, ?string $id = null): Response
    {
        $listing = null === $id ? null : $this->findListing($user, $id);
        $owners = $this->bookings->findOwners($user);
        $choices = $this->listings->getChoices();
        $selected = array_find($owners, static fn (OwnerProfile $o): bool => (string) $o->id === $request->query->getString('etablissement')) ?? (1 === \count($owners) ? $owners[0] : null);
        $data = $listing ? $this->listings->getData($listing) : ($selected ? $this->establishments->getListingDefaults($selected) : []) + self::NEW_LISTING;
        $errors = [];
        if ($request->isMethod('POST')) {
            $limit = $this->limiter->create($user->getUserIdentifier())->consume();
            if (!$limit->isAccepted()) {
                throw new TooManyRequestsHttpException($limit->getRetryAfter()->getTimestamp() - time());
            }
            [$data, $errors] = self::readListing($request, $choices);
            if (!$errors) {
                $owner = array_find($owners, static fn (OwnerProfile $o): bool => (string) $o->id === $request->request->getString('owner')) ?? $owners[0] ?? null;

                return $this->saveListing($request, $user, $owner, $listing, $data);
            }
        }

        return $this->render('host/listing_form.html.twig', [
            'id' => $id,
            'data' => $data,
            'errors' => $errors,
            'owners' => $listing ? [] : $owners,
            'selected' => $request->request->getString('owner') ?: (string) $selected?->id,
            'photos' => $listing ? $this->listings->getPhotos($listing) : [],
            'registration' => $listing ? $this->registrations->find($listing->property) : null,
            ...$choices,
        ], new Response(status: $errors ? 422 : 200));
    }

    #[Route('/annonces/{id<[A-Z0-9-]+>}/dupliquer', name: 'listing_duplicate', methods: ['POST'])]
    #[IsCsrfTokenValid('host', tokenKey: '_csrf_token')]
    public function duplicateListing(string $id, #[CurrentUser] User $user): Response
    {
        $source = $this->findListing($user, $id);
        $limit = $this->limiter->create($user->getUserIdentifier())->consume();
        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException($limit->getRetryAfter()->getTimestamp() - time());
        }
        $copy = $this->listings->duplicate($user, $source);
        $this->addFlash('success', 'L’annonce est dupliquée en brouillon. Modifiez-la, puis publiez-la.');

        return $this->redirectToRoute('app_host_listing_edit', ['id' => $copy->publicReference], 303);
    }

    #[Route('/annonces/{id<[A-Z0-9-]+>}/{action<publier|masquer>}', name: 'listing_toggle', methods: ['POST'])]
    #[IsCsrfTokenValid('host', tokenKey: '_csrf_token')]
    public function toggleListing(string $id, string $action, #[CurrentUser] User $user): Response
    {
        $listing = $this->findListing($user, $id);
        if (!$this->listings->setPublished($listing, 'publier' === $action)) {
            $this->addFlash('error', 'publier' === $action ? $this->explainRefusal($listing) : self::IMPOSSIBLE);
        } elseif (ListingStatus::PendingReview === $listing->status) {
            $this->addFlash('success', self::REVIEW);
        }

        return $this->redirectToRoute('app_host_listings', status: 303);
    }

    #[Route('/revenus', name: 'earnings', methods: ['GET'])]
    public function earnings(#[CurrentUser] User $user): Response
    {
        $reservations = $this->bookings->getReservations($user);

        return $this->render('host/earnings.html.twig', [
            'earnings' => $this->bookings->getEarnings($reservations),
            'reservations' => $reservations,
        ]);
    }

    /** Stripe renvoie le propriétaire sur cette page après son inscription. */
    #[Route('/paiements', name: 'payments', methods: ['GET'])]
    public function payments(#[CurrentUser] User $user): Response
    {
        $owners = [];
        foreach ($this->bookings->findOwners($user, [OrganizationRole::Admin]) as $owner) {
            $account = $this->accounts->find($owner);
            if ($account) {
                try {
                    $this->accounts->refresh($account);
                } catch (PaymentException $e) {
                    $this->logger->error($e->getMessage());
                }
            }
            $owners[] = ['profile' => $owner, 'account' => $account];
        }

        return $this->render('host/payments.html.twig', ['owners' => $owners]);
    }

    /** Réservé à l'administrateur de l'établissement : ce compte reçoit l'argent. */
    #[Route('/paiements/{owner}', name: 'payments_connect', methods: ['POST'])]
    #[IsCsrfTokenValid('host', tokenKey: '_csrf_token')]
    public function connectPayments(OwnerProfile $owner, #[CurrentUser] User $user): Response
    {
        if (!\in_array($owner, $this->bookings->findOwners($user, [OrganizationRole::Admin]), true)) {
            throw $this->createNotFoundException('Propriétaire introuvable.');
        }
        $url = $this->generateUrl('app_host_payments', referenceType: UrlGeneratorInterface::ABSOLUTE_URL);
        try {
            return $this->redirect($this->accounts->connect($owner, $url, $url), 303);
        } catch (PaymentException $e) {
            $this->logger->error($e->getMessage());
            $this->addFlash('error', self::PAYMENT_ERROR);

            return $this->redirectToRoute('app_host_payments', status: 303);
        }
    }

    #[Route('/etablissement', name: 'establishments', methods: ['GET'])]
    public function establishments(#[CurrentUser] User $user): Response
    {
        $owners = $this->bookings->findOwners($user, [OrganizationRole::Admin]);

        $reports = [];
        foreach ($this->moderation->findOpenReports($owners) as $report) {
            $reports[(string) $report->declaration->ownerProfile->id][] = $report;
        }

        $declarations = $this->declarations->findValid($owners);

        return $this->render('host/establishments.html.twig', [
            'owners' => $owners,
            'establishments' => $this->establishments->findAll($owners),
            'published' => $this->bookings->findPublishedOwners($owners),
            'declarations' => $declarations,
            'renewable' => array_keys(array_filter($declarations, $this->declarations->isRenewable(...))),
            'blocked' => $this->declarations->findBlockedUntil($owners),
            'reports' => $reports,
        ]);
    }

    /** Le propriétaire répond au signalement avant la décision du modérateur (section 6.4). */
    #[Route('/signalement/{report}/repondre', name: 'report_answer', methods: ['POST'])]
    #[IsCsrfTokenValid('host', tokenKey: '_csrf_token')]
    public function answerReport(ModerationReport $report, Request $request, #[CurrentUser] User $user): Response
    {
        if (!\in_array($report->declaration->ownerProfile, $this->bookings->findOwners($user, [OrganizationRole::Admin]), true)) {
            throw $this->createNotFoundException('Signalement introuvable.');
        }
        $response = trim($request->request->getString('response'));
        if ('' === $response || mb_strlen($response) > 2000) {
            $this->addFlash('error', 'Écrivez une réponse.');
        } else {
            $this->moderation->respond($report, $user, $response);
            $this->addFlash('success', 'Votre réponse est envoyée au modérateur.');
        }

        return $this->redirectToRoute('app_host_establishments', status: 303);
    }

    #[Route('/etablissement/{owner}/{action<declarer|retirer>}', name: 'declaration', methods: ['POST'])]
    #[IsCsrfTokenValid('host', tokenKey: '_csrf_token')]
    public function declaration(OwnerProfile $owner, string $action, Request $request, #[CurrentUser] User $user): Response
    {
        if (!\in_array($owner, $this->bookings->findOwners($user, [OrganizationRole::Admin]), true)) {
            throw $this->createNotFoundException('Propriétaire introuvable.');
        }
        if ('retirer' === $action) {
            $this->declarations->withdraw($owner, $user);
            $this->addFlash('success', 'Votre déclaration est retirée. Le badge n’est plus affiché.');
        } elseif (!$request->request->getBoolean('accept')) {
            // Règle IND-1 : la déclaration demande une case cochée par le propriétaire.
            $this->addFlash('error', 'Cochez la case pour confirmer la déclaration.');
        } elseif ($this->declarations->declare($owner, $user)) {
            $this->addFlash('success', 'Votre déclaration est enregistrée pour 12 mois.');
        } else {
            $this->addFlash('error', 'Votre déclaration a été rejetée il y a moins de 3 mois. Vous ne pouvez pas encore déclarer à nouveau.');
        }

        return $this->redirectToRoute('app_host_establishments', status: 303);
    }

    private function findListing(User $user, string $reference): Listing
    {
        return $this->bookings->getListings($user)[$reference]['entity'] ?? throw $this->createNotFoundException('Annonce introuvable.');
    }

    private function explainRefusal(Listing $listing): string|TranslatableMessage
    {
        return match (true) {
            !\in_array($listing->status, [ListingStatus::Draft, ListingStatus::Archived, ListingStatus::Rejected], true) => self::IMPOSSIBLE,
            !$this->listings->hasEnoughPhotos($listing) => self::missingPhotos(),
            default => 'Pour publier cette annonce, choisissez un abonnement ou libérez une place.',
        };
    }

    private static function missingPhotos(): TranslatableMessage
    {
        return new TranslatableMessage('Une annonce doit avoir au moins {count} photos.', ['count' => ListingPhotos::MIN_COUNT]);
    }

    private function saveListing(Request $request, User $user, ?OwnerProfile $owner, ?Listing $listing, array $data): Response
    {
        $isNew = !$listing;
        $listing = $this->listings->save($user, $owner, $listing, $data);
        if (!$this->isGranted(User::ROLE_HOST)) {
            // La session garde les anciens rôles : sans nouvelle connexion, Symfony la fermerait à la page suivante.
            $this->security->login($user, 'form_login', 'main');
        }
        $files = array_values(array_filter($request->files->all('photos'), static fn (mixed $f): bool => $f instanceof UploadedFile));
        $removed = $request->request->all('removed');
        $refused = $this->listings->savePhotos($user, $listing, $files, $removed, $request->request->getString('cover'));
        // L'annonce est déjà enregistrée : l'hôte ne perd pas son texte à cause d'une photo.
        foreach ($refused as $name) {
            $this->addFlash('error', new TranslatableMessage('Photo refusée : {name}.', ['name' => $name]));
        }
        if ($isNew && !$this->listings->setPublished($listing, true)) {
            $this->addFlash('error', $this->explainRefusal($listing));

            return $this->listings->hasEnoughPhotos($listing) ? $this->redirectToRoute('app_host_subscriptions', status: 303) : $this->redirectToRoute('app_host_listing_edit', ['id' => $listing->publicReference], 303);
        }
        $keptPhotos = array_intersect($removed, array_map(static fn (ListingMedia $m): string => (string) $m->id, $this->listings->getPhotos($listing)));
        if ($keptPhotos) {
            $this->addFlash('error', self::missingPhotos());
        }
        $this->addFlash('success', $isNew ? (ListingStatus::PendingReview === $listing->status ? self::REVIEW : 'L’annonce est créée.') : 'L’annonce est à jour.');

        return $refused || $keptPhotos ? $this->redirectToRoute('app_host_listing_edit', ['id' => $listing->publicReference], 303) : $this->redirectToRoute('app_host_listings', status: 303);
    }

    /**
     * @param array{types: array<string, string>, amenities: array<string, string>, countries: array<string, string>} $choices
     *
     * @return array{array<string, mixed>, array<string, string|TranslatableMessage>} données et erreurs par champ
     */
    private static function readListing(Request $request, array $choices): array
    {
        $post = $request->request;
        $data = $errors = [];
        foreach (['title' => 80, 'description' => 5000, 'street' => 200, 'postal' => 30, 'city' => 60] as $field => $max) {
            $data[$field] = mb_substr(trim($post->getString($field)), 0, $max);
            // Certains pays n'ont pas de code postal.
            if ('' === $data[$field] && 'postal' !== $field) {
                $errors[$field] = 'Ce champ est obligatoire.';
            }
        }
        foreach (['type' => $choices['types'], 'country' => $choices['countries'], 'mode' => array_column(BookingMode::cases(), null, 'value')] as $field => $values) {
            $data[$field] = $post->getString($field);
            if (!isset($values[$data[$field]])) {
                $errors[$field] = 'Ce champ est obligatoire.';
            }
        }
        $data['amenities'] = array_values(array_intersect(array_keys($choices['amenities']), $post->all('amenities')));
        foreach (['checkin_time', 'checkout_time'] as $field) {
            $data[$field] = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $post->getString($field)) ? $post->getString($field) : '';
        }

        $data['registration'] = RegistrationNumbers::normalize($post->getString('registration'));
        if ('' !== $data['registration'] && !preg_match(RegistrationNumbers::PATTERN, $data['registration'])) {
            $errors['registration'] = 'Indiquez un numéro de 5 à 40 caractères : lettres, chiffres, espaces et tirets.';
        }

        $number = static function (string $field, int $min, int $max, bool $required = true) use ($post, &$data, &$errors): void {
            $text = trim($post->getString($field));
            if ('' === $text && !$required) {
                $data[$field] = null;

                return;
            }
            $value = filter_var($text, \FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
            $data[$field] = false === $value ? $text : $value;
            if (false === $value) {
                $errors[$field] = new TranslatableMessage('Indiquez un nombre entre {min} et {max}.', ['min' => $min, 'max' => $max]);
            }
        };
        $number('price', 10, 10000);
        // Une semaine coûte moins que sept nuits, sinon le tarif n'est jamais appliqué.
        $number('week_price', 10, isset($errors['price']) ? 69999 : $data['price'] * 7 - 1, false);
        $number('cleaning', 0, 2000, false);
        $number('guests', 1, 16);
        $number('bedrooms', 0, 20);
        $number('beds', 1, 30);
        $number('baths', 1, 20);
        $number('minimum', 1, 365);
        $number('maximum', isset($errors['minimum']) ? 1 : $data['minimum'], 365);

        return [$data, $errors];
    }

    private static function parse(string $format, string $value): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat($format, $value);

        return $date && $date->format(ltrim($format, '!')) === $value ? $date : null;
    }
}