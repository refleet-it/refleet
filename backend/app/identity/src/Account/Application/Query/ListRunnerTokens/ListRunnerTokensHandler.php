<?php

declare(strict_types=1);

namespace App\Identity\Account\Application\Query\ListRunnerTokens;

use App\Identity\Account\Application\Query\ApiKeyReadModel;
use App\Identity\Account\Domain\ApiKey\Repository\ApiKeyRepositoryInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class ListRunnerTokensHandler
{
    public function __construct(
        private ApiKeyRepositoryInterface $repository,
    ) {
    }

    /**
     * @return ApiKeyReadModel[]
     */
    public function __invoke(ListRunnerTokensQuery $query): array
    {
        return \array_map(ApiKeyReadModel::fromApiKey(...), $this->repository->findAllByOrganizationId($query->organizationId));
    }
}
