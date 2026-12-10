<?php

declare(strict_types=1);

namespace App\Identity\Account\Application\Query\ListRunnerTokens;

final readonly class ListRunnerTokensQuery
{
    public function __construct(
        public string $organizationId,
    ) {
    }
}
