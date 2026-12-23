<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220195244 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Déclarations d’indépendance des propriétaires';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE owner_declarations (id UUID NOT NULL, type VARCHAR(40) NOT NULL, status VARCHAR(30) NOT NULL, text_version VARCHAR(20) NOT NULL, declared_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, expires_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, withdrawn_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, owner_profile_id UUID NOT NULL, declared_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX owner_declarations_active ON owner_declarations (owner_profile_id, type) WHERE (status IN (\'declared\', \'contested\'))');
        $this->addSql('CREATE INDEX IDX_6AC30D879E908BFD ON owner_declarations (owner_profile_id)');
        $this->addSql('CREATE INDEX IDX_6AC30D87C48B85B0 ON owner_declarations (declared_by_id)');
        $this->addSql('ALTER TABLE owner_declarations ADD CONSTRAINT FK_6AC30D879E908BFD FOREIGN KEY (owner_profile_id) REFERENCES owner_profiles (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE owner_declarations ADD CONSTRAINT FK_6AC30D87C48B85B0 FOREIGN KEY (declared_by_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE owner_declarations DROP CONSTRAINT FK_6AC30D879E908BFD');
        $this->addSql('ALTER TABLE owner_declarations DROP CONSTRAINT FK_6AC30D87C48B85B0');
        $this->addSql('DROP TABLE owner_declarations');
    }
}
