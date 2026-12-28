<?php

namespace App\Tests;

use App\Service\MxResolver;

final class FakeMxResolver extends MxResolver
{
    public function find(string $domain): array
    {
        return 'nouveau-jetable.test' === $domain ? ['smtp.yopmail.com'] : [];
    }
}
