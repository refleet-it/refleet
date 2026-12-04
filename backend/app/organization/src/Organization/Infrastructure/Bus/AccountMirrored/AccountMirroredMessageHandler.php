<?php

declare(strict_types=1);

namespace App\Organization\Organization\Infrastructure\Bus\AccountMirrored;

use App\Organization\Organization\Domain\Employee\Enum\RoleEnum;
use App\Organization\Organization\Domain\Employee\Model\Employee;
use App\Organization\Organization\Domain\Employee\Repository\EmployeeRepositoryInterface;
use App\Organization\Organization\Domain\Employee\ValueObject\AccountId;
use App\Organization\Organization\Domain\Organization\Repository\OrganizationRepositoryInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class AccountMirroredMessageHandler
{
    public function __construct(
        private EmployeeRepositoryInterface $employeeRepository,
        private OrganizationRepositoryInterface $organizationRepository,
    ) {
    }

    public function __invoke(AccountMirroredMessage $message): void
    {
        $accountId = AccountId::fromString($message->accountId);
        $employee = $this->employeeRepository->findByAccountId($accountId);

        if (null !== $employee && !$message->isFromSingleSignOn()) {
            return;
        }

        // An employee can already exist here: whoever creates an organization before this
        // message arrives is mirrored on the spot, as the first single sign-on account may be.
        $employee ??= Employee::mirror($accountId, $message->email);

        if ($message->isFromSingleSignOn()) {
            $employee->markAsSingleSignOn();
            $this->joinSingleSignOnOrganization($employee);
        }

        $this->employeeRepository->save($employee);
    }

    /**
     * The issuer already decides who may sign in, so everyone it lets through is on the team
     * the first of them set up, not the founder of an organization of their own.
     */
    private function joinSingleSignOnOrganization(Employee $employee): void
    {
        if ($employee->isInOrganization()) {
            return;
        }

        $organization = $this->organizationRepository->findSingleSignOnOrganization();

        if (null !== $organization) {
            $employee->joinOrganization($organization->id(), RoleEnum::USER);
        }
    }
}
