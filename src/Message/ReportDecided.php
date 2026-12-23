<?php

namespace App\Message;

final readonly class ReportDecided
{
    public function __construct(
        public string $reportId,
    ) {
    }
}
