<?php

namespace App\Service;

use App\Entity\Account\User;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Envoie un e-mail dans la langue de son destinataire. */
final class Notifier
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly LocaleSwitcher $localeSwitcher,
        private readonly TranslatorInterface $translator,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    /**
     * @param callable(): array{title: string, text?: string, rows: array<string, string>, button: string, route: string, parameters?: array<string, string>} $content appelé dans la langue du destinataire, avec des textes déjà traduits
     */
    public function send(User $to, callable $content): void
    {
        $locale = $to->preferredLocale->code ?? 'fr';
        $email = $this->localeSwitcher->runWithLocale($locale, function () use ($to, $content, $locale): TemplatedEmail {
            $content = $content();
            $firstName = $to->profile->firstName ?? '';

            // Le message attend dans une file : son contexte ne contient que du texte.
            return (new TemplatedEmail())
                ->to(new Address($to->email, $firstName))
                ->subject($content['title'])
                ->htmlTemplate('email/notification.html.twig')
                ->context([
                    'lang' => $locale,
                    'title' => $content['title'],
                    'greeting' => $this->translator->trans('Bonjour {name}', ['name' => $firstName]),
                    'text' => $content['text'] ?? '',
                    'rows' => $content['rows'],
                    'button' => $content['button'],
                    'url' => $this->urls->generate($content['route'], ($content['parameters'] ?? []) + ['_country' => strtolower(Regions::getHomeCountry($locale)), '_locale' => $locale], UrlGeneratorInterface::ABSOLUTE_URL),
                ]);
        });
        $this->mailer->send($email);
    }
}
