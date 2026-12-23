<?php

namespace App\Message;

final readonly class DeclarationReported
{
    public function __construct(
        public string $reportId,
    ) {
    }
}
