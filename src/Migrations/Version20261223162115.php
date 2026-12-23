<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223162115 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Signalements des déclarations et recherche manuelle du modérateur';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE moderation_reports (id UUID NOT NULL, reason VARCHAR(40) NOT NULL, details VARCHAR(500) DEFAULT NULL, status VARCHAR(30) NOT NULL, owner_response TEXT DEFAULT NULL, owner_responded_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, decided_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, decision_note TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, declaration_id UUID NOT NULL, listing_id UUID NOT NULL, reporter_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX moderation_reports_status_idx ON moderation_reports (status)');
        $this->addSql('CREATE UNIQUE INDEX moderation_reports_open ON moderation_reports (declaration_id, reporter_id) WHERE ((status)::text = \'open\'::text)');
        $this->addSql('CREATE INDEX IDX_DA5C6CDAC06258A3 ON moderation_reports (declaration_id)');
        $this->addSql('CREATE INDEX IDX_DA5C6CDAD4619D1A ON moderation_reports (listing_id)');
        $this->addSql('CREATE INDEX IDX_DA5C6CDAE1CFE6F5 ON moderation_reports (reporter_id)');
        $this->addSql('ALTER TABLE moderation_reports ADD CONSTRAINT FK_DA5C6CDAC06258A3 FOREIGN KEY (declaration_id) REFERENCES owner_declarations (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE moderation_reports ADD CONSTRAINT FK_DA5C6CDAD4619D1A FOREIGN KEY (listing_id) REFERENCES listings (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE moderation_reports ADD CONSTRAINT FK_DA5C6CDAE1CFE6F5 FOREIGN KEY (reporter_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE owner_declarations ADD checked_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE owner_declarations ADD check_result VARCHAR(20) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE moderation_reports DROP CONSTRAINT FK_DA5C6CDAC06258A3');
        $this->addSql('ALTER TABLE moderation_reports DROP CONSTRAINT FK_DA5C6CDAD4619D1A');
        $this->addSql('ALTER TABLE moderation_reports DROP CONSTRAINT FK_DA5C6CDAE1CFE6F5');
        $this->addSql('DROP TABLE moderation_reports');
        $this->addSql('ALTER TABLE owner_declarations DROP checked_at');
        $this->addSql('ALTER TABLE owner_declarations DROP check_result');
    }
}
