<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227040000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Demandes sur les données personnelles';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE privacy_requests (id UUID NOT NULL, type VARCHAR(30) NOT NULL, status VARCHAR(30) NOT NULL, message TEXT DEFAULT NULL, received_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, due_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, closed_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, decision TEXT DEFAULT NULL, requester_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX privacy_requests_status_due_at_idx ON privacy_requests (status, due_at)');
        $this->addSql("CREATE UNIQUE INDEX privacy_requests_open ON privacy_requests (requester_id, type) WHERE ((status)::text = 'open'::text)");
        $this->addSql('CREATE INDEX IDX_664CB9D2ED442CF4 ON privacy_requests (requester_id)');
        $this->addSql('ALTER TABLE privacy_requests ADD CONSTRAINT FK_664CB9D2ED442CF4 FOREIGN KEY (requester_id) REFERENCES users (id) NOT DEFERRABLE');
        $this->addSql("ALTER TABLE privacy_requests ADD CONSTRAINT privacy_requests_type_check CHECK (type IN ('access', 'rectification', 'objection', 'deletion'))");
        $this->addSql("ALTER TABLE privacy_requests ADD CONSTRAINT privacy_requests_status_check CHECK (status IN ('open', 'completed', 'rejected', 'cancelled'))");
        $this->addSql("ALTER TABLE privacy_requests ADD CONSTRAINT privacy_requests_closed_check CHECK ((status = 'open') = (closed_at IS NULL))");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE privacy_requests');
    }
}
