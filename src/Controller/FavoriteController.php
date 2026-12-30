<?php

namespace App\Controller;

use App\Entity\Account\User;
use App\Service\Favorites;
use App\Service\ListingCatalog;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/favoris', name: 'app_favorites')]
final class FavoriteController extends AbstractController
{
    private const MAX_ADDED = 200;

    public function __construct(private readonly Favorites $favorites)
    {
    }

    /** Sans compte, app.js ajoute à l'adresse les références gardées dans le navigateur ("annonces"). */
    #[Route('', name: '', methods: ['GET'])]
    public function index(Request $request, ListingCatalog $catalog, #[CurrentUser] ?User $user): Response
    {
        $references = $user
            ? $this->favorites->findReferences($user)
            : \array_slice(preg_split('/[^A-Z0-9-]+/', $request->query->getString('annonces'), -1, \PREG_SPLIT_NO_EMPTY), 0, self::MAX_ADDED);

        return $this->render('pages/favorites.html.twig', ['listings' => $catalog->findByReferences(array_values(array_unique($references)))]);
    }

    /** Reçoit "ajouter[]" ou "retirer". */
    #[Route('', name: '_save', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    #[IsCsrfTokenValid('favorite', tokenKey: '_csrf_token')]
    public function save(Request $request, #[CurrentUser] User $user): Response
    {
        $added = $request->request->all('ajouter');
        if (\count($added) > self::MAX_ADDED || array_filter($added, is_string(...)) !== $added) {
            throw new BadRequestHttpException();
        }
        if ($added) {
            $this->favorites->add($user, array_values($added));
        }
        if ('' !== $removed = $request->request->getString('retirer')) {
            $this->favorites->remove($user, $removed);
        }

        return new Response(status: 204);
    }
}
