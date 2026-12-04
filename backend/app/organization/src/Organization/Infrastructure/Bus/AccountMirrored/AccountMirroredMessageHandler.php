<?php

declare(strict_types=1);

namespace App\Organization\Organization\Infrastructure\Bus\AccountMirrored;

use App\Organization\Organization\Domain\Employee\Enum\RoleEnum;
use App\Organization\Organization\Domain\Employee\Model\Employee;
use App\Organization\Organization\Domain\Employee\Repository\EmployeeRepositoryInterface;
use App\Organization\Organization\Domain\Employee\ValueObject\AccountId;
use App\Organization\Organization\Domain\Organization\Exception\OrganizationNotFoundException;
use App\Organization\Organization\Domain\Organization\Repository\OrganizationRepositoryInterface;
use App\Organization\Organization\Domain\Organization\ValueObject\OrganizationId;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class AccountMirroredMessageHandler
{
    public function __construct(
        private EmployeeRepositoryInterface $employeeRepository,
        private OrganizationRepositoryInterface $organizationRepository,
        // The issuer already decides who may sign in, so everyone it lets through is on the
        // one team the instance runs for, not the founder of an organization of their own.
        #[Autowire('%env(OIDC_ORGANIZATION_ID)%')]
        private string $oidcOrganizationId,
    ) {
    }

    /**
     * @throws OrganizationNotFoundException
     */
    public function __invoke(AccountMirroredMessage $message): void
    {
        $accountId = AccountId::fromString($message->accountId);

        if (null !== $this->employeeRepository->findByAccountId($accountId)) {
            return;
        }

        $employee = Employee::mirror($accountId, $message->email);

        if ($message->isFromSingleSignOn() && '' !== $this->oidcOrganizationId) {
            $employee->joinOrganization($this->oidcOrganization(), RoleEnum::USER);
        }

        $this->employeeRepository->save($employee);
    }

    /**
     * @throws OrganizationNotFoundException
     */
    private function oidcOrganization(): OrganizationId
    {
        $organizationId = OrganizationId::fromString($this->oidcOrganizationId);

        // Fails the message rather than seat someone in an organization that does not exist.
        if (null === $this->organizationRepository->findById($organizationId)) {
            throw new OrganizationNotFoundException();
        }

        return $organizationId;
    }
}
