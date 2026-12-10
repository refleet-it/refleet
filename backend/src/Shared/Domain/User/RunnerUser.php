<?php

declare(strict_types=1);

namespace App\Shared\Domain\User;

/**
 * A runner authenticated with an organization's runner token: it acts for the organization,
 * not for any account, so it carries no UserId and reaches only the runner endpoints.
 */
final class RunnerUser extends AuthenticatedUser
{
    public const string ROLE = 'ROLE_RUNNER';

    public function __construct(
        private readonly string $organizationId,
        private readonly string $apiKeyId,
    ) {
        parent::__construct('runner-token:'.$apiKeyId, [self::ROLE]);
    }

    public function getOrganizationId(): string
    {
        return $this->organizationId;
    }

    public function getApiKeyId(): string
    {
        return $this->apiKeyId;
    }
}
