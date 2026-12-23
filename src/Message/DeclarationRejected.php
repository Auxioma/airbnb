<?php

namespace App\Message;

final readonly class DeclarationRejected
{
    public function __construct(
        public string $declarationId,
    ) {
    }
}
