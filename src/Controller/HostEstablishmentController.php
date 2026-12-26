<?php

namespace App\Controller;

use App\Entity\Account\OwnerProfile;
use App\Entity\Account\User;
use App\Enum\OrganizationRole;
use App\Enum\OrganizationType;
use App\Service\HostBookings;
use App\Service\HostEstablishments;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;

/** Formulaire d'un établissement : section 7.3 du cahier des charges des établissements indépendants. */
#[Route('/hote/etablissement', name: 'app_host_establishment_')]
#[IsGranted('ROLE_USER')]
final class HostEstablishmentController extends AbstractController
{
    public function __construct(
        private readonly HostBookings $bookings,
        private readonly HostEstablishments $establishments,
        private readonly Security $security,
        #[Target('listing.limiter')]
        private readonly RateLimiterFactoryInterface $limiter,
    ) {
    }

    #[Route('/nouveau', name: 'new', methods: ['GET', 'POST'])]
    #[Route('/{owner}/modifier', name: 'edit', methods: ['GET', 'POST'])]
    #[IsCsrfTokenValid('host', tokenKey: '_csrf_token', methods: ['POST'])]
    public function form(Request $request, #[CurrentUser] User $user, ?OwnerProfile $owner = null): Response
    {
        // Le profil d'un particulier n'a pas d'organisation, donc pas de fiche d'établissement.
        if ($owner && (!$owner->organization || !\in_array($owner, $this->bookings->findOwners($user, [OrganizationRole::Admin]), true))) {
            throw $this->createNotFoundException('Établissement introuvable.');
        }
        $choices = $this->establishments->getChoices();
        $errors = [];
        if ($request->isMethod('POST')) {
            $limit = $this->limiter->create($user->getUserIdentifier())->consume();
            if (!$limit->isAccepted()) {
                throw new TooManyRequestsHttpException($limit->getRetryAfter()->getTimestamp() - time());
            }
            [$data, $errors] = self::read($request, $choices);
            if (!$errors) {
                return $this->save($request, $user, $owner, $data);
            }
        } else {
            $data = $this->establishments->getData($user, $owner);
        }

        return $this->render('host/establishment_form.html.twig', [
            'owner' => $owner,
            'data' => $data,
            'errors' => $errors,
            'photos' => $owner ? $this->establishments->find($owner)->photos ?? [] : [],
            ...$choices,
        ], new Response(status: $errors ? 422 : 200));
    }

    private function save(Request $request, User $user, ?OwnerProfile $owner, array $data): Response
    {
        $establishment = $this->establishments->save($user, $owner, $data);
        if (!$this->isGranted(User::ROLE_HOST)) {
            // La session garde les anciens rôles : sans nouvelle connexion, Symfony la fermerait à la page suivante.
            $this->security->login($user, 'form_login', 'main');
        }
        $files = array_values(array_filter($request->files->all('photos'), static fn (mixed $f): bool => $f instanceof UploadedFile));
        $refused = $this->establishments->savePhotos($user, $establishment, $files, $request->request->all('removed'), $request->request->getString('cover'), $request->request->all('order'));
        $this->addFlash('success', $owner ? 'L’établissement est à jour.' : 'L’établissement est créé. Ajoutez maintenant vos logements.');
        // L'établissement est déjà enregistré : l'hôte ne perd pas son texte à cause d'une photo.
        foreach ($refused as $name) {
            $this->addFlash('error', new TranslatableMessage('Photo refusée : {name}.', ['name' => $name]));
        }

        return $refused
            ? $this->redirectToRoute('app_host_establishment_edit', ['owner' => $establishment->ownerProfile->id], 303)
            : $this->redirectToRoute('app_host_establishments', status: 303);
    }

    /**
     * @param array{types: array<string, string>, amenities: array<string, string>, countries: array<string, string>, languages: array<string, string>} $choices
     *
     * @return array{array<string, mixed>, array<string, string|TranslatableMessage>} données et erreurs par champ
     */
    private static function read(Request $request, array $choices): array
    {
        $post = $request->request;
        $data = $errors = [];
        $required = ['name', 'description', 'street', 'city', 'email', 'phone'];
        foreach (['name' => 180, 'description' => 5000, 'street' => 200, 'street2' => 200, 'postal' => 30, 'city' => 60, 'neighborhood' => 2000, 'directions' => 2000, 'email' => 180, 'phone' => 30, 'website' => 501, 'rules' => 2000, 'legal_name' => 200, 'registration' => 100] as $field => $max) {
            $data[$field] = mb_substr(trim($post->getString($field)), 0, $max);
            if ('' === $data[$field] && \in_array($field, $required, true)) {
                $errors[$field] = 'Ce champ est obligatoire.';
            }
        }
        if (!isset($errors['email']) && !filter_var($data['email'], \FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Indiquez une adresse e-mail valide.';
        }
        if (!isset($errors['phone']) && !preg_match('/^\+?[0-9][0-9 ().\/-]{5,28}$/D', $data['phone'])) {
            $errors['phone'] = 'Indiquez un numéro de téléphone valide.';
        }
        if ('' !== $data['website'] && (!str_starts_with($data['website'], 'https://') || mb_strlen($data['website']) > 500 || !filter_var($data['website'], \FILTER_VALIDATE_URL))) {
            $errors['website'] = 'Le lien doit commencer par https:// et compter au plus 500 caractères.';
        }
        foreach (['type' => $choices['types'], 'country' => $choices['countries'], 'legal_type' => array_column(OrganizationType::cases(), null, 'value')] as $field => $values) {
            $data[$field] = $post->getString($field);
            if (!isset($values[$data[$field]])) {
                $errors[$field] = 'Ce champ est obligatoire.';
            }
        }
        foreach (['amenities', 'languages'] as $field) {
            $data[$field] = array_values(array_intersect(array_keys($choices[$field]), $post->all($field)));
        }
        foreach (['children', 'pets', 'smoking', 'events'] as $field) {
            $data[$field] = $post->getBoolean($field);
        }
        foreach (['checkin_time', 'checkin_end', 'checkout_time', 'quiet_start', 'quiet_end'] as $field) {
            $data[$field] = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $post->getString($field)) ? $post->getString($field) : '';
        }
        foreach (['units' => [1, 500], 'stars' => [1, 5], 'year' => [1000, (int) date('Y')]] as $field => [$min, $max]) {
            $text = trim($post->getString($field));
            $value = filter_var($text, \FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
            $data[$field] = '' === $text ? null : (false === $value ? $text : $value);
            if ('' !== $text && false === $value) {
                $errors[$field] = new TranslatableMessage('Indiquez un nombre entre {min} et {max}.', ['min' => $min, 'max' => (string) $max]);
            }
        }

        return [$data, $errors];
    }
}
