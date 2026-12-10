<?php

declare(strict_types=1);

namespace App\Identity\Account\Infrastructure\Api\RunnerToken\Revoke;

use App\Identity\Account\Application\Command\RevokeRunnerToken\RevokeRunnerTokenCommand;
use App\Identity\Account\Domain\ApiKey\Exception\NotOrganizationOwnerException;
use App\Shared\Domain\Service\OrganizationContextProviderInterface;
use App\Shared\Domain\User\AccountUser;
use App\Shared\Infrastructure\Http\Routing\Requirements;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/identity/runner-tokens/{runnerTokenId}', name: 'runner_token_revoke', requirements: ['runnerTokenId' => Requirements::UUID], methods: ['DELETE'])]
#[OA\Delete(
    description: 'Revoke a runner token. Every runner using it stops at its next request; revocation is permanent.',
    summary: 'Revoke Runner Token',
    tags: ['Identity Account'],
    parameters: [
        new OA\Parameter(name: 'runnerTokenId', description: 'Runner token ID', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
    ],
    responses: [
        new OA\Response(response: Response::HTTP_NO_CONTENT, description: 'Runner token revoked'),
        new OA\Response(response: Response::HTTP_FORBIDDEN, description: 'Only the organization owner can revoke runner tokens'),
    ]
)]
final readonly class RevokeRunnerTokenController
{
    public function __construct(
        private MessageBusInterface $bus,
        private OrganizationContextProviderInterface $organizationContext,
    ) {
    }

    public function __invoke(
        string $runnerTokenId,
        #[CurrentUser]
        AccountUser $user,
    ): JsonResponse {
        $organization = $this->organizationContext->requireForAccount($user->getUserId());

        if ('owner' !== $organization->role) {
            throw new NotOrganizationOwnerException();
        }

        $this->bus->dispatch(new RevokeRunnerTokenCommand($organization->id, $runnerTokenId));

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }
}
