<?php

declare(strict_types=1);

namespace App\Identity\Account\Application\Command\CreateRunnerToken;

use App\Identity\Account\Application\Command\CreateApiKey\CreatedApiKey;
use App\Identity\Account\Domain\ApiKey\Model\ApiKey;
use App\Identity\Account\Domain\ApiKey\Repository\ApiKeyRepositoryInterface;
use App\Identity\Account\Domain\ApiKey\ValueObject\ApiKeyId;
use App\Identity\Account\Infrastructure\Security\ApiKeyTokenGenerator;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class CreateRunnerTokenHandler
{
    public function __construct(
        private ApiKeyRepositoryInterface $apiKeyRepository,
        private ApiKeyTokenGenerator $tokenGenerator,
    ) {
    }

    public function __invoke(CreateRunnerTokenCommand $command): CreatedApiKey
    {
        $id = ApiKeyId::generate();
        $generated = $this->tokenGenerator->generate(ApiKeyTokenGenerator::RUNNER_TOKEN_PREFIX);

        $apiKey = ApiKey::createForOrganization(
            id: $id,
            organizationId: $command->organizationId,
            name: $command->name,
            keyPrefix: $generated->prefix,
            hashedSecret: $generated->hashedSecret,
        );

        $this->apiKeyRepository->save($apiKey);

        return new CreatedApiKey(
            id: $id->asString(),
            name: $apiKey->name(),
            prefix: $generated->prefix,
            token: $generated->plainToken,
            createdAt: $apiKey->createdAt()->format('c'),
        );
    }
}
