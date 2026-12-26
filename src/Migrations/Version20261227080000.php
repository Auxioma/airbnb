<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227080000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Réponses des hôtes, motifs de refus et signalements des avis';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE review_reports (id UUID NOT NULL, reason VARCHAR(40) NOT NULL, details TEXT NOT NULL, status VARCHAR(30) NOT NULL, decided_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, review_id UUID NOT NULL, reporter_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX review_reports_status_idx ON review_reports (status, created_at)');
        $this->addSql('CREATE UNIQUE INDEX review_reports_open ON review_reports (review_id, reporter_id) WHERE ((status)::text = \'open\'::text)');
        $this->addSql('CREATE INDEX IDX_6AF113B23E2E969B ON review_reports (review_id)');
        $this->addSql('CREATE INDEX IDX_6AF113B2E1CFE6F5 ON review_reports (reporter_id)');
        $this->addSql('ALTER TABLE review_reports ADD CONSTRAINT FK_6AF113B23E2E969B FOREIGN KEY (review_id) REFERENCES reviews (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE review_reports ADD CONSTRAINT FK_6AF113B2E1CFE6F5 FOREIGN KEY (reporter_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE reviews ADD rejection_reason TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE reviews ADD host_response TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE reviews ADD host_responded_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE reviews ADD host_response_author_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE reviews ADD CONSTRAINT FK_6970EB0F9B39F514 FOREIGN KEY (host_response_author_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_6970EB0F9B39F514 ON reviews (host_response_author_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE review_reports');
        $this->addSql('ALTER TABLE reviews DROP rejection_reason, DROP host_response, DROP host_responded_at, DROP host_response_author_id');
    }
}
