<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227010000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Abonnements payés chez Stripe et numéros d’enregistrement des logements';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE subscription_plans ADD grace_days SMALLINT DEFAULT 7 NOT NULL');
        $this->addSql('ALTER TABLE subscription_plans ADD CONSTRAINT subscription_plans_grace_days_check CHECK (grace_days >= 0)');
        $this->addSql('ALTER TABLE subscriptions ADD provider_checkout_id VARCHAR(180) DEFAULT NULL');
        $this->addSql('ALTER TABLE subscriptions ADD past_due_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE subscriptions ADD reminded_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE subscriptions ADD subscribed_by_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE subscriptions ADD CONSTRAINT FK_4778A0195490B17 FOREIGN KEY (subscribed_by_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_4778A0195490B17 ON subscriptions (subscribed_by_id)');
        $this->addSql('ALTER TABLE invoices ADD provider_invoice_id VARCHAR(180) DEFAULT NULL');
        $this->addSql('ALTER TABLE invoices ADD subscription_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE invoices ADD CONSTRAINT FK_6A2F2F959A1887DC FOREIGN KEY (subscription_id) REFERENCES subscriptions (id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_6A2F2F95C3FBD45 ON invoices (provider_invoice_id)');
        $this->addSql('CREATE INDEX IDX_6A2F2F959A1887DC ON invoices (subscription_id)');

        $this->addSql('CREATE TABLE registration_numbers (id UUID NOT NULL, number VARCHAR(40) NOT NULL, status VARCHAR(30) NOT NULL, declared_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, checked_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, rejection_reason VARCHAR(255) DEFAULT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, property_id UUID NOT NULL, declared_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_37EF9F5F549213EC ON registration_numbers (property_id)');
        $this->addSql('CREATE INDEX registration_numbers_status_idx ON registration_numbers (status, declared_at)');
        $this->addSql('CREATE INDEX IDX_37EF9F5FC48B85B0 ON registration_numbers (declared_by_id)');
        $this->addSql('ALTER TABLE registration_numbers ADD CONSTRAINT FK_37EF9F5F549213EC FOREIGN KEY (property_id) REFERENCES properties (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE registration_numbers ADD CONSTRAINT FK_37EF9F5FC48B85B0 FOREIGN KEY (declared_by_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql("ALTER TABLE registration_numbers ADD CONSTRAINT registration_numbers_status_check CHECK (status IN ('declared', 'verified', 'rejected'))");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE registration_numbers');
        $this->addSql('ALTER TABLE invoices DROP CONSTRAINT FK_6A2F2F959A1887DC');
        $this->addSql('ALTER TABLE invoices DROP provider_invoice_id');
        $this->addSql('ALTER TABLE invoices DROP subscription_id');
        $this->addSql('ALTER TABLE subscriptions DROP CONSTRAINT FK_4778A0195490B17');
        $this->addSql('ALTER TABLE subscriptions DROP provider_checkout_id');
        $this->addSql('ALTER TABLE subscriptions DROP past_due_at');
        $this->addSql('ALTER TABLE subscriptions DROP reminded_at');
        $this->addSql('ALTER TABLE subscriptions DROP subscribed_by_id');
        $this->addSql('ALTER TABLE subscription_plans DROP grace_days');
    }
}
