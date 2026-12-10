<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity\Infrastructure\Http\RunnerToken;

use App\Fixtures\Factory\Identity\AccountFactory;
use App\Identity\Account\Domain\Account\Model\Account;
use App\Identity\Account\Domain\Account\ValueObject\Email;
use App\Identity\Account\Infrastructure\Service\TokenGenerator;
use App\Tests\Helpers\Messenger\DrainsCrossContextQueues;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class RunnerTokenFlowTest extends WebTestCase
{
    use DrainsCrossContextQueues;
    use Factories;
    use ResetDatabase;

    #[Test]
    public function a_runner_token_registers_a_runner_in_the_organization_that_outlives_its_creator(): void
    {
        // Arrange
        $client = self::createClient();
        $owner = AccountFactory::createOne(['email' => Email::fromString('owner@example.com')]);
        $this->drainCrossContextQueues();
        $this->createOrganizationAs($client, $owner);

        $client->jsonRequest('POST', '/api/identity/runner-tokens', ['name' => 'Kubernetes']);
        Assert::assertSame(201, $client->getResponse()->getStatusCode());
        $token = $this->decode($client->getResponse())['token'];
        Assert::assertStringStartsWith('ib_rt_', $token);

        $client->setServerParameter('HTTP_AUTHORIZATION', 'Bearer '.$token);

        // Act
        $client->jsonRequest('POST', '/api/runner/heartbeat', ['name' => 'k8s-kiro', 'supportedEngines' => ['kiro']]);

        // Assert
        Assert::assertSame(200, $client->getResponse()->getStatusCode());
        $runnerId = $this->decode($client->getResponse())['id'];

        $this->authenticateAs($client, $owner);
        $client->jsonRequest('GET', \sprintf('/api/runners/%s', $runnerId));
        Assert::assertSame(200, $client->getResponse()->getStatusCode());

        $client->jsonRequest('GET', '/api/identity/runner-tokens');
        Assert::assertSame(200, $client->getResponse()->getStatusCode());
        $listed = $this->decode($client->getResponse());
        Assert::assertSame(1, $listed['count']);
        Assert::assertNotNull($listed['runnerTokens'][0]['lastUsedAt']);
        Assert::assertArrayNotHasKey('token', $listed['runnerTokens'][0]);
    }

    #[Test]
    public function a_runner_token_opens_nothing_but_the_runner_endpoints(): void
    {
        // Arrange
        $client = self::createClient();
        $owner = AccountFactory::createOne(['email' => Email::fromString('owner@example.com')]);
        $this->drainCrossContextQueues();
        $this->createOrganizationAs($client, $owner);
        $client->jsonRequest('POST', '/api/identity/runner-tokens', ['name' => 'Kubernetes']);
        $token = $this->decode($client->getResponse())['token'];
        $client->setServerParameter('HTTP_AUTHORIZATION', 'Bearer '.$token);

        // Act
        $client->jsonRequest('GET', '/api/identity/api-keys');

        $apiKeys = $client->getResponse()->getStatusCode();
        $client->jsonRequest('GET', '/api/runners');
        $runners = $client->getResponse()->getStatusCode();
        $client->jsonRequest('POST', '/api/identity/runner-tokens', ['name' => 'another']);
        $newToken = $client->getResponse()->getStatusCode();

        // Assert
        Assert::assertSame(401, $apiKeys);
        Assert::assertSame(401, $runners);
        Assert::assertSame(401, $newToken);
    }

    #[Test]
    public function a_revoked_runner_token_stops_working(): void
    {
        // Arrange
        $client = self::createClient();
        $owner = AccountFactory::createOne(['email' => Email::fromString('owner@example.com')]);
        $this->drainCrossContextQueues();
        $this->createOrganizationAs($client, $owner);
        $client->jsonRequest('POST', '/api/identity/runner-tokens', ['name' => 'Kubernetes']);
        $created = $this->decode($client->getResponse());

        // Act
        $client->jsonRequest('DELETE', \sprintf('/api/identity/runner-tokens/%s', $created['id']));
        Assert::assertSame(204, $client->getResponse()->getStatusCode());

        $client->setServerParameter('HTTP_AUTHORIZATION', 'Bearer '.$created['token']);
        $client->jsonRequest('POST', '/api/runner/heartbeat', ['name' => 'k8s-kiro']);

        // Assert
        Assert::assertSame(401, $client->getResponse()->getStatusCode());
    }

    #[Test]
    public function only_the_organization_owner_manages_runner_tokens(): void
    {
        // Arrange
        $client = self::createClient();
        $owner = AccountFactory::createOne(['email' => Email::fromString('owner@example.com')]);
        $employee = AccountFactory::createOne(['email' => Email::fromString('employee@example.com')]);
        $this->drainCrossContextQueues();
        $this->createOrganizationAs($client, $owner);
        $client->jsonRequest('POST', '/api/organizations/employees', ['email' => 'employee@example.com']);
        Assert::assertSame(201, $client->getResponse()->getStatusCode());
        $client->jsonRequest('POST', '/api/identity/runner-tokens', ['name' => 'Kubernetes']);
        $ownersToken = $this->decode($client->getResponse())['id'];

        $this->authenticateAs($client, $employee);

        // Act
        $client->jsonRequest('POST', '/api/identity/runner-tokens', ['name' => 'mine']);
        $create = $client->getResponse()->getStatusCode();
        $client->jsonRequest('GET', '/api/identity/runner-tokens');
        $list = $client->getResponse()->getStatusCode();
        $client->jsonRequest('DELETE', \sprintf('/api/identity/runner-tokens/%s', $ownersToken));
        $revoke = $client->getResponse()->getStatusCode();

        // Assert
        Assert::assertSame(403, $create);
        Assert::assertSame(403, $list);
        Assert::assertSame(403, $revoke);
    }

    #[Test]
    public function an_owner_cannot_revoke_another_organizations_runner_token(): void
    {
        // Arrange
        $client = self::createClient();
        $owner = AccountFactory::createOne(['email' => Email::fromString('owner@example.com')]);
        $otherOwner = AccountFactory::createOne(['email' => Email::fromString('other@example.com')]);
        $this->drainCrossContextQueues();
        $this->createOrganizationAs($client, $owner);
        $client->jsonRequest('POST', '/api/identity/runner-tokens', ['name' => 'Kubernetes']);
        $tokenId = $this->decode($client->getResponse())['id'];

        $this->createOrganizationAs($client, $otherOwner);

        // Act
        $client->jsonRequest('DELETE', \sprintf('/api/identity/runner-tokens/%s', $tokenId));

        // Assert
        Assert::assertSame(404, $client->getResponse()->getStatusCode());
    }

    private function createOrganizationAs(KernelBrowser $client, Account $owner): void
    {
        $this->authenticateAs($client, $owner);
        $client->jsonRequest('POST', '/api/organizations', ['name' => 'Acme '.$owner->email()]);
        Assert::assertSame(201, $client->getResponse()->getStatusCode());
    }

    private function authenticateAs(KernelBrowser $client, Account $account): void
    {
        $token = self::getContainer()->get(TokenGenerator::class)->generate($account);
        $client->setServerParameter('HTTP_AUTHORIZATION', 'Bearer '.$token);
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(Response $response): array
    {
        return \json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
