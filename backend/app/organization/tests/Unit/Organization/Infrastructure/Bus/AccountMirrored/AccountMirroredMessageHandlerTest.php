<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Organization\Infrastructure\Bus\AccountMirrored;

use App\Organization\Organization\Domain\Employee\Enum\RoleEnum;
use App\Organization\Organization\Domain\Employee\Model\Employee;
use App\Organization\Organization\Domain\Employee\Repository\EmployeeRepositoryInterface;
use App\Organization\Organization\Domain\Employee\ValueObject\AccountId;
use App\Organization\Organization\Domain\Organization\Model\Organization;
use App\Organization\Organization\Domain\Organization\Repository\OrganizationRepositoryInterface;
use App\Organization\Organization\Domain\Organization\ValueObject\OrganizationId;
use App\Organization\Organization\Infrastructure\Bus\AccountMirrored\AccountMirroredMessage;
use App\Organization\Organization\Infrastructure\Bus\AccountMirrored\AccountMirroredMessageHandler;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccountMirroredMessageHandler::class)]
final class AccountMirroredMessageHandlerTest extends TestCase
{
    private EmployeeRepositoryInterface&Stub $employeeRepository;

    private OrganizationRepositoryInterface&Stub $organizationRepository;

    private AccountMirroredMessageHandler $handler;

    private ?Employee $savedEmployee = null;

    #[Test]
    public function mirrors_a_newly_created_account(): void
    {
        // Arrange
        $accountId = AccountId::generate();
        $this->employeeRepository->method('findByAccountId')->willReturn(null);

        // Act
        ($this->handler)(new AccountMirroredMessage(
            accountId: $accountId->asString(),
            email: 'Mixed.Case@example.com',
        ));

        // Assert
        Assert::assertNotNull($this->savedEmployee);
        Assert::assertSame($accountId->asString(), $this->savedEmployee->accountId()->asString());
        Assert::assertSame('mixed.case@example.com', $this->savedEmployee->email());
        Assert::assertFalse($this->savedEmployee->isSingleSignOn());
        Assert::assertFalse($this->savedEmployee->isInOrganization());
    }

    #[Test]
    public function does_not_mirror_twice_for_the_same_account(): void
    {
        // Arrange
        $accountId = AccountId::generate();
        $this->employeeRepository->method('findByAccountId')->willReturn(Employee::mirror($accountId, 'already@example.com'));

        // Act
        ($this->handler)(new AccountMirroredMessage(
            accountId: $accountId->asString(),
            email: 'already@example.com',
        ));

        // Assert
        Assert::assertNull($this->savedEmployee);
    }

    #[Test]
    public function seats_a_single_sign_on_account_in_the_organization_the_first_one_founded(): void
    {
        // Arrange
        $organizationId = OrganizationId::generate();
        $this->employeeRepository->method('findByAccountId')->willReturn(null);
        $this->organizationRepository
            ->method('findSingleSignOnOrganization')
            ->willReturn(Organization::create($organizationId, 'Team', AccountId::generate()));

        // Act
        ($this->handler)(new AccountMirroredMessage(
            accountId: AccountId::generate()->asString(),
            email: 'sso@example.com',
            provider: 'oidc',
        ));

        // Assert
        Assert::assertNotNull($this->savedEmployee);
        Assert::assertTrue($this->savedEmployee->isSingleSignOn());
        Assert::assertTrue($this->savedEmployee->belongsTo($organizationId));
        Assert::assertSame(RoleEnum::USER, $this->savedEmployee->role());
    }

    #[Test]
    public function leaves_the_first_single_sign_on_account_to_found_the_organization(): void
    {
        // Arrange
        $this->employeeRepository->method('findByAccountId')->willReturn(null);
        $this->organizationRepository->method('findSingleSignOnOrganization')->willReturn(null);

        // Act
        ($this->handler)(new AccountMirroredMessage(
            accountId: AccountId::generate()->asString(),
            email: 'first@example.com',
            provider: 'oidc',
        ));

        // Assert
        Assert::assertNotNull($this->savedEmployee);
        Assert::assertTrue($this->savedEmployee->isSingleSignOn());
        Assert::assertFalse($this->savedEmployee->isInOrganization());
    }

    #[Test]
    public function marks_a_founder_who_created_the_organization_before_the_message_arrived(): void
    {
        // Arrange
        $accountId = AccountId::generate();
        $organizationId = OrganizationId::generate();
        $founder = Employee::mirror($accountId, 'first@example.com');
        $founder->joinOrganization($organizationId, RoleEnum::OWNER);

        $this->employeeRepository->method('findByAccountId')->willReturn($founder);

        // Act
        ($this->handler)(new AccountMirroredMessage(
            accountId: $accountId->asString(),
            email: 'first@example.com',
            provider: 'oidc',
        ));

        // Assert
        Assert::assertSame($founder, $this->savedEmployee);
        Assert::assertTrue($founder->isSingleSignOn());
        Assert::assertTrue($founder->belongsTo($organizationId));
        Assert::assertSame(RoleEnum::OWNER, $founder->role());
    }

    #[\Override]
    protected function setUp(): void
    {
        $this->employeeRepository = $this->createStub(EmployeeRepositoryInterface::class);
        $this->organizationRepository = $this->createStub(OrganizationRepositoryInterface::class);
        $this->employeeRepository
            ->method('save')
            ->willReturnCallback(function (Employee $employee): void {
                $this->savedEmployee = $employee;
            });
        $this->handler = new AccountMirroredMessageHandler($this->employeeRepository, $this->organizationRepository);
    }
}
