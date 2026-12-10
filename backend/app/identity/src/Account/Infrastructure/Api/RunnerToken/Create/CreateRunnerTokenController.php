<?php

declare(strict_types=1);

namespace App\Identity\Account\Infrastructure\Api\RunnerToken\Create;

use App\Identity\Account\Application\Command\CreateApiKey\CreatedApiKey;
use App\Identity\Account\Application\Command\CreateRunnerToken\CreateRunnerTokenCommand;
use App\Identity\Account\Domain\ApiKey\Exception\NotOrganizationOwnerException;
use App\Shared\Domain\Service\OrganizationContextProviderInterface;
use App\Shared\Domain\User\AccountUser;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/identity/runner-tokens', name: 'runner_token_create', methods: ['POST'])]
#[OA\Post(
    description: "Create a runner token for the current account's organization. It belongs to the organization, not to an account, and opens only the runner endpoints. The plaintext token is returned exactly once.",
    summary: 'Create Runner Token',
    tags: ['Identity Account'],
    responses: [
        new OA\Response(response: Response::HTTP_CREATED, description: 'Runner token created'),
        new OA\Response(response: Response::HTTP_FORBIDDEN, description: 'Only the organization owner can create runner tokens'),
        new OA\Response(response: Response::HTTP_CONFLICT, description: 'Account does not belong to an organization'),
    ]
)]
final readonly class CreateRunnerTokenController
{
    public function __construct(
        private MessageBusInterface $bus,
        private OrganizationContextProviderInterface $organizationContext,
    ) {
    }

    public function __invoke(
        #[MapRequestPayload]
        CreateRunnerTokenRequest $payload,
        #[CurrentUser]
        AccountUser $user,
    ): JsonResponse {
        $organization = $this->organizationContext->requireForAccount($user->getUserId());

        if ('owner' !== $organization->role) {
            throw new NotOrganizationOwnerException();
        }

        $handledStamp = $this->bus->dispatch(new CreateRunnerTokenCommand(
            organizationId: $organization->id,
            name: $payload->name,
        ))->last(HandledStamp::class);

        /** @var CreatedApiKey $created */
        $created = $handledStamp?->getResult();

        return new JsonResponse([
            'id' => $created->id,
            'name' => $created->name,
            'prefix' => $created->prefix,
            'token' => $created->token,
            'createdAt' => $created->createdAt,
        ], Response::HTTP_CREATED);
    }
}
