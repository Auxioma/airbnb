<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223184557 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Date du rejet des déclarations, pour le délai de 3 mois';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE owner_declarations ADD rejected_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql("UPDATE owner_declarations d SET rejected_at = COALESCE((SELECT MAX(a.created_at) FROM audit_logs a WHERE a.entity_id = d.id AND a.action = 'owner_declaration.rejected'), d.updated_at) WHERE d.status = 'rejected'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE owner_declarations DROP rejected_at');
    }
}
