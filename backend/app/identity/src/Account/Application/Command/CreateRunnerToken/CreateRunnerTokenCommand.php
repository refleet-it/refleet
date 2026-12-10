<?php

declare(strict_types=1);

namespace App\Identity\Account\Application\Command\CreateRunnerToken;

use App\Shared\Application\Command\Sync\CommandInterface;

final readonly class CreateRunnerTokenCommand implements CommandInterface
{
    public function __construct(
        public string $organizationId,
        public string $name,
    ) {
    }
}
