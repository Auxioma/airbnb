<?php

namespace App\Twig;

use App\Entity\Account\User;
use App\Service\Favorites;
use Twig\Attribute\AsTwigFunction;

final class FavoriteExtension
{
    public function __construct(private readonly Favorites $favorites)
    {
    }

    /** @return list<string> */
    #[AsTwigFunction('favorite_references')]
    public function findReferences(User $user): array
    {
        return $this->favorites->findReferences($user);
    }
}
