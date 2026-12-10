<?php

declare(strict_types=1);

namespace DoctrineMigrations\Organization;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204100000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Remember which employees single sign-on created, so the rest of them can join the organization the first one founded';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE organization.employees ADD single_sign_on BOOLEAN DEFAULT false NOT NULL');
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE organization.employees DROP single_sign_on');
    }
}
