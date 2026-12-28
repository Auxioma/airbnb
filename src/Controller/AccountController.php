<?php

namespace App\Controller;

use App\Entity\Account\User;
use App\Repository\UserRepository;
use App\Service\DisposableEmails;
use App\Service\EmailCodes;
use App\Service\GuestTrips;
use App\Service\LegalTerms;
use App\Service\Registrations;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

/** Connexion, inscription et espace voyageur. */
final class AccountController extends AbstractController
{
    use TargetPathTrait;

    private const EMAIL_CHANGE = 'email_change';
    private const EMAIL_TAKEN = 'Un compte utilise déjà cette adresse e-mail.';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $users,
        private readonly DisposableEmails $disposableEmails,
    ) {
    }

    /** Le pare-feu "main" traite l'envoi du formulaire. */
    #[Route('/connexion', name: 'app_login', methods: ['GET', 'POST'])]
    public function login(Request $request, AuthenticationUtils $authentication): Response
    {
        $this->rememberTarget($request);

        return $this->getUser() ? $this->redirectToRoute('app_home') : $this->render('security/login.html.twig', [
            'email' => $authentication->getLastUsername(),
            'error' => $authentication->getLastAuthenticationError(),
        ]);
    }

    #[Route('/inscription', name: 'app_register', methods: ['GET', 'POST'])]
    #[IsCsrfTokenValid('register', tokenKey: '_csrf_token', methods: ['POST'])]
    public function register(Request $request, UserPasswordHasherInterface $hasher, Registrations $registrations, LegalTerms $terms): Response
    {
        $this->rememberTarget($request);
        if ($this->getUser()) {
            return $this->redirectToRoute('app_home');
        }
        if (!$request->isMethod('POST')) {
            return $this->render('security/register.html.twig', ['ask_terms' => $terms->isApproved]);
        }

        [$email, $firstname, $lastname] = self::readIdentity($request);
        $password = $request->request->getString('password');
        $length = mb_strlen($password);
        $error = match (true) {
            !$email || '' === $firstname => 'Indiquez un prénom et une adresse e-mail valide.',
            $length < 8 || $length > 1000 => '8 caractères minimum.',
            $this->disposableEmails->isDisposable($email) => DisposableEmails::ERROR,
            null !== $this->users->findOneByEmail($email) => self::EMAIL_TAKEN,
            $terms->isApproved && !$request->request->getBoolean('terms') => 'Acceptez les conditions d’utilisation pour créer un compte.',
            default => null,
        };

        if (!$error) {
            $error = $registrations->start($email, $firstname, $lastname ?: null, $hasher->hashPassword(new User(), $password), $terms->isApproved);
            if (!$error) {
                return $this->redirectToRoute('app_register_verify');
            }
        }

        return $this->render('security/register.html.twig', ['error' => $error, 'ask_terms' => $terms->isApproved], new Response(status: 422));
    }

    /** Le compte est créé ici, quand le visiteur saisit le code reçu par e-mail. */
    #[Route('/inscription/verification', name: 'app_register_verify', methods: ['GET', 'POST'])]
    #[IsCsrfTokenValid('register', tokenKey: '_csrf_token', methods: ['POST'])]
    public function verifyRegistration(Request $request, Registrations $registrations, EmailCodes $codes, Security $security, LegalTerms $terms): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_home');
        }
        if (!$pending = $codes->find(Registrations::CODE_KEY)) {
            return $this->redirectToRoute('app_register');
        }
        if (!$request->isMethod('POST')) {
            return $this->renderCodeForm('register', $pending['email']);
        }
        if ($error = $codes->check(Registrations::CODE_KEY, $request->request->getString('code'))) {
            return $this->renderCodeForm('register', $pending['email'], $error);
        }

        try {
            $user = $registrations->createUser();
        } catch (UniqueConstraintViolationException) {
            // Un autre compte a pris l'adresse depuis l'envoi du code.
            return $this->render('security/register.html.twig', ['error' => self::EMAIL_TAKEN, 'ask_terms' => $terms->isApproved], new Response(status: 422));
        }

        return $security->login($user, 'form_login', 'main') ?? $this->redirectToRoute('app_home');
    }

    #[Route('/inscription/code', name: 'app_register_resend', methods: ['POST'])]
    #[IsCsrfTokenValid('register', tokenKey: '_csrf_token')]
    public function resendRegistrationCode(EmailCodes $codes): Response
    {
        return $this->resendCode($codes, Registrations::CODE_KEY, 'register');
    }

    /** Le pare-feu "main" intercepte cette route. */
    #[Route('/deconnexion', name: 'app_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException('Le pare-feu "main" doit intercepter cette route.');
    }

    #[Route('/voyages', name: 'app_trips', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function trips(GuestTrips $trips, #[CurrentUser] User $user): Response
    {
        return $this->render('account/trips.html.twig', ['trips' => $trips->findAll($user)]);
    }

    #[Route('/profil', name: 'app_profile', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    #[IsCsrfTokenValid('profile', tokenKey: '_csrf_token', methods: ['POST'])]
    public function profile(Request $request, EmailCodes $codes, #[CurrentUser] User $user): Response
    {
        if (!$request->isMethod('POST')) {
            return $this->render('account/profile.html.twig');
        }

        [$email, $firstname, $lastname] = self::readIdentity($request);
        $error = match (true) {
            !$email || '' === $firstname => 'Indiquez un prénom et une adresse e-mail valide.',
            mb_strtolower($email) !== $user->emailNormalized && $this->disposableEmails->isDisposable($email) => DisposableEmails::ERROR,
            !\in_array($this->users->findOneByEmail($email), [null, $user], true) => self::EMAIL_TAKEN,
            default => null,
        };
        if ($error) {
            return $this->render('account/profile.html.twig', ['error' => $error], new Response(status: 422));
        }

        $isNewEmail = mb_strtolower($email) !== $user->emailNormalized;
        if ($isNewEmail && $error = $codes->send(self::EMAIL_CHANGE, ['email' => $email])) {
            return $this->render('account/profile.html.twig', ['error' => $error], new Response(status: 422));
        }
        if (!$isNewEmail) {
            $user->email = $email;
        }
        $user->profile->firstName = $firstname;
        $user->profile->lastName = $lastname ?: null;
        $this->em->flush();
        if ($isNewEmail) {
            return $this->redirectToRoute('app_profile_verify');
        }
        $this->addFlash('success', 'Vos informations sont à jour.');

        return $this->redirectToRoute('app_profile');
    }

    /** L'ancienne adresse reste celle du compte jusqu'à la saisie du code reçu sur la nouvelle. */
    #[Route('/profil/verification', name: 'app_profile_verify', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    #[IsCsrfTokenValid('profile', tokenKey: '_csrf_token', methods: ['POST'])]
    public function verifyNewEmail(Request $request, EmailCodes $codes, ClockInterface $clock, #[CurrentUser] User $user): Response
    {
        if (!$pending = $codes->find(self::EMAIL_CHANGE)) {
            return $this->redirectToRoute('app_profile');
        }
        if (!$request->isMethod('POST')) {
            return $this->renderCodeForm('profile', $pending['email']);
        }
        if ($error = $codes->check(self::EMAIL_CHANGE, $request->request->getString('code'))) {
            return $this->renderCodeForm('profile', $pending['email'], $error);
        }

        $codes->remove(self::EMAIL_CHANGE);
        if (!\in_array($this->users->findOneByEmail($pending['email']), [null, $user], true)) {
            return $this->render('account/profile.html.twig', ['error' => self::EMAIL_TAKEN], new Response(status: 422));
        }
        $user->email = $pending['email'];
        $user->emailVerifiedAt = $clock->now();
        $this->em->flush();
        $this->addFlash('success', 'Vos informations sont à jour.');

        return $this->redirectToRoute('app_profile');
    }

    #[Route('/profil/code', name: 'app_profile_resend', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    #[IsCsrfTokenValid('profile', tokenKey: '_csrf_token')]
    public function resendNewEmailCode(EmailCodes $codes): Response
    {
        return $this->resendCode($codes, self::EMAIL_CHANGE, 'profile');
    }

    /** @param 'register'|'profile' $flow début du nom des routes, et identifiant du jeton CSRF */
    private function resendCode(EmailCodes $codes, string $key, string $flow): Response
    {
        if (!$pending = $codes->find($key)) {
            return $this->redirectToRoute('app_'.$flow);
        }
        if ($error = $codes->send($key, $pending)) {
            return $this->renderCodeForm($flow, $pending['email'], $error);
        }
        $this->addFlash('success', 'Un nouveau code vient de partir.');

        return $this->redirectToRoute('app_'.$flow.'_verify');
    }

    /** @param 'register'|'profile' $flow */
    private function renderCodeForm(string $flow, string $email, ?string $error = null): Response
    {
        return $this->render('security/verify_email.html.twig', ['flow' => $flow, 'email' => $email, 'error' => $error], new Response(status: $error ? 422 : 200));
    }

    /** Garde la page à ouvrir après la connexion ou l'inscription. */
    private function rememberTarget(Request $request): void
    {
        $target = $request->query->getString('vers');
        // Uniquement un chemin interne, pour ne jamais rediriger vers un autre site.
        if (preg_match('#^/(?![/\\\\])[^\s\\\\]*$#D', $target)) {
            $this->saveTargetPath($request->getSession(), 'main', $target);
        }
    }

    /** @return array{string|false, string, string} e-mail (false si invalide), prénom, nom */
    private static function readIdentity(Request $request): array
    {
        $text = static fn (string $key): string => mb_substr(trim($request->request->getString($key)), 0, 60);
        $email = trim($request->request->getString('email'));

        return [\strlen($email) <= 254 ? filter_var($email, \FILTER_VALIDATE_EMAIL) : false, $text('firstname'), $text('lastname')];
    }
}
