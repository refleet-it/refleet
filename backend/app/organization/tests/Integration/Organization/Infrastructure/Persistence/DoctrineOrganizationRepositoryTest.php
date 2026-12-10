<?php

declare(strict_types=1);

namespace App\Tests\Integration\Organization\Organization\Infrastructure\Persistence;

use App\Organization\Organization\Domain\Employee\Enum\RoleEnum;
use App\Organization\Organization\Domain\Employee\Model\Employee;
use App\Organization\Organization\Domain\Employee\ValueObject\AccountId;
use App\Organization\Organization\Domain\Organization\Model\Organization;
use App\Organization\Organization\Domain\Organization\ValueObject\OrganizationId;
use App\Organization\Organization\Infrastructure\Persistence\DoctrineEmployeeRepository;
use App\Organization\Organization\Infrastructure\Persistence\DoctrineOrganizationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

#[CoversClass(DoctrineOrganizationRepository::class)]
final class DoctrineOrganizationRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private DoctrineOrganizationRepository $repository;

    private DoctrineEmployeeRepository $employeeRepository;

    private EntityManagerInterface $entityManager;

    #[Test]
    public function saves_and_finds_an_organization_by_id(): void
    {
        // Arrange
        $id = OrganizationId::generate();
        $organization = Organization::create($id, 'Acme Inc.', AccountId::generate());

        // Act
        $this->repository->save($organization);
        $this->entityManager->clear();
        $found = $this->repository->findById($id);

        // Assert
        Assert::assertInstanceOf(Organization::class, $found);
        Assert::assertSame('Acme Inc.', $found->name());
    }

    #[Test]
    public function returns_null_when_organization_does_not_exist(): void
    {
        // Act
        $found = $this->repository->findById(OrganizationId::generate());

        // Assert
        Assert::assertNull($found);
    }

    #[Test]
    public function finds_the_first_organization_a_single_sign_on_account_founded(): void
    {
        // Arrange
        $this->found('Password founder', singleSignOn: false);
        $first = $this->found('First SSO founder', singleSignOn: true);
        $this->found('Later SSO founder', singleSignOn: true);
        $this->entityManager->clear();

        // Act
        $found = $this->repository->findSingleSignOnOrganization();

        // Assert
        Assert::assertInstanceOf(Organization::class, $found);
        Assert::assertTrue($found->id()->equals($first));
    }

    #[Test]
    public function finds_no_single_sign_on_organization_until_such_an_account_founds_one(): void
    {
        // Arrange
        $this->found('Password founder', singleSignOn: false);

        // Act
        $found = $this->repository->findSingleSignOnOrganization();

        // Assert
        Assert::assertNull($found);
    }

    #[\Override]
    protected function setUp(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $this->repository = $container->get(DoctrineOrganizationRepository::class);
        $this->employeeRepository = $container->get(DoctrineEmployeeRepository::class);

        $managerRegistry = $container->get(ManagerRegistry::class);
        $entityManager = $managerRegistry->getManagerForClass(Organization::class);
        Assert::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $this->entityManager = $entityManager;
    }

    private function found(string $name, bool $singleSignOn): OrganizationId
    {
        $founder = Employee::mirror(AccountId::generate(), \strtolower(\str_replace(' ', '.', $name)).'@example.com');

        if ($singleSignOn) {
            $founder->markAsSingleSignOn();
        }

        $id = OrganizationId::generate();
        $founder->joinOrganization($id, RoleEnum::OWNER);
        $this->employeeRepository->save($founder);
        $this->repository->save(Organization::create($id, $name, $founder->accountId()));

        return $id;
    }
}
