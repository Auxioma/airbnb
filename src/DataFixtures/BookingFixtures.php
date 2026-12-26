<?php

namespace App\DataFixtures;

use App\Entity\Account\OrganizationMember;
use App\Entity\Account\User;
use App\Entity\Audit\AuditLog;
use App\Entity\Billing\PaymentProvider;
use App\Entity\Billing\PaymentTransaction;
use App\Entity\Billing\ProviderWebhookEvent;
use App\Entity\Billing\Refund;
use App\Entity\Booking\AvailabilityBlock;
use App\Entity\Booking\AvailabilityCalendar;
use App\Entity\Booking\Booking;
use App\Entity\Booking\BookingStatusHistory;
use App\Entity\Booking\BookingTermsSnapshot;
use App\Entity\Catalog\Listing;
use App\Entity\Social\Conversation;
use App\Entity\Social\ConversationParticipant;
use App\Entity\Social\Message;
use App\Entity\Social\Review;
use App\Entity\Social\ReviewTranslation;
use App\Enum\BlockType;
use App\Enum\BookingMode;
use App\Enum\BookingStatus as Status;
use App\Enum\MessageType;
use App\Enum\OrganizationRole;
use App\Enum\PaymentPurpose;
use App\Enum\PaymentStatus;
use App\Enum\RefundStatus;
use App\Enum\ReviewStatus;
use App\Enum\TranslationStatus;
use App\Enum\UserStatus;
use App\Enum\WebhookStatus;
use App\Service\StayQuote;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

/**
 * Réservations fictives dans tous les états, avec paiements, messages et avis.
 * Les dates sont relatives au jour du chargement.
 */
final class BookingFixtures extends Fixture implements DependentFixtureInterface
{
    private const SEED = 3;

    private const CAMILLE = 'visiteur01@visiteur.visiteur';
    private const LUKAS = 'visiteur02@visiteur.visiteur';
    private const SOFIA = 'visiteur03@visiteur.visiteur';
    private const OWEN = 'visiteur04@visiteur.visiteur';

    /** Annonce, voyageur, arrivée en jours à partir d'aujourd'hui, nuits, voyageurs, état. */
    private const BOOKINGS = [
        ['DEMO-01-1', self::CAMILLE, -320, 3, 2, Status::Completed],
        ['DEMO-03-1', self::OWEN, -250, 5, 4, Status::Completed],
        ['DEMO-04-1', self::LUKAS, -190, 7, 6, Status::Completed],
        ['DEMO-01-1', self::SOFIA, -140, 2, 2, Status::Completed],
        ['DEMO-08-2', self::CAMILLE, -95, 4, 3, Status::Completed],
        ['DEMO-06-1', self::LUKAS, -60, 3, 2, Status::Completed],
        ['DEMO-07-1', self::SOFIA, -35, 2, 2, Status::Completed],
        ['DEMO-08-1', self::OWEN, -20, 3, 2, Status::Disputed],
        ['DEMO-06-2', self::OWEN, -1, 4, 2, Status::Confirmed],
        ['DEMO-01-2', self::LUKAS, 0, 3, 4, Status::Confirmed],
        ['DEMO-01-1', self::OWEN, 18, 4, 2, Status::Confirmed],
        ['DEMO-04-1', self::CAMILLE, 45, 7, 8, Status::Confirmed],
        ['DEMO-03-2', self::SOFIA, 25, 3, 2, Status::Accepted],
        ['DEMO-02-2', self::CAMILLE, 30, 3, 2, Status::AwaitingOwner],
        // Deux demandes aux mêmes dates : le propriétaire ne peut en accepter qu'une.
        ['DEMO-02-2', self::LUKAS, 31, 2, 3, Status::AwaitingOwner],
        ['DEMO-07-1', self::LUKAS, 40, 2, 2, Status::Draft],
        ['DEMO-08-2', self::OWEN, 50, 3, 4, Status::Pending],
        ['DEMO-08-1', self::SOFIA, 35, 2, 1, Status::Rejected],
        ['DEMO-06-1', self::CAMILLE, 28, 2, 2, Status::Expired],
        ['DEMO-03-1', self::LUKAS, 60, 4, 5, Status::CancelledByGuest],
        ['DEMO-04-2', self::SOFIA, 55, 5, 4, Status::CancelledByOwner],
    ];

    private const WITHOUT_REVIEW = 900;

    /** Un avis par séjour terminé, dans le même ordre : note, texte français, texte anglais, état. */
    private const REVIEWS = [
        [5, 'Chambre calme et très propre. La vue sur la baie est telle que sur les photos.', 'Quiet and very clean room. The bay view matches the pictures.', ReviewStatus::Published],
        [4, 'Gîte bien équipé. Le poêle chauffe toute la maison, mais le chemin d’accès est étroit.', 'Well-equipped cottage. The stove heats the whole house, but the access road is narrow.', ReviewStatus::Published],
        [5, 'La piscine et la terrasse sont parfaites pour un groupe. L’accueil est attentif.', 'The pool and the terrace are perfect for a group. Attentive welcome.', ReviewStatus::Published],
        [4, 'Bon séjour. Le petit-déjeuner est copieux.', 'Good stay. Breakfast is generous.', ReviewStatus::Published],
        [5, 'Appartement lumineux, à dix minutes à pied du centre.', 'Bright flat, ten minutes on foot from the centre.', ReviewStatus::Published],
        [3, 'Le logement est bien placé. La rue est bruyante le matin.', 'The place is well located. The street is noisy in the morning.', ReviewStatus::Pending],
        [1, 'Texte refusé par la modération.', 'Text rejected by moderation.', ReviewStatus::Rejected],
    ];

    private ObjectManager $em;
    private \DateTimeImmutable $now;
    private PaymentProvider $provider;
    private int $eventNumber = 0;

    public function __construct(private readonly StayQuote $quote)
    {
    }

    public function getDependencies(): array
    {
        return [EstablishmentFixtures::class, UserFixtures::class, BillingFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        $this->em = $manager;
        $this->now = new \DateTimeImmutable();
        $this->provider = $manager->getRepository(PaymentProvider::class)->findOneBy(['code' => BillingFixtures::PROVIDER]);
        if (!$this->exists(1)) {
            $this->loadScenarios();
        }
        if (!$this->exists(\count(self::BOOKINGS) + 1)) {
            $this->loadRandom();
        }
        // Numéro fixe : le voyageur peut écrire un avis sur ce séjour.
        if (!$this->exists(self::WITHOUT_REVIEW)) {
            $booking = $this->createBooking(self::WITHOUT_REVIEW, $this->findListing(self::randomListings()[0]), $this->findUser(self::CAMILLE), -10, 3, 1, Status::Completed);
            $this->addPayments($booking, self::WITHOUT_REVIEW);
            $this->em->flush();
        }
    }

    private function exists(int $number): bool
    {
        return null !== $this->em->getRepository(Booking::class)->findOneBy(['publicReference' => self::reference($number)]);
    }

    /** Un séjour au hasard par voyageur actif, dans un établissement tiré au hasard. */
    private function loadRandom(): void
    {
        // Chaque flush() compare tous les objets en mémoire : on repart d'une mémoire vide.
        $this->em->flush();
        $this->em->clear();
        $this->provider = $this->em->getRepository(PaymentProvider::class)->findOneBy(['code' => BillingFixtures::PROVIDER]);
        $random = new RandomData(self::SEED);
        $references = self::randomListings();
        $number = \count(self::BOOKINGS);
        for ($i = UserFixtures::FIRST_RANDOM; $i <= UserFixtures::COUNT; ++$i) {
            $guest = $this->findUser(UserFixtures::email($i));
            if (UserStatus::Active !== $guest->status) {
                continue;
            }
            $listing = $this->findListing($random->pick($references));
            [$status, $offset, $nights] = $random->stay($listing->minimumStayNights);
            $booking = $this->createBooking(++$number, $listing, $guest, $offset, $nights, $random->number(1, $listing->property->maxGuests), $status);
            $this->addPayments($booking, $number);
            if (Status::Completed === $status) {
                $this->addReview($booking, $random->review());
            }
            if (\in_array($status, [Status::Confirmed, Status::AwaitingOwner], true)) {
                $this->addConversation($booking);
            }
            $this->addAuditLog($guest->email, 'booking.created', $booking);
            $this->em->flush();
        }
    }

    /** @return list<string> Les tests utilisent les annonces des douze premiers établissements. */
    private static function randomListings(): array
    {
        return array_values(array_filter(EstablishmentFixtures::publishedReferences(), static fn (string $reference): bool => $reference > 'DEMO-12-9'));
    }

    private function loadScenarios(): void
    {

        $completed = 0;
        foreach (self::BOOKINGS as $i => [$reference, $guest, $offset, $nights, $guests, $status]) {
            $booking = $this->createBooking($i + 1, $this->findListing($reference), $this->findUser($guest), $offset, $nights, $guests, $status);
            $this->addPayments($booking, $i + 1);
            if (Status::Completed === $status) {
                $this->addReview($booking, self::REVIEWS[$completed++]);
            }
            if (\in_array($status, [Status::Confirmed, Status::AwaitingOwner, Status::Disputed], true)) {
                $this->addConversation($booking);
            }
            $this->addAuditLog($guest, 'booking.created', $booking);
            // StayQuote cherche les séjours déjà enregistrés.
            $this->em->flush();
        }
        $this->addQuestionBeforeBooking();
        $this->addOwnerBlock();
        $this->em->flush();
    }

    private function createBooking(int $number, Listing $listing, User $guest, int $offset, int $nights, int $guests, Status $status): Booking
    {
        $checkin = new \DateTimeImmutable(\sprintf('today %+d days', $offset));
        // Une réservation faite à la main dans la base peut occuper ces dates.
        for ($try = 0; $try < 20; ++$try) {
            $quote = $this->quote->quote($listing, $checkin, $checkin->modify(\sprintf('+%d days', $nights)), $guests);
            if ('unavailable' !== $quote['error']) {
                break;
            }
            $checkin = $checkin->modify($offset < 0 ? '-7 days' : '+7 days');
        }
        if ($quote['error']) {
            throw new \RuntimeException(\sprintf('%s : séjour impossible (%s).', $listing->publicReference, $quote['error']));
        }

        $booking = new Booking();
        $booking->publicReference = self::reference($number);
        $booking->listing = $listing;
        $booking->ownerProfile = $listing->ownerProfile;
        $booking->guestUser = $guest;
        $booking->status = $status;
        $booking->bookingMode = $listing->bookingMode;
        $booking->checkinDate = $checkin;
        $booking->checkoutDate = $checkin->modify(\sprintf('+%d days', $nights));
        $booking->guestCount = $guests;
        $booking->listingTimezone = $listing->property->address->timezoneName;
        $booking->currency = $listing->currency;
        $booking->subtotalMinor = $quote['subtotal_minor'];
        $booking->feesTotalMinor = $quote['total_minor'] - $quote['subtotal_minor'];
        $booking->totalMinor = $quote['total_minor'];
        $isOpen = \in_array($status, [Status::Draft, Status::Pending, Status::AwaitingOwner, Status::Accepted], true);
        $booking->requestedAt = $isOpen ? $this->now->modify('-4 hours') : min($checkin->modify('-30 days'), $this->now->modify('-3 days'));
        $this->em->persist($booking);

        $path = self::path($booking);
        if (BookingMode::Request === $booking->bookingMode && Status::Draft !== $status) {
            $booking->ownerResponseDueAt = $booking->requestedAt->modify('+24 hours');
        }
        if (\in_array(Status::Accepted, $path, true)) {
            $booking->acceptedAt = $booking->requestedAt->modify('+2 hours');
            $booking->paymentDueAt = $booking->acceptedAt->modify('+24 hours');
        }
        if (\in_array(Status::Confirmed, $path, true)) {
            $booking->confirmedAt = $booking->acceptedAt->modify('+3 hours');
        }
        if (\in_array($status, [Status::CancelledByGuest, Status::CancelledByOwner], true)) {
            $booking->cancelledAt = $booking->requestedAt->modify('+2 days');
        }
        if (Status::Completed === $status) {
            $booking->completedAt = $booking->checkoutDate->modify('+1 day');
        }

        $previous = null;
        foreach ([Status::Draft, ...$path] as $step) {
            $history = new BookingStatusHistory();
            $history->booking = $booking;
            $history->fromStatus = $previous;
            $history->toStatus = $previous = $step;
            $history->changedBy = \in_array($step, [Status::Draft, Status::AwaitingOwner, Status::CancelledByGuest], true) ? $guest : null;
            $this->em->persist($history);
        }
        foreach (StayQuote::toPriceLines($quote) as $i => $line) {
            $line->booking = $booking;
            $line->currency = $booking->currency;
            $line->sortOrder = $i;
            $this->em->persist($line);
        }
        if (Status::Draft !== $status) {
            $terms = new BookingTermsSnapshot();
            $terms->booking = $booking;
            $terms->locale = 'fr';
            $terms->rulesVersion = 'demo-1';
            $terms->content = 'Conditions de démonstration. Après le paiement, seul l’hôte peut annuler et rembourser.';
            $terms->contentHash = hash('sha256', $terms->content);
            $terms->acceptedAt = $booking->requestedAt;
            $this->em->persist($terms);
        }

        return $booking;
    }

    /** @return list<Status> états parcourus après le brouillon */
    private static function path(Booking $booking): array
    {
        $start = BookingMode::Request === $booking->bookingMode ? [Status::AwaitingOwner, Status::Accepted] : [Status::Accepted];

        return match ($booking->status) {
            Status::Draft => [],
            Status::Pending, Status::AwaitingOwner => [$booking->status],
            Status::Rejected => [Status::AwaitingOwner, Status::Rejected],
            Status::Accepted => $start,
            Status::Confirmed => [...$start, Status::Confirmed],
            Status::Expired, Status::CancelledByGuest => [...$start, $booking->status],
            default => [...$start, Status::Confirmed, $booking->status],
        };
    }

    private function addPayments(Booking $booking, int $number): void
    {
        $payments = match ($booking->status) {
            Status::Confirmed, Status::Completed, Status::Disputed, Status::CancelledByOwner => [PaymentStatus::Succeeded],
            Status::Expired => [PaymentStatus::Failed, PaymentStatus::Cancelled],
            // Pas de paiement en attente : le site interrogerait Stripe, qui ne le connaît pas.
            default => [],
        };
        foreach ($payments as $i => $status) {
            $payment = new PaymentTransaction();
            $payment->publicReference = \sprintf('P-DE%04d%d', $number, $i);
            $payment->payerUser = $booking->guestUser;
            $payment->purpose = PaymentPurpose::Booking;
            $payment->booking = $booking;
            $payment->currency = $booking->currency;
            $payment->amountMinor = $booking->totalMinor;
            $payment->status = $status;
            $payment->provider = $this->provider;
            $payment->providerTransactionId = \sprintf('demo_checkout_%d_%d', $number, $i);
            $payment->idempotencyKey = \sprintf('demo-checkout-%d-%d', $number, $i);
            $this->em->persist($payment);
            $this->addWebhookEvent($payment, $booking->confirmedAt ?? $booking->requestedAt);

            if (Status::CancelledByOwner === $booking->status) {
                $refund = new Refund();
                $refund->paymentTransaction = $payment;
                $refund->amountMinor = $payment->amountMinor;
                $refund->reason = 'Annulation par le propriétaire';
                $refund->status = RefundStatus::Succeeded;
                $refund->providerRefundId = 'demo_refund_'.$number;
                $refund->idempotencyKey = 'demo-refund-'.$number;
                $this->em->persist($refund);
            }
        }
    }

    private function addWebhookEvent(PaymentTransaction $payment, \DateTimeImmutable $receivedAt): void
    {
        $id = \sprintf('demo_event_%d', ++$this->eventNumber);
        // Les événements n'ont pas de lien avec les réservations : ils restent si elles sont supprimées.
        if ($this->em->getRepository(ProviderWebhookEvent::class)->findOneBy(['provider' => $this->provider, 'providerEventId' => $id])) {
            return;
        }
        $event = new ProviderWebhookEvent();
        $event->provider = $this->provider;
        $event->providerEventId = $id;
        $event->eventType = PaymentStatus::Succeeded === $payment->status ? 'checkout.session.completed' : 'checkout.session.expired';
        $event->payload = ['object' => $payment->providerTransactionId];
        $event->status = PaymentStatus::Failed === $payment->status ? WebhookStatus::Ignored : WebhookStatus::Processed;
        $event->attemptCount = 1;
        $event->receivedAt = $event->processedAt = $receivedAt;
        $this->em->persist($event);
    }

    /** @param array{int, string, string, ReviewStatus} $data */
    private function addReview(Booking $booking, array $data): void
    {
        $review = new Review();
        $review->booking = $booking;
        $review->listing = $booking->listing;
        $review->authorUser = $booking->guestUser;
        [$review->rating, $review->body, $english, $review->status] = $data;
        $review->sourceLocale = 'fr';
        $review->rejectionReason = ReviewStatus::Rejected === $review->status ? 'Le texte ne parle pas du séjour.' : null;
        $review->publishedAt = ReviewStatus::Published === $review->status ? $booking->checkoutDate->modify('+3 days') : null;
        $this->em->persist($review);

        $translation = new ReviewTranslation();
        $translation->review = $review;
        $translation->locale = 'en';
        $translation->body = $english;
        $translation->translationStatus = TranslationStatus::Reviewed;
        $this->em->persist($translation);
    }

    private function addConversation(Booking $booking): void
    {
        $owner = $this->findOwnerUser($booking->listing);
        $messages = [
            [$booking->guestUser, 'Bonjour, nous arriverons en fin d’après-midi. Est-ce possible ?'],
            [$owner, 'Bonjour, oui, l’arrivée se fait à partir de 16 h. À bientôt.'],
        ];
        if ($booking->confirmedAt) {
            $messages[] = [null, 'La réservation est confirmée.'];
        }
        $this->createConversation($booking->listing, $booking, [$booking->guestUser, $owner], $messages, $booking->requestedAt);
    }

    private function addQuestionBeforeBooking(): void
    {
        $listing = $this->findListing('DEMO-09-1');
        $guest = $this->findUser(self::SOFIA);
        $owner = $this->findOwnerUser($listing);
        $this->createConversation($listing, null, [$guest, $owner], [
            [$guest, 'Bonjour, la chambre est-elle accessible sans escalier ?'],
            [$owner, 'Bonjour, il y a trois marches à l’entrée.'],
        ], $this->now->modify('-2 days'));
    }

    /**
     * @param list<User>                 $users
     * @param list<array{?User, string}> $messages un message sans auteur vient du système
     */
    private function createConversation(Listing $listing, ?Booking $booking, array $users, array $messages, \DateTimeImmutable $startedAt): void
    {
        $conversation = new Conversation();
        $conversation->listing = $listing;
        $conversation->booking = $booking;
        // Le voyageur est le premier participant.
        $conversation->guestUser = $users[0];
        $this->em->persist($conversation);
        $readAt = $startedAt->modify('+1 hour');
        $read = null;
        foreach ($messages as $i => [$sender, $body]) {
            $message = new Message();
            $message->conversation = $conversation;
            $message->senderUser = $sender;
            $message->body = $body;
            $message->messageType = $sender ? MessageType::Text : MessageType::System;
            $message->sentAt = $startedAt->modify(\sprintf('+%d minutes', $i * 25));
            $this->em->persist($message);
            if ($message->sentAt <= $readAt) {
                $read = $message;
            }
        }
        foreach ($users as $user) {
            $participant = new ConversationParticipant();
            $participant->conversation = $conversation;
            $participant->user = $user;
            $participant->lastReadAt = $readAt;
            $participant->lastReadMessage = $read;
            $this->em->persist($participant);
        }
    }

    private function addOwnerBlock(): void
    {
        $listing = $this->findListing('DEMO-08-2');
        $block = new AvailabilityBlock();
        $block->calendar = $this->em->getRepository(AvailabilityCalendar::class)->findOneBy(['listing' => $listing]);
        $block->startDate = new \DateTimeImmutable('today +10 days');
        $block->endDate = $block->startDate->modify('+3 days');
        $block->blockType = BlockType::OwnerBlock;
        $block->reason = 'Usage personnel';
        $block->createdBy = $this->findOwnerUser($listing);
        $this->em->persist($block);
    }

    private function addAuditLog(string $actor, string $action, Booking $booking): void
    {
        $log = new AuditLog();
        $log->actor = $this->findUser($actor);
        $log->action = $action;
        $log->entityType = 'booking';
        $log->entityId = $booking->id;
        $log->outcome = 'success';
        $log->metadata = ['reference' => $booking->publicReference];
        $this->em->persist($log);
    }

    private function findListing(string $reference): Listing
    {
        return $this->em->getRepository(Listing::class)->findOneBy(['publicReference' => $reference]);
    }

    private function findUser(string $email): User
    {
        return $this->em->getRepository(User::class)->findOneBy(['emailNormalized' => $email]);
    }

    private function findOwnerUser(Listing $listing): User
    {
        return $this->em->getRepository(OrganizationMember::class)->findOneBy(['organization' => $listing->ownerProfile->organization, 'role' => OrganizationRole::Admin])->user;
    }

    /** Même forme que les références créées par BookingManager. */
    private static function reference(int $number): string
    {
        return \sprintf('TM-DE%04d', $number);
    }
}
