<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101010000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Problèmes signalés sur les réservations';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE booking_reports (id UUID NOT NULL, reason VARCHAR(40) NOT NULL, details TEXT NOT NULL, status VARCHAR(30) NOT NULL, decided_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, answer TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, booking_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX booking_reports_status_idx ON booking_reports (status, created_at)');
        $this->addSql("CREATE UNIQUE INDEX booking_reports_open ON booking_reports (booking_id) WHERE ((status)::text = 'open'::text)");
        $this->addSql('CREATE INDEX IDX_ABA1E2653301C60 ON booking_reports (booking_id)');
        $this->addSql('ALTER TABLE booking_reports ADD CONSTRAINT FK_ABA1E2653301C60 FOREIGN KEY (booking_id) REFERENCES bookings (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql("ALTER TABLE booking_reports ADD CONSTRAINT booking_reports_reason_check CHECK (reason IN ('access', 'misleading', 'safety', 'payment', 'other'))");
        $this->addSql("ALTER TABLE booking_reports ADD CONSTRAINT booking_reports_status_check CHECK (status IN ('open', 'upheld', 'dismissed'))");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE booking_reports');
    }
}
