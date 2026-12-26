<?php

namespace App\Controller;

use App\Entity\Account\User;
use App\Entity\Account\UserProfile;
use App\Entity\Reference\Locale;
use App\Enum\UserStatus;
use App\Repository\UserRepository;
use App\Service\GuestTrips;
use App\Service\LegalTerms;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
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

    private const EMAIL_TAKEN = 'Un compte utilise déjà cette adresse e-mail.';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $users,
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
    public function register(Request $request, UserPasswordHasherInterface $hasher, Security $security, LegalTerms $terms): Response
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
            null !== $this->users->findOneByEmail($email) => self::EMAIL_TAKEN,
            $terms->isApproved && !$request->request->getBoolean('terms') => 'Acceptez les conditions d’utilisation pour créer un compte.',
            default => null,
        };

        if (!$error) {
            $user = new User();
            $user->email = $email;
            $user->passwordHash = $hasher->hashPassword($user, $password);
            $user->status = UserStatus::Active;
            $user->preferredLocale = $this->em->getRepository(Locale::class)->findOneBy(['code' => $request->getLocale()]);
            $user->profile = new UserProfile();
            $user->profile->user = $user;
            $user->profile->firstName = $firstname;
            $user->profile->lastName = $lastname ?: null;
            $this->em->persist($user);
            if ($terms->isApproved) {
                $this->em->persist($terms->accept($user));
            }
            try {
                $this->em->flush();

                return $security->login($user, 'form_login', 'main') ?? $this->redirectToRoute('app_home');
            } catch (UniqueConstraintViolationException) {
                // Le même formulaire a été envoyé deux fois en même temps.
                $error = self::EMAIL_TAKEN;
            }
        }

        return $this->render('security/register.html.twig', ['error' => $error, 'ask_terms' => $terms->isApproved], new Response(status: 422));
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
    public function profile(Request $request, #[CurrentUser] User $user): Response
    {
        if (!$request->isMethod('POST')) {
            return $this->render('account/profile.html.twig');
        }

        [$email, $firstname, $lastname] = self::readIdentity($request);
        $error = match (true) {
            !$email || '' === $firstname => 'Indiquez un prénom et une adresse e-mail valide.',
            !\in_array($this->users->findOneByEmail($email), [null, $user], true) => self::EMAIL_TAKEN,
            default => null,
        };
        if ($error) {
            return $this->render('account/profile.html.twig', ['error' => $error], new Response(status: 422));
        }

        if (mb_strtolower($email) !== $user->emailNormalized) {
            $user->emailVerifiedAt = null;
        }
        $user->email = $email;
        $user->profile->firstName = $firstname;
        $user->profile->lastName = $lastname ?: null;
        $this->em->flush();
        $this->addFlash('success', 'Vos informations sont à jour.');

        return $this->redirectToRoute('app_profile');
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
