<?php

namespace App\Twig;

use App\Service\AddressSearch;
use Twig\Attribute\AsTwigFunction;

final class AddressExtension
{
    public function __construct(private readonly AddressSearch $addresses)
    {
    }

    #[AsTwigFunction('address_search_enabled')]
    public function isEnabled(): bool
    {
        return $this->addresses->isEnabled();
    }
}
