<?php

namespace App\MessageHandler;

use App\Entity\Social\Message;
use App\Message\MessagePosted;
use App\Service\Conversations;
use App\Service\HostBookings;
use App\Service\Notifier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Un seul e-mail par série de messages non lus. Le texte du message reste sur le site. */
#[AsMessageHandler]
final class MessagePostedHandler
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Conversations $conversations,
        private readonly HostBookings $hosts,
        private readonly Notifier $notifier,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(MessagePosted $posted): void
    {
        $message = $this->em->find(Message::class, $posted->messageId);
        $conversation = $message?->conversation;
        if (!$conversation?->listing) {
            return;
        }
        $fromGuest = $message->senderUser === $conversation->guestUser;
        foreach ($fromGuest ? $this->hosts->findManagers($conversation->listing->ownerProfile) : [$conversation->guestUser] as $user) {
            if ($this->conversations->findFirstUnread($conversation, $user) !== $message) {
                continue;
            }
            $name = $fromGuest ? $message->senderUser->profile?->firstName : $conversation->listing->ownerProfile->publicName;
            $this->notifier->send($user, fn (): array => [
                'title' => $this->translator->trans('Nouveau message de {name}', ['name' => $name ?? $this->translator->trans('Voyageur')]),
                'rows' => [$this->translator->trans('Logement') => $conversation->listing->translate($this->translator->getLocale())->title ?? $conversation->listing->publicReference],
                'button' => $this->translator->trans('Messages'),
                'route' => $fromGuest ? 'app_host_message_thread' : 'app_message_thread',
                'parameters' => ['id' => (string) $conversation->id],
            ]);
        }
    }
}
