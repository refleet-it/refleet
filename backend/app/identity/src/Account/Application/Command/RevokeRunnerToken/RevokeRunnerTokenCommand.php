<?php

declare(strict_types=1);

namespace App\Identity\Account\Application\Command\RevokeRunnerToken;

use App\Shared\Application\Command\Sync\CommandInterface;

final readonly class RevokeRunnerTokenCommand implements CommandInterface
{
    public function __construct(
        public string $organizationId,
        public string $apiKeyId,
    ) {
    }
}
