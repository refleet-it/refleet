<?php

declare(strict_types=1);

namespace App\Identity\Account\Infrastructure\Api\RunnerToken\List;

use App\Identity\Account\Application\Query\ApiKeyReadModel;
use App\Identity\Account\Application\Query\ListRunnerTokens\ListRunnerTokensQuery;
use App\Identity\Account\Domain\ApiKey\Exception\NotOrganizationOwnerException;
use App\Shared\Domain\Service\OrganizationContextProviderInterface;
use App\Shared\Domain\User\AccountUser;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/identity/runner-tokens', name: 'runner_token_list', methods: ['GET'])]
#[OA\Get(
    description: "List the runner tokens of the current account's organization. Never includes the secret.",
    summary: 'List Runner Tokens',
    tags: ['Identity Account'],
    responses: [
        new OA\Response(response: Response::HTTP_OK, description: 'List of runner tokens'),
        new OA\Response(response: Response::HTTP_FORBIDDEN, description: 'Only the organization owner can list runner tokens'),
        new OA\Response(response: Response::HTTP_CONFLICT, description: 'Account does not belong to an organization'),
    ]
)]
final readonly class ListRunnerTokensController
{
    public function __construct(
        private MessageBusInterface $bus,
        private OrganizationContextProviderInterface $organizationContext,
    ) {
    }

    public function __invoke(
        #[CurrentUser]
        AccountUser $user,
    ): JsonResponse {
        $organization = $this->organizationContext->requireForAccount($user->getUserId());

        if ('owner' !== $organization->role) {
            throw new NotOrganizationOwnerException();
        }

        $handledStamp = $this->bus->dispatch(new ListRunnerTokensQuery($organization->id))->last(HandledStamp::class);

        /** @var ApiKeyReadModel[] $tokens */
        $tokens = $handledStamp?->getResult() ?? [];

        return new JsonResponse([
            'runnerTokens' => \array_map(static fn (ApiKeyReadModel $token): array => [
                'id' => $token->id,
                'name' => $token->name,
                'prefix' => $token->prefix,
                'createdAt' => $token->createdAt,
                'lastUsedAt' => $token->lastUsedAt,
                'revokedAt' => $token->revokedAt,
            ], $tokens),
            'count' => \count($tokens),
        ], Response::HTTP_OK);
    }
}
