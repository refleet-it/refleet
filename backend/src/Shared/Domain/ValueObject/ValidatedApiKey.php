<?php

declare(strict_types=1);

namespace App\Shared\Domain\ValueObject;

final readonly class ValidatedApiKey
{
    /**
     * An account's key carries accountId and email; an organization's runner token carries
     * organizationId instead.
     *
     * @param string[] $symfonyRoles
     */
    public function __construct(
        public string $apiKeyId,
        public ?string $accountId,
        public ?string $email,
        public array $symfonyRoles,
        public ?string $organizationId = null,
    ) {
    }
}
