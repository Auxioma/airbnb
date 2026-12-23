<?php

namespace App\Service;

use App\Entity\Account\User;
use App\Entity\Booking\Booking;
use App\Entity\Catalog\Listing;
use App\Entity\Social\Conversation;
use App\Entity\Social\ConversationParticipant;
use App\Entity\Social\Message;
use App\Message\MessagePosted;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Échanges entre un voyageur et les personnes qui gèrent une annonce : une conversation par voyageur et par annonce. */
final class Conversations
{
    public const MAX_LENGTH = 2000;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly HostBookings $hosts,
        private readonly MessageBusInterface $bus,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /** @return list<array{id: string, name: string, subject: string, timezone: string, excerpt: string, date: \DateTimeImmutable, unread: bool}> la plus récente d'abord */
    public function findAll(User $user, bool $asHost): array
    {
        $query = $this->em->createQueryBuilder()->select('c', 'l', 'g', 'p')->from(Conversation::class, 'c')
            ->join('c.listing', 'l')->join('c.guestUser', 'g')->leftJoin('g.profile', 'p');
        $asHost
            ? $query->where('l.ownerProfile IN (:owners)')->setParameter('owners', $this->hosts->findOwners($user))
            : $query->where('c.guestUser = :user')->setParameter('user', $user);
        $views = [];
        foreach ($query->getQuery()->getResult() as $conversation) {
            $last = $this->em->getRepository(Message::class)->findOneBy(['conversation' => $conversation, 'deletedAt' => null], ['sentAt' => 'DESC', 'id' => 'DESC']);
            if ($last) {
                $views[] = [
                    'id' => (string) $conversation->id,
                    ...$this->describe($conversation->listing, $conversation->guestUser, $asHost),
                    'excerpt' => $last->senderUser ? $last->body : $this->translator->trans($last->body),
                    'date' => $last->sentAt,
                    'unread' => null !== $this->findFirstUnread($conversation, $user),
                ];
            }
        }
        usort($views, static fn (array $a, array $b): int => $b['date'] <=> $a['date']);

        return $views;
    }

    public function find(User $user, Uuid $id, bool $asHost): ?Conversation
    {
        $conversation = $this->em->find(Conversation::class, $id);
        if (!$conversation?->listing) {
            return null;
        }

        return ($asHost ? \in_array($conversation->listing->ownerProfile, $this->hosts->findOwners($user), true) : $conversation->guestUser === $user) ? $conversation : null;
    }

    public function findBetween(Listing $listing, User $guest): ?Conversation
    {
        return $this->em->getRepository(Conversation::class)->findOneBy(['listing' => $listing, 'guestUser' => $guest]);
    }

    /** @return array{name: string, subject: string, timezone: string} */
    public function describe(Listing $listing, User $guest, bool $asHost): array
    {
        return [
            'name' => $asHost ? $guest->profile->firstName ?? $this->translator->trans('Voyageur') : $listing->ownerProfile->publicName,
            'subject' => $listing->translate($this->translator->getLocale())->title ?? $listing->publicReference,
            'timezone' => $listing->property->address->timezoneName ?? 'UTC',
        ];
    }

    /** @return list<Message> */
    public function getMessages(Conversation $conversation): array
    {
        return $this->em->getRepository(Message::class)->findBy(['conversation' => $conversation, 'deletedAt' => null], ['sentAt' => 'ASC', 'id' => 'ASC']);
    }

    /** Crée la conversation si c'est le premier message. */
    public function post(Listing $listing, User $guest, User $sender, string $body, ?Booking $booking = null): Conversation
    {
        return $this->em->wrapInTransaction(function () use ($listing, $guest, $sender, $body, $booking): Conversation {
            // Deux premiers messages envoyés en même temps ne créent qu'une conversation.
            $this->em->lock($listing, LockMode::PESSIMISTIC_WRITE);
            if (!$conversation = $this->findBetween($listing, $guest)) {
                $conversation = new Conversation();
                $conversation->listing = $listing;
                $conversation->guestUser = $guest;
                $this->em->persist($conversation);
            }
            $conversation->booking = $booking ?? $conversation->booking;
            $message = new Message();
            $message->conversation = $conversation;
            $message->senderUser = $sender;
            $message->body = $body;
            $message->sentAt = $this->clock->now();
            $this->em->persist($message);
            $this->em->flush();
            $this->markRead($conversation, $sender);
            $this->bus->dispatch(new MessagePosted((string) $message->id));

            return $conversation;
        });
    }

    public function markRead(Conversation $conversation, User $user): void
    {
        // Deux pages ouvertes en même temps ne doivent pas créer deux participants.
        $this->em->getConnection()->executeStatement(
            'INSERT INTO conversation_participants (id, conversation_id, user_id, last_read_at, last_read_message_id, created_at) VALUES (gen_random_uuid(), :conversation, :user, :now, (SELECT id FROM messages WHERE conversation_id = :conversation ORDER BY id DESC LIMIT 1), :now) ON CONFLICT (conversation_id, user_id) DO UPDATE SET last_read_at = EXCLUDED.last_read_at, last_read_message_id = EXCLUDED.last_read_message_id',
            ['conversation' => $conversation->id, 'user' => $user->id, 'now' => $this->clock->now()],
            ['conversation' => 'uuid', 'user' => 'uuid', 'now' => Types::DATETIMETZ_IMMUTABLE],
        );
    }

    /** Premier message de l'autre côté (voyageur ou hôte) que cette personne n'a pas lu. */
    public function findFirstUnread(Conversation $conversation, User $user): ?Message
    {
        $isGuest = $conversation->guestUser === $user;

        return $this->em->createQuery('SELECT m FROM '.Message::class.' m WHERE m.conversation = :conversation AND m.deletedAt IS NULL AND m.senderUser '.($isGuest ? '<>' : '=').' :guest AND NOT EXISTS (SELECT p.id FROM '.ConversationParticipant::class.' p WHERE p.conversation = m.conversation AND p.user = :user AND IDENTITY(p.lastReadMessage) >= m.id) ORDER BY m.sentAt, m.id')
            ->setParameter('conversation', $conversation)->setParameter('guest', $conversation->guestUser)->setParameter('user', $user)
            ->setMaxResults(1)->getOneOrNullResult();
    }
}
