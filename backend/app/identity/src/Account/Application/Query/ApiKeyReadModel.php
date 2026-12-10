<?php

declare(strict_types=1);

namespace App\Identity\Account\Application\Query;

use App\Identity\Account\Domain\ApiKey\Model\ApiKey;

final readonly class ApiKeyReadModel
{
    public function __construct(
        public string $id,
        public string $name,
        public string $prefix,
        public string $createdAt,
        public ?string $lastUsedAt,
        public ?string $revokedAt,
    ) {
    }

    public static function fromApiKey(ApiKey $apiKey): self
    {
        return new self(
            id: $apiKey->id()->asString(),
            name: $apiKey->name(),
            prefix: $apiKey->keyPrefix(),
            createdAt: $apiKey->createdAt()->format('c'),
            lastUsedAt: $apiKey->lastUsedAt()?->format('c'),
            revokedAt: $apiKey->revokedAt()?->format('c'),
        );
    }
}
