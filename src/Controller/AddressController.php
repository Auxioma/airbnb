<?php

namespace App\Controller;

use App\Entity\Account\User;
use App\Service\AddressSearch;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Aide à la saisie d'une adresse par un hôte. */
#[IsGranted('ROLE_USER')]
final class AddressController extends AbstractController
{
    /** Reçoit "text" (et "country"), "id", ou "latitude" et "longitude". En POST, pour garder une adresse hors des journaux du serveur. */
    #[Route('/adresse', name: 'app_address', methods: ['POST'])]
    #[IsCsrfTokenValid('host', tokenKey: '_csrf_token')]
    public function search(Request $request, AddressSearch $addresses, #[CurrentUser] User $user, #[Target('address.limiter')] RateLimiterFactoryInterface $limiter): JsonResponse
    {
        if (!$addresses->isEnabled()) {
            throw $this->createNotFoundException();
        }
        $limit = $limiter->create($user->getUserIdentifier())->consume();
        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException($limit->getRetryAfter()->getTimestamp() - time());
        }
        $post = $request->request;
        $locale = $request->getLocale();
        $session = preg_replace('/[^A-Za-z0-9_-]/', '', mb_substr($post->getString('session'), 0, 36));
        if ('' !== $id = mb_substr($post->getString('id'), 0, 300)) {
            return $this->json(['address' => $addresses->find($id, $locale, $session)]);
        }
        if ($post->has('latitude')) {
            $latitude = filter_var($post->getString('latitude'), \FILTER_VALIDATE_FLOAT, ['options' => ['min_range' => -90, 'max_range' => 90]]);
            $longitude = filter_var($post->getString('longitude'), \FILTER_VALIDATE_FLOAT, ['options' => ['min_range' => -180, 'max_range' => 180]]);

            return $this->json(['address' => false === $latitude || false === $longitude ? null : $addresses->locate($latitude, $longitude, $locale)]);
        }
        $text = mb_substr(trim($post->getString('text')), 0, 200);
        $country = $post->getString('country');

        return $this->json(['suggestions' => mb_strlen($text) < 3 ? [] : $addresses->search($text, preg_match('/^[A-Z]{2}$/D', $country) ? $country : '', $locale, $session)]);
    }
}
