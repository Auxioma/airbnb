<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101020000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Avoirs des abonnements remboursés';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE refunds ADD tax_amount_minor BIGINT DEFAULT NULL, ADD credit_note_number VARCHAR(50) DEFAULT NULL, ADD provider_credit_note_id VARCHAR(180) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE refunds DROP tax_amount_minor, DROP credit_note_number, DROP provider_credit_note_id');
    }
}
