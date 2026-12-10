<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Security;

use App\Shared\Domain\Service\OrganizationContextProviderInterface;
use App\Shared\Domain\User\AccountUser;
use App\Shared\Domain\User\AuthenticatedUser;
use App\Shared\Domain\User\RunnerUser;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * The organization a runner endpoint acts for: the one a runner token was issued to, or the
 * one the account behind a personal API key belongs to.
 */
final readonly class RunnerOrganizationResolver
{
    public function __construct(
        private OrganizationContextProviderInterface $organizationContext,
    ) {
    }

    public function organizationIdOf(AuthenticatedUser $user): string
    {
        return match (true) {
            $user instanceof RunnerUser => $user->getOrganizationId(),
            $user instanceof AccountUser => $this->organizationContext->requireForAccount($user->getUserId())->id,
            default => throw new AccessDeniedException(),
        };
    }
}
