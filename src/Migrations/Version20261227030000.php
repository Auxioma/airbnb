<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227030000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Signalements d’annonces';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE listing_reports (id UUID NOT NULL, reason VARCHAR(40) NOT NULL, details TEXT NOT NULL, status VARCHAR(30) NOT NULL, decided_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, decision_note TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, listing_id UUID NOT NULL, reporter_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX listing_reports_status_idx ON listing_reports (status, created_at)');
        $this->addSql("CREATE UNIQUE INDEX listing_reports_open ON listing_reports (listing_id, reporter_id) WHERE ((status)::text = 'open'::text)");
        $this->addSql('CREATE INDEX IDX_EE21DC0AD4619D1A ON listing_reports (listing_id)');
        $this->addSql('CREATE INDEX IDX_EE21DC0AE1CFE6F5 ON listing_reports (reporter_id)');
        $this->addSql('ALTER TABLE listing_reports ADD CONSTRAINT FK_EE21DC0AD4619D1A FOREIGN KEY (listing_id) REFERENCES listings (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE listing_reports ADD CONSTRAINT FK_EE21DC0AE1CFE6F5 FOREIGN KEY (reporter_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql("ALTER TABLE listing_reports ADD CONSTRAINT listing_reports_reason_check CHECK (reason IN ('misleading', 'prohibited', 'scam', 'other'))");
        $this->addSql("ALTER TABLE listing_reports ADD CONSTRAINT listing_reports_status_check CHECK (status IN ('open', 'upheld', 'dismissed', 'closed'))");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE listing_reports');
    }
}
