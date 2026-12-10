<?php

declare(strict_types=1);

namespace DoctrineMigrations\Identity;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210120000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Let an API key belong to an organization instead of an account, as a runner token';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE identity.api_keys ADD organization_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE identity.api_keys ALTER account_id DROP NOT NULL');
        $this->addSql('CREATE INDEX idx_api_keys_organization_id ON identity.api_keys (organization_id)');
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('DELETE FROM identity.api_keys WHERE account_id IS NULL');
        $this->addSql('DROP INDEX identity.idx_api_keys_organization_id');
        $this->addSql('ALTER TABLE identity.api_keys ALTER account_id SET NOT NULL');
        $this->addSql('ALTER TABLE identity.api_keys DROP organization_id');
    }
}
