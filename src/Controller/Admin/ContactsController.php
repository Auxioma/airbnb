<?php

namespace App\Controller\Admin;

use App\Entity\Account\User;
use App\Repository\UserRepository;
use App\Service\AccountAdministration;
use App\Service\AccountDirectory;
use App\Service\DisposableEmails;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/** Comptes des professionnels et des voyageurs. */
#[Route('/admin/apps', name: 'app_admin_apps_')]
final class ContactsController extends AbstractController
{
    /** Adresse => titre, route. */
    private const LISTS = [
        'contacts' => ['Contacts professionnels', 'app_admin_apps_contacts'],
        'hote' => ['Hôtes', 'app_admin_apps_hosts'],
        'utilisateurs' => ['Utilisateurs', 'app_admin_apps_users'],
    ];

    public function __construct(private readonly AccountDirectory $directory, private readonly AccountAdministration $administration, private readonly UserRepository $users, private readonly DisposableEmails $disposableEmails)
    {
    }

    #[Route('/contacts', name: 'contacts', methods: ['GET'], defaults: ['list' => 'contacts'])]
    #[Route('/hote', name: 'hosts', methods: ['GET'], defaults: ['list' => 'hote'])]
    #[Route('/utilisateurs', name: 'users', methods: ['GET'], defaults: ['list' => 'utilisateurs'])]
    public function index(string $list): Response
    {
        return $this->renderList($list);
    }

    #[Route('/{list<contacts|hote|utilisateurs>}/{user}/{action<suspendre|reactiver>}', name: 'account_status', methods: ['POST'])]
    #[IsCsrfTokenValid('account_status', tokenKey: '_csrf_token')]
    public function changeStatus(string $list, User $user, string $action): Response
    {
        $moderator = $this->getUser()->getUserIdentifier();
        $isSuspension = 'suspendre' === $action;
        $count = $isSuspension ? $this->administration->suspend($user, $moderator) : $this->administration->reactivate($user, $moderator);
        if (null === $count) {
            $this->addFlash('error', \sprintf('L’état du compte %s a changé entre-temps. Rien n’a été modifié.', $user->email));
        } else {
            $message = \sprintf($isSuspension ? 'Le compte %s est suspendu. Cette personne ne peut plus se connecter.' : 'Le compte %s est réactivé.', $user->email);
            if ($count) {
                $message .= \sprintf($isSuspension ? ' Annonces mises en pause : %d.' : ' Annonces remises en ligne : %d.', $count);
            }
            $this->addFlash('success', $message);
        }

        return $this->redirectToList($list);
    }

    #[Route('/{list<contacts|hote|utilisateurs>}/{user}/modifier', name: 'account_edit', methods: ['GET', 'POST'])]
    #[IsCsrfTokenValid('account_edit', tokenKey: '_csrf_token', methods: ['POST'])]
    public function edit(string $list, User $user, Request $request): Response
    {
        if ($user->deletedAt) {
            throw $this->createNotFoundException();
        }
        $error = null;
        $values = ['firstname' => $user->profile?->firstName, 'lastname' => $user->profile?->lastName, 'email' => $user->email, 'phone' => $this->administration->findPhone($user)];
        if ($request->isMethod('POST')) {
            $values = array_map(static fn (string $key): string => trim($request->request->getString($key)), array_combine(array_keys($values), array_keys($values)));
            $phone = preg_replace('/[\s().-]+/', '', $values['phone']);
            $taken = 'Un compte utilise déjà cette adresse e-mail.';
            $error = match (true) {
                '' === $values['firstname'] || max(mb_strlen($values['firstname']), mb_strlen($values['lastname'])) > 60 => 'Indiquez un prénom. Le prénom et le nom ont 60 caractères au maximum.',
                \strlen($values['email']) > 254 || !filter_var($values['email'], \FILTER_VALIDATE_EMAIL) => 'Indiquez une adresse e-mail valide.',
                mb_strtolower($values['email']) !== $user->emailNormalized && $this->disposableEmails->isDisposable($values['email']) => DisposableEmails::ERROR,
                '' !== $phone && !preg_match('/^\+?\d{6,15}$/D', $phone) => 'Indiquez un numéro de téléphone valide.',
                !\in_array($this->users->findOneByEmail($values['email']), [null, $user], true) => $taken,
                default => null,
            };
            if (!$error) {
                try {
                    $this->administration->update($user, $values['email'], $values['firstname'], $values['lastname'] ?: null, $phone ?: null, $this->getUser()->getUserIdentifier());
                    $this->addFlash('success', \sprintf('Le compte %s est à jour.', $user->email));

                    return $this->redirectToList($list);
                } catch (UniqueConstraintViolationException) {
                    $error = $taken;
                }
            }
        }

        // La liste s'affiche avec la fenêtre de modification ouverte.
        return $this->renderList($list, $values + ['error' => $error, 'action' => $request->getPathInfo()]);
    }

    /** @param array<string, ?string>|null $modal contenu de la fenêtre de modification à ouvrir */
    private function renderList(string $list, ?array $modal = null): Response
    {
        $professional = 'utilisateurs' !== $list;

        return $this->render('admin/apps/contacts.html.twig', [
            'list' => $list, 'title' => self::LISTS[$list][0], 'professional' => $professional, 'modal' => $modal,
            'contacts' => $professional ? $this->directory->findProfessionals() : $this->directory->findTravelers(),
        ], new Response(status: isset($modal['error']) ? 422 : 200));
    }

    private function redirectToList(string $list): Response
    {
        return $this->redirectToRoute(self::LISTS[$list][1], status: 303);
    }
}
