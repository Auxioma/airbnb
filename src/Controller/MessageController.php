<?php

namespace App\Controller;

use App\Entity\Account\User;
use App\Entity\Booking\Booking;
use App\Entity\Catalog\Listing;
use App\Enum\ListingStatus;
use App\Service\Conversations;
use App\Service\HostBookings;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

/** Messagerie, côté voyageur (/messages) et côté hôte (/hote/messages). */
#[IsGranted('ROLE_USER')]
#[IsCsrfTokenValid('message', tokenKey: '_csrf_token', methods: ['POST'])]
final class MessageController extends AbstractController
{
    public function __construct(
        private readonly Conversations $conversations,
        private readonly HostBookings $hosts,
        #[Target('message.limiter')]
        private readonly RateLimiterFactoryInterface $limiter,
    ) {
    }

    #[Route('/messages', name: 'app_messages', defaults: ['host' => false], methods: ['GET'])]
    #[Route('/hote/messages', name: 'app_host_messages', defaults: ['host' => true], methods: ['GET'])]
    public function list(bool $host, #[CurrentUser] User $user): Response
    {
        return $this->show($host, $user, null);
    }

    #[Route('/messages/{id}', name: 'app_message_thread', requirements: ['id' => Requirement::UUID], defaults: ['host' => false], methods: ['GET', 'POST'])]
    #[Route('/hote/messages/{id}', name: 'app_host_message_thread', requirements: ['id' => Requirement::UUID], defaults: ['host' => true], methods: ['GET', 'POST'])]
    public function thread(Request $request, Uuid $id, bool $host, #[CurrentUser] User $user): Response
    {
        $conversation = $this->conversations->find($user, $id, $host) ?? throw $this->createNotFoundException('Conversation introuvable.');
        if ($request->isMethod('POST')) {
            return $this->post($request, $conversation->listing, $conversation->guestUser, $user, $host);
        }
        $messages = $this->conversations->getMessages($conversation);
        $this->conversations->markRead($conversation, $user);

        return $this->show($host, $user, ['id' => (string) $id, 'messages' => $messages, 'guest' => $conversation->guestUser, ...$this->conversations->describe($conversation->listing, $conversation->guestUser, $host)]);
    }

    #[Route('/messages/logement/{listing}', name: 'app_message_new', methods: ['GET', 'POST'])]
    public function contactHost(Request $request, #[MapEntity(mapping: ['listing' => 'publicReference'])] Listing $listing, #[CurrentUser] User $user): Response
    {
        if (\in_array($listing->ownerProfile, $this->hosts->findOwners($user), true)) {
            return $this->redirectToRoute('app_host_messages');
        }
        // Une annonce masquée reste joignable si un échange ou une réservation existe.
        if (ListingStatus::Published !== $listing->status && !$this->conversations->findBetween($listing, $user) && !$this->hosts->hasBooked($user, $listing)) {
            throw $this->createNotFoundException('Annonce introuvable.');
        }

        return $this->start($request, $listing, $user, $user, false);
    }

    #[Route('/hote/messages/reservation/{booking<TM-[0-9A-F]+>}', name: 'app_host_message_new', methods: ['GET', 'POST'])]
    public function contactGuest(Request $request, string $booking, #[CurrentUser] User $user): Response
    {
        $booking = $this->hosts->findBooking($user, $booking) ?? throw $this->createNotFoundException('Réservation introuvable.');

        return $this->start($request, $booking->listing, $booking->guestUser, $user, true, $booking);
    }

    private function start(Request $request, Listing $listing, User $guest, User $user, bool $host, ?Booking $booking = null): Response
    {
        if ($request->isMethod('POST')) {
            return $this->post($request, $listing, $guest, $user, $host, $booking);
        }
        if ($conversation = $this->conversations->findBetween($listing, $guest)) {
            return $this->redirectToRoute($host ? 'app_host_message_thread' : 'app_message_thread', ['id' => $conversation->id]);
        }

        return $this->show($host, $user, ['id' => null, 'messages' => [], 'guest' => $guest, ...$this->conversations->describe($listing, $guest, $host)]);
    }

    private function post(Request $request, Listing $listing, User $guest, User $user, bool $host, ?Booking $booking = null): Response
    {
        $body = mb_substr(trim($request->request->getString('body')), 0, Conversations::MAX_LENGTH);
        if ('' === $body) {
            return $this->redirect($request->getUri(), 303);
        }
        $limit = $this->limiter->create($user->getUserIdentifier())->consume();
        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException($limit->getRetryAfter()->getTimestamp() - time());
        }
        $conversation = $this->conversations->post($listing, $guest, $user, $body, $booking);

        return $this->redirectToRoute($host ? 'app_host_message_thread' : 'app_message_thread', ['id' => $conversation->id], 303);
    }

    /** @param array<string, mixed>|null $current conversation ouverte */
    private function show(bool $host, User $user, ?array $current): Response
    {
        return $this->render($host ? 'host/messages.html.twig' : 'account/messages.html.twig', [
            'threads' => $this->conversations->findAll($user, $host),
            'current' => $current,
            'thread_route' => $host ? 'app_host_message_thread' : 'app_message_thread',
            'list_route' => $host ? 'app_host_messages' : 'app_messages',
        ]);
    }
}
