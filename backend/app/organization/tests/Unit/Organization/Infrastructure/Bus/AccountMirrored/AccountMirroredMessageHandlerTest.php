<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Organization\Infrastructure\Bus\AccountMirrored;

use App\Organization\Organization\Domain\Employee\Enum\RoleEnum;
use App\Organization\Organization\Domain\Employee\Model\Employee;
use App\Organization\Organization\Domain\Employee\Repository\EmployeeRepositoryInterface;
use App\Organization\Organization\Domain\Employee\ValueObject\AccountId;
use App\Organization\Organization\Domain\Organization\Exception\OrganizationNotFoundException;
use App\Organization\Organization\Domain\Organization\Model\Organization;
use App\Organization\Organization\Domain\Organization\Repository\OrganizationRepositoryInterface;
use App\Organization\Organization\Domain\Organization\ValueObject\OrganizationId;
use App\Organization\Organization\Infrastructure\Bus\AccountMirrored\AccountMirroredMessage;
use App\Organization\Organization\Infrastructure\Bus\AccountMirrored\AccountMirroredMessageHandler;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccountMirroredMessageHandler::class)]
final class AccountMirroredMessageHandlerTest extends TestCase
{
    private const string OIDC_ORGANIZATION_ID = '550e8400-e29b-41d4-a716-446655440900';

    private EmployeeRepositoryInterface&MockObject $repository;

    private OrganizationRepositoryInterface&MockObject $organizationRepository;

    private AccountMirroredMessageHandler $handler;

    #[Test]
    public function mirrors_a_newly_created_account(): void
    {
        // Arrange
        $accountId = AccountId::generate();

        $this->repository->method('findByAccountId')->willReturn(null);

        $savedEmployee = null;
        $this->repository
            ->expects($this->once())
            ->method('save')
            ->willReturnCallback(static function (Employee $employee) use (&$savedEmployee): void {
                $savedEmployee = $employee;
            });

        // Act
        ($this->handler)(new AccountMirroredMessage(
            accountId: $accountId->asString(),
            email: 'Mixed.Case@example.com',
        ));

        // Assert
        Assert::assertNotNull($savedEmployee);
        Assert::assertSame($accountId->asString(), $savedEmployee->accountId()->asString());
        Assert::assertSame('mixed.case@example.com', $savedEmployee->email());
    }

    #[Test]
    public function does_not_mirror_twice_for_the_same_account(): void
    {
        // Arrange
        $accountId = AccountId::generate();
        $this->repository->method('findByAccountId')->willReturn(Employee::mirror($accountId, 'already@example.com'));

        $this->repository->expects($this->never())->method('save');

        // Act
        ($this->handler)(new AccountMirroredMessage(
            accountId: $accountId->asString(),
            email: 'already@example.com',
        ));
    }

    #[Test]
    public function seats_a_single_sign_on_account_in_the_configured_organization(): void
    {
        // Arrange
        $handler = $this->handlerWith(self::OIDC_ORGANIZATION_ID);
        $organizationId = OrganizationId::fromString(self::OIDC_ORGANIZATION_ID);

        $this->repository->method('findByAccountId')->willReturn(null);
        $this->organizationRepository
            ->method('findById')
            ->willReturn(Organization::create($organizationId, 'Team', AccountId::generate()));

        $savedEmployee = null;
        $this->repository
            ->expects($this->once())
            ->method('save')
            ->willReturnCallback(static function (Employee $employee) use (&$savedEmployee): void {
                $savedEmployee = $employee;
            });

        // Act
        $handler(new AccountMirroredMessage(
            accountId: AccountId::generate()->asString(),
            email: 'sso@example.com',
            provider: 'oidc',
        ));

        // Assert
        Assert::assertNotNull($savedEmployee);
        Assert::assertTrue($savedEmployee->belongsTo($organizationId));
        Assert::assertSame(RoleEnum::USER, $savedEmployee->role());
    }

    #[Test]
    public function leaves_an_account_from_another_provider_outside_the_configured_organization(): void
    {
        // Arrange
        $handler = $this->handlerWith(self::OIDC_ORGANIZATION_ID);

        $this->repository->method('findByAccountId')->willReturn(null);
        $this->organizationRepository->expects($this->never())->method('findById');

        $savedEmployee = null;
        $this->repository
            ->expects($this->once())
            ->method('save')
            ->willReturnCallback(static function (Employee $employee) use (&$savedEmployee): void {
                $savedEmployee = $employee;
            });

        // Act
        $handler(new AccountMirroredMessage(
            accountId: AccountId::generate()->asString(),
            email: 'google@example.com',
            provider: 'google',
        ));

        // Assert
        Assert::assertNotNull($savedEmployee);
        Assert::assertFalse($savedEmployee->isInOrganization());
    }

    #[Test]
    public function leaves_a_single_sign_on_account_outside_any_organization_when_none_is_configured(): void
    {
        // Arrange
        $this->repository->method('findByAccountId')->willReturn(null);
        $this->organizationRepository->expects($this->never())->method('findById');

        $savedEmployee = null;
        $this->repository
            ->expects($this->once())
            ->method('save')
            ->willReturnCallback(static function (Employee $employee) use (&$savedEmployee): void {
                $savedEmployee = $employee;
            });

        // Act
        ($this->handler)(new AccountMirroredMessage(
            accountId: AccountId::generate()->asString(),
            email: 'sso@example.com',
            provider: 'oidc',
        ));

        // Assert
        Assert::assertNotNull($savedEmployee);
        Assert::assertFalse($savedEmployee->isInOrganization());
    }

    #[Test]
    public function refuses_to_seat_anyone_in_a_configured_organization_that_does_not_exist(): void
    {
        // Arrange
        $handler = $this->handlerWith(self::OIDC_ORGANIZATION_ID);

        $this->repository->method('findByAccountId')->willReturn(null);
        $this->organizationRepository->method('findById')->willReturn(null);
        $this->repository->expects($this->never())->method('save');

        // Assert
        $this->expectException(OrganizationNotFoundException::class);

        // Act
        $handler(new AccountMirroredMessage(
            accountId: AccountId::generate()->asString(),
            email: 'sso@example.com',
            provider: 'oidc',
        ));
    }

    #[\Override]
    protected function setUp(): void
    {
        $this->repository = $this->createMock(EmployeeRepositoryInterface::class);
        $this->organizationRepository = $this->createMock(OrganizationRepositoryInterface::class);
        $this->handler = $this->handlerWith('');
    }

    private function handlerWith(string $oidcOrganizationId): AccountMirroredMessageHandler
    {
        return new AccountMirroredMessageHandler($this->repository, $this->organizationRepository, $oidcOrganizationId);
    }
}
